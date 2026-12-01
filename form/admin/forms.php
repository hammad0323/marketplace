<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'All Forms';
$activeNav = 'forms';
require_admin();

if (is_post()) {
    csrf_check();
    $id = (int) post('id');
    $act = post('action');
    $form = get_form($id);
    if ($form) {
        if ($act === 'toggle') {
            db_exec('UPDATE forms SET status = ? WHERE id = ?', [$form['status'] === 'active' ? 'inactive' : 'active', $id]);
            flash('success', 'Form "' . $form['title'] . '" is now ' . ($form['status'] === 'active' ? 'inactive' : 'active') . '.');
        } elseif ($act === 'duplicate') {
            $new = duplicate_form($id);
            flash('success', 'Form duplicated. The copy is inactive until you activate it.');
            redirect('admin/form-builder.php?id=' . $new);
        } elseif ($act === 'delete') {
            $files = db_all('SELECT id FROM form_submissions WHERE form_id = ?', [$id]);
            foreach ($files as $s) {
                delete_submission($s['id']);
            }
            db_exec('DELETE FROM forms WHERE id = ?', [$id]);
            flash('success', 'Form "' . $form['title'] . '" and its submissions were deleted.');
        }
    }
    redirect('admin/forms.php');
}

$status = get('status');
$q = get('q');
$where = '1=1';
$params = [];
if (in_array($status, ['active', 'inactive'], true)) {
    $where .= ' AND f.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where .= ' AND (f.title LIKE ? OR f.slug LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
$forms = db_all("SELECT f.*, (SELECT COUNT(*) FROM form_submissions s WHERE s.form_id = f.id) subs,
    (SELECT COUNT(*) FROM child_submissions c WHERE c.form_id = f.id) kids,
    (SELECT COUNT(*) FROM form_fields ff WHERE ff.form_id = f.id) nfields,
    (SELECT MAX(created_at) FROM form_submissions s WHERE s.form_id = f.id) last_sub
    FROM forms f WHERE $where ORDER BY f.id ASC", $params);

require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <form class="d-flex gap-2" method="get">
    <input class="form-control form-control-sm" name="q" placeholder="Search forms..." value="<?= e($q) ?>" style="min-width:220px">
    <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
      <option value="">All statuses</option>
      <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Active</option>
      <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Inactive</option>
    </select>
    <button class="btn btn-sm btn-light"><i class="bi bi-search"></i></button>
  </form>
  <a href="<?= e(url('admin/form-new.php')) ?>" class="btn btn-primary btn-sm ms-auto"><i class="bi bi-plus-lg me-1"></i>Create form</a>
</div>

<div class="row g-3">
<?php if (!$forms): ?><div class="col-12"><div class="card card-soft p-5 text-center text-muted">No forms found.</div></div><?php endif; ?>
<?php foreach ($forms as $f): $link = form_public_url($f); ?>
  <div class="col-md-6 col-xl-4">
    <div class="card card-soft form-card h-100">
      <div class="card-body">
        <div class="d-flex align-items-start gap-2 mb-2">
          <div class="form-card-icon"><i class="bi bi-ui-checks"></i></div>
          <div class="flex-grow-1 min-w-0">
            <h3 class="h6 fw-semibold mb-1 text-truncate"><a href="<?= e(url('admin/form-builder.php?id=' . $f['id'])) ?>" class="text-reset"><?= e($f['title']) ?></a></h3>
            <div class="small text-muted text-truncate">/<?= e($f['slug']) ?></div>
          </div>
          <span class="badge <?= $f['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e(ucfirst($f['status'])) ?></span>
        </div>
        <?php if ($f['is_prebuilt']): ?><span class="badge bg-info-subtle text-info-emphasis mb-2">Prebuilt</span><?php endif; ?>
        <div class="row text-center g-0 my-3 form-card-stats">
          <div class="col"><div class="fw-bold"><?= (int) $f['subs'] ?></div><div class="small text-muted">Entries</div></div>
          <div class="col"><div class="fw-bold"><?= (int) $f['kids'] ?></div><div class="small text-muted">Members</div></div>
          <div class="col"><div class="fw-bold"><?= (int) $f['nfields'] ?></div><div class="small text-muted">Fields</div></div>
        </div>
        <div class="small text-muted mb-3"><i class="bi bi-clock me-1"></i><?= $f['last_sub'] ? 'Last entry ' . e(fmt_date($f['last_sub'])) : 'No entries yet' ?></div>
        <div class="d-flex flex-wrap gap-1">
          <a class="btn btn-sm btn-primary" href="<?= e(url('admin/form-builder.php?id=' . $f['id'])) ?>"><i class="bi bi-pencil-square me-1"></i>Builder</a>
          <a class="btn btn-sm btn-light" href="<?= e(url('admin/form-settings.php?id=' . $f['id'])) ?>" title="Settings"><i class="bi bi-sliders"></i></a>
          <a class="btn btn-sm btn-light" href="<?= e(url('admin/form-share.php?id=' . $f['id'])) ?>" title="Link, QR & embed"><i class="bi bi-share"></i></a>
          <a class="btn btn-sm btn-light" href="<?= e(url('public.php?slug=' . $f['slug'] . '&preview=1')) ?>" target="_blank" title="Preview"><i class="bi bi-eye"></i></a>
          <a class="btn btn-sm btn-light" href="<?= e(url('admin/entries.php?view=parents&form_id=' . $f['id'])) ?>" title="Entries"><i class="bi bi-inbox"></i></a>
          <div class="dropdown ms-auto">
            <button class="btn btn-sm btn-light" data-bs-toggle="dropdown"><i class="bi bi-three-dots"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
              <li><button class="dropdown-item" data-copy="<?= e($link) ?>"><i class="bi bi-link-45deg me-2"></i>Copy link</button></li>
              <li><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><button class="dropdown-item" name="action" value="toggle"><i class="bi bi-toggle-on me-2"></i><?= $f['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button></form></li>
              <li><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><button class="dropdown-item" name="action" value="duplicate"><i class="bi bi-copy me-2"></i>Duplicate</button></form></li>
              <li><hr class="dropdown-divider"></li>
              <li><form method="post" class="js-confirm" data-confirm="Delete this form and ALL of its <?= (int) $f['subs'] ?> submissions? Tickets will be released. This cannot be undone."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><button class="dropdown-item text-danger" name="action" value="delete"><i class="bi bi-trash me-2"></i>Delete</button></form></li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/_footer.php';
