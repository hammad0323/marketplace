<?php
/**
 * Application bootstrap - included by every entry point.
 */
define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.7.0');

require APP_ROOT . '/config.php';

error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/logs/php-error.log');
date_default_timezone_set($CONFIG['timezone'] ?: 'UTC');

function detect_base_url()
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == '443');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = '';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $file = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $root = realpath(APP_ROOT);
    if ($file && $root && strpos($file, $root) === 0) {
        $rel = str_replace('\\', '/', substr($file, strlen($root)));      // e.g. /admin/index.php
        if ($rel !== '' && substr($script, -strlen($rel)) === $rel) {
            $path = substr($script, 0, strlen($script) - strlen($rel));
        }
    }
    return ($https ? 'https' : 'http') . '://' . $host . rtrim($path, '/');
}

define('BASE_URL', rtrim(!empty($CONFIG['base_url']) ? $CONFIG['base_url'] : detect_base_url(), '/'));

require APP_ROOT . '/includes/functions.php';
require APP_ROOT . '/includes/fields.php';
require APP_ROOT . '/includes/tickets.php';
require APP_ROOT . '/includes/processor.php';
require APP_ROOT . '/includes/render.php';
require APP_ROOT . '/includes/payments.php';
require_once APP_ROOT . '/includes/tabs.php';
require_once APP_ROOT . '/includes/checkin.php';

$DB = null;
if (!defined('FB_INSTALLER')) {
    if (empty($CONFIG['db_name']) || empty($CONFIG['db_user'])) {
        header('Location: ' . BASE_URL . '/install.php');
        exit;
    }
    try {
        $DB = db_connect($CONFIG);
    } catch (Throwable $e) {
        log_error('DB connection failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Database connection failed. Please check config.local.php (see logs/error.log).');
    }
    require_once APP_ROOT . '/includes/migrate.php';
    run_migrations();
    if (setting('timezone')) {
        @date_default_timezone_set(setting('timezone'));
        mysqli_query($DB, "SET time_zone = '" . date('P') . "'");
    }
}
