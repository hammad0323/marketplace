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
    $s['success_footer'] = sanitize_html($_POST['success_footer'] ?? '');
    $s['home_url'] = filter_var(post('home_url'), FILTER_VALIDATE_URL) ? post('home_url') : '';
    $s['home_button_text'] = mb_substr(post('home_button_text') ?: 'Return to Homepage', 0, 80);
    $s['pay_button_text'] = mb_substr(post('pay_button_text') ?: 'Proceed to Payment', 0, 80);
    $s['again_button_text'] = mb_substr(post('again_button_text') ?: 'Submit Another Response', 0, 80);
    $s['success_icon_style'] = post('success_icon_style') === 'outline' ? 'outline' : 'solid';
    $s['success_icon_color'] = preg_match('/^#[0-9a-fA-F]{3,8}$/', post('success_icon_color')) ? post('success_icon_color') : '';
    foreach (['success_icon', 'show_reference', 'show_home_button', 'show_again_button'] as $k) {
        $s[$k] = post($k) === '1' ? '1' : '0';
    }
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
    $d['button_uppercase'] = !empty($_POST['design']['button_uppercase']) ? '1' : '0';
    $d['success_border'] = !empty($_POST['design']['success_border']) ? '1' : '0';
    $d['add_button_uppercase'] = !empty($_POST['design']['add_button_uppercase']) ? '1' : '0';
    $d['members_full_width'] = !empty($_POST['design']['members_full_width']) ? '1' : '0';
    $s['design'] = $d;
    $pay = $_POST['payment'] ?? [];
    $s['payment'] = [
        'enabled'     => !empty($pay['enabled']) ? '1' : '0',
        'currency'    => in_array($pay['currency'] ?? '', payment_currencies(), true) ? $pay['currency'] : 'USD',
        'base_amount' => (string) max(0, round((float) ($pay['base_amount'] ?? 0), 2)),
        'per_member'  => (string) max(0, round((float) ($pay['per_member'] ?? 0), 2)),
        'methods'     => [],
        'options'     => (function ($rows) {
            $out = [];
            $used = [];
            foreach ((array) $rows as $o) {
                $label = trim((string) ($o['label'] ?? ''));
                if ($label === '') {
                    continue;
                }
                $key = keyify($o['key'] ?? '') !== 'field_' && !empty($o['key']) ? keyify($o['key']) : keyify($label);
                while (isset($used[$key])) {
                    $key .= '_2';
                }
                $used[$key] = true;
                $out[] = [
                    'key'     => $key,
                    'label'   => mb_substr($label, 0, 120),
                    'action'  => array_key_exists($o['action'] ?? '', payment_actions()) ? $o['action'] : 'message',
                    'hint'    => mb_substr(trim((string) ($o['hint'] ?? '')), 0, 1000),
                    'message' => fb_is_html($o['message'] ?? '') ? sanitize_html(mb_substr((string) $o['message'], 0, 20000)) : mb_substr(trim((string) ($o['message'] ?? '')), 0, 10000),
                    'url'     => mb_substr(trim((string) ($o['url'] ?? '')), 0, 1000),
                    'auto_redirect' => !empty($o['auto_redirect']) ? '1' : '0',
                    'button_text'   => mb_substr(trim((string) ($o['button_text'] ?? '')), 0, 80),
                ];
            }
            return $out;
        })($pay['options'] ?? []),
        'amount_source' => ($pay['amount_source'] ?? '') === 'field' ? 'field' : 'calculated',
        'amount_field'  => keyify($pay['amount_field'] ?? ''),
        'min_amount'    => ($pay['min_amount'] ?? '') === '' ? '' : (string) max(0, round((float) $pay['min_amount'], 2)),
        'title'       => substr(trim((string) ($pay['title'] ?? 'Payment')), 0, 120),
        'item_name'   => substr(trim((string) ($pay['item_name'] ?? '')), 0, 200),
        'description' => sanitize_html($pay['description'] ?? ''),
    ];

    if (post('preview_confirm') === '1') {
        // ---- confirmation preview: render with the (unsaved) settings, save nothing ----
        $pfs = form_settings(['settings' => json_encode($s)]);
        $sample = ['submission_uid' => 'FB-000123', 'first_name' => 'Sample', 'last_name' => 'Person', 'email' => 'sample@example.com', 'phone' => '+1 (647) 000-0000'];
        $cur = strtoupper($pfs['payment']['currency'] ?: 'USD');
        $amount = 100;
        $opts = payment_options($pfs);
        $pi = post('preview_option');
        $pay = [];
        $note = '';
        if ($pi !== '' && isset($opts[(int) $pi])) {
            $o = $opts[(int) $pi];
            $pay['payment_description'] = payment_description_html($o['message'], $sample, $amount, $cur, $o['label']);
            $pay['button_text'] = trim((string) ($o['button_text'] ?? ''));
            if (in_array($o['action'], ['stripe', 'paypal', 'moneris', 'redirect'], true)) {
                $pay['payment_url'] = '#';
                if ($o['action'] !== 'redirect' && !payment_gateway_ready($o['action'])) {
                    $note = 'Note: ' . ucfirst($o['action']) . ' is not set up yet in Settings &rarr; Payment gateways, so visitors would see "Online payment is not available at the moment" and no payment button.';
                }
            }
        }
        $body = render_confirmation_icon($pfs) . render_confirmation_html($pfs, $pay, $sample['submission_uid']);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<link rel="stylesheet" href="' . e(asset('css/form.css')) . '"><style>' . form_design_css($pfs) . 'body{background:#fff}.fb-wrap{padding:20px 12px}.fb-success a{pointer-events:none}'
            . '.pv-note{max-width:760px;margin:0 auto 14px;background:#fff8e1;color:#7a5b00;border-radius:10px;padding:10px 14px;font:13px/1.4 Arial,sans-serif}</style></head>'
            . '<body class="fb-body"><div class="fb-wrap">' . ($note ? '<div class="pv-note">' . $note . '</div>' : '')
            . '<div class="fb-form"><div class="fb-success">' . $body . '</div></div></div></body></html>';
        exit;
    }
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
          <div class="col-12"><hr class="my-1"><h3 class="h6 fw-bold mb-1 d-flex align-items-center">Confirmation screen <button type="button" class="btn btn-sm btn-outline-primary ms-auto js-preview-confirm"><i class="bi bi-eye me-1"></i>Preview confirmation</button></h3><div class="form-text mt-0">Shown in this order: <b>Success message</b> &rarr; <b>description of the chosen payment method</b> (set per method in the Payment tab) &rarr; <b>closing text</b> &rarr; button.</div></div>
          <div class="col-12"><label class="form-label">Closing text (after the payment-method description)</label><textarea class="form-control rich" name="success_footer" rows="2"><?= e($fs['success_footer']) ?></textarea><div class="form-text">e.g. <i>Jazakum Allahu Khayran!</i></div></div>
          <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="success_icon" value="1" id="sIcon"<?= $fs['success_icon'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="sIcon">Show check-mark icon</label></div></div>
          <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="show_reference" value="1" id="sRef"<?= $fs['show_reference'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="sRef">Show reference number</label></div></div>
          <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="show_home_button" value="1" id="sHome"<?= $fs['show_home_button'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="sHome">Show "Return to Homepage" button</label></div></div>
          <div class="col-md-6"><label class="form-label">Homepage address</label><input class="form-control" type="url" name="home_url" value="<?= e($fs['home_url']) ?>" placeholder="<?= e(preg_replace('#^(https?://[^/]+).*$#', '$1/', BASE_URL)) ?>"><div class="form-text">Leave empty to use your website's main address.</div></div>
          <div class="col-md-3"><label class="form-label">Homepage button text</label><input class="form-control" name="home_button_text" value="<?= e($fs['home_button_text']) ?>"></div>
          <div class="col-md-4"><div class="form-check form-switch mt-md-4"><input class="form-check-input" type="checkbox" name="show_again_button" value="1" id="sAgain"<?= $fs['show_again_button'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="sAgain">Show "submit again" button (opens a fresh form)</label></div></div>
          <div class="col-md-4"><label class="form-label">"Submit again" button text</label><input class="form-control" name="again_button_text" value="<?= e($fs['again_button_text']) ?>" placeholder="e.g. Register More Tickets"></div>
          <div class="col-md-2"><label class="form-label">Check icon style</label><select class="form-select" name="success_icon_style"><option value="solid">Filled circle</option><option value="outline"<?= $fs['success_icon_style'] === 'outline' ? ' selected' : '' ?>>Outline circle</option></select></div>
          <div class="col-md-2"><label class="form-label">Icon colour</label><input class="form-control" name="success_icon_color" value="<?= e($fs['success_icon_color']) ?>" placeholder="#138a3e"></div>
          <div class="col-12 form-text mt-0">With both buttons on, they appear side by side: "submit again" + "Return to Homepage".</div>
          <div class="col-md-3"><label class="form-label">Payment button text</label><input class="form-control" name="pay_button_text" value="<?= e($fs['pay_button_text']) ?>"><div class="form-text">For card / PayPal / redirect options.</div></div>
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
        <?php
        $pay = $fs['payment'];
        $payOpts = payment_options($fs) ?: payment_default_options();
        $numberFields = [];
        foreach (load_form_fields($form['id']) as $ff) {
            if (in_array($ff['type'], ['number', 'select', 'radio', 'hidden', 'text'], true)) {
                $numberFields[$ff['name']] = ($ff['label'] ?: $ff['name']) . ' (' . $ff['name'] . ')';
            }
        }
        ?>
        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="payment[enabled]" value="1" id="payOn"<?= $pay['enabled'] === '1' ? ' checked' : '' ?>><label class="form-check-label fw-semibold" for="payOn">Collect payment with this form</label></div>
        <h3 class="h6 fw-bold">1. Amount</h3>
        <div class="row g-3 mb-4">
          <div class="col-md-3"><label class="form-label">Currency</label><select class="form-select" name="payment[currency]"><?php foreach (payment_currencies() as $c): ?><option<?= $pay['currency'] === $c ? ' selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
          <div class="col-md-9"><label class="form-label">How is the amount calculated?</label>
            <div class="d-flex flex-wrap gap-3 pt-1">
              <label class="form-check"><input class="form-check-input" type="radio" name="payment[amount_source]" value="calculated"<?= ($pay['amount_source'] ?? 'calculated') !== 'field' ? ' checked' : '' ?>> Price per ticket / member (repeater count)</label>
              <label class="form-check"><input class="form-check-input" type="radio" name="payment[amount_source]" value="field"<?= ($pay['amount_source'] ?? '') === 'field' ? ' checked' : '' ?>> Amount entered by the visitor in a field (donation / pledge)</label>
            </div></div>
          <div class="col-md-3 js-src-calc"><label class="form-label">Price per ticket / member</label><input class="form-control" type="number" step="0.01" min="0" name="payment[per_member]" value="<?= e($pay['per_member']) ?>"></div>
          <div class="col-md-4 js-src-field"><label class="form-label">Amount field</label><select class="form-select" name="payment[amount_field]"><option value="">— choose field —</option><?php foreach ($numberFields as $k => $l): ?><option value="<?= e($k) ?>"<?= ($pay['amount_field'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><div class="form-text">e.g. Contribution Amount. Save fields in the builder first.</div></div>
          <div class="col-md-2 js-src-field"><label class="form-label">Minimum amount</label><input class="form-control" type="number" step="0.01" min="0" name="payment[min_amount]" value="<?= e($pay['min_amount'] ?? '') ?>" placeholder="none"></div>
          <div class="col-md-3"><label class="form-label">Fixed amount <span class="text-muted small">(added once)</span></label><input class="form-control" type="number" step="0.01" min="0" name="payment[base_amount]" value="<?= e($pay['base_amount']) ?>"></div>
          <div class="col-12"><div class="alert alert-light border small mb-0"><i class="bi bi-calculator me-1"></i>The total is always recalculated on the server, so visitors cannot change it. When the total is 0, no payment is asked.</div></div>
        </div>

        <h3 class="h6 fw-bold">2. Payment options &amp; what happens after submit</h3>
        <p class="small text-muted mb-2">Each option the visitor can choose has its own action. Placeholders for messages and URLs: <code>{submission_id}</code> <code>{amount}</code> <code>{name}</code> <code>{email}</code> <code>{phone}</code> <code>{method}</code>. Card / PayPal options only appear when their keys are set in <a href="<?= e(url('admin/settings.php#payments')) ?>">Settings &rarr; Payment gateways</a>.</p>
        <div id="payOptions">
          <?php foreach ($payOpts as $i => $o): ?>
          <div class="pay-opt card card-soft mb-2"><div class="card-body p-3">
            <input type="hidden" data-n="key" value="<?= e($o['key']) ?>">
            <div class="row g-2 align-items-end">
              <div class="col-md-3"><label class="form-label small mb-1">Option label (what the visitor sees)</label><input class="form-control form-control-sm" data-n="label" value="<?= e($o['label']) ?>" placeholder="e.g. Cash"></div>
              <div class="col-md-4"><label class="form-label small mb-1">When selected and submitted</label><select class="form-select form-select-sm pay-action" data-n="action"><?php foreach (payment_actions() as $ak => $al): ?><option value="<?= $ak ?>"<?= $o['action'] === $ak ? ' selected' : '' ?>><?= e($al) ?><?= in_array($ak, ['stripe', 'paypal'], true) && !payment_gateway_ready($ak) ? ' (not configured)' : '' ?></option><?php endforeach; ?></select></div>
              <div class="col-md-4 pay-url"><label class="form-label small mb-1">Redirect URL</label><input class="form-control form-control-sm" data-n="url" value="<?= e($o['url']) ?>" placeholder="https://example.com/pay?ref={submission_id}&amount={amount}"></div>
              <div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-light pay-up" title="Move up"><i class="bi bi-arrow-up"></i></button> <button type="button" class="btn btn-sm btn-light text-danger pay-del" title="Remove"><i class="bi bi-trash"></i></button></div>
              <div class="col-md-6"><label class="form-label small mb-1">Hint on the form (optional &ndash; leave empty to show nothing)</label><textarea class="form-control form-control-sm" rows="2" data-n="hint" placeholder="optional"><?= e($o['hint']) ?></textarea></div>
              <div class="col-md-6 pay-msg"><label class="form-label small mb-1">Description after submit (shown only on the confirmation screen)</label><textarea class="form-control form-control-sm pay-editor" rows="5" data-n="message" placeholder="\1"><?= e(fb_is_html($o['message']) ? $o['message'] : fb_text_html($o['message'])) ?></textarea><div class="form-text">Use the toolbar for bold, colours, lists and links. Placeholders: {submission_id} {amount} {name}</div></div>
              <div class="col-md-6"><label class="form-label small mb-1">Button text after submit <span class="text-muted">(optional)</span></label><input class="form-control form-control-sm" data-n="button_text" value="<?= e($o['button_text'] ?? '') ?>" placeholder="default: Proceed to Payment / Return to Homepage"></div>
              <div class="col-md-6 pay-auto d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" data-n="auto_redirect" value="1"<?= ($o['auto_redirect'] ?? '1') === '1' ? ' checked' : '' ?>><label class="form-check-label small">Open the payment page automatically (otherwise the visitor clicks the button)</label></div></div>
            </div>
          </div></div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary mb-4" id="payAdd"><i class="bi bi-plus-lg me-1"></i>Add payment option</button>
        <button type="button" class="btn btn-sm btn-outline-secondary mb-4 ms-1 js-preview-confirm"><i class="bi bi-eye me-1"></i>Preview confirmation</button>

        <h3 class="h6 fw-bold">3. Display</h3>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Section title <span class="text-muted small">(only when no Payment Method field is placed)</span></label><input class="form-control" name="payment[title]" value="<?= e($pay['title']) ?>"></div>
          <div class="col-12 small text-muted"><i class="bi bi-info-circle me-1"></i>Add a <b>Payment Method</b> field in the Form Builder to place the selector anywhere (as a dropdown or cards). Without it, a payment section is shown above the submit button.</div>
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
          <?= color_input('heading_color', 'Heading colour', $d['heading_color']) ?>
          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Input field colours</h3><div class="form-text mt-0">Text boxes, dropdowns, textareas and payment cards.</div></div>
          <?= color_input('input_bg', 'Field background', $d['input_bg']) ?>
          <?= color_input('input_text_color', 'Field text colour', $d['input_text_color']) ?>
          <?= color_input('placeholder_color', 'Placeholder text colour', $d['placeholder_color']) ?>
          <?= color_input('focus_color', 'Border when typing (empty = accent colour)', $d['focus_color']) ?>
          <?= color_input('members_input_bg', 'Field background in members box (empty = same)', $d['members_input_bg']) ?>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Border thickness (px)</label><input class="form-control form-control-sm" type="number" min="0" max="6" name="design[input_border_width]" value="<?= e($d['input_border_width']) ?>"><div class="form-text">Border colour = "Input border colour" above. 0 = no border.</div></div>
          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Fields &amp; spacing</h3></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Field height (px)</label><input class="form-control form-control-sm" type="number" min="30" max="120" name="design[field_height]" value="<?= e($d['field_height']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Field inner padding left/right (px)</label><input class="form-control form-control-sm" type="number" min="0" max="60" name="design[field_padding_x]" value="<?= e($d['field_padding_x']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space between rows (px)</label><input class="form-control form-control-sm" type="number" min="0" max="120" name="design[field_spacing]" value="<?= e($d['field_spacing']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space between columns (px)</label><input class="form-control form-control-sm" type="number" min="0" max="120" name="design[column_gap]" value="<?= e($d['column_gap']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Textarea height (px)</label><input class="form-control form-control-sm" type="number" min="40" max="800" name="design[textarea_height]" value="<?= e($d['textarea_height']) ?>"><div class="form-text">Default for all textareas; override per field in the builder.</div></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Label font size (px)</label><input class="form-control form-control-sm" type="number" min="10" max="30" name="design[label_font_size]" value="<?= e($d['label_font_size']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Heading font size (px)</label><input class="form-control form-control-sm" type="number" min="12" max="60" name="design[heading_size]" value="<?= e($d['heading_size']) ?>"></div>
          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Section headings</h3><div class="form-text mt-0">e.g. "Contributor Information", "Pledge Details". Size and colour are set above (Heading colour / Heading font size). You can also style one heading on its own in the builder.</div></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Weight (bold)</label><select class="form-select form-select-sm" name="design[heading_weight]"><?php foreach (['300' => 'Light', '400' => 'Normal (not bold)', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'] as $wk => $wv): ?><option value="<?= $wk ?>"<?= (string) $d['heading_weight'] === (string) $wk ? ' selected' : '' ?>><?= $wv ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Style</label><select class="form-select form-select-sm" name="design[heading_style]"><option value="normal">Normal</option><option value="italic"<?= $d['heading_style'] === 'italic' ? ' selected' : '' ?>>Italic</option></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Letters</label><select class="form-select form-select-sm" name="design[heading_transform]"><option value="none">As typed</option><option value="uppercase"<?= $d['heading_transform'] === 'uppercase' ? ' selected' : '' ?>>UPPERCASE</option></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Alignment</label><select class="form-select form-select-sm" name="design[heading_align]"><?php foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right'] as $ak => $av): ?><option value="<?= $ak ?>"<?= $d['heading_align'] === $ak ? ' selected' : '' ?>><?= $av ?></option><?php endforeach; ?></select></div>

          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Form title</h3><div class="form-text mt-0">The big title at the top (e.g. "Donation Form"), shown when "Show title" is on in General.</div></div>
          <?= color_input('title_color', 'Title colour', $d['title_color']) ?>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Title font size (px)</label><input class="form-control form-control-sm" type="number" min="12" max="80" name="design[title_size]" value="<?= e($d['title_size']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Title weight (bold)</label><select class="form-select form-select-sm" name="design[title_weight]"><?php foreach (['300' => 'Light', '400' => 'Normal (not bold)', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'] as $wk => $wv): ?><option value="<?= $wk ?>"<?= (string) $d['title_weight'] === (string) $wk ? ' selected' : '' ?>><?= $wv ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-2"><label class="form-label small">Title alignment</label><select class="form-select form-select-sm" name="design[title_align]"><?php foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right'] as $ak => $av): ?><option value="<?= $ak ?>"<?= $d['title_align'] === $ak ? ' selected' : '' ?>><?= $av ?></option><?php endforeach; ?></select></div>

          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Confirmation heading</h3><div class="form-text mt-0">The heading after submit, e.g. "Thank you for your generous support."</div></div>
          <?= color_input('success_heading_color', 'Colour (empty = heading colour)', $d['success_heading_color']) ?>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font size (px)</label><input class="form-control form-control-sm" type="number" min="12" max="80" name="design[success_heading_size]" value="<?= e($d['success_heading_size']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Weight (bold)</label><select class="form-select form-select-sm" name="design[success_heading_weight]"><?php foreach (['300' => 'Light', '400' => 'Normal (not bold)', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold', '900' => 'Black'] as $wk => $wv): ?><option value="<?= $wk ?>"<?= (string) $d['success_heading_weight'] === (string) $wk ? ' selected' : '' ?>><?= $wv ?></option><?php endforeach; ?></select></div>

          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Confirmation text &amp; box</h3><div class="form-text mt-0">The message after submit: paragraphs, list and the closing line (e.g. Jazakum Allahu Khayran!).</div></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Text font size (px)</label><input class="form-control form-control-sm" type="number" min="10" max="30" name="design[success_text_size]" value="<?= e($d['success_text_size']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Text weight (bold)</label><select class="form-select form-select-sm" name="design[success_text_weight]"><?php foreach (['300' => 'Light', '400' => 'Normal (not bold)', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold'] as $wk => $wv): ?><option value="<?= $wk ?>"<?= (string) $d['success_text_weight'] === (string) $wk ? ' selected' : '' ?>><?= $wv ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Line spacing</label><input class="form-control form-control-sm" type="number" step="0.05" min="1" max="3" name="design[success_line_height]" value="<?= e($d['success_line_height']) ?>"><div class="form-text">1.3 = tight, 1.5 = normal, 1.8 = airy</div></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space between paragraphs (px)</label><input class="form-control form-control-sm" type="number" min="0" max="60" name="design[success_para_gap]" value="<?= e($d['success_para_gap']) ?>"></div>
          <?= color_input('success_text_color', 'Text colour', $d['success_text_color']) ?>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Closing line font size (px)</label><input class="form-control form-control-sm" type="number" min="10" max="48" name="design[success_footer_size]" value="<?= e($d['success_footer_size']) ?>"><div class="form-text">The bold closing line, e.g. Jazakum Allahu Khayran!</div></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Closing line weight</label><select class="form-select form-select-sm" name="design[success_footer_weight]"><?php foreach (['300' => 'Light', '400' => 'Normal (not bold)', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold'] as $wk => $wv): ?><option value="<?= $wk ?>"<?= (string) $d['success_footer_weight'] === (string) $wk ? ' selected' : '' ?>><?= $wv ?></option><?php endforeach; ?></select></div>
          <?= color_input('success_footer_color', 'Closing line colour (empty = heading colour)', $d['success_footer_color']) ?>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Box padding top / bottom (px)</label><input class="form-control form-control-sm" type="number" min="0" max="120" name="design[success_padding]" value="<?= e($d['success_padding']) ?>"></div>
          <div class="col-sm-6 col-lg-4 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="design[success_border]" value="1" id="sBorder"<?= $d['success_border'] === '1' ? ' checked' : '' ?>><label class="form-check-label small" for="sBorder">Border around the confirmation</label></div></div>

          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Submit button</h3></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Height (px)</label><input class="form-control form-control-sm" type="number" min="30" max="150" name="design[button_height]" value="<?= e($d['button_height']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Width (% of form)</label><input class="form-control form-control-sm" type="number" min="10" max="100" name="design[button_width]" value="<?= e($d['button_width']) ?>"><div class="form-text">100 = full width</div></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font size (px)</label><input class="form-control form-control-sm" type="number" min="10" max="40" name="design[button_font_size]" value="<?= e($d['button_font_size']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Corner radius (px)</label><input class="form-control form-control-sm" type="number" min="0" max="100" name="design[button_radius]" value="<?= e($d['button_radius']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Alignment</label><select class="form-select form-select-sm" name="design[button_align]"><?php foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right'] as $k => $v): ?><option value="<?= $k ?>"<?= $d['button_align'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font weight</label><select class="form-select form-select-sm" name="design[button_weight]"><?php foreach (['400' => 'Normal', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold'] as $k => $v): ?><option value="<?= $k ?>"<?= (string) $d['button_weight'] === (string) $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="design[button_uppercase]" value="1" id="bup"<?= $d['button_uppercase'] === '1' ? ' checked' : '' ?>><label class="form-check-label small" for="bup">UPPERCASE text</label></div></div>
<?php $fontOpts = ['' => 'Same as form', 'Helvetica, Arial, sans-serif' => 'Helvetica / Arial', 'Georgia, serif' => 'Georgia (serif)', '"Trebuchet MS", sans-serif' => 'Trebuchet MS', 'Verdana, sans-serif' => 'Verdana', 'Tahoma, sans-serif' => 'Tahoma', '"Times New Roman", serif' => 'Times New Roman', '"Courier New", monospace' => 'Courier New']; $weights = ['300' => 'Light', '400' => 'Normal', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold']; ?>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Letter spacing (px)</label><input class="form-control form-control-sm" type="number" step="0.5" min="0" max="20" name="design[button_letter_spacing]" value="<?= e($d['button_letter_spacing']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font family (both buttons)</label><select class="form-select form-select-sm" name="design[button_font_family]"><?php foreach ($fontOpts as $k => $v): ?><option value="<?= e($k) ?>"<?= $d['button_font_family'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font style</label><select class="form-select form-select-sm" name="design[button_font_style]"><option value="normal">Normal</option><option value="italic"<?= $d['button_font_style'] === 'italic' ? ' selected' : '' ?>>Italic</option></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space above submit button (px)</label><input class="form-control form-control-sm" type="number" min="0" max="200" name="design[submit_margin_top]" value="<?= e($d['submit_margin_top']) ?>"></div>

          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Additional members box (repeater)</h3><div class="form-text mt-0">The area that holds the member rows and the "Add additional members" button.</div></div>
          <?= color_input('members_bg', 'Background colour', $d['members_bg']) ?>
          <div class="col-sm-6 col-lg-4 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="design[members_full_width]" value="1" id="mfw"<?= $d['members_full_width'] === '1' ? ' checked' : '' ?>><label class="form-check-label small" for="mfw">Background edge to edge (full form width)</label></div></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Corner radius (px)</label><input class="form-control form-control-sm" type="number" min="0" max="60" name="design[members_radius]" value="<?= e($d['members_radius']) ?>"><div class="form-text">Use 0 for edge to edge.</div></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Padding top / bottom (px)</label><input class="form-control form-control-sm" type="number" min="0" max="150" name="design[members_padding_y]" value="<?= e($d['members_padding_y']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Padding left / right (px)</label><div class="form-text mt-0 mb-1">Only used when "edge to edge" is off. Edge to edge always lines the member fields up with the other fields.</div><input class="form-control form-control-sm" type="number" min="0" max="150" name="design[members_padding_x]" value="<?= e($d['members_padding_x']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space above box (px)</label><input class="form-control form-control-sm" type="number" min="0" max="200" name="design[members_margin_top]" value="<?= e($d['members_margin_top']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space below box (px)</label><input class="form-control form-control-sm" type="number" min="0" max="200" name="design[members_margin_bottom]" value="<?= e($d['members_margin_bottom']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space between member rows (px)</label><input class="form-control form-control-sm" type="number" min="0" max="100" name="design[members_row_gap]" value="<?= e($d['members_row_gap']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Member card padding on phones (px)</label><input class="form-control form-control-sm" type="number" min="0" max="60" name="design[member_card_padding]" value="<?= e($d['member_card_padding']) ?>"><div class="form-text">Space inside each member card on small screens.</div></div>

          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">"Add additional members" button</h3></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Height (px)</label><input class="form-control form-control-sm" type="number" min="30" max="150" name="design[add_button_height]" value="<?= e($d['add_button_height']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Minimum width (% of form)</label><input class="form-control form-control-sm" type="number" min="0" max="100" name="design[add_button_width]" value="<?= e($d['add_button_width']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font size (px)</label><input class="form-control form-control-sm" type="number" min="8" max="40" name="design[add_button_font_size]" value="<?= e($d['add_button_font_size']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Letter spacing (px)</label><input class="form-control form-control-sm" type="number" step="0.5" min="0" max="20" name="design[add_button_letter_spacing]" value="<?= e($d['add_button_letter_spacing']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font weight</label><select class="form-select form-select-sm" name="design[add_button_weight]"><?php foreach ($weights as $k => $v): ?><option value="<?= $k ?>"<?= (string) $d['add_button_weight'] === (string) $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Corner radius (px)</label><input class="form-control form-control-sm" type="number" min="0" max="100" name="design[add_button_radius]" value="<?= e($d['add_button_radius']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Button position</label><select class="form-select form-select-sm" name="design[add_button_position]"><option value="outside">Below the coloured box</option><option value="inside"<?= ($d['add_button_position'] ?? 'outside') === 'inside' ? ' selected' : '' ?>>Inside the coloured box</option></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space above button (px)</label><input class="form-control form-control-sm" type="number" min="0" max="150" name="design[add_button_margin_top]" value="<?= e($d['add_button_margin_top']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space below button (px)</label><input class="form-control form-control-sm" type="number" min="0" max="150" name="design[add_button_margin_bottom]" value="<?= e($d['add_button_margin_bottom']) ?>"></div>
          <div class="col-sm-6 col-lg-3 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="design[add_button_uppercase]" value="1" id="aup"<?= $d['add_button_uppercase'] === '1' ? ' checked' : '' ?>><label class="form-check-label small" for="aup">UPPERCASE text</label></div></div>

          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Field notes</h3><div class="form-text mt-0">Text shown under a field, e.g. "If you do not have a ticket yet...". You can also make a single note bold in the builder (Note &amp; help text).</div></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font size (px)</label><input class="form-control form-control-sm" type="number" min="10" max="30" name="design[note_size]" value="<?= e($d['note_size']) ?>"></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font weight</label><select class="form-select form-select-sm" name="design[note_weight]"><?php foreach ($weights as $k => $v): ?><option value="<?= $k ?>"<?= (string) $d['note_weight'] === (string) $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font style</label><select class="form-select form-select-sm" name="design[note_style]"><option value="normal">Normal</option><option value="italic"<?= $d['note_style'] === 'italic' ? ' selected' : '' ?>>Italic</option></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Space above note (px)</label><input class="form-control form-control-sm" type="number" min="0" max="60" name="design[note_margin_top]" value="<?= e($d['note_margin_top']) ?>"></div>
          <div class="col-12"><h3 class="h6 fw-bold mt-2 mb-0">Form box</h3></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Form max width (px)</label><input class="form-control form-control-sm" type="number" name="design[form_width]" value="<?= e($d['form_width']) ?>"></div>
          <div class="col-sm-6 col-lg-4"><label class="form-label small">Border radius (px)</label><input class="form-control form-control-sm" type="number" name="design[border_radius]" value="<?= e($d['border_radius']) ?>"></div>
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
<div class="modal fade" id="confirmPreviewModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header flex-wrap gap-2">
    <h5 class="modal-title me-2">Confirmation preview</h5>
    <select class="form-select form-select-sm w-auto" id="pvOption"></select>
    <div class="btn-group btn-group-sm" role="group"><button type="button" class="btn btn-outline-primary active" data-pv-w="100%">Desktop</button><button type="button" class="btn btn-outline-primary" data-pv-w="390px">Phone</button></div>
    <span class="small text-muted">Shows your current edits (not saved yet). Sample data: FB-000123, amount 100.</span>
    <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
  </div>
  <div class="modal-body" style="background:#eef1f4"><iframe name="confirmPreview" id="confirmPreview" style="display:block;width:100%;height:70vh;border:0;margin:0 auto;background:#fff;border-radius:10px;transition:width .2s"></iframe></div>
</div></div></div>
<?php
$defaults = json_encode(design_defaults());
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js" referrerpolicy="origin"></script><script>
$(function(){
  if (window.tinymce) tinymce.init({selector:"textarea.rich", menubar:false, branding:false, promotion:false, height:220, plugins:"lists link autolink image code", toolbar:"bold italic underline | forecolor | bullist numlist | link image | alignleft aligncenter alignright | code removeformat", convert_urls:false});
  $("[data-tab]").on("shown.bs.tab", function(){ $("#tabInput").val($(this).data("tab")); });
  function payNames(){ $("#payOptions .pay-opt").each(function(i){ $(this).find("[data-n]").each(function(){ this.name = "payment[options][" + i + "][" + $(this).data("n") + "]"; }); }); }
  function payToggle($o){ var a = $o.find(".pay-action").val(); $o.find(".pay-url").toggle(a === "redirect"); $o.find(".pay-auto").toggle(a !== "message"); }
  $("#payOptions .pay-opt").each(function(){ payToggle($(this)); });
  $("#payOptions").on("change", ".pay-action", function(){ payToggle($(this).closest(".pay-opt")); });
  var edSeq = 0;
  function edInit($scope){ if (!window.tinymce) return; $scope.find("textarea.pay-editor").each(function(){ if (!this.id) this.id = "payed" + (++edSeq); if (tinymce.get(this.id)) return;
    tinymce.init({target:this, menubar:false, branding:false, promotion:false, height:200, plugins:"lists link autolink code", toolbar:"bold italic underline | forecolor | bullist numlist | link | alignleft aligncenter | removeformat code", convert_urls:false, setup:function(ed){ ed.on("change keyup", function(){ ed.save(); }); }}); }); }
  function edRemove($scope){ if (!window.tinymce) return; $scope.find("textarea.pay-editor").each(function(){ var ed = this.id && tinymce.get(this.id); if (ed) { ed.save(); ed.remove(); } }); }
  edInit($("#payOptions"));
  $("#payOptions").on("click", ".pay-del", function(){ var $o = $(this).closest(".pay-opt"); edRemove($o); $o.remove(); payNames(); });
  $("#payOptions").on("click", ".pay-up", function(){ var $o = $(this).closest(".pay-opt"), $p = $o.prev(".pay-opt"); if (!$p.length) return; edRemove($o.add($p)); $p.before($o); edInit($o.add($p)); payNames(); });
  $("#payAdd").on("click", function(){ var $f = $("#payOptions .pay-opt").first(); edRemove($f); var $c = $f.clone(); edInit($f); $c.find("textarea.pay-editor").removeAttr("id").show(); $c.find("input,textarea").not(":checkbox").val(""); $c.find(":checkbox").val("1").prop("checked", true); $c.find(".pay-action").val("message"); $("#payOptions").append($c); edInit($c); payToggle($c); payNames(); $c.find("[data-n=label]").focus(); });
  function srcToggle(){ var f = $("[name=\'payment[amount_source]\']:checked").val() === "field"; $(".js-src-field").toggle(f); $(".js-src-calc").toggle(!f); }
  $("[name=\'payment[amount_source]\']").on("change", srcToggle); srcToggle();
  $("#settingsForm").on("submit", function(){ if (window.tinymce) tinymce.triggerSave(); payNames(); }); payNames();
  // ---- confirmation preview (posts the current, unsaved settings into the preview frame) ----
  function pvOptions(){ var $s = $("#pvOption"), cur = $s.val(); $s.empty().append($("<option value=\"\">").text("Without payment method")); $("#payOptions .pay-opt").each(function(i){ var l = $(this).find("[data-n=label]").val(); if (l) $s.append($("<option>").val(i).text("Payment: " + l)); }); if (cur !== null) $s.val(cur); }
  function pvRender(){ var f = document.getElementById("settingsForm"); if (window.tinymce) tinymce.triggerSave(); payNames();
    var $h = $("<input type=hidden name=preview_confirm value=1>").add($("<input type=hidden name=preview_option>").val($("#pvOption").val() || ""));
    $(f).append($h); var t = f.target, en = f.enctype; f.target = "confirmPreview"; f.enctype = "application/x-www-form-urlencoded"; HTMLFormElement.prototype.submit.call(f); f.target = t || ""; f.enctype = en; $h.remove(); }
  $(document).on("click", ".js-preview-confirm", function(){ pvOptions(); if (!$("#pvOption").val() && $("#pvOption option").length > 1 && $("[name=\'payment[enabled]\']").is(":checked")) { $("#pvOption").prop("selectedIndex", 1); } bootstrap.Modal.getOrCreateInstance(document.getElementById("confirmPreviewModal")).show(); pvRender(); });
  $("#pvOption").on("change", pvRender);
  $("[data-pv-w]").on("click", function(){ $("[data-pv-w]").removeClass("active"); $(this).addClass("active"); $("#confirmPreview").css("width", $(this).data("pv-w")); });
  $("#resetDesign").on("click", function(){ var d = ' . $defaults . '; $.each(d, function(k,v){ var $i = $("[name=\'design["+k+"]\']"); if ($i.is(":checkbox")) $i.prop("checked", v==="1"); else { $i.val(v); $i.prev("input[type=color]").val(v); } }); });
});</script>';
require __DIR__ . '/_footer.php';
