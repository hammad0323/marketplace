<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Tabbed Forms';
$activeNav = 'tabs';
require_admin();

if (is_post()) {
    csrf_check();
    $id = (int) post('id');
    if (post('action') === 'create') {
        $name = post('name') ?: 'New tabs';
        $new = db_exec('INSERT INTO tab_groups (name, slug, tabs, settings, created_at) VALUES (?, ?, ?, ?, NOW())',
            [$name, tab_unique_slug($name), '[]', json_encode(tab_group_settings_defaults())]);
        redirect('admin/tab-edit.php?id=' . $new);
    } elseif (post('action') === 'duplicate' && ($g = db_row('SELECT * FROM tab_groups WHERE id = ?', [$id]))) {
        $new = db_exec('INSERT INTO tab_groups (name, slug, tabs, settings, created_at) VALUES (?, ?, ?, ?, NOW())',
            [$g['name'] . ' (Copy)', tab_unique_slug($g['slug'] . '-copy'), $g['tabs'], $g['settings']]);
        flash('success', 'Tab group duplicated.');
        redirect('admin/tab-edit.php?id=' . $new);
    } elseif (post('action') === 'delete') {
        db_exec('DELETE FROM tab_groups WHERE id = ?', [$id]);
        flash('success', 'Tab group deleted. The forms themselves were not changed.');
    }
    redirect('admin/tabs.php');
}
$groups = db_all('SELECT * FROM tab_groups ORDER BY id');
$formTitles = array_column(db_all('SELECT id, title FROM forms'), 'title', 'id');
require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <p class="text-muted mb-0 me-auto">Show several forms on one page with a toggle bar (e.g. <b>Donation | Pledge</b>). Each tab loads its form in its own iframe.</p>
  <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="create">
    <input class="form-control form-control-sm" name="name" placeholder="Name, e.g. Donate" required style="min-width:200px">
    <button class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-plus-lg me-1"></i>New tab group</button></form>
</div>
<div class="row g-3">
<?php if (!$groups): ?><div class="col-12"><div class="card card-soft p-5 text-center text-muted">No tab groups yet. Create one above.</div></div><?php endif; ?>
<?php foreach ($groups as $g): $tabs = tab_group_tabs($g); ?>
  <div class="col-md-6 col-xl-4">
    <div class="card card-soft h-100"><div class="card-body">
      <div class="d-flex align-items-start gap-2 mb-2">
        <div class="form-card-icon"><i class="bi bi-segmented-nav"></i></div>
        <div class="flex-grow-1 min-w-0"><h3 class="h6 fw-semibold mb-1 text-truncate"><a class="text-reset" href="<?= e(url('admin/tab-edit.php?id=' . $g['id'])) ?>"><?= e($g['name']) ?></a></h3><div class="small text-muted text-truncate">/t/<?= e($g['slug']) ?></div></div>
        <span class="badge text-bg-light border"><?= count($tabs) ?> tab<?= count($tabs) === 1 ? '' : 's' ?></span>
      </div>
      <div class="d-flex flex-wrap gap-1 mb-3">
        <?php foreach ($tabs as $t): ?><span class="badge bg-info-subtle text-info-emphasis"><?= e($t['title']) ?> &rarr; <?= e($formTitles[$t['form_id']] ?? 'missing form') ?></span><?php endforeach; ?>
      </div>
      <div class="d-flex flex-wrap gap-1">
        <a class="btn btn-sm btn-primary" href="<?= e(url('admin/tab-edit.php?id=' . $g['id'])) ?>"><i class="bi bi-pencil-square me-1"></i>Edit tabs</a>
        <a class="btn btn-sm btn-light" href="<?= e(tab_group_url($g)) ?>" target="_blank" title="Open"><i class="bi bi-box-arrow-up-right"></i></a>
        <button class="btn btn-sm btn-light" data-copy="<?= e(tab_group_url($g)) ?>" title="Copy link"><i class="bi bi-link-45deg"></i></button>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><button class="btn btn-sm btn-light" name="action" value="duplicate" title="Duplicate"><i class="bi bi-copy"></i></button></form>
        <form method="post" class="d-inline js-confirm ms-auto" data-confirm="Delete this tab group? The forms and their entries are not affected."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><button class="btn btn-sm btn-light text-danger" name="action" value="delete" title="Delete"><i class="bi bi-trash"></i></button></form>
      </div>
    </div></div>
  </div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/_footer.php';
