<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
$form = get_form((int) get('id'));
if (!$form) {
    flash('error', 'Form not found.');
    redirect('admin/forms.php');
}
$fs = form_settings($form);

if (is_post()) {
    csrf_check();
    $title = post('title');
    if ($title === '') {
        flash('error', 'Form title is required.');
        redirect('admin/form-settings.php?id=' . $form['id']);
    }
    $slug = unique_slug(post('slug') ?: $title, $form['id']);
    $s = $fs;
    foreach (['submit_text', 'redirect_url', 'start_at', 'end_at', 'max_submissions', 'closed_message', 'notify_email'] as $k) {
        $s[$k] = post($k);
    }
    if ($s['redirect_url'] !== '' && !filter_var($s['redirect_url'], FILTER_VALIDATE_URL)) {
        $s['redirect_url'] = '';
        flash('warning', 'Redirect URL was not a valid URL and has been cleared.');
    }
    $s['max_submissions'] = $s['max_submissions'] === '' ? '' : (string) max(0, (int) $s['max_submissions']);
    foreach (['notify_admin', 'notify_submitter', 'show_title'] as $k) {
        $s[$k] = post($k) === '1' ? '1' : '0';
    }
    $s['ticket_display'] = post('ticket_display') === 'hide' ? 'hide' : 'disable';
    $s['success_message'] = sanitize_html($_POST['success_message'] ?? '');
    $s['header_html'] = sanitize_html($_POST['header_html'] ?? '');
    $s['footer_html'] = sanitize_html($_POST['footer_html'] ?? '');
    $s['custom_css'] = substr(str_ireplace(['</style', '<script'], '', (string) ($_POST['custom_css'] ?? '')), 0, 20000);
    $d = $s['design'];
    foreach (design_defaults() as $k => $def) {
        if (isset($_POST['design'][$k])) {
            $d[$k] = substr(trim((string) $_POST['design'][$k]), 0, 120);
        }
    }
    $d['form_shadow'] = !empty($_POST['design']['form_shadow']) ? '1' : '0';
    $s['design'] = $d;
    $pay = $_POST['payment'] ?? [];
    $s['payment'] = [
        'enabled'     => !empty($pay['enabled']) ? '1' : '0',
        'currency'    => in_array($pay['currency'] ?? '', payment_currencies(), true) ? $pay['currency'] : 'USD',
        'base_amount' => (string) max(0, round((float) ($pay['base_amount'] ?? 0), 2)),
        'per_member'  => (string) max(0, round((float) ($pay['per_member'] ?? 0), 2)),
        'methods'     => array_values(array_intersect(array_keys(payment_method_labels()), (array) ($pay['methods'] ?? []))),
        'title'       => substr(trim((string) ($pay['title'] ?? 'Payment')), 0, 120),
        'item_name'   => substr(trim((string) ($pay['item_name'] ?? '')), 0, 200),
        'description' => sanitize_html($pay['description'] ?? ''),
    ];

    if (post('remove_logo') === '1') {
        $s['logo'] = '';
    }
    if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) && @getimagesize($_FILES['logo']['tmp_name']) && $_FILES['logo']['size'] < 3 * 1048576) {
            $dir = 'uploads/logos';
            if (!is_dir(APP_ROOT . '/' . $dir)) {
                @mkdir(APP_ROOT . '/' . $dir, 0755, true);
            }
            $name = 'logo-' . $form['id'] . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], APP_ROOT . '/' . $dir . '/' . $name)) {
                $s['logo'] = $dir . '/' . $name;
            }
        } else {
            flash('warning', 'Logo must be a PNG, JPG, GIF or WEBP image under 3 MB.');
        }
    }
    db_exec('UPDATE forms SET title = ?, slug = ?, description = ?, status = ?, settings = ? WHERE id = ?', [
        $title, $slug, sanitize_html($_POST['description'] ?? ''), post('status') === 'active' ? 'active' : 'inactive',
        json_encode($s, JSON_UNESCAPED_UNICODE), $form['id'],
    ]);
    flash('success', 'Settings saved.');
    redirect('admin/form-settings.php?id=' . $form['id'] . '&tab=' . rawurlencode(post('tab', 'general')));
}

$pageTitle = 'Settings: ' . $form['title'];
$activeNav = 'forms';
$d = $fs['design'];
$tab = get('tab', 'general');
require __DIR__ . '/_header.php';

function color_input($name, $label, $val)
{
    return '<div class="col-sm-6 col-lg-4"><label class="form-label small">' . e($label) . '</label><div class="input-group input-group-sm"><input type="color" class="form-control form-control-color" value="' . e($val) . '" oninput="this.nextElementSibling.value=this.value"><input class="form-control" name="design[' . e($name) . ']" value="' . e($val) . '" oninput="if(/^#[0-9a-f]{6}$/i.test(this.value))this.previousElementSibling.value=this.value"></div></div>';
}
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <a class="btn btn-sm btn-light" href="<?= e(url('admin/form-builder.php?id=' . $form['id'])) ?>"><i class="bi bi-arrow-left me-1"></i>Back to builder</a>
  <a class="btn btn-sm btn-light" href="<?= e(url('public.php?slug=' . $form['slug'] . '&preview=1')) ?>" target="_blank"><i class="bi bi-eye me-1"></i>Preview</a>
  <a class="btn btn-sm btn-light" href="<?= e(url('admin/form-share.php?id=' . $form['id'])) ?>"><i class="bi bi-share me-1"></i>Link, QR &amp; embed</a>
</div>
<form method="post" enctype="multipart/form-data" id="settingsForm">
  <?= csrf_field() ?>
  <input type="hidden" name="tab" id="tabInput" value="<?= e($tab) ?>">
  <div class="card card-soft">
    <div class="card-header bg-transparent pb-0">
      <ul class="nav nav-tabs card-header-tabs" role="tablist">
        <?php foreach (['general' => 'General', 'availability' => 'Availability', 'notifications' => 'Notifications', 'tickets' => 'Tickets', 'payment' => 'Payment', 'design' => 'Design', 'content' => 'Header, Footer & CSS'] as $k => $v): ?>
          <li class="nav-item"><button type="button" class="nav-link<?= $tab === $k ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-<?= $k ?>" data-tab="<?= $k ?>"><?= e($v) ?></button></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="card-body tab-content p-4">
      <div class="tab-pane fade<?= $tab === 'general' ? ' show active' : '' ?>" id="tab-general">
        <div class="row g-3">
          <div class="col-md-8"><label class="form-label">Form title</label><input class="form-control" name="title" value="<?= e($form['title']) ?>" required></div>
          <div class="col-md-4"><label class="form-label">Status</label><select class="form-select" name="status"><option value="active"<?= $form['status'] === 'active' ? ' selected' : '' ?>>Active (accepting entries)</option><option value="inactive"<?= $form['status'] !== 'active' ? ' selected' : '' ?>>Inactive</option></select></div>
          <div class="col-md-8"><label class="form-label">URL slug</label><div class="input-group"><span class="input-group-text small"><?= e(BASE_URL) ?>/f/</span><input class="form-control" name="slug" value="<?= e($form['slug']) ?>"></div><div class="form-text text-warning">Changing the slug changes the public link, QR code and embed code.</div></div>
          <div class="col-md-4"><label class="form-label">Submit button text</label><input class="form-control" name="submit_text" value="<?= e($fs['submit_text']) ?>"></div>
          <div class="col-12"><label class="form-label">Description</label><textarea class="form-control rich" name="description" rows="3"><?= e($form['description']) ?></textarea></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="show_title" value="1" id="showTitle"<?= $fs['show_title'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="showTitle">Show title &amp; description above the form</label></div></div>
          <div class="col-12"><label class="form-label">Success message</label><textarea class="form-control rich" name="success_message" rows="4"><?= e($fs['success_message']) ?></textarea><div class="form-text">Shown after a successful submission. Use <code>{submission_id}</code> to show the reference number.</div></div>
          <div class="col-12"><label class="form-label">Redirect URL after submission <span class="text-muted small">(optional - overrides the success message)</span></label><input class="form-control" name="redirect_url" type="url" value="<?= e($fs['redirect_url']) ?>" placeholder="https://example.com/thank-you"></div>
        </div>
      </div>

      <div class="tab-pane fade<?= $tab === 'availability' ? ' show active' : '' ?>" id="tab-availability">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label">Open from</label><input class="form-control" type="datetime-local" name="start_at" value="<?= e($fs['start_at']) ?>"></div>
          <div class="col-md-4"><label class="form-label">Close after</label><input class="form-control" type="datetime-local" name="end_at" value="<?= e($fs['end_at']) ?>"></div>
          <div class="col-md-4"><label class="form-label">Maximum submissions</label><input class="form-control" type="number" min="0" name="max_submissions" value="<?= e($fs['max_submissions']) ?>" placeholder="Unlimited"></div>
          <div class="col-12"><label class="form-label">Message when the form is closed</label><input class="form-control" name="closed_message" value="<?= e($fs['closed_message']) ?>"></div>
        </div>
      </div>

      <div class="tab-pane fade<?= $tab === 'notifications' ? ' show active' : '' ?>" id="tab-notifications">
        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="notify_admin" value="1" id="na"<?= $fs['notify_admin'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="na">Email me when a new submission arrives</label></div>
        <div class="mb-3"><label class="form-label">Notification email(s)</label><input class="form-control" name="notify_email" value="<?= e($fs['notify_email']) ?>" placeholder="<?= e(setting('admin_email')) ?>"><div class="form-text">Comma separated. Leave blank to use the admin email from Settings.</div></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="notify_submitter" value="1" id="ns"<?= $fs['notify_submitter'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="ns">Send a confirmation email to the person who submitted (uses their Email field)</label></div>
      </div>

      <div class="tab-pane fade<?= $tab === 'tickets' ? ' show active' : '' ?>" id="tab-tickets">
        <p class="text-muted">Applies to every <b>Ticket Number</b> field in this form (parent and repeater groups).</p>
        <div class="row g-3">
          <div class="col-md-6"><label class="option-card"><input type="radio" name="ticket_display" value="hide"<?= $fs['ticket_display'] === 'hide' ? ' checked' : '' ?>><span><b>Hide registered tickets</b><br><small class="text-muted">Already registered numbers disappear from the dropdown.</small></span></label></div>
          <div class="col-md-6"><label class="option-card"><input type="radio" name="ticket_display" value="disable"<?= $fs['ticket_display'] !== 'hide' ? ' checked' : '' ?>><span><b>Disable registered tickets</b><br><small class="text-muted">Registered numbers stay visible but cannot be selected.</small></span></label></div>
        </div>
        <a class="btn btn-sm btn-light mt-3" href="<?= e(url('admin/tickets.php')) ?>"><i class="bi bi-ticket-perforated me-1"></i>Open Ticket Management</a>
      </div>

      <div class="tab-pane fade<?= $tab === 'payment' ? ' show active' : '' ?>" id="tab-payment">
        <?php $pay = $fs['payment']; $gw = ['stripe' => setting('stripe_secret_key') !== '', 'paypal' => setting('paypal_client_id') !== '' && setting('paypal_secret') !== '', 'bank' => true, 'cheque' => true]; ?>
        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="payment[enabled]" value="1" id="payOn"<?= $pay['enabled'] === '1' ? ' checked' : '' ?>><label class="form-check-label fw-semibold" for="payOn">Collect payment with this form</label></div>
        <div class="row g-3">
          <div class="col-md-3"><label class="form-label">Currency</label><select class="form-select" name="payment[currency]"><?php foreach (payment_currencies() as $c): ?><option<?= $pay['currency'] === $c ? ' selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
          <div class="col-md-3"><label class="form-label">Price per ticket / member</label><input class="form-control" type="number" step="0.01" min="0" name="payment[per_member]" value="<?= e($pay['per_member']) ?>"></div>
          <div class="col-md-3"><label class="form-label">Fixed amount</label><input class="form-control" type="number" step="0.01" min="0" name="payment[base_amount]" value="<?= e($pay['base_amount']) ?>"><div class="form-text">Added once per submission.</div></div>
          <div class="col-md-3"><label class="form-label">Section title</label><input class="form-control" name="payment[title]" value="<?= e($pay['title']) ?>"></div>
          <div class="col-12"><div class="alert alert-light border small mb-0"><i class="bi bi-calculator me-1"></i><b>Total = fixed amount + (price per member &times; number of repeater groups)</b>. Example: price 10, visitor enters 6 tickets &rarr; total 60. The total is recalculated on the server, so it cannot be changed by the visitor.</div></div>
          <div class="col-12"><label class="form-label">Payment methods offered</label>
            <div class="row g-2">
              <?php foreach (payment_method_labels() as $k => $l): ?>
                <div class="col-sm-6 col-lg-3"><label class="option-card"><input type="checkbox" name="payment[methods][]" value="<?= $k ?>"<?= in_array($k, $pay['methods'], true) ? ' checked' : '' ?>><span><b><?= e($l) ?></b><br><small class="<?= $gw[$k] ? 'text-success' : 'text-danger' ?>"><?= $gw[$k] ? ($k === 'bank' || $k === 'cheque' ? 'Manual confirmation' : 'Connected') : 'Not configured - add keys in Settings' ?></small></span></label></div>
              <?php endforeach; ?>
            </div>
            <div class="form-text">Gateway keys and bank / cheque instructions are set once in <a href="<?= e(url('admin/settings.php#payments')) ?>">Settings &rarr; Payment gateways</a>. Methods that are not configured are hidden from the form automatically.</div>
          </div>
          <div class="col-md-6"><label class="form-label">Item name on Stripe / PayPal</label><input class="form-control" name="payment[item_name]" value="<?= e($pay['item_name']) ?>" placeholder="<?= e($form['title']) ?>"></div>
          <div class="col-12"><label class="form-label">Text above the payment options</label><textarea class="form-control rich" name="payment[description]" rows="2"><?= e($pay['description']) ?></textarea></div>
        </div>
      </div>

      <div class="tab-pane fade<?= $tab === 'design' ? ' show active' : '' ?>" id="tab-design">
        <div class="row g-3">
          <?= color_input('primary', 'Button / accent colour', $d['primary']) ?>
          <?= color_input('primary_hover', 'Button hover colour', $d['primary_hover']) ?>
          <?= color_input('button_text', 'Button text colour', $d['button_text']) ?>
          <?= color_input('page_bg', 'Page background', $d['page_bg']) ?>
          <?= color_input('form_bg', 'Form background', $d['form_bg']) ?>
          <?= color_input('text_color', 'Text colour', $d['text_color']) ?>
          <?= color_input('label_color', 'Label colour', $d['label_color']) ?>
          <?= color_input('border_color', 'Input border colour', $d['border_color']) ?>
          <?= color_input('note_color', 'Field note colour', $d['note_color']) ?>
          <?= color_input('required_color', 'Required * colour', $d['required_color']) ?>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Form max width (px)</label><input class="form-control form-control-sm" type="number" name="design[form_width]" value="<?= e($d['form_width']) ?>"></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Border radius (px)</label><input class="form-control form-control-sm" type="number" name="design[border_radius]" value="<?= e($d['border_radius']) ?>"></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Field spacing (px)</label><input class="form-control form-control-sm" type="number" name="design[field_spacing]" value="<?= e($d['field_spacing']) ?>"></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Font size (px)</label><input class="form-control form-control-sm" type="number" name="design[font_size]" value="<?= e($d['font_size']) ?>"></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Form padding (px)</label><input class="form-control form-control-sm" type="number" name="design[form_padding]" value="<?= e($d['form_padding']) ?>"></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Label position</label><select class="form-select form-select-sm" name="design[label_position]"><?php foreach (['top' => 'Above field', 'left' => 'Left of field', 'hidden' => 'Hidden (placeholders only)'] as $k => $v): ?><option value="<?= $k ?>"<?= $d['label_position'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Font family</label><input class="form-control form-control-sm" name="design[font_family]" value="<?= e($d['font_family']) ?>"></div>
          <div class="col-sm-6 col-lg-4 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="design[form_shadow]" value="1" id="fsh"<?= $d['form_shadow'] === '1' ? ' checked' : '' ?>><label class="form-check-label small" for="fsh">Card shadow around the form</label></div></div>
          <div class="col-12"><hr><label class="form-label">Logo</label>
            <?php if ($fs['logo']): ?><div class="mb-2"><img src="<?= e(url($fs['logo'])) ?>" style="max-height:60px" alt=""> <label class="ms-3 small"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label></div><?php endif; ?>
            <input class="form-control" type="file" name="logo" accept="image/*"></div>
          <div class="col-12"><button type="button" class="btn btn-sm btn-outline-secondary" id="resetDesign"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset to default design</button></div>
        </div>
      </div>

      <div class="tab-pane fade<?= $tab === 'content' ? ' show active' : '' ?>" id="tab-content">
        <div class="mb-3"><label class="form-label">Header content</label><textarea class="form-control rich" name="header_html" rows="4"><?= e($fs['header_html']) ?></textarea></div>
        <div class="mb-3"><label class="form-label">Footer content</label><textarea class="form-control rich" name="footer_html" rows="4"><?= e($fs['footer_html']) ?></textarea></div>
        <div class="mb-3"><label class="form-label">Custom CSS</label><textarea class="form-control font-monospace small" name="custom_css" rows="8" placeholder=".fb-btn-submit { text-transform: uppercase; }"><?= e($fs['custom_css']) ?></textarea>
          <div class="form-text">Main classes: <code>.fb-form</code>, <code>.fb-label</code>, <code>.fb-input</code>, <code>.fb-note</code>, <code>.fb-group</code>, <code>.fb-btn-add</code>, <code>.fb-btn-submit</code>.</div></div>
      </div>
    </div>
    <div class="card-footer bg-transparent d-flex justify-content-end"><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Save settings</button></div>
  </div>
</form>
<?php
$defaults = json_encode(design_defaults());
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js" referrerpolicy="origin"></script><script>
$(function(){
  if (window.tinymce) tinymce.init({selector:"textarea.rich", menubar:false, branding:false, promotion:false, height:220, plugins:"lists link autolink image code", toolbar:"bold italic underline | forecolor | bullist numlist | link image | alignleft aligncenter alignright | code removeformat", convert_urls:false});
  $("[data-tab]").on("shown.bs.tab", function(){ $("#tabInput").val($(this).data("tab")); });
  $("#resetDesign").on("click", function(){ var d = ' . $defaults . '; $.each(d, function(k,v){ var $i = $("[name=\'design["+k+"]\']"); if ($i.is(":checkbox")) $i.prop("checked", v==="1"); else { $i.val(v); $i.prev("input[type=color]").val(v); } }); });
});</script>';
require __DIR__ . '/_footer.php';
