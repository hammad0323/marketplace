<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/pages-map.php';
require_login();
$pageTitle = 'Pages';
require __DIR__ . '/inc/top.php'; ?>
<p class="text-muted">Every page of the website. Open a page to edit its banner, its SEO (Google title and description) and the blocks shown on it.</p>
<div class="row g-3">
<?php foreach (site_pages() as $key => [$label, $file, $icon, $blocks]): $seo = page_seo($key); ?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100"><div class="card-body d-flex flex-column">
      <div class="d-flex align-items-center gap-2 mb-2"><span class="icon-prev"><i class="bi <?= e($icon) ?>"></i></span><h5 class="mb-0"><?= e($label) ?></h5></div>
      <div class="small text-muted mb-2"><?= e(site_url($file)) ?></div>
      <div class="small mb-3 flex-grow-1"><b>Google title:</b> <?= e(($seo['meta_title'] ?? '') ?: '—') ?></div>
      <div class="d-flex gap-2">
        <a href="<?= $key === 'home' ? 'home.php' : 'page.php?p=' . e($key) ?>" class="btn btn-sm btn-dark"><i class="bi bi-pencil"></i> Edit page</a>
        <a href="../<?= e($file) ?>" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-eye"></i> View</a>
      </div>
    </div></div>
  </div>
<?php endforeach; ?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100 border-dashed"><div class="card-body">
      <div class="d-flex align-items-center gap-2 mb-2"><span class="icon-prev"><i class="bi bi-card-list"></i></span><h5 class="mb-0">Service pages</h5></div>
      <p class="small text-muted">Each service has its own page (for example <code>service.php?s=courses-locales</code>). Edit their text, icon and SEO in Services.</p>
      <a href="services.php" class="btn btn-sm btn-dark"><i class="bi bi-taxi-front"></i> Services</a>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/inc/bottom.php';
