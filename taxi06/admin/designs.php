<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $d = (int)($_POST['design'] ?? 1);
    if (isset(designs()[$d])) { save_setting('active_design', $d); flash('Design ' . $d . ' is now shown on the main home page.'); }
    redirect('designs.php');
}
$pageTitle = 'Designs';
$active = (int)setting('active_design', 1);
// colours for the mini mock-ups: [topbar, header, header-text, hero, accent, body]
$mock = [
  1 => ['#050505', '#0b0b0b', '#d4a017', '#151515', '#d4a017', '#0b0b0b'],
  2 => ['#ffc400', '#ffffff', '#111111', '#2a2a2a', '#ffc400', '#ffffff'],
  3 => ['#ffffff', '#ffffff', '#000000', '#444444', '#ffffff', '#f5f5f5'],
  4 => ['#ffd000', '#0a0a0a', '#ffd000', '#1b1b1b', '#ffd000', '#0a0a0a'],
  5 => ['#d4a017', '#0c0c0c', '#e9c25a', '#16130b', '#e9c25a', '#0c0c0c'],
  6 => ['#111111', '#ffffff', '#111111', '#ffcc00', '#111111', '#ffffff'],
  7 => ['#ffffff', '#ffffff', '#111111', '#f1f1f1', '#111111', '#ffffff'],
  8 => ['#0a0a0a', '#1c1c1c', '#ffd23f', '#111111', '#ffd23f', '#0a0a0a'],
];
require __DIR__ . '/inc/top.php'; ?>
<p class="text-muted"><b>Designs 1-4</b> are the original designs. <b>Designs 5-8</b> are the new professional designs, with the info bar, quick booking form, FAQ and city ticker. Each design has its own header, footer and home page layout, and uses the same content (carousel, sections, services…). Every design has its own link, and the one you choose here is shown on <code>index.php</code> (your main address).</p>
<div class="row g-4">
<?php foreach (designs() as $n => $d): $c = $mock[$n]; ?>
  <div class="col-sm-6 col-xl-3">
    <div class="design-card <?= $n === $active ? 'is-active' : '' ?>">
      <div class="design-thumb" style="background:<?= $c[5] ?>">
        <div class="t-top" style="background:<?= $c[0] ?>"></div>
        <div class="t-head" style="background:<?= $c[1] ?>;border-bottom:1px solid rgba(128,128,128,.25)"><i style="background:<?= $c[2] ?>;width:18px;height:18px;border-radius:50%"></i><i style="background:<?= $c[2] ?>;opacity:.5;margin-left:auto"></i><i style="background:<?= $c[2] ?>;opacity:.5"></i><i style="background:<?= $c[4] ?>"></i></div>
        <div class="t-hero" style="background:<?= $c[3] ?>"><b style="background:#fff"></b><s style="background:#fff;opacity:.5"></s><u style="background:<?= $c[4] ?>"></u></div>
      </div>
      <div class="p-3 d-flex flex-column flex-grow-1">
        <h5 class="mb-1">Design <?= $n ?> <?= $n === $active ? '<span class="badge text-bg-warning">Active</span>' : '' ?></h5>
        <div class="fw-semibold"><?= e($d['name']) ?></div>
        <p class="small text-muted"><?= e($d['desc']) ?></p>
        <code class="small mb-3">index<?= $n ?>.php</code>
        <div class="mt-auto d-flex gap-2">
          <a href="../index<?= $n ?>.php" target="_blank" class="btn btn-sm btn-outline-dark flex-fill"><i class="bi bi-eye"></i> Preview</a>
          <?php if ($n !== $active): ?>
          <form method="post" class="flex-fill"><?= csrf_field() ?><input type="hidden" name="design" value="<?= $n ?>"><button class="btn btn-sm btn-gold w-100">Use on index.php</button></form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/inc/bottom.php';
