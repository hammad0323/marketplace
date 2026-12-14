<?php
/**
 * Moneris Checkout page.
 * The visitor lands here after submitting a form with a "Moneris" payment option.
 * We create a fresh Moneris ticket (preload) and show the Moneris card form.
 * Card details are entered on Moneris' own secure frame - they never touch this server.
 * When Moneris reports the payment complete we verify the receipt server-to-server
 * (payment-return.php) before marking the submission as paid.
 */
require __DIR__ . '/includes/bootstrap.php';
header('X-Content-Type-Options: nosniff');

$pid = (int) get('pid');
$payment = $pid ? db_row('SELECT * FROM payments WHERE id = ?', [$pid]) : null;
if (!$payment || $payment['method'] !== 'moneris' || !moneris_pay_sig_ok($pid, get('sig'))) {
    http_response_code(400);
    exit('This payment link is not valid.');
}
$sub = db_row('SELECT s.*, f.title, f.settings FROM form_submissions s JOIN forms f ON f.id = s.form_id WHERE s.id = ?', [(int) $payment['submission_id']]);
$fs = form_settings(['settings' => $sub['settings']]);
$returnUrl = payment_return_url('moneris', $pid);

if ($payment['status'] === 'paid') {
    header('Location: ' . $returnUrl);
    exit;
}
if (in_array($payment['status'], ['cancelled', 'failed'], true)) {
    // allow another attempt on the same payment record
    db_exec("UPDATE payments SET status = 'pending' WHERE id = ?", [$pid]);
    db_exec("UPDATE form_submissions SET payment_status = 'pending' WHERE id = ?", [(int) $payment['submission_id']]);
}
if (rate_hits('moneris_preload', 10, $pid) >= 10) {
    http_response_code(429);
    exit('Too many attempts. Please wait a few minutes and try again.');
}
rate_hit('moneris_preload', $pid);
list($ticket, $error) = moneris_preload($payment, $sub);
$amount = money($payment['amount'], $payment['currency']);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Secure payment - <?= e($sub['title']) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/form.css')) ?>">
<style><?= form_design_css($fs) ?>
.mo-head{text-align:center;margin-bottom:18px}.mo-head h1{font-size:24px;margin:0 0 6px;color:var(--fb-heading,#011E5B)}
.mo-sum{display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;background:#f5f7fb;border-radius:12px;padding:14px 18px;margin-bottom:18px;font-size:15px}
#monerisCheckout{min-height:480px}.mo-msg{text-align:center;color:#555;padding:20px}.mo-err{background:#fdecea;color:#b71c1c;border-radius:12px;padding:14px 18px}
.mo-cancel{display:block;text-align:center;margin-top:14px;color:#777;font-size:14px}
</style></head>
<body class="fb-body"><div class="fb-wrap"><div class="fb-form" style="max-width:720px">
  <div class="mo-head"><h1>Secure card payment</h1><div class="fb-help">Processed by Moneris. Your card details are entered on Moneris' secure page.</div></div>
  <div class="mo-sum"><span><?= e($sub['title']) ?> &middot; Reference <b><?= e($sub['submission_uid']) ?></b></span><span>Total: <b><?= e($amount) ?></b></span></div>
  <?php if (!$ticket): ?>
    <div class="mo-err"><?= e($error) ?> Your submission was saved (<?= e($sub['submission_uid']) ?>). Please try again or contact us.</div>
    <a class="mo-cancel" href="<?= e($returnUrl . '&cancel=1') ?>">Back</a>
  <?php else: ?>
    <div id="monerisCheckout"><div class="mo-msg">Loading secure payment form...</div></div>
    <a class="mo-cancel" href="<?= e($returnUrl . '&cancel=1') ?>">Cancel payment</a>
    <script src="<?= e(moneris_js_url()) ?>"></script>
    <script>
    (function () {
      var ret = <?= json_encode($returnUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>, ticket = <?= json_encode($ticket, JSON_HEX_TAG) ?>;
      var done = false;
      function go(extra) { if (done) return; done = true; window.location.href = ret + extra; }
      if (typeof monerisCheckout !== 'function') {
        document.getElementById('monerisCheckout').innerHTML = '<div class="mo-err">The Moneris payment form could not be loaded. Please check your connection and reload this page.</div>';
        return;
      }
      var mc = new monerisCheckout();
      mc.setMode(<?= json_encode(moneris_env()) ?>);
      mc.setCheckoutDiv('monerisCheckout');
      mc.setCallback('page_loaded', function () {});
      mc.setCallback('cancel_transaction', function () { go('&cancel=1'); });
      mc.setCallback('error_event', function () { go('&ticket=' + encodeURIComponent(ticket)); });
      mc.setCallback('payment_receipt', function () { setTimeout(function () { go('&ticket=' + encodeURIComponent(ticket)); }, 2500); });
      mc.setCallback('payment_complete', function () { go('&ticket=' + encodeURIComponent(ticket)); });
      mc.startCheckout(ticket);
    })();
    </script>
  <?php endif; ?>
</div></div></body></html>
