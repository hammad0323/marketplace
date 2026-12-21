<?php
/**
 * Automatic, idempotent database upgrades for existing installs.
 * Runs once per version (tracked in settings.db_version), so shop owners
 * never need to run SQL by hand after updating the code.
 */
if (!defined('FS_BOOT')) { http_response_code(403); exit; }

const FS_DB_VERSION = 4;

function fs_column_exists(string $table, string $column): bool
{
    return (bool) db_val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
}

function fs_migrate(): void
{
    $current = (int) setting('db_version', 1);
    if ($current >= FS_DB_VERSION) return;
    try {
        // v2: manual display order for products
        if ($current < 2 && !fs_column_exists('products', 'sort_order')) {
            mysqli_query(db(), 'ALTER TABLE products ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER status, ADD KEY idx_product_sort (status, sort_order)');
        }
        // v3: WhatsApp ordering on product pages (on by default)
        if ($current < 3) {
            db_exec("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('whatsapp_order_enabled', '1'), ('whatsapp_order_message', 'Assalam-o-Alaikum! I want to order this product:')");
            settings_all(true);
        }
        // v4: product video (uploaded file or YouTube/Vimeo link)
        if ($current < 4 && !fs_column_exists('products', 'video_file')) {
            mysqli_query(db(), 'ALTER TABLE products ADD COLUMN video_file VARCHAR(255) NULL AFTER description, ADD COLUMN video_url VARCHAR(255) NULL AFTER video_file');
        }
        setting_set('db_version', FS_DB_VERSION);
    } catch (Throwable $e) {
        log_error('Migration failed: ' . $e->getMessage());
    }
}
