<?php
require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/pages-map.php';
require_login();
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM sections WHERE id = ?'); $st->execute([$id]);
$s = $st->fetch();
if (!$s) redirect('home.php');

// which fields each section uses
$cfg = [
  'about'        => ['body' => 'Text (blank line = new paragraph)', 'image' => 'Image', 'btn' => true, 'items' => 'Check-list points', 'item_text' => false],
  'services'     => ['body' => 'Intro text', 'btn' => true, 'note' => 'The service cards themselves are managed in <a href="services.php">Services</a>.'],
  'why'          => ['body' => 'Intro text', 'image' => 'Background image', 'items' => 'Feature boxes', 'item_text' => true],
  'stats'        => ['items' => 'Counters (Title = number like 24/7 or 10+, Text = label)', 'item_text' => true, 'no_title' => true],
  'steps'        => ['body' => 'Intro text', 'items' => 'Steps', 'item_text' => true],
  'area'         => ['body' => 'Text', 'image' => 'Image (used when no map is set in Settings)', 'btn' => true, 'items' => 'Cities / places served', 'item_text' => false],
  'testimonials' => ['body' => 'Intro text', 'note' => 'The reviews are managed in <a href="testimonials.php">Testimonials</a>.'],
  'cta'          => ['body' => 'Text', 'image' => 'Background image', 'btn' => true],
  'booking'      => ['body' => 'Text next to the form', 'image' => 'Background image (very faint)', 'items' => 'Points next to the form', 'item_text' => true, 'note' => 'The form opens the customer\'s text-message app with the ride details, ready to send to the phone number in Site Settings.'],
  'faq'          => ['body' => 'Intro text', 'items' => 'Questions (Title = question, Text = answer)', 'item_text' => true, 'note' => 'The questions are also added as FAQ structured data for Google.'],
  'p_about_story'    => ['body' => 'Text (blank line = new paragraph)', 'image' => 'Image', 'btn' => true, 'items' => 'Check-list points', 'item_text' => false],
  'p_about_values'   => ['body' => 'Intro text', 'items' => 'Value cards', 'item_text' => true],
  'p_services_intro' => ['body' => 'Intro text', 'note' => 'The services themselves (title, icon, full text, SEO) are managed in <a href="services.php">Services</a>. Each service has its own page.'],
  'p_area_trips'     => ['body' => 'Intro text', 'btn' => true, 'items' => 'Destinations (Title = city, Text = short description)', 'item_text' => true],
  'p_contact_info'   => ['body' => 'Intro text', 'note' => 'The phone, text, e-mail and Facebook cards use the details in <a href="settings.php">Site Settings</a>.'],
  'p_contact_form'   => ['body' => 'Text next to the form', 'note' => 'Messages sent with this form appear in <a href="messages.php">Messages</a> and are e-mailed to the address in Site Settings.'],
][$s['skey']] ?? ['body' => 'Text', 'image' => 'Image', 'btn' => true, 'items' => 'Items', 'item_text' => true];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $items = [];
        foreach ($_POST['it_title'] ?? [] as $k => $t) {
            $t = trim($t);
            if ($t === '') continue;
            $items[] = ['icon' => preg_replace('/[^a-z0-9-]/', '', $_POST['it_icon'][$k] ?? ''), 'title' => $t, 'text' => trim($_POST['it_text'][$k] ?? '')];
        }
        $d = [
            'title' => trim($_POST['title'] ?? ''), 'subtitle' => trim($_POST['subtitle'] ?? ''),
            'body' => trim($_POST['body'] ?? ''),
            'image' => isset($cfg['image']) ? image_from_form('image', $s['image']) : $s['image'],
            'btn_text' => trim($_POST['btn_text'] ?? ''), 'btn_link' => trim($_POST['btn_link'] ?? ''),
            'items' => json_encode($items, JSON_UNESCAPED_UNICODE),
            'is_active' => isset($_POST['is_active']) ? 1 : 0, 'id' => $id,
        ];
        db()->prepare('UPDATE sections SET title=:title, subtitle=:subtitle, body=:body, image=:image, btn_text=:btn_text, btn_link=:btn_link, items=:items, is_active=:is_active WHERE id=:id')->execute($d);
        flash('Section saved.');
        redirect('section.php?id=' . $id . (isset($_GET['back']) ? '&back=' . urlencode($_GET['back']) : ''));
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); redirect('section.php?id=' . $id); }
}
$items = json_decode($s['items'] ?: '[]', true) ?: [];
$pageTitle = 'Edit section: ' . $s['label'];
$back = preg_match('~^page\.php\?p=[a-z-]+$~', $_GET['back'] ?? '') ? $_GET['back'] : (strpos($s['skey'], 'p_') === 0 || in_array($s['skey'], ['booking', 'faq'], true) ? 'pages.php' : 'home.php');
$usedOn = shared_block_pages($s['skey']);

function item_row(array $it, bool $withText): string {
    ob_start(); ?>
    <div class="repeater-row">
      <div class="d-flex gap-2 align-items-start flex-wrap">
        <div class="icon-prev" data-icon-prev><i class="bi <?= e($it['icon'] ?? '') ?>"></i></div>
        <input name="it_icon[]" value="<?= e($it['icon'] ?? 'bi-check2-circle') ?>" class="form-control form-control-sm" style="max-width:190px" list="biList" placeholder="bi-icon-name" data-icon-input>
        <input name="it_title[]" value="<?= e($it['title'] ?? '') ?>" class="form-control form-control-sm flex-grow-1" style="min-width:180px" placeholder="Title">
        <div class="btn-group btn-group-sm"><button type="button" class="btn btn-light" data-up><i class="bi bi-arrow-up"></i></button><button type="button" class="btn btn-light" data-down><i class="bi bi-arrow-down"></i></button><button type="button" class="btn btn-outline-danger" data-del><i class="bi bi-x-lg"></i></button></div>
      </div>
      <?php if ($withText): ?><textarea name="it_text[]" rows="2" class="form-control form-control-sm mt-2" placeholder="Text"><?= e($it['text'] ?? '') ?></textarea><?php else: ?><input type="hidden" name="it_text[]" value=""><?php endif; ?>
    </div>
    <?php return ob_get_clean();
}
require __DIR__ . '/inc/top.php'; ?>
<a href="<?= e($back) ?>" class="btn btn-sm btn-light mb-3"><i class="bi bi-arrow-left"></i> Back</a>
<?php if (count($usedOn) > 1): ?><div class="alert alert-warning py-2 small"><i class="bi bi-files"></i> This block is shown on several pages: <b><?= e(implode(', ', $usedOn)) ?></b>. Changes apply to all of them.</div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="row g-4">
<?= csrf_field() ?>
<div class="col-xl-7">
  <div class="card"><div class="card-header">Content</div><div class="card-body">
    <?php if (!empty($cfg['note'])): ?><div class="alert alert-info py-2 small"><?= $cfg['note'] ?></div><?php endif; ?>
    <?php if (empty($cfg['no_title'])): ?>
    <div class="mb-3"><label class="form-label fw-semibold">Small label (eyebrow)</label><input name="subtitle" value="<?= e($s['subtitle']) ?>" class="form-control"></div>
    <div class="mb-3"><label class="form-label fw-semibold">Title</label><input name="title" value="<?= e($s['title']) ?>" class="form-control form-control-lg"></div>
    <?php endif; ?>
    <?php if (!empty($cfg['body'])): ?><div class="mb-3"><label class="form-label fw-semibold"><?= e($cfg['body']) ?></label><textarea name="body" rows="6" class="form-control"><?= e($s['body']) ?></textarea></div><?php endif; ?>
    <?php if (!empty($cfg['btn'])): ?>
    <div class="row g-3 mb-3">
      <div class="col-md-6"><label class="form-label fw-semibold">Button text</label><input name="btn_text" value="<?= e($s['btn_text']) ?>" class="form-control"></div>
      <div class="col-md-6"><label class="form-label fw-semibold">Button link</label><input name="btn_link" value="<?= e($s['btn_link']) ?>" class="form-control" placeholder="contact.php, services.php, tel:, sms:, https://"></div>
    </div>
    <?php endif; ?>
    <?php if (!empty($cfg['image'])) echo image_field('image', $s['image'], $cfg['image']); ?>
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" id="act" <?= $s['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="act">Show this section</label></div>
  </div></div>
</div>
<div class="col-xl-5">
  <?php if (!empty($cfg['items'])): ?>
  <div class="card" data-repeater><div class="card-header d-flex justify-content-between align-items-center"><span><?= e($cfg['items']) ?></span><button type="button" class="btn btn-sm btn-dark" data-add><i class="bi bi-plus"></i> Add</button></div>
    <div class="card-body"><div data-rows><?php foreach ($items as $it) echo item_row($it, !empty($cfg['item_text'])); ?></div>
      <template><?= item_row(['icon' => 'bi-check2-circle'], !empty($cfg['item_text'])) ?></template>
      <p class="small text-muted mb-0">Icons: type a <a href="https://icons.getbootstrap.com/" target="_blank" rel="noopener">Bootstrap Icons</a> name, e.g. <code>bi-taxi-front</code>. Empty titles are removed when saving.</p>
    </div></div>
  <?php endif; ?>
  <div class="d-grid mt-3"><button class="btn btn-gold btn-lg"><i class="bi bi-check-lg"></i> Save section</button></div>
  <a href="../<?= e(($p = array_values(array_filter(site_pages(), fn($pg) => in_array($s['skey'], $pg[3], true)))) ? $p[0][1] : '') ?>" target="_blank" class="btn btn-outline-dark w-100 mt-2"><i class="bi bi-eye"></i> View on the website</a>
</div>
</form>
<datalist id="biList"><?php foreach (bi_icons() as $i) echo '<option value="' . $i . '">'; ?></datalist>
<?php require __DIR__ . '/inc/bottom.php';
