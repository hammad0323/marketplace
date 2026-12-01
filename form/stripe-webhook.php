<?php
/**
 * Optional Stripe webhook (recommended): marks payments as paid even if the
 * visitor closes the browser before returning. In Stripe Dashboard add an
 * endpoint https://yoursite.com/form/stripe-webhook.php for the event
 * "checkout.session.completed" and paste the signing secret in Settings.
 */
require __DIR__ . '/includes/bootstrap.php';

$secret = setting('stripe_webhook_secret');
$payload = file_get_contents('php://input');
$header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
if ($secret === '' || $payload === '' || $header === '') {
    http_response_code(400);
    exit('missing');
}
$t = '';
$sigs = [];
foreach (explode(',', $header) as $part) {
    $kv = explode('=', trim($part), 2);
    if (count($kv) === 2) {
        if ($kv[0] === 't') {
            $t = $kv[1];
        } elseif ($kv[0] === 'v1') {
            $sigs[] = $kv[1];
        }
    }
}
$expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
$valid = false;
foreach ($sigs as $s) {
    if (hash_equals($expected, $s)) {
        $valid = true;
    }
}
if (!$valid || abs(time() - (int) $t) > 600) {
    http_response_code(400);
    exit('bad signature');
}
$event = json_decode($payload, true);
if (($event['type'] ?? '') === 'checkout.session.completed' || ($event['type'] ?? '') === 'checkout.session.async_payment_succeeded') {
    $session = $event['data']['object'] ?? [];
    $pid = (int) ($session['metadata']['payment_id'] ?? 0);
    $payment = $pid ? db_row('SELECT * FROM payments WHERE id = ?', [$pid]) : null;
    if ($payment && $payment['method'] === 'stripe' && !empty($session['id'])) {
        stripe_verify_session($payment, $session['id']);
    }
}
http_response_code(200);
echo 'ok';
