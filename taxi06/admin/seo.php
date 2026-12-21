<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $og = image_from_form('og_image', page_seo('home')['og_image'] ?? '');
        db()->prepare("UPDATE pages_seo SET meta_title=?, meta_desc=?, meta_keywords=?, og_image=?, changefreq=?, priority=? WHERE page='home'")
            ->execute([trim($_POST['meta_title'] ?? ''), trim($_POST['meta_desc'] ?? ''), trim($_POST['meta_keywords'] ?? ''), $og,
                       in_array($_POST['changefreq'] ?? '', ['always','hourly','daily','weekly','monthly','yearly','never']) ? $_POST['changefreq'] : 'weekly',
                       number_format(max(0, min(1, (float)($_POST['priority'] ?? 1))), 1)]);
        foreach (['seo_default_title', 'seo_default_desc', 'seo_keywords', 'google_verification', 'ga_id', 'price_range'] as $k) save_setting($k, trim($_POST[$k] ?? ''));
        save_setting('og_image', $og ?: setting('og_image'));
        $robots = str_replace("\r\n", "\n", trim($_POST['robots_txt'] ?? ''));
        save_setting('robots_txt', $robots === trim(default_robots()) ? '' : $robots);
        settings_all(true);
        write_robots(); write_sitemap();
        flash('SEO settings saved. robots.txt and sitemap.xml updated.');
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); }
    redirect('seo.php');
}
$p = page_seo('home');
$pageTitle = 'SEO';
require __DIR__ . '/inc/top.php'; ?>
<form method="post" enctype="multipart/form-data" class="row g-4"><?= csrf_field() ?>
<div class="col-xl-7">
  <div class="card mb-4"><div class="card-header"><i class="bi bi-house"></i> Home page meta tags</div><div class="card-body">
    <div class="mb-3"><label class="form-label fw-semibold">Meta title</label><input name="meta_title" id="mt" value="<?= e($p['meta_title'] ?? '') ?>" class="form-control" data-count-max="60"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Meta description</label><textarea name="meta_desc" id="md" rows="3" class="form-control" data-count-max="160"><?= e($p['meta_desc'] ?? '') ?></textarea></div>
    <div class="mb-3"><label class="form-label fw-semibold">Keywords (comma separated)</label><input name="meta_keywords" value="<?= e($p['meta_keywords'] ?? '') ?>" class="form-control"></div>
    <?= image_field('og_image', $p['og_image'] ?? setting('og_image'), 'Social share image (Facebook / WhatsApp, 1200×630)') ?>
    <div class="row g-3"><div class="col-6"><label class="form-label fw-semibold">Sitemap change frequency</label><select name="changefreq" class="form-select"><?php foreach (['daily','weekly','monthly','yearly'] as $c): ?><option <?= ($p['changefreq'] ?? '') === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label fw-semibold">Sitemap priority</label><input name="priority" value="<?= e($p['priority'] ?? '1.0') ?>" class="form-control"></div></div>
  </div></div>
  <div class="card mb-4"><div class="card-header"><i class="bi bi-globe"></i> Defaults (used for future pages)</div><div class="card-body">
    <div class="mb-3"><label class="form-label fw-semibold">Default title</label><input name="seo_default_title" value="<?= e(setting('seo_default_title')) ?>" class="form-control" data-count-max="60"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Default description</label><textarea name="seo_default_desc" rows="2" class="form-control" data-count-max="160"><?= e(setting('seo_default_desc')) ?></textarea></div>
    <div class="mb-0"><label class="form-label fw-semibold">Default keywords</label><input name="seo_keywords" value="<?= e(setting('seo_keywords')) ?>" class="form-control"></div>
  </div></div>
</div>
<div class="col-xl-5">
  <div class="card mb-4"><div class="card-header">Google preview</div><div class="card-body">
    <div class="serp"><div class="u"><?= e(site_url('')) ?></div><div class="t" id="st"></div><div class="d" id="sd"></div></div>
  </div></div>
  <div class="card mb-4"><div class="card-header"><i class="bi bi-google"></i> Google tools</div><div class="card-body">
    <div class="mb-3"><label class="form-label fw-semibold">Search Console verification code</label><input name="google_verification" value="<?= e(setting('google_verification')) ?>" class="form-control" placeholder="content value of the meta tag"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Google Analytics 4 ID</label><input name="ga_id" value="<?= e(setting('ga_id')) ?>" class="form-control" placeholder="G-XXXXXXXXXX"></div>
    <div><label class="form-label fw-semibold">Price range (schema.org)</label><input name="price_range" value="<?= e(setting('price_range')) ?>" class="form-control"></div>
    <p class="small text-muted mt-2 mb-0">The home page already contains <b>TaxiService / LocalBusiness</b> structured data (JSON-LD), Open Graph and Twitter tags, a canonical URL and geo tags.</p>
  </div></div>
  <div class="card mb-4"><div class="card-header">robots.txt</div><div class="card-body">
    <textarea name="robots_txt" rows="8" class="form-control font-monospace small"><?= e(setting('robots_txt') ?: default_robots()) ?></textarea>
  </div></div>
  <button class="btn btn-gold btn-lg w-100"><i class="bi bi-check-lg"></i> Save SEO</button>
</div>
</form>
<script>(function(){var t=document.getElementById('mt'),d=document.getElementById('md');function u(){document.getElementById('st').textContent=t.value;document.getElementById('sd').textContent=d.value;}t.oninput=d.oninput=u;u();})();</script>
<?php require __DIR__ . '/inc/bottom.php';
