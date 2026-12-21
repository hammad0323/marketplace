<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (!empty($_POST['delete'])) {
            $f = basename($_POST['delete']);
            if (is_file(UPLOAD_DIR . $f)) { unlink(UPLOAD_DIR . $f); flash('Image deleted.'); }
        } else {
            $n = 0;
            if (!empty($_FILES['files']['name'][0])) {
                foreach ($_FILES['files']['name'] as $i => $_) {
                    $_FILES['one'] = ['name' => $_FILES['files']['name'][$i], 'type' => $_FILES['files']['type'][$i], 'tmp_name' => $_FILES['files']['tmp_name'][$i], 'error' => $_FILES['files']['error'][$i], 'size' => $_FILES['files']['size'][$i]];
                    if (handle_upload('one')) $n++;
                }
            }
            flash("$n image(s) uploaded.");
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); }
    redirect('media.php');
}
$pageTitle = 'Media Library';
require __DIR__ . '/inc/top.php'; ?>
<form method="post" enctype="multipart/form-data" class="card mb-4"><?= csrf_field() ?><div class="card-body d-flex gap-2 flex-wrap align-items-center">
  <input type="file" name="files[]" multiple accept="image/*" class="form-control" style="max-width:420px" required>
  <button class="btn btn-gold"><i class="bi bi-upload"></i> Upload images</button>
  <span class="small text-muted">JPG, PNG, WEBP, GIF · max 8 MB each</span>
</div></form>
<div class="media-grid">
<?php foreach (media_library() as $m): $isUp = strpos($m, UPLOAD_URL) === 0; ?>
  <div class="card overflow-hidden">
    <a href="<?= e(admin_media($m)) ?>" target="_blank" class="media-item d-block" style="background-image:url('<?= e(admin_media($m)) ?>')"></a>
    <div class="p-2 small d-flex justify-content-between align-items-center gap-1">
      <input class="form-control form-control-sm" value="<?= e($m) ?>" readonly onclick="this.select()">
      <?php if ($isUp): ?><form method="post"><?= csrf_field() ?><button name="delete" value="<?= e(basename($m)) ?>" class="btn btn-sm btn-outline-danger" data-confirm="Delete this image? Make sure it is not used anywhere."><i class="bi bi-trash"></i></button></form><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/inc/bottom.php';
