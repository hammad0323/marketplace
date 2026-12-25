<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    save_setting('sitemap_extra', trim($_POST['sitemap_extra'] ?? ''));
    settings_all(true);
    $n = write_sitemap(); write_robots();
    flash("Sitemap generated with $n URL(s).");
    redirect('sitemap.php');
}
$pageTitle = 'Sitemap Generator';
$file = __DIR__ . '/../sitemap.xml';
$xml = file_exists($file) ? file_get_contents($file) : '';
require __DIR__ . '/inc/top.php'; ?>
<div class="row g-4">
<div class="col-xl-5">
  <form method="post" class="card"><?= csrf_field() ?><div class="card-header"><i class="bi bi-diagram-3"></i> Generate sitemap.xml</div><div class="card-body">
    <p class="small text-muted">The home page (with the carousel images), the pages switched on in <a href="pages.php">Pages</a> and every visible service page are included.</p>
    <label class="form-label fw-semibold">Extra URLs (one per line, for pages added later)</label>
    <textarea name="sitemap_extra" rows="5" class="form-control font-monospace small" placeholder="services.php&#10;contact.php"><?= e(setting('sitemap_extra')) ?></textarea>
    <p class="small mt-3 mb-0">Last generated: <b><?= e(setting('sitemap_generated', 'never')) ?></b></p>
  </div><div class="card-footer bg-white d-flex gap-2 flex-wrap">
    <button class="btn btn-gold"><i class="bi bi-arrow-repeat"></i> Generate now</button>
    <a href="../sitemap.xml" target="_blank" class="btn btn-outline-dark">Open sitemap.xml</a>
    <a href="../robots.txt" target="_blank" class="btn btn-outline-dark">robots.txt</a>
  </div></form>
  <div class="card mt-4"><div class="card-header">Submit to Google</div><div class="card-body small">
    <ol class="mb-0"><li>Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a> and add your domain.</li>
    <li>Paste the verification code in <a href="seo.php">SEO</a>.</li>
    <li>In <b>Sitemaps</b>, submit: <code><?= e(site_url('sitemap.xml')) ?></code></li></ol>
  </div></div>
</div>
<div class="col-xl-7"><div class="card"><div class="card-header">Current sitemap.xml</div><div class="card-body"><pre class="small mb-0" style="white-space:pre-wrap;max-height:520px;overflow:auto"><?= e($xml ?: 'Not generated yet.') ?></pre></div></div></div>
</div>
<?php require __DIR__ . '/inc/bottom.php';
