<?php
/**
 * Automatic database upgrades for existing installations.
 * Runs once per version (tracked in settings.db_version) on the first request
 * after new files are uploaded. Every step is safe to run more than once.
 */
const FB_DB_VERSION = 6;

function mig_column_exists($table, $column)
{
    return (bool) db_val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
}

function mig_index_exists($table, $index)
{
    return (bool) db_val('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?', [$table, $index]);
}

function mig_table_exists($table)
{
    return (bool) db_val('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
}

function run_migrations()
{
    $current = (int) setting('db_version', '1');
    if ($current >= FB_DB_VERSION) {
        return;
    }
    if (!mig_table_exists('forms')) {
        return; // not installed yet
    }
    // simple lock so two simultaneous requests don't both migrate
    $lock = db_val("SELECT GET_LOCK('fb_migrate', 10)");
    if (!$lock) {
        return;
    }
    try {
        setting('__flush');
        $current = (int) setting('db_version', '1');
        if ($current < 2) {
            migrate_to_2();
            set_setting('db_version', '2');
        }
        if ($current < 3) {
            require_once APP_ROOT . '/includes/seed.php';
            update_donation_pledge_forms();   // reference layout + per-method confirmation texts
            set_setting('db_version', '3');
        }
        if ($current < 4) {
            require_once APP_ROOT . '/includes/schema.php';
            foreach (schema_sql() as $sql) {
                mysqli_query(db(), $sql); // creates tab_groups
            }
            require_once APP_ROOT . '/includes/tabs.php';
            seed_tab_groups();
            set_setting('db_version', '4');
        }
        if ($current < 5) {
            apply_ticket_confirmation();
            set_setting('db_version', '5');
        }
        if ($current < 6) {
            migrate_to_6();
            set_setting('db_version', '6');
        }
    } catch (Throwable $e) {
        log_error('Migration failed: ' . $e->getMessage());
    } finally {
        db_val("SELECT RELEASE_LOCK('fb_migrate')");
    }
}

/** v2: ticket pools, flexible payment options, donation & pledge forms. */
function migrate_to_2()
{
    require_once APP_ROOT . '/includes/schema.php';
    foreach (schema_sql() as $sql) {
        mysqli_query(db(), $sql); // creates any missing table (ticket_pools)
    }
    if (!db_val('SELECT id FROM ticket_pools WHERE id = 1')) {
        db_exec("INSERT INTO ticket_pools (id, name, prefix, pad, created_at) VALUES (1, 'Main Ticket Pool', '', ?, NOW())", [max(1, (int) setting('ticket_pad', '4'))]);
    }
    if (!mig_column_exists('ticket_numbers', 'pool_id')) {
        mysqli_query(db(), 'ALTER TABLE ticket_numbers ADD COLUMN pool_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id');
    }
    if (mig_index_exists('ticket_numbers', 'uq_ticket_number')) {
        mysqli_query(db(), 'ALTER TABLE ticket_numbers DROP INDEX uq_ticket_number');
    }
    if (!mig_index_exists('ticket_numbers', 'uq_pool_ticket')) {
        mysqli_query(db(), 'ALTER TABLE ticket_numbers ADD UNIQUE KEY uq_pool_ticket (pool_id, ticket_number)');
    }
    if (!mig_column_exists('ticket_assignments', 'pool_id')) {
        mysqli_query(db(), 'ALTER TABLE ticket_assignments ADD COLUMN pool_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id');
    }
    if (mig_index_exists('ticket_assignments', 'uq_assign_ticket')) {
        mysqli_query(db(), 'ALTER TABLE ticket_assignments DROP INDEX uq_assign_ticket');
    }
    if (!mig_index_exists('ticket_assignments', 'uq_assign_pool_ticket')) {
        mysqli_query(db(), 'ALTER TABLE ticket_assignments ADD UNIQUE KEY uq_assign_pool_ticket (pool_id, ticket_number)');
    }
    mysqli_query(db(), "ALTER TABLE form_submissions MODIFY payment_method VARCHAR(120) NOT NULL DEFAULT ''");
    mysqli_query(db(), "ALTER TABLE payments MODIFY method VARCHAR(20) NOT NULL");
    if (!mig_column_exists('payments', 'method_label')) {
        mysqli_query(db(), "ALTER TABLE payments ADD COLUMN method_label VARCHAR(120) NOT NULL DEFAULT '' AFTER method");
    }
    // old manual methods were stored as bank / cheque
    db_exec("UPDATE payments SET method_label = CASE method WHEN 'stripe' THEN 'Credit / Debit Card' WHEN 'paypal' THEN 'PayPal' WHEN 'bank' THEN 'Direct Bank Transfer' WHEN 'cheque' THEN 'Cheque' ELSE method END WHERE method_label = ''");
    db_exec("UPDATE payments SET method = 'manual' WHERE method IN ('bank','cheque')");
    db_exec("UPDATE form_submissions SET payment_method = CASE payment_method WHEN 'stripe' THEN 'Credit / Debit Card' WHEN 'paypal' THEN 'PayPal' WHEN 'bank' THEN 'Direct Bank Transfer' WHEN 'cheque' THEN 'Cheque' ELSE payment_method END");

    require_once APP_ROOT . '/includes/seed.php';
    seed_donation_pledge_forms();
}

/** v5: Ticket Registration Form confirmation message (guidelines, two buttons). */
function apply_ticket_confirmation()
{
    require_once APP_ROOT . '/includes/ticket-confirmation.php';
    $form = db_row("SELECT * FROM forms WHERE slug = 'ticket-registration'");
    if (!$form) {
        return;
    }
    $s = json_decode($form['settings'] ?? '', true) ?: [];
    $s = array_merge($s, ticket_confirmation_settings());
    db_exec('UPDATE forms SET settings = ? WHERE id = ?', [json_encode($s, JSON_UNESCAPED_UNICODE), (int) $form['id']]);
}

/** v6: attendance tracking (volunteer check-in). */
function migrate_to_6()
{
    foreach (['form_submissions', 'child_submissions'] as $t) {
        if (!mig_column_exists($t, 'attended_at')) {
            mysqli_query(db(), "ALTER TABLE $t ADD COLUMN attended_at DATETIME NULL, ADD COLUMN attended_by VARCHAR(120) NOT NULL DEFAULT '', ADD KEY idx_{$t}_attended (attended_at)");
        }
    }
    require_once APP_ROOT . '/includes/schema.php';
    foreach (schema_sql() as $sql) {
        mysqli_query(db(), $sql); // creates checkin_pages
    }
}
