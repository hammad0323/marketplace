<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $a = $_POST['action'] ?? '';
    if ($a === 'delete') { db()->prepare('DELETE FROM messages WHERE id = ?')->execute([$id]); flash('Message deleted.'); redirect('messages.php'); }
    if ($a === 'unread') { db()->prepare('UPDATE messages SET is_read = 0 WHERE id = ?')->execute([$id]); flash('Marked as unread.'); redirect('messages.php'); }
    if ($a === 'readall') { db()->exec('UPDATE messages SET is_read = 1'); flash('All messages marked as read.'); redirect('messages.php'); }
}
$view = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$m = null;
if ($view) {
    $st = db()->prepare('SELECT * FROM messages WHERE id = ?'); $st->execute([$view]); $m = $st->fetch();
    if (!$m) redirect('messages.php');
    if (!$m['is_read']) db()->prepare('UPDATE messages SET is_read = 1 WHERE id = ?')->execute([$view]);
}
$pageTitle = 'Messages';
require __DIR__ . '/inc/top.php';
$form = fn($action, $label, $cls, $id, $confirm = '') => '<form method="post" class="d-inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$id . '"><button name="action" value="' . $action . '" class="btn btn-sm ' . $cls . '"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . $label . '</button></form>';
if ($m): ?>
<a href="messages.php" class="btn btn-sm btn-light mb-3"><i class="bi bi-arrow-left"></i> All messages</a>
<div class="card" style="max-width:860px"><div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <span><b><?= e($m['subject'] ?: 'Message') ?></b> · <span class="text-muted small"><?= e($m['created_at']) ?></span></span>
  <span class="d-flex gap-1"><?= $form('unread', '<i class="bi bi-envelope"></i> Mark unread', 'btn-light', $m['id']) ?><?= $form('delete', '<i class="bi bi-trash"></i> Delete', 'btn-outline-danger', $m['id'], 'Delete this message?') ?></span>
</div><div class="card-body">
  <dl class="row mb-4">
    <dt class="col-sm-3">Name</dt><dd class="col-sm-9"><?= e($m['name']) ?></dd>
    <dt class="col-sm-3">Phone</dt><dd class="col-sm-9"><?= $m['phone'] ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $m['phone'])) . '">' . e($m['phone']) . '</a>' : '—' ?></dd>
    <dt class="col-sm-3">E-mail</dt><dd class="col-sm-9"><?= $m['email'] ? '<a href="mailto:' . e($m['email']) . '">' . e($m['email']) . '</a>' : '—' ?></dd>
  </dl>
  <div class="p-3 bg-light rounded" style="white-space:pre-wrap"><?= e($m['message']) ?></div>
  <div class="d-flex gap-2 mt-4 flex-wrap">
    <?php if ($m['phone']): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $m['phone'])) ?>" class="btn btn-gold"><i class="bi bi-telephone"></i> Call</a><a href="sms:<?= e(preg_replace('/[^0-9+]/', '', $m['phone'])) ?>" class="btn btn-outline-dark"><i class="bi bi-chat-dots"></i> Text</a><?php endif; ?>
    <?php if ($m['email']): ?><a href="mailto:<?= e($m['email']) ?>?subject=<?= rawurlencode('Re: ' . ($m['subject'] ?: 'Taxi 06')) ?>" class="btn btn-outline-dark"><i class="bi bi-reply"></i> Reply by e-mail</a><?php endif; ?>
  </div>
</div></div>
<?php else:
$rows = db()->query('SELECT * FROM messages ORDER BY created_at DESC, id DESC LIMIT 500')->fetchAll(); ?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <p class="text-muted mb-0">Messages sent with the form on the Contact page. They are also e-mailed to <b><?= e(setting('contact_email') ?: setting('email')) ?></b> when your hosting allows PHP mail.</p>
  <?php if ($rows): ?><form method="post"><?= csrf_field() ?><button name="action" value="readall" class="btn btn-sm btn-light"><i class="bi bi-check2-all"></i> Mark all read</button></form><?php endif; ?>
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
<thead><tr><th></th><th>From</th><th>Subject</th><th class="d-none d-md-table-cell">Message</th><th>Date</th><th></th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-5"><i class="bi bi-inbox fs-2 d-block mb-2"></i>No messages yet.</td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?>
<tr class="<?= $r['is_read'] ? '' : 'fw-semibold' ?>">
  <td style="width:28px"><?= $r['is_read'] ? '' : '<span class="badge rounded-pill text-bg-warning">new</span>' ?></td>
  <td><a href="messages.php?id=<?= (int)$r['id'] ?>" class="text-dark"><?= e($r['name']) ?></a><div class="small text-muted"><?= e($r['phone'] ?: $r['email']) ?></div></td>
  <td class="small"><?= e($r['subject']) ?></td>
  <td class="small text-muted d-none d-md-table-cell"><?= e(mb_strimwidth($r['message'], 0, 80, '…')) ?></td>
  <td class="small text-nowrap"><?= e(substr($r['created_at'], 0, 16)) ?></td>
  <td class="text-end text-nowrap"><a href="messages.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-dark">Open</a> <?= $form('delete', '<i class="bi bi-trash"></i>', 'btn-outline-danger', $r['id'], 'Delete this message?') ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif;
require __DIR__ . '/inc/bottom.php';
