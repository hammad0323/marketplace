<?php
/**
 * POST api/auth/hashir-login.php  {username, password, device_label?}
 * Signs in with a Hashir account directly from the Hashir database (th_venue or th_admin_table).
 * Same response as auth/login.php (which also accepts Hashir usernames).
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
$in = input();
$username = v_str($in, 'username', true, 200);
$password = (string)($in['password'] ?? '');
if ($password === '') v_error('password', 'Password is required');
if (!hashir_enabled()) fail('Sign in with The Hashir is not configured', 503, 'NOT_CONFIGURED');
rate_limit('login:ip:' . client_ip(), 30, 900);
rate_limit('login:email:' . strtolower($username), 10, 900);
$u = hashir_try_login($username, $password);
if (!$u) {
    log_activity(null, 'auth.login_failed', 'user', null, 'Failed Hashir login for ' . mb_substr($username, 0, 60));
    fail('The Hashir username or password is incorrect.', 401, 'INVALID_CREDENTIALS');
}
if ($p = user_account_problem($u)) fail($p[0], 403, $p[1]);
rate_limit_reset('login:email:' . strtolower($username));
[$token, $exp] = issue_user_token((int)$u['user_id'], v_str($in, 'device_label', false, 150) ?: 'The Hashir sign-in');
db_run('UPDATE th_signage_users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$u['user_id']]);
log_activity((int)$u['user_id'], 'auth.login', 'user', (int)$u['user_id'], 'Signed in with The Hashir');
ok([
    'token' => $token,
    'expires_at' => $exp,
    'user' => present_user($u),
    'permissions' => user_permission_keys((int)$u['user_id']),
    'limits' => effective_limits((int)$u['user_id']),
    'usage' => user_usage((int)$u['user_id']),
], 'Signed in successfully');
