<?php
/** Sign out of The Hashir (portal / Super Admin) and its digital screens together — it is one login. */
require __DIR__ . '/_bootstrap.php';
if (!empty($_SESSION['api_token'])) db_run('UPDATE th_signage_api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE token_hash = ?', [sha256($_SESSION['api_token'])]);
$wasAdmin = !empty($_SESSION['admin']);
$_SESSION = [];
session_regenerate_id(true);
header('Location: ' . (SIGNAGE_IN_HASHIR_SITE ? hashir_site_url(($wasAdmin ? ADMIN_PATH : PORTAL_PATH) . '/login') : web_url('login.php')));
