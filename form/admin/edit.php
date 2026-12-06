<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
$sub = load_submission((int) get('id'));
if (!$sub) {
    flash('error', 'Submission not found.');
    redirect('admin/entries.php');
}
$form = get_form($sub['form_id']);
$tree = load_form_fields($form['id']);
$existing = submission_existing_map($sub);
$GLOBALS['FB_FS'] = form_settings($form);
$errors = [];

if (is_post()) {
    csrf_check();
    $parsed = process_submission_input($form, $tree, $existing);
    if (!$parsed['errors']) {
        $res = save_submission($form, $parsed, $sub['id'], 'admin');
        if ($res['ok']) {
            if (in_array(post('status'), ['new', 'confirmed', 'pending', 'cancelled'], true)) {
                db_exec('UPDATE form_submissions SET status = ? WHERE id = ?', [post('status'), $sub['id']]);
            }
            flash('success', 'Submission updated.');
            redirect('admin/view.php?id=' . $sub['id']);
        }
        $errors = $res['errors'] ?: ['_' => $res['message']];
        if (!$res['errors']) {
            $errors = ['_' => $res['message']];
        }
    } else {
        $errors = $parsed['errors'];
    }
}

$pageTitle = 'Edit ' . $sub['submission_uid'];
$activeNav = 'parents';
$fs = form_settings($form);
$hasTickets = tree_has_type($tree, 'ticket');
$extraHead = '<link rel="stylesheet" href="' . e(asset('css/form.css')) . '"><style>' . form_design_css($fs) . '.fb-form{--fb-padding:24px;padding:24px;max-width:none;border-radius:16px}</style>';
require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $sub['id'])) ?>"><i class="bi bi-arrow-left me-1"></i>Back to submission</a>
  <span class="small text-muted ms-2">Editing keeps the parent-child link. Changing ticket numbers re-checks availability.</span>
</div>
<?php if (isset($errors['_'])): ?><div class="alert alert-danger"><?= e($errors['_']) ?></div><?php elseif ($errors): ?><div class="alert alert-danger">Please correct the highlighted fields.</div><?php endif; ?>
<div class="card card-soft">
  <div class="fb-form">
    <form class="fb-form-el" method="post" enctype="multipart/form-data" novalidate id="editForm">
      <?= csrf_field() ?>
      <div class="mb-3" style="max-width:260px"><label class="fb-label">Status</label>
        <select name="status" class="fb-input"><?php foreach (['new', 'confirmed', 'pending', 'cancelled'] as $st): ?><option value="<?= $st ?>"<?= $sub['status'] === $st ? ' selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select></div>
      <?= render_form_fields($tree, $existing) ?>
      <div class="fb-submit-row"><button type="submit" class="fb-btn-submit">Save changes</button></div>
    </form>
  </div>
</div>
<?php
$extraFoot = '<script>window.FB_FORM = ' . json_encode([
    'slug'     => $form['slug'],
    'submitUrl' => '',
    'apiUrl'   => url('api.php') . '?exclude=' . (int) $sub['id'],
    'tickets'  => $hasTickets ? ['pools' => tickets_js_data($tree, $sub['id']), 'mode' => 'disable'] : null,
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '; window.FB_EDIT_ERRORS = ' . json_encode((object) $errors, JSON_HEX_TAG) . ';</script>'
    . (tree_has_type($tree, 'richtext') ? '<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js" referrerpolicy="origin"></script>' : '')
    . '<script src="' . e(asset('js/form.js')) . '"></script>';
require __DIR__ . '/_footer.php';
