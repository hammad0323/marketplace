<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/pages-map.php';
require_login();
$pageTitle = 'Dashboard';
$counts = [
    'Slides' => [db()->query('SELECT COUNT(*) FROM slides WHERE is_active=1')->fetchColumn(), 'bi-images', 'carousel.php'],
    'Active sections' => [db()->query('SELECT COUNT(*) FROM sections WHERE is_active=1')->fetchColumn(), 'bi-layout-text-window', 'home.php'],
    'Services' => [db()->query('SELECT COUNT(*) FROM services WHERE is_active=1')->fetchColumn(), 'bi-taxi-front', 'services.php'],
    'New messages' => [db()->query('SELECT COUNT(*) FROM messages WHERE is_read=0')->fetchColumn(), 'bi-envelope', 'messages.php'],
];
$latest = db()->query('SELECT * FROM messages ORDER BY id DESC LIMIT 5')->fetchAll();
require __DIR__ . '/inc/top.php'; ?>
<div class="row g-3 mb-4">
<?php foreach ($counts as $label => [$n, $icon, $href]): ?>
  <div class="col-6 col-xl-3"><a href="<?= $href ?>" class="stat-card text-decoration-none text-dark"><i class="bi <?= $icon ?>"></i><div><strong><?= (int)$n ?></strong><span class="text-muted small"><?= e($label) ?></span></div></a></div>
<?php endforeach; ?>
</div>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card mb-4"><div class="card-header d-flex justify-content-between"><span><i class="bi bi-envelope"></i> Latest messages</span><a href="messages.php" class="small">All messages</a></div>
      <div class="list-group list-group-flush">
      <?php if (!$latest): ?><div class="list-group-item text-muted small py-4 text-center">No messages yet. Messages from the Contact page form appear here.</div><?php endif; ?>
      <?php foreach ($latest as $m): ?>
        <a href="messages.php?id=<?= (int)$m['id'] ?>" class="list-group-item list-group-item-action d-flex gap-3 align-items-center">
          <span class="badge <?= $m['is_read'] ? 'text-bg-light' : 'text-bg-warning' ?>"><?= $m['is_read'] ? 'read' : 'new' ?></span>
          <div class="flex-grow-1 min-w-0"><b><?= e($m['name']) ?></b> <span class="small text-muted">· <?= e($m['subject']) ?></span><div class="small text-muted text-truncate"><?= e(mb_strimwidth($m['message'], 0, 90, '…')) ?></div></div>
          <span class="small text-muted text-nowrap"><?= e(substr($m['created_at'], 0, 10)) ?></span>
        </a>
      <?php endforeach; ?>
      </div>
    </div>
    <div class="card"><div class="card-header"><i class="bi bi-files"></i> Website pages</div>
      <div class="list-group list-group-flush">
      <?php foreach (site_pages() as $k => [$label, $file, $icon]): ?>
        <div class="list-group-item d-flex align-items-center gap-3">
          <i class="bi <?= e($icon) ?>"></i>
          <div class="flex-grow-1"><b><?= e($label) ?></b><div class="small text-muted"><?= e(site_url($file)) ?></div></div>
          <a class="btn btn-sm btn-light" href="<?= $k === 'home' ? 'home.php' : 'page.php?p=' . e($k) ?>">Edit</a>
          <a class="btn btn-sm btn-outline-dark" target="_blank" href="../<?= e($file) ?>">Open</a>
        </div>
      <?php endforeach; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-4"><div class="card-header"><i class="bi bi-lightning"></i> Quick actions</div><div class="card-body d-grid gap-2">
      <a href="slide.php" class="btn btn-outline-dark text-start"><i class="bi bi-plus-circle"></i> Add a carousel banner</a>
      <a href="home.php" class="btn btn-outline-dark text-start"><i class="bi bi-pencil-square"></i> Edit home page sections</a>
      <a href="pages.php" class="btn btn-outline-dark text-start"><i class="bi bi-files"></i> Edit À propos, Services, Zone, Contact pages</a>
      <a href="settings.php" class="btn btn-outline-dark text-start"><i class="bi bi-telephone"></i> Change phone / email / logo</a>
      <a href="sitemap.php" class="btn btn-outline-dark text-start"><i class="bi bi-diagram-3"></i> Regenerate sitemap</a>
    </div></div>
    <div class="card"><div class="card-header"><i class="bi bi-search"></i> SEO status</div><div class="card-body small">
      <ul class="list-unstyled mb-0">
        <li class="mb-2"><i class="bi <?= file_exists(__DIR__ . '/../sitemap.xml') ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>"></i> sitemap.xml <?= e(setting('sitemap_generated') ? '(generated ' . setting('sitemap_generated') . ')' : '') ?></li>
        <li class="mb-2"><i class="bi <?= file_exists(__DIR__ . '/../robots.txt') ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>"></i> robots.txt</li>
        <li class="mb-2"><i class="bi <?= setting('google_verification') ? 'bi-check-circle-fill text-success' : 'bi-exclamation-circle-fill text-warning' ?>"></i> Google Search Console verification</li>
        <li><i class="bi <?= setting('ga_id') ? 'bi-check-circle-fill text-success' : 'bi-exclamation-circle-fill text-warning' ?>"></i> Google Analytics</li>
      </ul>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/inc/bottom.php';
