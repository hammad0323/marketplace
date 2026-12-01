<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'QR Codes & Embed';
$activeNav = 'qr';
require_admin();
$forms = db_all('SELECT * FROM forms ORDER BY id');
require __DIR__ . '/_header.php';
?>
<p class="text-muted">Every form has its own link, QR code and WordPress embed code. Click <b>Manage</b> for downloads (PNG / SVG / print) and embed options.</p>
<div class="row g-3">
<?php foreach ($forms as $f): $link = form_public_url($f); ?>
  <div class="col-sm-6 col-lg-4 col-xl-3">
    <div class="card card-soft h-100 text-center">
      <div class="card-body">
        <div class="qr-box qr-sm mx-auto mb-2" data-qr="<?= e($link) ?>"></div>
        <h3 class="h6 fw-semibold mb-1 text-truncate"><?= e($f['title']) ?></h3>
        <span class="badge <?= $f['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?> mb-2"><?= e(ucfirst($f['status'])) ?></span>
        <div class="small text-muted text-truncate mb-3"><?= e($link) ?></div>
        <div class="d-flex gap-1 justify-content-center flex-wrap">
          <a class="btn btn-sm btn-primary" href="<?= e(url('admin/form-share.php?id=' . $f['id'])) ?>">Manage</a>
          <button class="btn btn-sm btn-light" data-copy="<?= e($link) ?>" title="Copy link"><i class="bi bi-clipboard"></i></button>
          <button class="btn btn-sm btn-light js-png" data-url="<?= e($link) ?>" data-name="<?= e($f['slug']) ?>" title="Download PNG"><i class="bi bi-download"></i></button>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script><script>
$(function(){ $("[data-qr]").each(function(){ $(this).html(FB.qrSvg($(this).data("qr"))); });
  $(".js-png").on("click", function(){ FB.qrDownloadPng($(this).data("url"), 1024, $(this).data("name") + "-qr.png"); }); });</script>';
require __DIR__ . '/_footer.php';
