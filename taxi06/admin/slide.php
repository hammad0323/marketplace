<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_login();
$id = (int)($_GET['id'] ?? 0);
$r = ['heading' => '', 'subheading' => '', 'tagline' => '', 'bg_image' => '', 'btn1_text' => 'Appeler maintenant', 'btn1_link' => 'tel:' . setting('phone_raw'), 'btn2_text' => '', 'btn2_link' => '#', 'text_align' => 'left', 'overlay' => 55, 'is_active' => 1];
if ($id) {
    $st = db()->prepare('SELECT * FROM slides WHERE id = ?'); $st->execute([$id]);
    $r = $st->fetch() ?: redirect('carousel.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $d = [
            'heading' => trim($_POST['heading'] ?? ''),
            'subheading' => trim($_POST['subheading'] ?? ''),
            'tagline' => trim($_POST['tagline'] ?? ''),
            'bg_image' => image_from_form('bg_image', $r['bg_image']),
            'btn1_text' => trim($_POST['btn1_text'] ?? ''), 'btn1_link' => trim($_POST['btn1_link'] ?? ''),
            'btn2_text' => trim($_POST['btn2_text'] ?? ''), 'btn2_link' => trim($_POST['btn2_link'] ?? ''),
            'text_align' => in_array($_POST['text_align'] ?? '', ['left', 'center', 'right']) ? $_POST['text_align'] : 'left',
            'overlay' => max(0, min(95, (int)($_POST['overlay'] ?? 55))),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($d['heading'] === '') throw new RuntimeException('The heading is required.');
        if ($id) {
            $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($d)));
            db()->prepare("UPDATE slides SET $sets WHERE id = :id")->execute($d + ['id' => $id]);
        } else {
            $d['sort_order'] = (int)db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM slides')->fetchColumn();
            $cols = implode(', ', array_keys($d)); $vals = ':' . implode(', :', array_keys($d));
            db()->prepare("INSERT INTO slides ($cols) VALUES ($vals)")->execute($d);
            $id = (int)db()->lastInsertId();
        }
        write_sitemap();
        flash('Banner saved.');
        redirect('slide.php?id=' . $id);
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
        $r = array_merge($r, $_POST);
    }
}
$pageTitle = $id ? 'Edit banner' : 'New banner';
require __DIR__ . '/inc/top.php'; ?>
<a href="carousel.php" class="btn btn-sm btn-light mb-3"><i class="bi bi-arrow-left"></i> All banners</a>
<form method="post" enctype="multipart/form-data" class="row g-4" id="slideForm">
<?= csrf_field() ?>
<div class="col-xl-6">
  <div class="card"><div class="card-header">Content</div><div class="card-body">
    <div class="mb-3"><label class="form-label fw-semibold">Small tagline (above heading)</label><input name="tagline" value="<?= e($r['tagline']) ?>" class="form-control" data-live="tg"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Heading *</label><input name="heading" value="<?= e($r['heading']) ?>" class="form-control form-control-lg" required data-live="h"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Sub heading</label><textarea name="subheading" rows="3" class="form-control" data-live="p"><?= e($r['subheading']) ?></textarea></div>
    <?= image_field('bg_image', $r['bg_image'], 'Background image (1920×1080 recommended)') ?>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label fw-semibold">Button 1 text</label><input name="btn1_text" value="<?= e($r['btn1_text']) ?>" class="form-control" data-live="b1"></div>
      <div class="col-md-6"><label class="form-label fw-semibold">Button 1 link</label><input name="btn1_link" value="<?= e($r['btn1_link']) ?>" class="form-control" placeholder="tel:+1..., sms:+1..., # or https://"></div>
      <div class="col-md-6"><label class="form-label fw-semibold">Button 2 text</label><input name="btn2_text" value="<?= e($r['btn2_text']) ?>" class="form-control" data-live="b2"></div>
      <div class="col-md-6"><label class="form-label fw-semibold">Button 2 link</label><input name="btn2_link" value="<?= e($r['btn2_link']) ?>" class="form-control"></div>
    </div>
    <div class="form-text mb-3">Tip: <code>tel:<?= e(setting('phone_raw')) ?></code> opens a phone call, <code>sms:<?= e(setting('phone_raw')) ?></code> opens a text message. <code>#</code> = disabled button.</div>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label fw-semibold">Text position</label>
        <select name="text_align" class="form-select" data-live="al"><?php foreach (['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'] as $k => $v): ?><option value="<?= $k ?>" <?= $r['text_align'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label fw-semibold">Dark overlay: <span id="ovv"><?= (int)$r['overlay'] ?></span>%</label><input type="range" name="overlay" min="0" max="95" value="<?= (int)$r['overlay'] ?>" class="form-range" data-live="ov"></div>
    </div>
    <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="is_active" id="act" <?= $r['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="act">Visible on website</label></div>
  </div>
  <div class="card-footer bg-white"><button class="btn btn-gold px-4"><i class="bi bi-check-lg"></i> Save banner</button></div></div>
</div>
<div class="col-xl-6">
  <div class="card position-sticky" style="top:80px"><div class="card-header">Live preview</div><div class="card-body">
    <div class="slide-preview" id="pv" style="background-image:url('<?= e(admin_media($r['bg_image'])) ?>')">
      <div class="ov" id="pvOv"></div>
      <div class="ct"><div class="tg" id="pvTg"></div><h3 id="pvH"></h3><p id="pvP"></p><span class="bt b1" id="pvB1"></span><span class="bt b2" id="pvB2"></span></div>
    </div>
    <p class="small text-muted mt-2 mb-0">The final look follows the colours and fonts of each design.</p>
  </div></div>
</div>
</form>
<script>
(function(){var f=document.getElementById('slideForm'),pv=document.getElementById('pv');
function v(n){return f.querySelector('[data-live="'+n+'"]');}
function up(){document.getElementById('pvTg').textContent=v('tg').value;document.getElementById('pvH').textContent=v('h').value||'Heading';
document.getElementById('pvP').textContent=v('p').value;var b1=document.getElementById('pvB1'),b2=document.getElementById('pvB2');
b1.textContent=v('b1').value;b1.style.display=v('b1').value?'':'none';b2.textContent=v('b2').value;b2.style.display=v('b2').value?'':'none';
pv.className='slide-preview al-'+v('al').value;document.getElementById('pvOv').style.opacity=v('ov').value/100;document.getElementById('ovv').textContent=v('ov').value;}
f.addEventListener('input',up);f.addEventListener('change',up);
f.addEventListener('imgchange',function(e){pv.style.backgroundImage=e.detail?"url('"+e.detail+"')":'';});up();})();
</script>
<?php require __DIR__ . '/inc/bottom.php';
