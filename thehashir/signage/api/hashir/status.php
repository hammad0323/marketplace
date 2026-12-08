<?php
/**
 * GET api/hashir/status.php — set-up check for digital signage inside The Hashir (open it in a browser).
 * Shows only yes/no checks and counts: no passwords, names or settings.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');
$out = ['database_connected' => false, 'signage_tables_installed' => false, 'masjid_widgets_installed' => false, 'hashir_tables' => [],
    'uploads_writable' => is_dir(STORAGE_PATH) && is_writable(STORAGE_PATH), 'logs_writable' => is_dir(LOG_PATH) && is_writable(LOG_PATH),
    'secret_set' => hashir_sso_enabled()];
try {
    hdb();
    $out['database_connected'] = true;
    foreach (['th_venue', 'th_admin_table', 'prayer_timings', 'th_jummah_prayers'] as $t) {
        try { hdb_one("SELECT 1 FROM `$t` LIMIT 1"); $out['hashir_tables'][$t] = 'ok'; }
        catch (Throwable $e) { $out['hashir_tables'][$t] = 'missing or no SELECT permission'; }
    }
    try { $out['signage_tables_installed'] = (int)db_val('SELECT COUNT(*) FROM th_signage_roles') > 0; } catch (Throwable $e) {}
    try { $out['masjid_widgets_installed'] = (bool)db_one("SELECT 1 FROM th_signage_widget_types WHERE widget_key = 'masjid_prayer_times'"); } catch (Throwable $e) {}
} catch (Throwable $e) {
    $out['database_error'] = 'Cannot connect: check the database settings in The Hashir config/config.php';
}
if (!$out['database_connected']) $out['next_step'] = 'Fix the database settings in The Hashir config/config.php.';
elseif (!$out['signage_tables_installed'] || !$out['masjid_widgets_installed']) $out['next_step'] = 'Import signage/database/install.sql into The Hashir database (phpMyAdmin → Import).';
elseif (!$out['uploads_writable'] || !$out['logs_writable']) $out['next_step'] = 'Make signage/uploads and signage/logs writable (chmod 755 or 775).';
elseif (!$out['secret_set']) $out['next_step'] = 'Set SIGNAGE_SECRET (64 random characters) in The Hashir config/config.php.';
else $out['next_step'] = 'All set. Mosques open Digital Screens from their Hashir portal, or sign in to the app with their Hashir username.';
ok($out);
