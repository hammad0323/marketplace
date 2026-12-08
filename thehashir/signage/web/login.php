<?php
/**
 * Sign in to digital screens.
 *  - Inside the new Hashir website: no login of its own — mosques use the portal login, admins Super Admin.
 *  - Standalone (e.g. public_html/signage): this page. Mosques use their Hashir (th_venue) username and password,
 *    Hashir admins their th_admin_table login; existing signage e-mail accounts keep working.
 * Passwords are checked where they live (th_venue / th_admin_table) and are never copied.
 */
require __DIR__ . '/_bootstrap.php';
if ($u = web_user()) { header('Location: ' . web_url($u['role_key'] === ROLE_SUPER_ADMIN ? 'admin/index.php' : 'dashboard.php')); exit; }

if (SIGNAGE_IN_HASHIR_SITE) {
    if (!empty($_GET['admin'])) {
        $_SESSION['after_login'] = web_url('admin/index.php');
        header('Location: ' . hashir_site_url(ADMIN_PATH . '/login'));
    } else {
        $_SESSION['after_login_portal'] = web_url('dashboard.php');
        header('Location: ' . hashir_site_url(PORTAL_PATH . '/login'));
    }
    exit;
}

$error = null;
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    web_check_csrf();
    $login = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $key = strtolower($login);
    // Same brute-force protection as the API (shared rate_limits table)
    $win = gmdate('Y-m-d H:i:s', intdiv(time(), 900) * 900);
    foreach (['login:ip:' . client_ip() => 30, 'login:email:' . $key => 10] as $bucket => $max) {
        db_run('INSERT INTO th_signage_rate_limits (bucket_key, window_start, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $win]);
        if ((int)db_val('SELECT hits FROM th_signage_rate_limits WHERE bucket_key = ? AND window_start = ?', [$bucket, $win]) > $max) $error = 'Too many attempts. Please wait 15 minutes and try again.';
    }
    if (!$error && ($login === '' || $password === '')) $error = 'Enter your username and password.';
    if (!$error) {
        $done = false;
        try {
            // 1. Hashir admin (th_admin_table)  2. mosque / organization (th_venue)
            if ($a = hashir_login_admin($login, $password)) {
                session_regenerate_id(true);
                unset($_SESSION['venue'], $_SESSION['signage_user'], $_SESSION['api_token']);
                $_SESSION['admin'] = ['id' => (int)$a['admin_id'], 'name' => (string)($a['admin_name'] ?: $a['user_name']), 'role' => 'super', 'last' => time()];
                $done = true;
            } elseif ($v = hashir_login_venue($login, $password)) {
                session_regenerate_id(true);
                unset($_SESSION['admin'], $_SESSION['signage_user'], $_SESSION['api_token']);
                $_SESSION['venue'] = ['id' => (int)$v['venue_id'], 'name' => trim((string)$v['venue_title']), 'role_id' => (int)$v['role_id'], 'last' => time()];
                $done = true;
            }
        } catch (Throwable $e) {
            app_log('web login: ' . $e->getMessage(), 'error.log');
            $error = 'The Hashir database is not reachable right now. Please try again in a moment.';
        }
        if (!$done && !$error) {
            // 3. Existing signage e-mail account (never a Hashir linking row)
            $u = db_one('SELECT u.*, r.role_key FROM th_signage_users u JOIN th_signage_roles r USING (role_id) WHERE u.email = ? AND u.deleted_at IS NULL', [$key]);
            if ($u && !hashir_venue_of_user((int)$u['user_id']) && !hashir_admin_of_user((int)$u['user_id']) && password_verify($password, $u['password_hash'])) {
                if ($p = user_account_problem($u)) {
                    $error = $p[0];
                } else {
                    session_regenerate_id(true);
                    unset($_SESSION['admin'], $_SESSION['venue']);
                    [$token] = issue_user_token((int)$u['user_id'], 'Web browser');
                    $_SESSION['api_token'] = $token;
                    $_SESSION['signage_user'] = (int)$u['user_id'];
                    db_run('UPDATE th_signage_users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$u['user_id']]);
                    log_activity((int)$u['user_id'], 'auth.login', 'user', (int)$u['user_id'], 'Signed in (web)');
                    $done = true;
                }
            }
        }
        if ($done) {
            db_run('DELETE FROM th_signage_rate_limits WHERE bucket_key = ?', ['login:email:' . $key]);
            $me = web_user(true);
            if (!$me) { $error = 'This account cannot use digital screens right now. Please contact The Hashir team.'; $_SESSION = []; }
            else { header('Location: ' . web_url($me['role_key'] === ROLE_SUPER_ADMIN ? 'admin/index.php' : 'dashboard.php')); exit; }
        } elseif (!$error) {
            $error = 'The username or password is incorrect.';
            log_activity(null, 'auth.login_failed', 'user', null, 'Failed web login for ' . mb_substr($key, 0, 120));
        }
    }
}
$logo = rtrim(HASHIR_MEDIA_URL, '/') . '/images/logos/hashirLogo.png';
$favicon = rtrim(HASHIR_MEDIA_URL, '/') . '/images/logos/hashirLogosite.png';
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Sign in · Digital screens · The Hashir</title>
<link rel="icon" href="<?= h($favicon) ?>">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
<link rel="stylesheet" href="<?= h(web_asset('web.css')) ?>"></head>
<body class="auth">
<form class="auth-card" method="post" autocomplete="on">
  <img class="th-auth-logo" src="<?= h($logo) ?>" alt="The Hashir" onerror="this.outerHTML='<strong class=&quot;th-auth-name&quot;>The Hashir</strong>'">
  <span class="th-area">Digital screens</span>
  <h1>Masjid sign in</h1>
  <p class="muted">Use your masjid's Hashir username and password to manage its screens, playlists and TVs.</p>
  <?php if (!empty($_GET['expired'])): ?><div class="alert">Your session expired. Please sign in again.</div><?php endif; ?>
  <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= h(web_csrf()) ?>">
  <label>Username<input type="text" name="login" required value="<?= h($login) ?>" autocomplete="username" autofocus></label>
  <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn primary block" type="submit">Sign in</button>
  <p class="muted small center">Same login as The Hashir website. <a href="<?= h(HASHIR_FORGOT_URL) ?>">Forgot your password?</a><br>Hashir admins: use your admin login.</p>
  <p class="muted small center"><a href="<?= h(web_url('display.php')) ?>">Show a screen on this device</a> · <a href="<?= h(rtrim(SITE_URL, '/')) ?>">thehashir.com</a></p>
</form>
</body></html>
