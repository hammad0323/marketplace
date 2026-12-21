<?php
/* =========================================================
   TAXI 06 - Configuration  (the ONLY file you need to edit)
   Put the MySQL details of your hosting here.
   On cPanel: MySQL Databases page (names have a prefix,
   e.g. 'myaccount_taxi06' and 'myaccount_user').
   ========================================================= */
define('DB_HOST', 'localhost');        // almost always localhost
define('DB_NAME', 'your_database');    // database name
define('DB_USER', 'your_db_user');     // database user
define('DB_PASS', 'your_db_password'); // database user password
define('DB_CHARSET', 'utf8mb4');

/* Leave empty for auto-detection, or set e.g. 'https://www.taxi06.ca' (no trailing slash) */
define('SITE_URL', '');

define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', 'uploads/');

date_default_timezone_set('America/Toronto');
