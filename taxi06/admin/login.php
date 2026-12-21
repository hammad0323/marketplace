<?php
require_once __DIR__ . '/inc/bootstrap.php';
if (is_logged_in()) redirect('index.php');
$err = '';
$_SESSION['login_tries'] = $_SESSION['login_tries'] ?? 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($_SESSION['login_tries'] >= 8 && time() - ($_SESSION['login_last'] ?? 0) < 600) {
        $err = 'Too many attempts. Try again in 10 minutes.';
    } else {
        $st = db()->prepare('SELECT * FROM admins WHERE username = ?');
        $st->execute([trim($_POST['username'] ?? '')]);
        $u = $st->fetch();
        if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $u['id']; $_SESSION['admin_user'] = $u['username']; $_SESSION['login_tries'] = 0;
            redirect('index.php');
        }
        $_SESSION['login_tries']++; $_SESSION['login_last'] = time();
        $err = 'Wrong username or password.';
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Login · Taxi 06 Admin</title>
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="assets/admin.css" rel="stylesheet">
<style>body{background:#0b0b0b;min-height:100vh;display:grid;place-items:center}.lg{width:min(400px,92vw);background:#151515;border:1px solid #d4a017;border-radius:18px;padding:34px;color:#eee}.lg .form-control{background:#0b0b0b;border-color:#333;color:#fff}</style>
</head><body><form class="lg" method="post">
<img src="../assets/img/logo-transparent.png" alt="" style="width:110px;margin:0 auto 10px;display:block">
<h1 class="h4 text-center mb-4">Admin login</h1>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
<?= csrf_field() ?>
<label class="form-label">Username</label><input name="username" class="form-control mb-3" required autofocus>
<label class="form-label">Password</label><input name="password" type="password" class="form-control mb-4" required>
<button class="btn btn-gold w-100 py-2">Log in</button>
<p class="text-center mt-3 mb-0"><a href="../" class="text-secondary small">← Back to website</a></p>
</form></body></html>
