<?php
/**
 * POST api/auth/hashir-login.php  {username, password, device_label?}
 * "Sign in with The Hashir": The Hashir verifies the portal credentials; the linked signage account is
 * found or created, and a normal API token is returned (same response as auth/login.php).
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
$in = input();
$username = v_str($in, 'username', true, 200);
$password = (string)($in['password'] ?? '');
if ($password === '') v_error('password', 'Password is required');
rate_limit('hashir_login:ip:' . client_ip(), 30, 900);
rate_limit('hashir_login:user:' . strtolower($username), 10, 900);
$venue = hashir_verify_credentials($username, $password);
$u = hashir_link_account($venue);
if ($p = user_account_problem($u)) fail($p[0], 403, $p[1]);
rate_limit_reset('hashir_login:user:' . strtolower($username));
[$token, $exp] = issue_user_token((int)$u['user_id'], v_str($in, 'device_label', false, 150) ?: 'The Hashir sign-in');
db_run('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$u['user_id']]);
log_activity((int)$u['user_id'], 'auth.login', 'user', (int)$u['user_id'], 'Signed in with The Hashir');
ok([
    'token' => $token,
    'expires_at' => $exp,
    'user' => present_user($u),
    'permissions' => user_permission_keys((int)$u['user_id']),
    'limits' => effective_limits((int)$u['user_id']),
    'usage' => user_usage((int)$u['user_id']),
], 'Signed in successfully');
