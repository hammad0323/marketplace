<?php
/**
 * GET api/hashir/status.php — set-up check for the Hashir connection (open it in a browser).
 * Shows only yes/no checks and counts: no passwords, names or settings.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');
$out = ['hashir_code_installed' => true, 'configured' => hashir_enabled(), 'database_connected' => false, 'tables' => [], 'masjid_widgets_installed' => false, 'sso_secret_set' => hashir_sso_enabled()];
if ($out['configured']) {
    try {
        hdb();
        $out['database_connected'] = true;
        foreach (['th_venue', 'th_admin_table', 'prayer_timings', 'th_jummah_prayers'] as $t) {
            try { hdb_one("SELECT 1 FROM `$t` LIMIT 1"); $out['tables'][$t] = 'ok'; }
            catch (Throwable $e) { $out['tables'][$t] = 'missing or no SELECT permission'; }
        }
        $out['venues_with_login'] = (int)(hdb_one("SELECT COUNT(*) n FROM th_venue WHERE username <> '' AND password <> ''")['n'] ?? 0);
    } catch (Throwable $e) {
        $out['database_error'] = 'Cannot connect: check HASHIR_DB_HOST / NAME / USER / PASS';
    }
}
try { $out['masjid_widgets_installed'] = (bool)db_one("SELECT 1 FROM widget_types WHERE widget_key = 'masjid_prayer_times'"); }
catch (Throwable $e) { $out['masjid_widgets_installed'] = false; }
if (!$out['configured']) $out['next_step'] = 'Add the HASHIR_DB_* settings to config/config.local.php (see README-HASHIR.md step 3).';
elseif (!$out['database_connected']) $out['next_step'] = 'Fix the Hashir database login in config/config.local.php.';
elseif (!$out['masjid_widgets_installed']) $out['next_step'] = 'Run database/migrations/2026_12_hashir_masjid.sql on the signage database.';
else $out['next_step'] = 'All set. A masjid signs in with its th_venue username and password.';
ok($out);
