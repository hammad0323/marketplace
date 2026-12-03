<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
$form = get_form((int) get('id'));
if (!$form) {
    flash('error', 'Form not found.');
    redirect('admin/forms.php');
}
$pageTitle = 'Builder: ' . $form['title'];
$activeNav = 'builder';
$tree = load_form_fields($form['id']);
$types = field_types();
$groups = [];
foreach ($types as $k => $t) {
    $groups[$t['group']][$k] = $t;
}
$extraHead = '<style>.content{padding-bottom:0}</style>';
require __DIR__ . '/_header.php';
?>
<div class="builder-toolbar card card-soft mb-3">
  <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
    <div class="me-auto min-w-0">
      <div class="fw-semibold text-truncate"><?= e($form['title']) ?> <span class="badge <?= $form['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?> ms-1"><?= e(ucfirst($form['status'])) ?></span></div>
      <div class="small text-muted">Drag fields from the left, click a field to edit it. Set field width to 50% to place two fields in one row.</div>
    </div>
    <a class="btn btn-sm btn-light" href="<?= e(url('admin/form-settings.php?id=' . $form['id'])) ?>"><i class="bi bi-sliders me-1"></i>Settings &amp; Design</a>
    <a class="btn btn-sm btn-light" href="<?= e(url('admin/form-share.php?id=' . $form['id'])) ?>"><i class="bi bi-share me-1"></i>Share</a>
    <a class="btn btn-sm btn-light" href="<?= e(url('public.php?slug=' . $form['slug'] . '&preview=1')) ?>" target="_blank" id="btnPreview"><i class="bi bi-eye me-1"></i>Preview</a>
    <button class="btn btn-sm btn-primary" id="btnSave"><i class="bi bi-check2-circle me-1"></i>Save form</button>
  </div>
</div>

<div class="builder">
  <aside class="builder-palette card card-soft" id="bPalette">
    <div class="card-body">
      <input class="form-control form-control-sm mb-3" id="paletteSearch" placeholder="Search fields...">
      <?php foreach ($groups as $g => $items): ?>
        <div class="palette-group-title"><?= e($g) ?></div>
        <div class="palette-list">
          <?php foreach ($items as $k => $t): ?>
            <div class="palette-item" data-type="<?= e($k) ?>" title="Drag or click to add"><i class="bi <?= e($t['icon']) ?>"></i><span><?= e($t['label']) ?></span></div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </aside>

  <section class="builder-canvas-wrap card card-soft">
    <div class="card-body">
      <div class="bf-list bf-root" id="bCanvas"></div>
      <div class="bf-empty" id="bEmpty"><i class="bi bi-arrow-left-right fs-2 d-block mb-2"></i>Drag fields here or click a field type on the left to start building.</div>
    </div>
  </section>

  <aside class="builder-settings card card-soft">
    <div class="card-header bg-transparent d-flex align-items-center"><span class="fw-semibold" id="settingsTitle">Field settings</span></div>
    <div class="card-body" id="bSettings"><div class="text-muted small text-center py-5"><i class="bi bi-hand-index fs-3 d-block mb-2"></i>Select a field to configure it.</div></div>
  </aside>
</div>
<?php
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>'
    . '<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js" referrerpolicy="origin"></script>'
    . '<script>window.FB_BUILDER = ' . json_encode([
        'formId'  => (int) $form['id'],
        'fields'  => $tree,
        'types'   => $types,
        'saveUrl' => url('admin/ajax.php'),
        'pools'   => array_map(function ($p) { return ['id' => (int) $p['id'], 'name' => $p['name'], 'range' => $p['first_no'] ? $p['first_no'] . '–' . $p['last_no'] : 'empty']; }, ticket_pools()),
        'ticketsUrl' => url('admin/tickets.php'),
        'paymentUrl' => url('admin/form-settings.php?id=' . $form['id'] . '&tab=payment'),
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
    . '<script src="' . e(asset('js/builder.js')) . '"></script>';
require __DIR__ . '/_footer.php';
