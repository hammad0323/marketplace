<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Form Builder';
$activeNav = 'builder';
require_admin();

if (is_post()) {
    csrf_check();
    $title = post('title');
    if ($title === '') {
        flash('error', 'Please enter a form title.');
        redirect('admin/form-new.php');
    }
    $tpl = post('template');
    if ($tpl !== '' && $tpl !== 'blank' && ($src = get_form((int) $tpl))) {
        $id = duplicate_form($src['id']);
        db_exec('UPDATE forms SET title = ?, slug = ?, description = ? WHERE id = ?', [$title, unique_slug(post('slug') ?: $title, $id), post('description'), $id]);
    } else {
        $id = create_form($title, post('description'), [], 0, post('slug'));
        db_exec("UPDATE forms SET status = 'inactive' WHERE id = ?", [$id]);
    }
    flash('success', 'Form created. Add fields, then activate it in Settings.');
    redirect('admin/form-builder.php?id=' . $id);
}
$forms = db_all('SELECT id, title FROM forms ORDER BY id');
require __DIR__ . '/_header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="card card-soft">
      <div class="card-body p-4">
        <h2 class="h5 fw-bold mb-1">Create a new form</h2>
        <p class="text-muted small mb-4">Give the form a name. You will then add fields with the drag-and-drop builder.</p>
        <form method="post">
          <?= csrf_field() ?>
          <div class="mb-3"><label class="form-label">Form title</label><input class="form-control" name="title" required id="newTitle" placeholder="e.g. Event Registration"></div>
          <div class="mb-3"><label class="form-label">URL slug</label>
            <div class="input-group"><span class="input-group-text small"><?= e(BASE_URL) ?>/f/</span><input class="form-control" name="slug" id="newSlug" placeholder="event-registration"></div>
            <div class="form-text">Leave blank to create it from the title.</div></div>
          <div class="mb-3"><label class="form-label">Description <span class="text-muted small">(optional)</span></label><textarea class="form-control" name="description" rows="2"></textarea></div>
          <div class="mb-4"><label class="form-label">Start from</label>
            <select class="form-select" name="template">
              <option value="blank">Blank form</option>
              <?php foreach ($forms as $f): ?><option value="<?= (int) $f['id'] ?>">Copy of: <?= e($f['title']) ?></option><?php endforeach; ?>
            </select></div>
          <button class="btn btn-primary"><i class="bi bi-arrow-right-circle me-1"></i>Create &amp; open builder</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php
$extraFoot = '<script>$("#newTitle").on("input",function(){ if(!$("#newSlug").data("edited")) $("#newSlug").val(this.value.toLowerCase().replace(/[^a-z0-9]+/g,"-").replace(/^-|-$/g,"")); }); $("#newSlug").on("input",function(){ $(this).data("edited",true); });</script>';
require __DIR__ . '/_footer.php';
