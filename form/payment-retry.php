<?php
/** Restart an online payment for an existing submission (from the cancelled / failed page). */
require __DIR__ . '/includes/bootstrap.php';
$pid = (int) get('pid');
$sig = substr(hash_hmac('sha256', 'retry|' . $pid, app_secret()), 0, 24);
$old = $pid ? db_row('SELECT * FROM payments WHERE id = ?', [$pid]) : null;
if (!$old || !hash_equals($sig, (string) get('sig')) || !in_array($old['status'], ['cancelled', 'failed'], true) || !in_array($old['method'], ['stripe', 'paypal', 'moneris'], true)) {
    http_response_code(400);
    exit('This payment link is no longer valid.');
}
if (rate_hits('pay_retry', 10, $pid) >= 5) {
    http_response_code(429);
    exit('Too many attempts. Please wait a few minutes.');
}
rate_hit('pay_retry', $pid);
$sub = db_row('SELECT * FROM form_submissions WHERE id = ?', [$old['submission_id']]);
if ($sub['payment_status'] === 'paid') {
    exit('This registration is already paid. Thank you!');
}
$form = get_form($sub['form_id']);
$fs = form_settings($form);
$key = '';
foreach (payment_enabled_options($fs) as $o) {
    if ($o['action'] === $old['method'] && ($o['label'] === $old['method_label'] || $key === '')) {
        $key = $o['key'];
    }
}
$res = $key ? payment_start($form, $fs, $sub['id'], $key, (float) $old['amount']) : [];
if (!empty($res['payment_url'])) {
    header('Location: ' . $res['payment_url']);
    exit;
}
exit(e($res['payment_error'] ?? 'Could not start the payment.'));
