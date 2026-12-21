<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $items = [];
    foreach ($_POST['label'] ?? [] as $k => $l) {
        $l = trim($l); if ($l === '') continue;
        $items[] = ['label' => $l, 'link' => trim($_POST['link'][$k] ?? '#') ?: '#'];
    }
    save_setting('menu_items', json_encode($items, JSON_UNESCAPED_UNICODE));
    save_setting('menu_disabled', isset($_POST['menu_disabled']) ? '1' : '0');
    flash('Menu saved.'); redirect('menu.php');
}
$pageTitle = 'Menu & Links';
$items = menu_items();
function menu_row(array $m): string { return '<div class="repeater-row"><div class="d-flex gap-2 flex-wrap"><input name="label[]" value="' . e($m['label'] ?? '') . '" class="form-control form-control-sm" style="max-width:220px" placeholder="Label"><input name="link[]" value="' . e($m['link'] ?? '#') . '" class="form-control form-control-sm flex-grow-1" style="min-width:200px" placeholder="# or about.php or https://..."><div class="btn-group btn-group-sm"><button type="button" class="btn btn-light" data-up><i class="bi bi-arrow-up"></i></button><button type="button" class="btn btn-light" data-down><i class="bi bi-arrow-down"></i></button><button type="button" class="btn btn-outline-danger" data-del><i class="bi bi-x-lg"></i></button></div></div></div>'; }
require __DIR__ . '/inc/top.php'; ?>
<form method="post" style="max-width:860px"><?= csrf_field() ?>
<div class="card mb-3"><div class="card-body">
  <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="menu_disabled" id="md" <?= menu_disabled() ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="md">Disable all menu & footer links (only the home page is online)</label></div>
  <p class="small text-muted mb-0 mt-1">While this is on, clicking a link shows "Page bientôt disponible". Call / text buttons always work. Turn it off once you add pages, and set each link below.</p>
</div></div>
<div class="card" data-repeater><div class="card-header d-flex justify-content-between align-items-center">Menu items (header & footer)<button type="button" class="btn btn-sm btn-dark" data-add><i class="bi bi-plus"></i> Add</button></div>
<div class="card-body"><div data-rows><?php foreach ($items as $m) echo menu_row($m); ?></div><template><?= menu_row(['link' => '#']) ?></template></div>
<div class="card-footer bg-white"><button class="btn btn-gold px-4">Save menu</button></div></div>
</form>
<?php require __DIR__ . '/inc/bottom.php';
