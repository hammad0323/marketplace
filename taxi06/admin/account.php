<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = db()->prepare('SELECT * FROM admins WHERE id=?'); $st->execute([$_SESSION['admin_id']]); $u = $st->fetch();
    $user = trim($_POST['username'] ?? ''); $new = $_POST['new_password'] ?? '';
    if (!$u || !password_verify($_POST['current_password'] ?? '', $u['password_hash'])) flash('Current password is wrong.', 'error');
    elseif (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $user)) flash('Username: 3-60 letters, numbers, . _ -', 'error');
    elseif ($new !== '' && (strlen($new) < 8 || $new !== ($_POST['confirm_password'] ?? ''))) flash('New password must be 8+ characters and match the confirmation.', 'error');
    else {
        db()->prepare('UPDATE admins SET username=?' . ($new !== '' ? ', password_hash=?' : '') . ' WHERE id=?')
            ->execute($new !== '' ? [$user, password_hash($new, PASSWORD_DEFAULT), $u['id']] : [$user, $u['id']]);
        $_SESSION['admin_user'] = $user;
        flash('Account updated.');
    }
    redirect('account.php');
}
$pageTitle = 'Account';
require __DIR__ . '/inc/top.php'; ?>
<form method="post" class="card" style="max-width:520px"><?= csrf_field() ?><div class="card-header">Login details</div><div class="card-body">
  <div class="mb-3"><label class="form-label fw-semibold">Username</label><input name="username" value="<?= e($_SESSION['admin_user']) ?>" class="form-control" required></div>
  <div class="mb-3"><label class="form-label fw-semibold">New password (leave empty to keep)</label><input type="password" name="new_password" class="form-control" minlength="8"></div>
  <div class="mb-3"><label class="form-label fw-semibold">Confirm new password</label><input type="password" name="confirm_password" class="form-control"></div>
  <hr><div class="mb-0"><label class="form-label fw-semibold">Current password *</label><input type="password" name="current_password" class="form-control" required></div>
</div><div class="card-footer bg-white"><button class="btn btn-gold px-4">Update account</button></div></form>
<?php require __DIR__ . '/inc/bottom.php';
