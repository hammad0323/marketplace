<?php
/**
 * display_api configuration.
 *
 * Do NOT put real credentials in this file in git. Create config.local.php
 * next to it on the server (it is git-ignored and blocked by .htaccess) with:
 *
 *   <?php
 *   define('DS_DB_HOST', 'localhost');
 *   define('DS_DB_NAME', 'your_database_name');
 *   define('DS_DB_USER', 'your_database_user');
 *   define('DS_DB_PASS', '...');
 *
 * Anything defined there wins over the defaults below.
 */

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

defined('DS_DB_HOST') || define('DS_DB_HOST', 'localhost');
defined('DS_DB_NAME') || define('DS_DB_NAME', 'your_database_name');
defined('DS_DB_USER') || define('DS_DB_USER', 'CHANGE_ME');
defined('DS_DB_PASS') || define('DS_DB_PASS', 'CHANGE_ME');

// Server-side "today" for prayer times etc. Displays always use their own
// local clock to pick the current day from the days the manifest sends.
defined('DS_TIMEZONE') || define('DS_TIMEZONE', 'America/Toronto');
date_default_timezone_set(DS_TIMEZONE);

// Public site root. Used to build absolute media URLs and display URLs.
defined('DS_SITE_BASE_URL') || define('DS_SITE_BASE_URL', 'https://www.thehashir.com');

// URL path (relative to the site root) where this display_api folder is
// deployed. Uploaded media is stored as "<this>/uploads/display/<venue>/<file>",
// the same format the existing records already use.
defined('DS_API_URL_PATH') || define('DS_API_URL_PATH', 'display_api');

// Public display URL prefix: https://www.thehashir.com/display/{SCREEN_CODE}
defined('DS_DISPLAY_URL_BASE') || define('DS_DISPLAY_URL_BASE', DS_SITE_BASE_URL . '/display');

// Web management panel URL (used in the claim QR shown on unpaired TVs).
defined('DS_ADMIN_URL_BASE') || define('DS_ADMIN_URL_BASE', DS_SITE_BASE_URL . '/display_admin');

// Folder of existing Hashir venue images (th_venue.profile_image holds a bare filename).
defined('DS_VENUE_IMAGE_BASE_URL') || define('DS_VENUE_IMAGE_BASE_URL', DS_SITE_BASE_URL . '/images/venue-images/');
// Folder of th_details (programs / events / services) images.
defined('DS_DETAILS_IMAGE_BASE_URL') || define('DS_DETAILS_IMAGE_BASE_URL', DS_SITE_BASE_URL . '/images/details_picture/');
// Folder of th_announcement images.
defined('DS_ANNOUNCEMENT_IMAGE_BASE_URL') || define('DS_ANNOUNCEMENT_IMAGE_BASE_URL', DS_SITE_BASE_URL . '/images/announcement/');

// Comma-separated list of browser origins allowed to call this API. The web
// panel and the player are served from the same site, so '*' is not needed;
// the mobile app does not send an Origin header at all.
defined('DS_ALLOWED_ORIGINS') || define('DS_ALLOWED_ORIGINS', DS_SITE_BASE_URL . ',https://thehashir.com');
