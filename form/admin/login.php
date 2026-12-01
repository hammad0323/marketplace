<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
start_session();
header('X-Frame-Options: SAMEORIGIN');
if (current_admin()) {
    redirect('admin/index.php');
}
if ((int) setting('prebuilt_seeded', '0') !== 1 && (int) db_val('SELECT COUNT(*) FROM admins') > 0) {
    require_once APP_ROOT . '/includes/seed.php';
    seed_prebuilt_forms();
}
$error = '';
if (is_post()) {
    csrf_check();
    $login = post('login');
    $pass = (string) ($_POST['password'] ?? '');
    if (rate_hits('login', 15) >= 5) {
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $a = db_row('SELECT * FROM admins WHERE username = ? OR email = ? LIMIT 1', [$login, $login]);
        if ($a && password_verify($pass, $a['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $a['id'];
            $_SESSION['last_seen'] = time();
            unset($_SESSION['csrf']);
            if (password_needs_rehash($a['password_hash'], PASSWORD_DEFAULT)) {
                db_exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $a['id']]);
            }
            db_exec('UPDATE admins SET last_login = NOW() WHERE id = ?', [$a['id']]);
            rate_clear('login');
            redirect('admin/index.php');
        }
        rate_hit('login');
        $error = 'Invalid username/email or password.';
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Login - <?= e(setting('site_name')) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-card card card-soft">
  <div class="text-center mb-4">
    <div class="brand-badge mx-auto mb-3">FP</div>
    <h1 class="h4 fw-bold mb-1"><?= e(setting('site_name')) ?></h1>
    <p class="text-muted small mb-0">Sign in to manage your forms</p>
  </div>
  <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="on">
    <?= csrf_field() ?>
    <div class="mb-3">
      <label class="form-label">Username or email</label>
      <div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span><input class="form-control" name="login" required autofocus value="<?= e(post('login')) ?>"></div>
    </div>
    <div class="mb-4">
      <label class="form-label">Password</label>
      <div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span><input class="form-control" type="password" name="password" required></div>
    </div>
    <button class="btn btn-primary w-100 py-2">Sign in</button>
  </form>
</div>
</body>
</html>
