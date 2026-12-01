<?php
/**
 * Default configuration.
 * The web installer (install.php) writes your real settings to config.local.php.
 * You can also create config.local.php by hand - see config.sample.php.
 */
$CONFIG = [
    'db_host'    => 'localhost',
    'db_port'    => 3306,
    'db_user'    => '',
    'db_pass'    => '',
    'db_name'    => '',
    'base_url'   => '',      // leave empty to auto-detect (e.g. https://example.com/form)
    'app_secret' => '',      // random string used to sign public form tokens
    'timezone'   => 'UTC',
    'debug'      => false,
];

if (is_file(__DIR__ . '/config.local.php')) {
    $local = require __DIR__ . '/config.local.php';
    if (is_array($local)) {
        $CONFIG = array_merge($CONFIG, $local);
    }
}
