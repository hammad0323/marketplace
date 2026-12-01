<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Admin Profile';
$activeNav = 'profile';
$me = require_admin();
$full = db_row('SELECT * FROM admins WHERE id = ?', [$me['id']]);
if (is_post()) {
    csrf_check();
    if (post('action') === 'profile') {
        $name = post('name');
        $user = post('username');
        $email = post('email');
        if (!preg_match('/^[a-zA-Z0-9_.\-]{3,60}$/', $user) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid username and email.');
        } elseif (db_val('SELECT id FROM admins WHERE (username = ? OR email = ?) AND id <> ?', [$user, $email, $me['id']])) {
            flash('error', 'That username or email is already used by another admin.');
        } else {
            db_exec('UPDATE admins SET name = ?, username = ?, email = ? WHERE id = ?', [$name, $user, $email, $me['id']]);
            flash('success', 'Profile updated.');
        }
    } elseif (post('action') === 'password') {
        $cur = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['new'] ?? '');
        if (!password_verify($cur, $full['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (strlen($new) < 8) {
            flash('error', 'New password must be at least 8 characters.');
        } elseif ($new !== (string) ($_POST['confirm'] ?? '')) {
            flash('error', 'New passwords do not match.');
        } else {
            db_exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            session_regenerate_id(true);
            flash('success', 'Password changed.');
        }
    }
    redirect('admin/profile.php');
}
require __DIR__ . '/_header.php';
?>
<div class="row g-3" style="max-width:1000px">
  <div class="col-md-6">
    <form method="post" class="card card-soft h-100"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="card-header bg-transparent fw-semibold">Profile</div>
      <div class="card-body">
        <div class="mb-3"><label class="form-label">Name</label><input class="form-control" name="name" value="<?= e($full['name']) ?>"></div>
        <div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" value="<?= e($full['username']) ?>"></div>
        <div class="mb-3"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?= e($full['email']) ?>"></div>
        <div class="small text-muted">Last login: <?= e(fmt_date($full['last_login'])) ?: '&mdash;' ?></div>
      </div>
      <div class="card-footer bg-transparent text-end"><button class="btn btn-primary">Save profile</button></div>
    </form>
  </div>
  <div class="col-md-6">
    <form method="post" class="card card-soft h-100" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="card-header bg-transparent fw-semibold">Change password</div>
      <div class="card-body">
        <div class="mb-3"><label class="form-label">Current password</label><input class="form-control" type="password" name="current" required></div>
        <div class="mb-3"><label class="form-label">New password</label><input class="form-control" type="password" name="new" minlength="8" required></div>
        <div class="mb-3"><label class="form-label">Confirm new password</label><input class="form-control" type="password" name="confirm" minlength="8" required></div>
      </div>
      <div class="card-footer bg-transparent text-end"><button class="btn btn-primary">Change password</button></div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/_footer.php';
