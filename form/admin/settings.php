<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Settings';
$activeNav = 'settings';
require_admin();
if (is_post()) {
    csrf_check();
    set_setting('site_name', post('site_name') ?: 'Form Portal');
    $ae = post('admin_email');
    set_setting('admin_email', filter_var($ae, FILTER_VALIDATE_EMAIL) ? $ae : '');
    $mf = post('mail_from');
    set_setting('mail_from', filter_var($mf, FILTER_VALIDATE_EMAIL) ? $mf : '');
    set_setting('pretty_urls', post('pretty_urls') === '1' ? '1' : '0');
    set_setting('rate_limit', (string) max(1, (int) post('rate_limit')));
    set_setting('per_page', (string) (in_array((int) post('per_page'), [10, 25, 50, 100], true) ? (int) post('per_page') : 25));
    set_setting('date_format', in_array(post('date_format'), ['d M Y', 'Y-m-d', 'd/m/Y', 'm/d/Y'], true) ? post('date_format') : 'd M Y');
    $tz = post('timezone');
    set_setting('timezone', in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC');
    set_setting('paypal_mode', post('paypal_mode') === 'live' ? 'live' : 'sandbox');
    set_setting('paypal_client_id', post('paypal_client_id'));
    set_setting('moneris_mode', post('moneris_mode') === 'prod' ? 'prod' : 'qa');
    set_setting('moneris_store_id', mb_substr(post('moneris_store_id'), 0, 50));
    set_setting('moneris_checkout_id', mb_substr(post('moneris_checkout_id'), 0, 50));
    foreach (['paypal_secret', 'stripe_secret_key', 'stripe_webhook_secret', 'moneris_api_token'] as $k) {
        $v = post($k);
        if ($v !== '' && strpos($v, '••••') === false) {
            set_setting($k, $v);
        }
        if (post($k . '_clear') === '1') {
            set_setting($k, '');
        }
    }
    set_setting('bank_details', substr((string) ($_POST['bank_details'] ?? ''), 0, 3000));
    set_setting('cheque_details', substr((string) ($_POST['cheque_details'] ?? ''), 0, 3000));
    flash('success', 'Settings saved.');
    redirect('admin/settings.php');
}
require __DIR__ . '/_header.php';
?>
<form method="post" class="card card-soft" style="max-width:860px">
  <?= csrf_field() ?>
  <div class="card-body p-4">
    <h2 class="h6 fw-bold mb-3">General</h2>
    <div class="row g-3 mb-4">
      <div class="col-md-6"><label class="form-label">Site / organisation name</label><input class="form-control" name="site_name" value="<?= e(setting('site_name')) ?>"></div>
      <div class="col-md-6"><label class="form-label">Timezone</label><select class="form-select js-select2-admin" name="timezone"><?php foreach (timezone_identifiers_list() as $tz): ?><option<?= setting('timezone') === $tz ? ' selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label">Date format</label><select class="form-select" name="date_format"><?php foreach (['d M Y', 'Y-m-d', 'd/m/Y', 'm/d/Y'] as $df): ?><option value="<?= $df ?>"<?= setting('date_format') === $df ? ' selected' : '' ?>><?= date($df) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label">Rows per page</label><select class="form-select" name="per_page"><?php foreach ([10, 25, 50, 100] as $pp): ?><option<?= (int) setting('per_page') === $pp ? ' selected' : '' ?>><?= $pp ?></option><?php endforeach; ?></select></div>
    </div>
    <h2 class="h6 fw-bold mb-3">Email</h2>
    <div class="row g-3 mb-4">
      <div class="col-md-6"><label class="form-label">Admin notification email</label><input class="form-control" type="email" name="admin_email" value="<?= e(setting('admin_email')) ?>"></div>
      <div class="col-md-6"><label class="form-label">"From" address</label><input class="form-control" type="email" name="mail_from" value="<?= e(setting('mail_from')) ?>" placeholder="no-reply@yourdomain.com"><div class="form-text">Use an address on your own domain for better delivery.</div></div>
    </div>
    <h2 class="h6 fw-bold mb-3">Public forms &amp; security</h2>
    <div class="row g-3">
      <div class="col-md-6"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="pretty_urls" value="1" id="pu"<?= setting('pretty_urls') === '1' ? ' checked' : '' ?>><label class="form-check-label" for="pu">Pretty URLs (<code>/f/form-name</code>)</label></div><div class="form-text">Turn off if links show 404 (server without mod_rewrite). Links then use <code>public.php?slug=</code>.</div></div>
      <div class="col-md-6"><label class="form-label">Max submissions per visitor per 10 minutes</label><input class="form-control" type="number" min="1" name="rate_limit" value="<?= e(setting('rate_limit')) ?>"></div>
    </div>
    <hr class="my-4" id="payments">
    <h2 class="h6 fw-bold mb-1">Payment gateways</h2>
    <p class="small text-muted mb-3">Turn payments on per form in <b>Form &rarr; Settings &rarr; Payment</b>. Secret keys are stored in your database and never shown again in full.</p>
    <?php $mask = function ($k) { $v = setting($k); return $v === '' ? '' : '••••••••' . substr($v, -4); }; ?>
    <div class="row g-3 mb-3">
      <div class="col-12"><div class="fw-semibold small text-uppercase text-muted">Stripe (card payments)</div></div>
      <div class="col-md-6"><label class="form-label">Secret key</label><input class="form-control" name="stripe_secret_key" value="<?= e($mask('stripe_secret_key')) ?>" placeholder="sk_live_... or sk_test_..." autocomplete="off"><?php if (setting('stripe_secret_key')): ?><label class="small"><input type="checkbox" name="stripe_secret_key_clear" value="1"> Remove key</label><?php endif; ?></div>
      <div class="col-md-6"><label class="form-label">Webhook signing secret <span class="text-muted small">(optional, recommended)</span></label><input class="form-control" name="stripe_webhook_secret" value="<?= e($mask('stripe_webhook_secret')) ?>" placeholder="whsec_..." autocomplete="off"><div class="form-text">Webhook URL: <code><?= e(url('stripe-webhook.php')) ?></code> &middot; event <code>checkout.session.completed</code></div></div>
    </div>
    <div class="row g-3 mb-3">
      <div class="col-12"><div class="fw-semibold small text-uppercase text-muted">PayPal</div></div>
      <div class="col-md-3"><label class="form-label">Mode</label><select class="form-select" name="paypal_mode"><option value="sandbox"<?= setting('paypal_mode') !== 'live' ? ' selected' : '' ?>>Sandbox (testing)</option><option value="live"<?= setting('paypal_mode') === 'live' ? ' selected' : '' ?>>Live</option></select></div>
      <div class="col-md-5"><label class="form-label">Client ID</label><input class="form-control" name="paypal_client_id" value="<?= e(setting('paypal_client_id')) ?>" autocomplete="off"></div>
      <div class="col-md-4"><label class="form-label">Secret</label><input class="form-control" name="paypal_secret" value="<?= e($mask('paypal_secret')) ?>" autocomplete="off"><?php if (setting('paypal_secret')): ?><label class="small"><input type="checkbox" name="paypal_secret_clear" value="1"> Remove secret</label><?php endif; ?></div>
      <div class="col-12 form-text mt-0">Create REST API credentials at developer.paypal.com &rarr; Apps &amp; Credentials.</div>
    </div>
    <div class="row g-3 mb-3">
      <div class="col-12"><div class="fw-semibold small text-uppercase text-muted">Moneris (Moneris Checkout &ndash; Canada)</div></div>
      <div class="col-md-3"><label class="form-label">Mode</label><select class="form-select" name="moneris_mode"><option value="qa"<?= setting('moneris_mode') !== 'prod' ? ' selected' : '' ?>>Testing (QA / sandbox)</option><option value="prod"<?= setting('moneris_mode') === 'prod' ? ' selected' : '' ?>>Live (production)</option></select></div>
      <div class="col-md-3"><label class="form-label">Store ID</label><input class="form-control" name="moneris_store_id" value="<?= e(setting('moneris_store_id')) ?>" placeholder="e.g. store5" autocomplete="off"></div>
      <div class="col-md-3"><label class="form-label">API Token</label><input class="form-control" name="moneris_api_token" value="<?= e($mask('moneris_api_token')) ?>" autocomplete="off"><?php if (setting('moneris_api_token')): ?><label class="small"><input type="checkbox" name="moneris_api_token_clear" value="1"> Remove token</label><?php endif; ?></div>
      <div class="col-md-3"><label class="form-label">Checkout ID</label><input class="form-control" name="moneris_checkout_id" value="<?= e(setting('moneris_checkout_id')) ?>" placeholder="chkt..." autocomplete="off"></div>
      <div class="col-12 form-text mt-0">In the Moneris Merchant Resource Center: <b>Admin &rarr; Store Settings</b> shows your Store ID and API Token; <b>Admin &rarr; Moneris Checkout Config</b> &rarr; create a profile to get the Checkout ID (Checkout type: <i>I want to use the Moneris Checkout page</i>, transaction type <i>Purchase</i>, order processing <i>Process transaction</i>). Moneris charges in your store's currency (usually CAD) &ndash; set the form currency to match.</div>
    </div>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label">Direct bank transfer instructions</label><textarea class="form-control" rows="6" name="bank_details"><?= e(setting('bank_details')) ?></textarea></div>
      <div class="col-md-6"><label class="form-label">Cheque instructions</label><textarea class="form-control" rows="6" name="cheque_details"><?= e(setting('cheque_details')) ?></textarea></div>
      <div class="col-12 form-text mt-1">Shown on the form and after submitting. Placeholders: <code>{submission_id}</code>, <code>{amount}</code>. Bank / cheque entries stay <b>Pending</b> until you mark them paid on the submission page.</div>
    </div>
  </div>
  <div class="card-footer bg-transparent text-end"><button class="btn btn-primary">Save settings</button></div>
</form>
<?php require __DIR__ . '/_footer.php';
