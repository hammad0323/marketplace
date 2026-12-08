<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
$u = require_user();
$in = input();
rate_limit('chpw:user:' . $u['user_id'], 10, 900);
$current = (string)($in['current_password'] ?? '');
$new = v_password($in, 'new_password');
// Hashir accounts: the password is changed in th_venue / th_admin_table — but only where hashes are allowed there.
// While the Hashir website still compares plain-text passwords, a hash written from here would lock the mosque out of it.
if ((hashir_venue_of_user((int)$u['user_id']) || hashir_admin_of_user((int)$u['user_id'])) && HASHIR_PASSWORD_MIGRATE !== '1') {
    fail('Please change your password on The Hashir website, so the same password keeps working there and here.', 409, 'CHANGE_ON_HASHIR');
}
$h = hashir_change_password((int)$u['user_id'], $current, $new);
if ($h !== null) {
    if ($h !== true) fail($h, 400, 'VALIDATION', ['current_password' => 'Incorrect password']);
    db_run('UPDATE th_signage_api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND token_id <> ? AND revoked_at IS NULL', [$u['user_id'], $u['token_id']]);
    log_activity((int)$u['user_id'], 'auth.password_change', 'user', (int)$u['user_id'], 'Changed Hashir password');
    ok(null, 'Password changed (also for The Hashir portal). Other devices have been signed out.');
}
$hash = db_val('SELECT password_hash FROM th_signage_users WHERE user_id = ?', [$u['user_id']]);
if (!password_verify($current, $hash)) fail('Your current password is incorrect', 400, 'VALIDATION', ['current_password' => 'Incorrect password']);
if (password_verify($new, $hash)) fail('Choose a password different from the current one', 400, 'VALIDATION', ['new_password' => 'Same as current']);
db_begin();
db_run('UPDATE th_signage_users SET password_hash = ?, must_change_password = 0 WHERE user_id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['user_id']]);
// Sign out other sessions
db_run('UPDATE th_signage_api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND token_id <> ? AND revoked_at IS NULL', [$u['user_id'], $u['token_id']]);
log_activity((int)$u['user_id'], 'auth.password_change', 'user', (int)$u['user_id'], 'Changed password');
db_commit();
ok(null, 'Password changed. Other devices have been signed out.');
