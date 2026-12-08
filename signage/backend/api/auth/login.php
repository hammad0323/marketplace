<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
$in = input();
// "email" may also be a Hashir username (th_venue) or Hashir admin username/e-mail (th_admin_table)
$email = strtolower(trim((string)($in['email'] ?? $in['login'] ?? '')));
if ($email === '' || mb_strlen($email) > 190) v_error('email', 'Enter your email or Hashir username');
$password = (string)($in['password'] ?? '');
if ($password === '') v_error('password', 'Password is required');

$max = (int)app_setting('login_rate_limit_per_15min', 10);
rate_limit('login:ip:' . client_ip(), $max * 3, 900);
rate_limit('login:email:' . $email, $max, 900);

$u = db_one('SELECT u.*, r.role_key FROM users u JOIN roles r USING (role_id) WHERE u.email = ? AND u.deleted_at IS NULL', [$email]);
// Constant-time-ish: always run password_verify
$hash = $u['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
// Linking rows of Hashir accounts never sign in with their own (random) password
$native = $u && password_verify($password, $hash) && !hashir_venue_of_user((int)$u['user_id']) && !hashir_admin_of_user((int)$u['user_id']);
if (!$native) {
    // Hashir accounts: checked against th_admin_table / th_venue (the password lives only there)
    $isEmail = strpos($email, '@') !== false;
    if (!hashir_enabled()) {
        // A masjid username can only be checked once the server can read the Hashir database.
        if (!$isEmail) fail('Masjid login is not set up on the signage server yet (Hashir database settings missing in config/config.local.php).', 503, 'HASHIR_NOT_CONFIGURED');
    } else {
        try {
            $hu = hashir_try_login(trim((string)($in['email'] ?? $in['login'] ?? '')), $password);
        } catch (Throwable $e) {
            error_log('Hashir login: ' . $e->getMessage());
            fail('The signage server could not reach the Hashir database. Check HASHIR_DB_* in config/config.local.php and the database user\'s permissions.', 503, 'HASHIR_DB_ERROR');
        }
        if (!empty($hu)) { $u = $hu; $native = true; }
    }
}
if (!$native || !$u) {
    log_activity($u['user_id'] ?? null, 'auth.login_failed', 'user', $u['user_id'] ?? null, "Failed login for {$email}");
    fail('Incorrect email or password', 401, 'INVALID_CREDENTIALS');
}
if ($p = user_account_problem($u)) fail($p[0], 403, $p[1]);
rate_limit_reset('login:email:' . $email);

if (!hashir_venue_of_user((int)$u['user_id']) && !hashir_admin_of_user((int)$u['user_id']) && password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
    db_run('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['user_id']]);
}
[$token, $exp] = issue_user_token((int)$u['user_id'], v_str($in, 'device_label', false, 150));
db_run('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$u['user_id']]);
log_activity((int)$u['user_id'], 'auth.login', 'user', (int)$u['user_id'], 'Signed in');

ok([
    'token' => $token,
    'expires_at' => $exp,
    'user' => present_user($u),
    'permissions' => user_permission_keys((int)$u['user_id']),
    'limits' => effective_limits((int)$u['user_id']),
    'usage' => user_usage((int)$u['user_id']),
], 'Signed in successfully');
