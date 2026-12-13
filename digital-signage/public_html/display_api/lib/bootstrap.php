<?php
/**
 * Bootstrap for every display_api endpoint: headers, CORS, DB connection and
 * helpers. Endpoints start with:  require __DIR__ . '/lib/bootstrap.php';
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
// LiteSpeed/Hostinger page caches otherwise serve a stale GET right after a write.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $allowed = array_map('trim', explode(',', DS_ALLOWED_ORIGINS));
    if (in_array($origin, $allowed, true) || in_array('*', $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Venue-Id');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/db.php';

mysqli_report(MYSQLI_REPORT_OFF);
$GLOBALS['conn'] = @new mysqli(DS_DB_HOST, DS_DB_USER, DS_DB_PASS, DS_DB_NAME);
if ($GLOBALS['conn']->connect_error) {
    error_log('[display_api] DB connect failed: ' . $GLOBALS['conn']->connect_error);
    ds_error('Database connection failed. Check display_api/config.local.php.', [], 500);
}
$GLOBALS['conn']->set_charset('utf8mb4');
// Keep MySQL NOW() in the same timezone as PHP date() so expiry checks agree.
$GLOBALS['conn']->query("SET time_zone = '" . date('P') . "'");

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/screens.php';
require_once __DIR__ . '/venue_data.php';
require_once __DIR__ . '/devices.php';
require_once __DIR__ . '/designs.php';
