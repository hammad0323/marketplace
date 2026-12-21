<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
$fields = [
  'Business' => [
    'site_name' => 'Business name', 'owner_name' => 'Owner / driver name', 'tagline' => 'Slogan',
    'values_line' => 'Values line (e.g. Ponctuel • Sécuritaire • Fiable)', 'topbar_text' => 'Top bar text (design 2)',
  ],
  'Contact' => [
    'phone' => 'Phone (displayed)', 'phone_raw' => 'Phone for call/SMS links (+18195506240)', 'email' => 'Email',
    'address' => 'City / address', 'region' => 'Service area line', 'hours' => 'Opening hours',
    'booking_notice' => 'Booking notice (design 2 call card)',
  ],
  'Social & map' => [
    'facebook_url' => 'Facebook page URL', 'instagram_url' => 'Instagram URL',
    'map_embed' => 'Google Maps embed URL (src of the iframe)',
  ],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        foreach ($fields as $group) foreach ($group as $k => $_) save_setting($k, trim($_POST[$k] ?? ''));
        save_setting('footer_about', trim($_POST['footer_about'] ?? ''));
        save_setting('logo', image_from_form('logo', setting('logo')) ?: 'assets/img/logo-transparent.png');
        save_setting('favicon', image_from_form('favicon', setting('favicon')) ?: 'assets/img/favicon.png');
        flash('Settings saved.');
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); }
    redirect('settings.php');
}
$pageTitle = 'Site Settings';
require __DIR__ . '/inc/top.php'; ?>
<form method="post" enctype="multipart/form-data" class="row g-4"><?= csrf_field() ?>
<div class="col-xl-7">
<?php foreach ($fields as $g => $list): ?>
  <div class="card mb-4"><div class="card-header"><?= e($g) ?></div><div class="card-body row g-3">
    <?php foreach ($list as $k => $label): ?>
      <div class="<?= in_array($k, ['map_embed', 'booking_notice', 'region']) ? 'col-12' : 'col-md-6' ?>"><label class="form-label fw-semibold"><?= e($label) ?></label><input name="<?= $k ?>" value="<?= e(setting($k)) ?>" class="form-control"></div>
    <?php endforeach; ?>
  </div></div>
<?php endforeach; ?>
</div>
<div class="col-xl-5">
  <div class="card mb-4"><div class="card-header">Logo & favicon</div><div class="card-body">
    <?= image_field('logo', setting('logo'), 'Logo (transparent PNG works best)') ?>
    <?= image_field('favicon', setting('favicon'), 'Favicon (square, 64×64)') ?>
  </div></div>
  <div class="card mb-4"><div class="card-header">Footer</div><div class="card-body">
    <label class="form-label fw-semibold">Footer "about" text</label><textarea name="footer_about" rows="4" class="form-control"><?= e(setting('footer_about')) ?></textarea>
  </div></div>
  <button class="btn btn-gold btn-lg w-100"><i class="bi bi-check-lg"></i> Save settings</button>
</div>
</form>
<?php require __DIR__ . '/inc/bottom.php';
