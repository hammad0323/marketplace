<?php
/**
 * Copy to config.local.php (it is never overwritten by updates) and fill in.
 * Only needed when signage runs on its own, e.g. public_html/signage next to your current live site.
 * Inside the new Hashir website it uses The Hashir's config/config.php instead.
 */
return [
    // The Hashir database (the same one your website uses; signage tables are th_signage_*)
    'DB_HOST' => 'localhost',
    'DB_NAME' => 'u925768674_thehashir',
    'DB_USER' => 'u925768674_…',
    'DB_PASS' => '…',

    // 64 random characters (login tokens, signed media links). Never share it.
    'SIGNAGE_SECRET' => '…',
    'APP_ENV' => 'production',

    'SITE_URL' => 'https://www.thehashir.com',
    // Folder that contains images/venue-images … (to copy pictures of old display-builder screens)
    'MEDIA_DIR' => '/home/u925768674/public_html',
    // Where mosques reset a forgotten password on your website
    'HASHIR_FORGOT_URL' => 'https://www.thehashir.com/sign-in',

    // Keep '0' while your website or apps compare th_venue passwords as plain text.
    'PASSWORD_MIGRATE_ON_LOGIN' => '0',
];
