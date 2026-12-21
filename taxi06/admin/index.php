<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
$pageTitle = 'Dashboard';
$counts = [
    'Slides' => [db()->query('SELECT COUNT(*) FROM slides WHERE is_active=1')->fetchColumn(), 'bi-images', 'carousel.php'],
    'Active sections' => [db()->query('SELECT COUNT(*) FROM sections WHERE is_active=1')->fetchColumn(), 'bi-layout-text-window', 'home.php'],
    'Services' => [db()->query('SELECT COUNT(*) FROM services WHERE is_active=1')->fetchColumn(), 'bi-taxi-front', 'services.php'],
    'Testimonials' => [db()->query('SELECT COUNT(*) FROM testimonials WHERE is_active=1')->fetchColumn(), 'bi-chat-quote', 'testimonials.php'],
];
$active = (int)setting('active_design', 1);
require __DIR__ . '/inc/top.php'; ?>
<div class="row g-3 mb-4">
<?php foreach ($counts as $label => [$n, $icon, $href]): ?>
  <div class="col-6 col-xl-3"><a href="<?= $href ?>" class="stat-card text-decoration-none text-dark"><i class="bi <?= $icon ?>"></i><div><strong><?= (int)$n ?></strong><span class="text-muted small"><?= e($label) ?></span></div></a></div>
<?php endforeach; ?>
</div>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header"><i class="bi bi-palette"></i> Home page designs</div><div class="card-body">
      <p class="text-muted">The main page <code>index.php</code> shows <b>Design <?= $active ?> (<?= e(designs()[$active]['name']) ?>)</b>. Each design also has its own link:</p>
      <div class="list-group">
      <?php foreach (designs() as $n => $d): ?>
        <div class="list-group-item d-flex align-items-center gap-3">
          <span class="badge <?= $n === $active ? 'text-bg-warning' : 'text-bg-secondary' ?>">D<?= $n ?></span>
          <div class="flex-grow-1"><b><?= e($d['name']) ?></b><div class="small text-muted"><?= e(site_url('index' . $n . '.php')) ?></div></div>
          <a class="btn btn-sm btn-outline-dark" target="_blank" href="../index<?= $n ?>.php">Open</a>
        </div>
      <?php endforeach; ?>
      </div>
      <a href="designs.php" class="btn btn-gold mt-3">Choose main design</a>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-4"><div class="card-header"><i class="bi bi-lightning"></i> Quick actions</div><div class="card-body d-grid gap-2">
      <a href="slide.php" class="btn btn-outline-dark text-start"><i class="bi bi-plus-circle"></i> Add a carousel banner</a>
      <a href="home.php" class="btn btn-outline-dark text-start"><i class="bi bi-pencil-square"></i> Edit home page sections</a>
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
