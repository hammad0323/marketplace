<?php
/**
 * Visitors land here after Stripe / PayPal. The payment is verified
 * directly with the gateway (server-to-server) before it is marked paid.
 */
require __DIR__ . '/includes/bootstrap.php';
header('X-Content-Type-Options: nosniff');

$provider = get('provider');
$pid = (int) get('pid');
$payment = $pid ? db_row('SELECT * FROM payments WHERE id = ?', [$pid]) : null;
$state = 'error';
$message = 'We could not find this payment.';

if ($payment && in_array($provider, ['stripe', 'paypal', 'moneris'], true) && $payment['method'] === $provider && payment_check_sig($provider, $pid, get('sig'))) {
    if ($payment['status'] === 'paid') {
        $state = 'paid';
    } elseif (get('cancel') === '1') {
        payment_set_status($pid, 'cancelled', '', null, 'Cancelled by visitor on the payment page');
        $state = 'cancelled';
    } elseif ($provider === 'stripe' && get('session_id') !== '') {
        $state = stripe_verify_session($payment, get('session_id'));
    } elseif ($provider === 'moneris' && get('ticket') !== '') {
        $state = moneris_verify($payment, get('ticket'));
    } elseif ($provider === 'paypal' && get('token') !== '') {
        $state = paypal_capture($payment, get('token'));
    }
    $payment = db_row('SELECT * FROM payments WHERE id = ?', [$pid]);
}

$sub = $payment ? db_row('SELECT s.*, f.slug, f.title, f.settings FROM form_submissions s JOIN forms f ON f.id = s.form_id WHERE s.id = ?', [$payment['submission_id']]) : null;
$fs = $sub ? form_settings(['settings' => $sub['settings']]) : form_settings_defaults();
$amount = $payment ? money($payment['amount'], $payment['currency']) : '';

$titles = [
    'paid'      => ['Payment received', 'Thank you! Your payment of ' . $amount . ' was successful and your registration is confirmed.'],
    'pending'   => ['Payment processing', 'Your payment is being processed. You will receive confirmation once it completes.'],
    'cancelled' => ['Payment cancelled', 'Your registration is saved but the payment was not completed. Please contact us or try again to complete the payment.'],
    'failed'    => ['Payment failed', 'The payment could not be verified. Your registration is saved - please contact us to complete the payment.'],
    'error'     => ['Something went wrong', 'We could not confirm the payment right now. If you were charged, please contact us with your reference number.'],
];
list($title, $message) = $titles[$state] ?? $titles['error'];
$retry = '';
if ($payment && in_array($state, ['cancelled', 'failed'], true) && $sub) {
    $retry = url('payment-retry.php') . '?pid=' . $pid . '&sig=' . substr(hash_hmac('sha256', 'retry|' . $pid, app_secret()), 0, 24);
}
if ($state === 'paid' && $sub) {
    try {
        if (!db_val("SELECT id FROM submission_logs WHERE submission_id = ? AND action = 'payment_mail'", [$sub['id']])) {
            log_submission($sub['id'], 'payment_mail', 'Payment confirmation sent');
            $to = $fs['notify_email'] ?: setting('admin_email');
            foreach (array_filter(array_map('trim', explode(',', (string) $to))) as $addr) {
                send_mail($addr, 'Payment received: ' . $sub['submission_uid'], '<p>Payment of <b>' . e($amount) . '</b> via ' . e($payment['method_label'] ?: (payment_method_labels()[$payment['method']] ?? $payment['method'])) . ' received for submission <b>' . e($sub['submission_uid']) . '</b> (' . e($sub['title']) . ').</p>');
            }
            if ($sub['email']) {
                send_mail($sub['email'], 'Payment received - ' . $sub['title'], '<p>Thank you! We received your payment of <b>' . e($amount) . '</b>.</p><p>Reference: <b>' . e($sub['submission_uid']) . '</b></p>');
            }
        }
    } catch (Throwable $e) {
        log_error('payment mail: ' . $e->getMessage());
    }
}
$icon = ['paid' => '&#10003;', 'pending' => '&#8987;', 'cancelled' => '!', 'failed' => '&#10005;', 'error' => '!'][$state] ?? '!';
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/form.css')) ?>">
<style><?= form_design_css($fs) ?></style></head>
<body class="fb-body"><div class="fb-wrap"><div class="fb-form" style="max-width:640px">
  <div class="fb-success fb-pay-result fb-pay-<?= e($state) ?>">
    <div class="fb-success-icon"><?= $icon ?></div>
    <h2><?= e($title) ?></h2>
    <p><?= e($message) ?></p>
    <?php if ($sub): ?><div class="fb-success-id">Reference: <strong><?= e($sub['submission_uid']) ?></strong><?= $amount ? ' &middot; Amount: <strong>' . e($amount) . '</strong>' : '' ?></div><?php endif; ?>
    <?php if ($retry): ?><p style="margin-top:22px"><a class="fb-btn-submit" style="display:inline-block;width:auto;text-decoration:none" href="<?= e($retry) ?>">Try payment again</a></p><?php endif; ?>
  </div>
</div></div></body></html>
