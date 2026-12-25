<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/sorting.php';
require_login();
list_actions('slides', 'carousel.php');
$pageTitle = 'Carousel Builder';
$rows = db()->query('SELECT * FROM slides ORDER BY sort_order, id')->fetchAll();
require __DIR__ . '/inc/top.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <p class="text-muted mb-0">Banners shown in the carousel at the top of the home page. Use the arrows to change the order.</p>
  <a href="slide.php" class="btn btn-gold"><i class="bi bi-plus-lg"></i> New banner</a>
</div>
<div class="card"><div class="table-responsive"><table class="table mb-0">
<thead><tr><th>Banner</th><th class="d-none d-md-table-cell">Buttons</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><div class="d-flex gap-3 align-items-center"><div class="thumb-sm" style="background-image:url('<?= e(admin_media($r['bg_image'])) ?>')"></div><div><b><?= e($r['heading']) ?></b><div class="small text-muted text-truncate" style="max-width:360px"><?= e($r['subheading']) ?></div></div></div></td>
  <td class="d-none d-md-table-cell small"><?= e($r['btn1_text']) ?><?= $r['btn2_text'] ? ' · ' . e($r['btn2_text']) : '' ?></td>
  <td><?= $r['is_active'] ? '<span class="badge text-bg-success">Visible</span>' : '<span class="badge text-bg-secondary">Hidden</span>' ?></td>
  <td><?= row_buttons($r, 'slide.php?id=' . $r['id']) ?></td>
</tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="4" class="text-center text-muted py-5">No banners yet. <a href="slide.php">Create the first one</a>.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php require __DIR__ . '/inc/bottom.php';
