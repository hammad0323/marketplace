<?php
/**
 * Runtime configuration.
 *
 * Values come from environment variables (recommended in production) and fall
 * back to the defaults below. To override without environment variables,
 * create config/config.local.php returning an array, e.g.
 *     <?php return ['DB_PASS' => 'secret', 'APP_URL' => 'https://signage.example.com'];
 * config.local.php is git-ignored.
 */

$__local = is_file(__DIR__ . '/config.local.php') ? (array)require __DIR__ . '/config.local.php' : [];

function cfg_value(string $key, $default, array $local)
{
    if (array_key_exists($key, $local)) return $local[$key];
    $env = getenv($key);
    return ($env === false || $env === '') ? $default : $env;
}

// Two ways to run (decided automatically):
//  * Inside the new Hashir website (its folder has app_portal/): The Hashir's config/config.php supplies the
//    database login, site address, media folder and password rules, and mosques use the portal login.
//  * Standalone, e.g. public_html/signage next to the current live site: set the Hashir database login in
//    config/config.local.php (see config.local.example.php); mosques sign in on signage's own page with their
//    th_venue username and password. Either way the tables are th_signage_* in The Hashir database.
define('SIGNAGE_IN_HASHIR_SITE', is_file(dirname(__DIR__, 2) . '/app_portal/index.php') && is_file(dirname(__DIR__, 2) . '/config/config.php'));
// Folder that contains /signage ('' in the web root, '/beta' …), used for the login cookie and links.
if (getenv('TH_BASE_PATH') === false && isset($_SERVER['SCRIPT_NAME']) && ($__p = strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), '/signage/')) !== false) {
    putenv('TH_BASE_PATH=' . substr(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), 0, $__p));
}
unset($__p);
if (SIGNAGE_IN_HASHIR_SITE) {
    require_once dirname(__DIR__, 2) . '/config/config.php';
} else {
    $__sa = [
        'DB_HOST' => 'localhost', 'DB_PORT' => '3306', 'DB_NAME' => 'u925768674_thehashir', 'DB_USER' => '', 'DB_PASS' => '',
        'SITE_URL' => 'https://www.thehashir.com',  // The Hashir website (links, mosque profiles)
        'MEDIA_URL' => '',                         // where images/venue-images … are served ('' = SITE_URL)
        'MEDIA_DIR' => '',                         // folder that contains images/ ('' = DOCUMENT_ROOT); to copy old display images
        'SIGNAGE_SECRET' => '',                    // 64 random characters: login tokens and signed media links
        'MAIL_FROM' => 'no-reply@thehashir.com',
        'SESSION_IDLE_MINUTES' => '120',
        'PORTAL_PATH' => '/portal', 'ADMIN_PATH' => '/manage',
        'HASHIR_FORGOT_URL' => 'https://www.thehashir.com/sign-in',   // where mosques reset a forgotten password
        // 0 = never rewrite th_venue / th_admin_table passwords (your current site compares them as plain text).
        // Only set 1 when every system that checks these passwords uses password_verify().
        'PASSWORD_MIGRATE_ON_LOGIN' => '0',
    ];
    foreach ($__sa as $__k => $__v) {
        if (!defined($__k)) define($__k, cfg_value($__k, $__v, $__local));
    }
    if (!defined('BASE_PATH')) define('BASE_PATH', getenv('TH_BASE_PATH') !== false ? rtrim((string)getenv('TH_BASE_PATH'), '/') : '');
    unset($__sa, $__k, $__v);
}
$__thMedia = (defined('MEDIA_URL') && MEDIA_URL !== '') ? MEDIA_URL : SITE_URL;


$__defaults = [
    'APP_ENV'          => 'development',          // development | production
    'APP_URL'          => '',                     // e.g. https://signage.example.com/backend  ('' = auto-detect)
    'APP_SECRET'       => (defined('SIGNAGE_SECRET') && strlen((string)SIGNAGE_SECRET) >= 32) ? SIGNAGE_SECRET : 'change-me-to-a-64-char-random-string-before-production-0123456789',
    // DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASS: defined by The Hashir's config/config.php
    'DB_SOCKET'        => '',
    'CORS_ORIGINS'     => '*',                    // comma list, e.g. https://admin.example.com
    'STORAGE_PATH'     => dirname(__DIR__) . '/uploads',
    'LOG_PATH'         => dirname(__DIR__) . '/logs',
    'MAIL_ENABLED'     => '0',                    // 1 = use PHP mail(); 0 = write mails to logs/mail.log
    'TOKEN_TTL_DAYS'   => '30',
    'MEDIA_URL_TTL_DAYS' => '7',
    'VIDEO_OPTIMIZE'   => '1',                    // 1 = make a TV-safe MP4 of every uploaded video (needs ffmpeg)
    'FFMPEG_PATH'      => 'ffmpeg',
    'FFPROBE_PATH'     => 'ffprobe',
    'PHP_CLI_PATH'     => 'php',                  // PHP command-line binary used to start the converter in the background
    'MEDIA_XSENDFILE'  => '',                     // '' = PHP streams files | apache (mod_xsendfile) | nginx (X-Accel-Redirect)
    'WEATHER_PROVIDER' => 'open_meteo',
    'WEATHER_API_KEY'  => '',
    // The Hashir (same database and server)
    'HASHIR_URL'       => SITE_URL,               // links to mosque profiles
    'HASHIR_MEDIA_URL' => $__thMedia,             // where Hashir images (images/venue-images …) are served
    'HASHIR_ROOT_DIR'  => (defined('MEDIA_DIR') && MEDIA_DIR !== '') ? MEDIA_DIR : (string)($_SERVER['DOCUMENT_ROOT'] ?? ''), // to copy images of old display screens
    'HASHIR_PLAN_KEY'  => 'masjid',               // plan for mosque accounts
    'HASHIR_EMAIL_DOMAIN' => 'masjid.thehashir.com', // internal address of linking rows (no contact data is copied)
    'HASHIR_PASSWORD_MIGRATE' => (PASSWORD_MIGRATE_ON_LOGIN && PASSWORD_MIGRATE_ON_LOGIN !== '0') ? '1' : '0', // same rule as The Hashir website
    'HASHIR_DEFAULT_TIMEZONE' => 'America/Toronto',
];

foreach ($__defaults as $__k => $__v) {
    if (!defined($__k)) define($__k, cfg_value($__k, $__v, $__local));
}
unset($__local, $__defaults, $__k, $__v, $__thMedia);

if (APP_ENV === 'production' && str_starts_with(APP_SECRET, 'change-me')) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['status' => false, 'message' => 'Server is not configured (APP_SECRET).']);
    exit;
}

ini_set('display_errors', APP_ENV === 'production' ? '0' : '0');   // never leak errors into JSON
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('UTC');
