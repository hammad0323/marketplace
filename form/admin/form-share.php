<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
$form = get_form((int) get('id'));
if (!$form) {
    flash('error', 'Form not found.');
    redirect('admin/forms.php');
}
$pageTitle = 'Share: ' . $form['title'];
$activeNav = 'qr';
$link = form_public_url($form);
$embedUrl = form_public_url($form, true);
require __DIR__ . '/_header.php';
?>
<?php if ($form['status'] !== 'active'): ?><div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i>This form is <b>inactive</b>. Visitors will see "not found" until you activate it in <a href="<?= e(url('admin/form-settings.php?id=' . $form['id'])) ?>">Settings</a>.</div><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-5">
    <div class="card card-soft h-100">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-qr-code me-1"></i>QR code</div>
      <div class="card-body text-center">
        <div id="qrBox" class="qr-box mx-auto mb-3" data-url="<?= e($link) ?>"></div>
        <div class="mb-3"><label class="form-label small mb-1">Download size</label>
          <select class="form-select form-select-sm d-inline-block w-auto" id="qrSize"><option value="512">512 px</option><option value="1024" selected>1024 px</option><option value="2048">2048 px</option></select></div>
        <div class="d-flex flex-wrap gap-2 justify-content-center">
          <button class="btn btn-sm btn-primary" id="qrPng"><i class="bi bi-download me-1"></i>PNG</button>
          <button class="btn btn-sm btn-outline-primary" id="qrSvg"><i class="bi bi-filetype-svg me-1"></i>SVG</button>
          <button class="btn btn-sm btn-light" id="qrPrint"><i class="bi bi-printer me-1"></i>Print</button>
          <button class="btn btn-sm btn-light" data-copy="<?= e($link) ?>"><i class="bi bi-link-45deg me-1"></i>Copy link</button>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-link-45deg me-1"></i>Direct form link</div>
      <div class="card-body">
        <div class="input-group"><input class="form-control" readonly value="<?= e($link) ?>" id="shareLink"><button class="btn btn-outline-primary" data-copy="<?= e($link) ?>"><i class="bi bi-clipboard"></i> Copy</button><a class="btn btn-light" href="<?= e($link) ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i></a></div>
        <div class="form-text">Fallback link (works without URL rewriting): <code><?= e(url('public.php?slug=' . $form['slug'])) ?></code></div>
      </div>
    </div>
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold d-flex align-items-center"><i class="bi bi-wordpress me-1"></i>WordPress / website embed (iframe)
        <div class="ms-auto d-flex align-items-center gap-1 small fw-normal">Height <input type="number" class="form-control form-control-sm" id="embedHeight" value="1200" style="width:90px"> px</div></div>
      <div class="card-body">
        <textarea class="form-control font-monospace small mb-2" rows="7" readonly id="iframeCode"></textarea>
        <button class="btn btn-sm btn-primary" data-copy-target="#iframeCode"><i class="bi bi-clipboard me-1"></i>Copy iframe code</button>
        <div class="form-text mt-2">In WordPress add a <b>Custom HTML</b> block (Gutenberg) or Elementor <b>HTML</b> widget and paste the code. No plugin needed. The included script makes the iframe grow automatically with the form.</div>
      </div>
    </div>
    <div class="card card-soft">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-code-slash me-1"></i>JavaScript embed (auto-height)</div>
      <div class="card-body">
        <textarea class="form-control font-monospace small mb-2" rows="2" readonly id="jsCode"><?= e('<script src="' . url('embed.js') . '" data-form="' . $form['slug'] . '" data-height="1200"></script>') ?></textarea>
        <button class="btn btn-sm btn-outline-primary" data-copy-target="#jsCode"><i class="bi bi-clipboard me-1"></i>Copy script</button>
      </div>
    </div>
  </div>
</div>
<?php
$iframeTpl = json_encode([
    'url'  => $embedUrl,
    'js'   => url('embed.js'),
    'slug' => $form['slug'],
    'name' => $form['title'],
], JSON_UNESCAPED_SLASHES);
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script><script>
$(function(){
  var E = ' . $iframeTpl . ';
  function code(){ var h = parseInt($("#embedHeight").val(),10)||1200;
    return "<iframe\n  src=\"" + E.url + "\"\n  title=\"" + E.name.replace(/"/g,"&quot;") + "\"\n  width=\"100%\"\n  height=\"" + h + "\"\n  frameborder=\"0\"\n  scrolling=\"no\"\n  style=\"border:0;width:100%;max-width:100%;display:block;\"\n></iframe>\n<script src=\"" + E.js + "\"></scr" + "ipt>"; }
  function refresh(){ $("#iframeCode").val(code()); $("#jsCode").val("<script src=\"" + E.js + "\" data-form=\"" + E.slug + "\" data-height=\"" + ($("#embedHeight").val()||1200) + "\"></scr" + "ipt>"); }
  $("#embedHeight").on("input", refresh); refresh();
  var url = $("#qrBox").data("url");
  $("#qrBox").html(FB.qrSvg(url));
  $("#qrPng").on("click", function(){ FB.qrDownloadPng(url, parseInt($("#qrSize").val(),10), E.slug + "-qr.png"); });
  $("#qrSvg").on("click", function(){ FB.download(new Blob([FB.qrSvg(url)], {type:"image/svg+xml"}), E.slug + "-qr.svg"); });
  $("#qrPrint").on("click", function(){ FB.qrPrint(url, E.name); });
});</script>';
require __DIR__ . '/_footer.php';
