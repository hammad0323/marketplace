<?php
/* =========================================================
   TAXI 06 - Configuration
   Edit these values with your hosting MySQL details,
   then open /install.php once in your browser.
   ========================================================= */
define('DB_HOST', 'localhost');
define('DB_NAME', 'taxi06');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/* Leave empty for auto-detection, or set e.g. 'https://www.taxi06.ca' (no trailing slash) */
define('SITE_URL', '');

define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', 'uploads/');

date_default_timezone_set('America/Toronto');
