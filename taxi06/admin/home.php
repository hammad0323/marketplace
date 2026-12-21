<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/sorting.php';
require_login();
list_actions('sections', 'home.php');
$pageTitle = 'Home Page Editor';
$rows = db()->query('SELECT * FROM sections ORDER BY sort_order, id')->fetchAll();
$icons = ['about' => 'bi-info-circle', 'services' => 'bi-taxi-front', 'why' => 'bi-award', 'stats' => 'bi-123', 'steps' => 'bi-list-ol', 'area' => 'bi-geo-alt', 'testimonials' => 'bi-chat-quote', 'cta' => 'bi-megaphone', 'features' => 'bi-grid-3x2-gap', 'booking' => 'bi-calendar-check', 'faq' => 'bi-question-circle'];
require __DIR__ . '/inc/top.php'; ?>
<p class="text-muted">The home page is built from these blocks, shown under the carousel. Edit the text, images and items, show or hide a block, and change the order with the arrows. Changes apply to all 4 designs.</p>
<div class="card"><div class="table-responsive"><table class="table mb-0">
<thead><tr><th style="width:50px">#</th><th>Section</th><th>Title</th><th>Status</th><th></th></tr></thead><tbody>
<tr class="table-light"><td><i class="bi bi-images"></i></td><td><b>Hero carousel</b></td><td class="small text-muted">Always first</td><td><span class="badge text-bg-success">Visible</span></td><td class="text-end"><a href="carousel.php" class="btn btn-sm btn-dark"><i class="bi bi-sliders"></i> Carousel Builder</a></td></tr>
<?php foreach ($rows as $i => $r): ?>
<tr>
  <td><?= $i + 1 ?></td>
  <td><i class="bi <?= $icons[$r['skey']] ?? 'bi-square' ?> me-1"></i> <b><?= e($r['label']) ?></b></td>
  <td class="small"><?= e($r['title'] ?: '—') ?></td>
  <td><?= $r['is_active'] ? '<span class="badge text-bg-success">Visible</span>' : '<span class="badge text-bg-secondary">Hidden</span>' ?></td>
  <td><?= row_buttons($r, 'section.php?id=' . $r['id'], false) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php require __DIR__ . '/inc/bottom.php';
