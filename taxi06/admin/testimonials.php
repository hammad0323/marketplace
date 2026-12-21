<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/sorting.php';
require_login();
list_actions('testimonials', 'testimonials.php');
$edit = isset($_GET['edit']) ? (int)$_GET['edit'] : null;
$r = ['name' => '', 'location' => '', 'rating' => 5, 'text' => '', 'is_active' => 1];
if ($edit) { $st = db()->prepare('SELECT * FROM testimonials WHERE id=?'); $st->execute([$edit]); $r = $st->fetch() ?: redirect('testimonials.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    csrf_check();
    $d = ['name' => trim($_POST['name'] ?? ''), 'location' => trim($_POST['location'] ?? ''), 'rating' => max(1, min(5, (int)($_POST['rating'] ?? 5))), 'text' => trim($_POST['text'] ?? ''), 'is_active' => isset($_POST['is_active']) ? 1 : 0];
    if ($d['name'] === '' || $d['text'] === '') { flash('Name and review text are required.', 'error'); $r = array_merge($r, $_POST); }
    else {
        if ($edit) db()->prepare('UPDATE testimonials SET name=:name, location=:location, rating=:rating, text=:text, is_active=:is_active WHERE id=:id')->execute($d + ['id' => $edit]);
        else { $d['s'] = (int)db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM testimonials')->fetchColumn(); db()->prepare('INSERT INTO testimonials (name,location,rating,text,is_active,sort_order) VALUES (:name,:location,:rating,:text,:is_active,:s)')->execute($d); }
        flash('Testimonial saved.'); redirect('testimonials.php');
    }
}
$pageTitle = 'Testimonials';
$rows = db()->query('SELECT * FROM testimonials ORDER BY sort_order, id')->fetchAll();
require __DIR__ . '/inc/top.php'; ?>
<?php if ($edit !== null): ?>
<a href="testimonials.php" class="btn btn-sm btn-light mb-3"><i class="bi bi-arrow-left"></i> All testimonials</a>
<form method="post" class="card" style="max-width:760px"><div class="card-header"><?= $edit ? 'Edit' : 'New' ?> testimonial</div><div class="card-body row g-3"><?= csrf_field() ?>
  <div class="col-md-5"><label class="form-label fw-semibold">Customer name *</label><input name="name" value="<?= e($r['name']) ?>" class="form-control" required></div>
  <div class="col-md-4"><label class="form-label fw-semibold">City</label><input name="location" value="<?= e($r['location']) ?>" class="form-control"></div>
  <div class="col-md-3"><label class="form-label fw-semibold">Stars</label><select name="rating" class="form-select"><?php for ($i = 5; $i >= 1; $i--): ?><option <?= (int)$r['rating'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
  <div class="col-12"><label class="form-label fw-semibold">Review *</label><textarea name="text" rows="4" class="form-control" required><?= e($r['text']) ?></textarea></div>
  <div class="col-12 form-check form-switch ms-2"><input class="form-check-input" type="checkbox" name="is_active" id="act" <?= $r['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="act">Visible</label></div>
</div><div class="card-footer bg-white"><button name="save" value="1" class="btn btn-gold px-4">Save</button></div></form>
<?php else: ?>
<div class="alert alert-warning small"><i class="bi bi-info-circle"></i> The reviews installed with the website are <b>examples</b>. Replace them with real reviews from your Google or Facebook page.</div>
<div class="d-flex justify-content-end mb-3"><a href="testimonials.php?edit=0" class="btn btn-gold"><i class="bi bi-plus-lg"></i> New testimonial</a></div>
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Customer</th><th>Review</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $t): ?>
<tr><td><b><?= e($t['name']) ?></b><div class="small text-warning"><?= str_repeat('★', (int)$t['rating']) ?></div><div class="small text-muted"><?= e($t['location']) ?></div></td>
<td class="small"><?= e($t['text']) ?></td>
<td><?= $t['is_active'] ? '<span class="badge text-bg-success">Visible</span>' : '<span class="badge text-bg-secondary">Hidden</span>' ?></td>
<td><?= row_buttons($t, 'testimonials.php?edit=' . $t['id']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/bottom.php';
