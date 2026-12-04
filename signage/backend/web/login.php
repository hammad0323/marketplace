<?php
require __DIR__ . '/_bootstrap.php';
if (web_user()) { header('Location: ' . web_url('index.php')); exit; }
$error = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    web_check_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $viaHashir = ($_POST['via'] ?? '') === 'hashir';
    // Same brute-force protection as the API (shared rate_limits table).
    $win = gmdate('Y-m-d H:i:s', intdiv(time(), 900) * 900);
    foreach (['login:ip:' . client_ip() => 30, 'login:email:' . $email => 10] as $bucket => $max) {
        db_run('INSERT INTO rate_limits (bucket_key, window_start, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $win]);
        if ((int)db_val('SELECT hits FROM rate_limits WHERE bucket_key = ? AND window_start = ?', [$bucket, $win]) > $max) $error = 'Too many attempts. Please wait 15 minutes and try again.';
    }
    if (!$error && $viaHashir) {
        // "Sign in with The Hashir": The Hashir checks the portal username/password
        $hu = trim((string)($_POST['hashir_username'] ?? ''));
        $hp = (string)($_POST['hashir_password'] ?? '');
        try {
            if ($hu === '' || $hp === '') throw new RuntimeException('Enter your Hashir username and password.');
            $res = hashir_http(HASHIR_URL . '/api/signage/verify', $body = json_encode(['username' => $hu, 'password' => $hp, 'ts' => time()]), ['X-Signature: ' . hash_hmac('sha256', $body, (string)HASHIR_SECRET)]);
            $j = json_decode($res['body'], true);
            if (!hashir_enabled()) throw new RuntimeException('Sign in with The Hashir is not configured.');
            if ($res['status'] === 0) throw new RuntimeException('The Hashir is not reachable right now. Please try again.');
            if ($res['status'] !== 200 || empty($j['ok'])) throw new RuntimeException(is_array($j) && !empty($j['message']) ? $j['message'] : 'The Hashir username or password is incorrect.');
            $u = hashir_link_account($j['venue']);
            if ($p = user_account_problem($u)) throw new RuntimeException($p[0]);
            hashir_web_sign_in($u, 'web, The Hashir');
            header('Location: ' . web_url('dashboard.php'));
            exit;
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    } elseif (!$error) {
        $u = db_one('SELECT u.*, r.role_key FROM users u JOIN roles r USING (role_id) WHERE u.email = ? AND u.deleted_at IS NULL', [$email]);
        if (!$u || !password_verify($password, $u['password_hash'])) {
            $error = 'Incorrect email or password';
            log_activity($u['user_id'] ?? null, 'auth.login_failed', 'user', $u['user_id'] ?? null, "Failed web login for {$email}");
        } elseif ($p = user_account_problem($u)) {
            $error = $p[0];
        } else {
            session_regenerate_id(true);
            [$token] = issue_user_token((int)$u['user_id'], 'Web browser');
            $_SESSION['api_token'] = $token;
            db_run('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$u['user_id']]);
            log_activity((int)$u['user_id'], 'auth.login', 'user', (int)$u['user_id'], 'Signed in (web)');
            header('Location: ' . web_url($u['role_key'] === ROLE_SUPER_ADMIN ? 'admin/index.php' : 'dashboard.php'));
            exit;
        }
    }
}
$base = web_base();
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · <?= h(app_setting('app_name', 'Signal Signage')) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
<link rel="stylesheet" href="<?= h(web_asset('web.css')) ?>"></head>
<body class="auth">
<form class="auth-card" method="post" autocomplete="on">
  <span class="brand-mark big ms">cast_connected</span>
  <h1>Welcome back</h1>
  <p class="muted">Sign in to manage your screens and displays.</p>
  <?php if (!empty($_GET['expired'])): ?><div class="alert">Your session expired. Please sign in again.</div><?php endif; ?>
  <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= h(web_csrf()) ?>">
  <label>Email<input type="email" name="email" required value="<?= h($email) ?>" autofocus></label>
  <label>Password<input type="password" name="password" required></label>
  <button class="btn primary block" type="submit">Sign in</button>
  <p class="muted small center">Accounts are created by your administrator.</p>
</form>
<?php if (hashir_enabled()): ?>
<form class="auth-card hashir-card" method="post" autocomplete="on">
  <h2 style="margin:0 0 4px;font-size:20px">Masjid on The Hashir?</h2>
  <p class="muted small" style="margin-top:0">Sign in with your Hashir portal username and password. Your mosque's prayer times are connected automatically.</p>
  <input type="hidden" name="csrf" value="<?= h(web_csrf()) ?>"><input type="hidden" name="via" value="hashir">
  <label>Hashir username<input name="hashir_username" autocomplete="username" required></label>
  <label>Password<input type="password" name="hashir_password" autocomplete="current-password" required></label>
  <button class="btn block" type="submit" style="background:#005957;color:#fff;border-color:#005957"><span class="ms">mosque</span> Sign in with The Hashir</button>
</form>
<?php endif; ?>
</body></html>
