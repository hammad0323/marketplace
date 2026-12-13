<?php
/** POST admin_login.php {username, password} -> {token, admin} — The Hashir super admin (th_admin_table). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
ds_login_throttle();

$body = ds_body();
$username = ds_str($body['username'] ?? null, 100);
$password = (string) ($body['password'] ?? '');
if ($username === null || $password === '') {
    ds_error('Username and password are required.', [], 422);
}
$admin = db_one('SELECT * FROM th_admin_table WHERE (user_name = ? OR admin_email = ?) LIMIT 1', 'ss', [$username, $username]);
if ($admin === null || (int) $admin['admin_status'] !== 1 || !ds_password_matches($admin['admin_password'], $password)) {
    ds_audit('auth.login_failed', 'admin', $admin ? (int) $admin['admin_id'] : null, null, ['username' => $username],
        ['actor' => 'admin', 'admin_id' => $admin ? (int) $admin['admin_id'] : null]);
    ds_error('Incorrect username or password.', [], 401);
}
$token = ds_generate_token();
$expires = date('Y-m-d H:i:s', time() + 7 * 86400);
db_exec('INSERT INTO th_display_admin_tokens (admin_id, token, device_label, expires_at) VALUES (?,?,?,?)', 'isss',
    [(int) $admin['admin_id'], $token, 'web', $expires]);
ds_audit('auth.login', 'admin', (int) $admin['admin_id'], null, null, ['actor' => 'admin', 'admin_id' => (int) $admin['admin_id']]);

ds_success([
    'token' => $token,
    'expires_at' => $expires,
    'role' => 'admin',
    'admin' => ['admin_id' => (int) $admin['admin_id'], 'name' => $admin['admin_name']],
], 'Signed in.');
