<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/pages-map.php';
require_login();
$key = (string)($_GET['p'] ?? '');
$pages = site_pages();
if (!isset($pages[$key]) || $key === 'home') redirect('pages.php');
[$label, $file, $icon, $blocks] = $pages[$key];
$p = page_seo($key);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $img = image_from_form('hero_image', $p['hero_image'] ?? '');
        $og  = image_from_form('og_image', $p['og_image'] ?? '');
        db()->prepare('UPDATE pages_seo SET hero_title=?, hero_sub=?, hero_image=?, meta_title=?, meta_desc=?, meta_keywords=?, og_image=?, in_sitemap=?, changefreq=?, priority=? WHERE page=?')
            ->execute([trim($_POST['hero_title'] ?? ''), trim($_POST['hero_sub'] ?? ''), $img,
                       trim($_POST['meta_title'] ?? ''), trim($_POST['meta_desc'] ?? ''), trim($_POST['meta_keywords'] ?? ''), $og,
                       isset($_POST['in_sitemap']) ? 1 : 0,
                       in_array($_POST['changefreq'] ?? '', ['daily','weekly','monthly','yearly'], true) ? $_POST['changefreq'] : 'monthly',
                       number_format(max(0, min(1, (float)($_POST['priority'] ?? 0.8))), 1), $key]);
        write_sitemap();
        flash('Page saved. Sitemap updated.');
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); }
    redirect('page.php?p=' . $key);
}
$names = ['services_list' => ['Services list', 'services.php'], 'carousel' => ['Carousel', 'carousel.php']];
$rows = [];
foreach ($blocks as $b) {
    if (isset($names[$b])) { $rows[] = ['label' => $names[$b][0], 'url' => $names[$b][1], 'title' => 'Managed in its own screen', 'active' => 1, 'shared' => []]; continue; }
    $st = db()->prepare('SELECT * FROM sections WHERE skey = ?'); $st->execute([$b]);
    if ($r = $st->fetch()) $rows[] = ['label' => $r['label'], 'url' => 'section.php?id=' . $r['id'] . '&back=' . urlencode('page.php?p=' . $key), 'title' => $r['title'], 'active' => $r['is_active'], 'shared' => array_diff(shared_block_pages($b), [$label])];
}
$pageTitle = 'Page: ' . $label;
require __DIR__ . '/inc/top.php'; ?>
<div class="d-flex gap-2 mb-3"><a href="pages.php" class="btn btn-sm btn-light"><i class="bi bi-arrow-left"></i> All pages</a><a href="../<?= e($file) ?>" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-eye"></i> View page</a></div>
<form method="post" enctype="multipart/form-data" class="row g-4"><?= csrf_field() ?>
<div class="col-xl-7">
  <div class="card mb-4"><div class="card-header"><i class="bi bi-image"></i> Page banner</div><div class="card-body">
    <div class="mb-3"><label class="form-label fw-semibold">Banner title (H1)</label><input name="hero_title" value="<?= e($p['hero_title'] ?? '') ?>" class="form-control form-control-lg"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Banner text</label><input name="hero_sub" value="<?= e($p['hero_sub'] ?? '') ?>" class="form-control"></div>
    <?= image_field('hero_image', $p['hero_image'] ?? '', 'Banner background image (1920×800)') ?>
  </div></div>
  <div class="card"><div class="card-header"><i class="bi bi-layers"></i> Blocks on this page (in order)</div><div class="table-responsive"><table class="table mb-0">
    <?php foreach ($rows as $i => $r): ?>
    <tr><td style="width:40px"><?= $i + 1 ?></td><td><b><?= e($r['label']) ?></b><div class="small text-muted"><?= e($r['title'] ?: '—') ?><?php if ($r['shared']): ?> · also on <?= e(implode(', ', $r['shared'])) ?><?php endif; ?></div></td>
    <td><?= $r['active'] ? '<span class="badge text-bg-success">Visible</span>' : '<span class="badge text-bg-secondary">Hidden</span>' ?></td>
    <td class="text-end"><a href="<?= e($r['url']) ?>" class="btn btn-sm btn-dark"><i class="bi bi-pencil"></i> Edit</a></td></tr>
    <?php endforeach; ?>
  </table></div></div>
</div>
<div class="col-xl-5">
  <div class="card mb-4"><div class="card-header"><i class="bi bi-search"></i> SEO</div><div class="card-body">
    <div class="mb-3"><label class="form-label fw-semibold">Google title</label><input name="meta_title" id="mt" value="<?= e($p['meta_title'] ?? '') ?>" class="form-control" data-count-max="60"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Google description</label><textarea name="meta_desc" id="md" rows="3" class="form-control" data-count-max="160"><?= e($p['meta_desc'] ?? '') ?></textarea></div>
    <div class="mb-3"><label class="form-label fw-semibold">Keywords</label><input name="meta_keywords" value="<?= e($p['meta_keywords'] ?? '') ?>" class="form-control"></div>
    <div class="serp mb-3"><div class="u"><?= e(site_url($file)) ?></div><div class="t" id="st"></div><div class="d" id="sd"></div></div>
    <?= image_field('og_image', $p['og_image'] ?? '', 'Social share image (empty = site default)') ?>
    <div class="row g-3">
      <div class="col-6"><label class="form-label fw-semibold">Change frequency</label><select name="changefreq" class="form-select"><?php foreach (['daily','weekly','monthly','yearly'] as $c): ?><option <?= ($p['changefreq'] ?? '') === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
      <div class="col-6"><label class="form-label fw-semibold">Priority</label><input name="priority" value="<?= e($p['priority'] ?? '0.8') ?>" class="form-control"></div>
    </div>
    <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="in_sitemap" id="ism" <?= ($p['in_sitemap'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label" for="ism">Include in sitemap.xml</label></div>
  </div></div>
  <button class="btn btn-gold btn-lg w-100"><i class="bi bi-check-lg"></i> Save page</button>
</div>
</form>
<script>(function(){var t=document.getElementById('mt'),d=document.getElementById('md');function u(){document.getElementById('st').textContent=t.value;document.getElementById('sd').textContent=d.value;}t.oninput=d.oninput=u;u();})();</script>
<?php require __DIR__ . '/inc/bottom.php';
