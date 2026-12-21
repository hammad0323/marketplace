<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/sorting.php';
require_login();
list_actions('services', 'services.php');
$edit = isset($_GET['edit']) ? (int)$_GET['edit'] : null;
$r = ['title' => '', 'slug' => '', 'icon' => 'bi-taxi-front', 'short_desc' => '', 'description' => '', 'image' => '', 'meta_title' => '', 'meta_desc' => '', 'is_active' => 1];
if ($edit) { $st = db()->prepare('SELECT * FROM services WHERE id=?'); $st->execute([$edit]); $r = $st->fetch() ?: redirect('services.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    csrf_check();
    try {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') throw new RuntimeException('Title is required.');
        $slug = trim($_POST['slug'] ?? '') ?: $title;
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $slug) ?: $slug), '-')) ?: 'service-' . time();
        $d = ['title' => $title, 'slug' => $slug, 'icon' => preg_replace('/[^a-z0-9-]/', '', $_POST['icon'] ?? ''), 'short_desc' => trim($_POST['short_desc'] ?? ''),
              'description' => trim($_POST['description'] ?? ''), 'image' => image_from_form('image', $r['image']),
              'meta_title' => trim($_POST['meta_title'] ?? ''), 'meta_desc' => trim($_POST['meta_desc'] ?? ''), 'is_active' => isset($_POST['is_active']) ? 1 : 0];
        $dup = db()->prepare('SELECT id FROM services WHERE slug=? AND id<>?'); $dup->execute([$slug, (int)$edit]);
        if ($dup->fetch()) $d['slug'] .= '-' . substr(bin2hex(random_bytes(2)), 0, 3);
        if ($edit) {
            db()->prepare('UPDATE services SET title=:title, slug=:slug, icon=:icon, short_desc=:short_desc, description=:description, image=:image, meta_title=:meta_title, meta_desc=:meta_desc, is_active=:is_active WHERE id=:id')->execute($d + ['id' => $edit]);
        } else {
            $d['sort_order'] = (int)db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM services')->fetchColumn();
            db()->prepare('INSERT INTO services (title,slug,icon,short_desc,description,image,meta_title,meta_desc,is_active,sort_order) VALUES (:title,:slug,:icon,:short_desc,:description,:image,:meta_title,:meta_desc,:is_active,:sort_order)')->execute($d);
            $edit = (int)db()->lastInsertId();
        }
        flash('Service saved.'); redirect('services.php');
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); $r = array_merge($r, $_POST); }
}
$pageTitle = 'Services';
$rows = db()->query('SELECT * FROM services ORDER BY sort_order, id')->fetchAll();
require __DIR__ . '/inc/top.php'; ?>
<?php if ($edit !== null): ?>
<a href="services.php" class="btn btn-sm btn-light mb-3"><i class="bi bi-arrow-left"></i> All services</a>
<form method="post" enctype="multipart/form-data" class="card"><div class="card-header"><?= $edit ? 'Edit service' : 'New service' ?></div><div class="card-body row g-3">
  <?= csrf_field() ?>
  <div class="col-md-6"><label class="form-label fw-semibold">Title *</label><input name="title" value="<?= e($r['title']) ?>" class="form-control" required></div>
  <div class="col-md-3"><label class="form-label fw-semibold">Icon</label><div class="input-group"><span class="input-group-text"><i class="bi <?= e($r['icon']) ?>" id="icp"></i></span><input name="icon" value="<?= e($r['icon']) ?>" class="form-control" list="biList" oninput="document.getElementById('icp').className='bi '+this.value"></div></div>
  <div class="col-md-3"><label class="form-label fw-semibold">URL slug</label><input name="slug" value="<?= e($r['slug']) ?>" class="form-control" placeholder="auto"></div>
  <div class="col-12"><label class="form-label fw-semibold">Short description (card text)</label><input name="short_desc" value="<?= e($r['short_desc']) ?>" class="form-control" maxlength="255"></div>
  <div class="col-12"><label class="form-label fw-semibold">Full description (for a future service page)</label><textarea name="description" rows="4" class="form-control"><?= e($r['description']) ?></textarea></div>
  <div class="col-12"><?= image_field('image', $r['image'], 'Image (shown in designs 2 & 4)') ?></div>
  <div class="col-md-6"><label class="form-label fw-semibold">SEO title</label><input name="meta_title" value="<?= e($r['meta_title']) ?>" class="form-control" data-count-max="60"></div>
  <div class="col-md-6"><label class="form-label fw-semibold">SEO description</label><input name="meta_desc" value="<?= e($r['meta_desc']) ?>" class="form-control" data-count-max="160"></div>
  <div class="col-12 form-check form-switch ms-2"><input class="form-check-input" type="checkbox" name="is_active" id="act" <?= $r['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="act">Visible</label></div>
</div><div class="card-footer bg-white"><button name="save" value="1" class="btn btn-gold px-4">Save service</button></div></form>
<datalist id="biList"><?php foreach (bi_icons() as $i) echo '<option value="' . $i . '">'; ?></datalist>
<?php else: ?>
<div class="d-flex justify-content-between mb-3"><p class="text-muted mb-0">Cards shown in the "Services" section of the home page and in the footer.</p><a href="services.php?edit=0" class="btn btn-gold"><i class="bi bi-plus-lg"></i> New service</a></div>
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Service</th><th class="d-none d-md-table-cell">Description</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $s): ?>
<tr><td><div class="d-flex gap-2 align-items-center"><span class="icon-prev"><i class="bi <?= e($s['icon']) ?>"></i></span><b><?= e($s['title']) ?></b></div></td>
<td class="small text-muted d-none d-md-table-cell"><?= e($s['short_desc']) ?></td>
<td><?= $s['is_active'] ? '<span class="badge text-bg-success">Visible</span>' : '<span class="badge text-bg-secondary">Hidden</span>' ?></td>
<td><?= row_buttons($s, 'services.php?edit=' . $s['id']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/bottom.php';
