<?php
/**
 * Setup check: open https://www.thehashir.com/thehashirapi/display_api/check.php
 * in a browser. It lists everything Display Management needs and what to fix.
 * It never shows the database password. Delete this file once all checks pass
 * if you prefer not to leave it online.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$rows = [];
function ck_add(array &$rows, string $label, bool $ok, string $detail = '', string $fix = ''): void
{
    $rows[] = [$label, $ok, $detail, $fix];
}
function ck_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// 1. PHP
ck_add($rows, 'PHP version', version_compare(PHP_VERSION, '7.4', '>='), PHP_VERSION,
    'In hPanel → Advanced → PHP Configuration choose PHP 8.1 or newer.');
ck_add($rows, 'PHP mysqli extension', extension_loaded('mysqli'), '', 'Enable "mysqli" in hPanel → PHP Configuration → PHP Extensions.');
ck_add($rows, 'PHP mysqlnd (get_result)', function_exists('mysqli_stmt_get_result'), '', 'Enable "mysqlnd" / "nd_mysqli" in PHP Extensions.');
ck_add($rows, 'PHP fileinfo extension', extension_loaded('fileinfo'), '', 'Enable "fileinfo" in PHP Extensions (needed for uploads).');

// 2. Config
$hasLocal = is_file(__DIR__ . '/config.local.php');
ck_add($rows, 'config.local.php exists', $hasLocal, __DIR__ . '/config.local.php',
    'Create display_api/config.local.php (copy config.local.php.example) with your database details.');
$cfgOk = false;
try {
    require_once __DIR__ . '/config.php';
    $cfgOk = true;
} catch (Throwable $e) {
    ck_add($rows, 'config.php loads', false, $e->getMessage(), 'Check config.local.php for a typo (missing quote or semicolon).');
}

$conn = null;
if ($cfgOk) {
    $placeholder = in_array(DS_DB_PASS, ['CHANGE_ME', 'your-database-password'], true)
        || in_array(DS_DB_NAME, ['your_database_name'], true)
        || in_array(DS_DB_USER, ['CHANGE_ME', 'your_database_user'], true);
    ck_add($rows, 'Database details filled in', !$placeholder,
        'host ' . DS_DB_HOST . ', database ' . DS_DB_NAME . ', user ' . DS_DB_USER,
        'Edit display_api/config.local.php: use the same 4 values as thehashirapi/config/database.php.');

    if (extension_loaded('mysqli')) {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli(DS_DB_HOST, DS_DB_USER, DS_DB_PASS, DS_DB_NAME);
        if ($conn->connect_error) {
            ck_add($rows, 'Database connection', false, $conn->connect_error,
                'The host, database name, user or password in display_api/config.local.php is wrong.');
            $conn = null;
        } else {
            ck_add($rows, 'Database connection', true, 'Connected to ' . DS_DB_NAME);
        }
    }

    ck_add($rows, 'Detected folder', true, 'display_api is at /' . DS_API_URL_PATH . '  →  website: ' . DS_FOLDER_URL . '/signage/   TV player: ' . DS_DISPLAY_URL_BASE . '/CODE');
}

// 3. Database tables / columns from the three SQL files
if ($conn) {
    $need = [
        'th_venue' => ['Your existing table', 'venue_id'],
        'th_display_screens' => ['Existing display table', 'id'],
        'th_display_auth_tokens' => ['Existing display table', 'token'],
        'th_display_media' => ['Existing display table', 'id'],
        'th_display_audit_logs' => ['Existing display table', 'id'],
        'th_display_devices' => ['step-1 SQL file', 'device_token'],
        'th_display_admin_tokens' => ['step-1 SQL file', 'token'],
        'th_display_designs' => ['step-2 SQL file', 'document_json'],
        'th_display_design_templates' => ['step-2 SQL file', 'document_json'],
        'th_display_playlists' => ['step-4 SQL file', 'items_json'],
    ];
    foreach ($need as $table => [$from, $col]) {
        $r = $conn->query("SHOW COLUMNS FROM `$table` LIKE '" . $conn->real_escape_string($col) . "'");
        $ok = $r && $r->num_rows > 0;
        ck_add($rows, "Table $table", $ok, $ok ? 'OK' : 'missing (' . $from . ')',
            'In phpMyAdmin select database ' . DS_DB_NAME . ' → Import → run step-1, step-2, step-3, then step-4.');
    }
    foreach (['screen_code' => 'step-1', 'pairing_code' => 'step-1', 'published_configuration_json' => 'step-1', 'settings_json' => 'step-1', 'design_id' => 'step-2', 'playlist_id' => 'step-4'] as $col => $step) {
        $r = $conn->query("SHOW COLUMNS FROM `th_display_screens` LIKE '$col'");
        $ok = $r && $r->num_rows > 0;
        ck_add($rows, "Column th_display_screens.$col", $ok, $ok ? 'OK' : "missing ($step SQL file)",
            "Import the $step SQL file in phpMyAdmin.");
    }
    $r = @$conn->query('SELECT COUNT(*) c FROM th_display_design_templates');
    $n = $r ? (int) $r->fetch_assoc()['c'] : 0;
    ck_add($rows, 'Prebuilt templates loaded', $n > 0, $n . ' templates', 'Import the step-3 SQL file (templates) in phpMyAdmin.');
}

// 4. Folders and files
$base = dirname(__DIR__);
foreach (['signage/index.html', 'signage/assets/config.js', 'display/index.html', 'display/assets/player.js', 'display/.htaccess', 'display_api/.htaccess'] as $f) {
    ck_add($rows, "File $f", is_file("$base/$f"), is_file("$base/$f") ? 'OK' : 'not found in ' . $base,
        strpos($f, '.htaccess') !== false
            ? 'Hidden .htaccess files were not uploaded. Upload the ZIP and use Extract in File Manager.'
            : 'Upload the signage/, display/ and display_api/ folders into the same folder (' . $base . ').');
}
// 5. Every folder must be the same version (a half-finished upload shows old screens).
$ver = defined('DS_APP_VERSION') ? DS_APP_VERSION : '?';
foreach (['signage/assets/config.js', 'display/assets/config.js', 'signage/assets/playlists.js', 'display/assets/playlist-stage.js'] as $f) {
    $txt = is_file("$base/$f") ? (string) file_get_contents("$base/$f") : '';
    $isCfg = strpos($f, 'config.js') !== false;
    $ok = $txt !== '' && (!$isCfg || strpos($txt, "SIGNAGE_VERSION = '$ver'") !== false);
    ck_add($rows, "Up to date: $f", $ok, $ok ? 'Version ' . $ver : ($txt === '' ? 'not found' : 'older version than display_api (' . $ver . ')'),
        'Upload the new ' . explode('/', $f)[0] . '/ folder again, replacing the old files.');
}
$up = __DIR__ . '/uploads';
if (!is_dir($up)) {
    @mkdir($up, 0755, true);
}
ck_add($rows, 'uploads folder writable', is_dir($up) && is_writable($up), $up, 'Set display_api/uploads permissions to 755 (or 775).');

$failed = count(array_filter($rows, function ($r) { return !$r[1]; }));
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Display Management – setup check</title>
<style>
body{font-family:system-ui,Segoe UI,Arial,sans-serif;background:#f4f6f6;color:#1d2a2a;margin:0;padding:24px}
.box{max-width:980px;margin:auto;background:#fff;border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.06);overflow:hidden}
h1{margin:0;padding:20px 24px;background:#015957;color:#fff;font-size:20px}
.sum{padding:14px 24px;font-weight:600}.ok{color:#0a7d4f}.bad{color:#c0392b}
table{width:100%;border-collapse:collapse;font-size:14px}td{padding:10px 24px;border-top:1px solid #eef1f1;vertical-align:top}
td:first-child{width:34px;font-size:18px}.fix{color:#c0392b;font-size:13px;margin-top:4px}.d{color:#5d6b6b;font-size:13px;word-break:break-all}
</style></head><body><div class="box">
<h1>Display Management – setup check <small style="font-weight:400;opacity:.8">version <?= ck_h(defined('DS_APP_VERSION') ? DS_APP_VERSION : '?') ?></small></h1>
<div class="sum <?= $failed ? 'bad' : 'ok' ?>"><?= $failed ? ck_h($failed . ' problem(s) found. Fix the red items from the top down, then reload this page.') : 'Everything looks good.' ?></div>
<table>
<?php foreach ($rows as [$label, $ok, $detail, $fix]): ?>
<tr><td><?= $ok ? '✅' : '❌' ?></td><td><b><?= ck_h($label) ?></b><?php if ($detail !== ''): ?><div class="d"><?= ck_h($detail) ?></div><?php endif; ?>
<?php if (!$ok && $fix !== ''): ?><div class="fix">Fix: <?= ck_h($fix) ?></div><?php endif; ?></td></tr>
<?php endforeach; ?>
</table></div></body></html>
