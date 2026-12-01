<?php
/**
 * Payments: Stripe Checkout, PayPal Orders v2, Direct Bank Transfer, Cheque.
 * Uses the gateways' REST APIs directly with cURL (no SDK / Composer needed).
 * Amounts are ALWAYS calculated on the server - never trusted from the browser.
 */

function payment_method_labels()
{
    return [
        'stripe' => 'Credit / Debit Card',
        'paypal' => 'PayPal',
        'bank'   => 'Direct Bank Transfer',
        'cheque' => 'Cheque',
    ];
}

function payment_currencies()
{
    return ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'NZD', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN', 'JPY', 'SGD', 'HKD', 'MXN', 'BRL', 'INR', 'PKR', 'AED', 'SAR', 'ZAR', 'MYR', 'PHP', 'THB'];
}

/** Currencies with no minor unit (Stripe expects whole numbers). */
function payment_zero_decimal($cur)
{
    return in_array(strtoupper($cur), ['JPY', 'KRW', 'VND', 'CLP', 'ISK', 'UGX', 'XAF', 'XOF', 'BIF', 'DJF', 'GNF', 'KMF', 'MGA', 'PYG', 'RWF', 'VUV', 'XPF'], true);
}

function money($amount, $cur)
{
    $sym = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'CAD' => 'CA$', 'AUD' => 'A$', 'NZD' => 'NZ$', 'JPY' => '¥', 'INR' => '₹', 'PKR' => 'Rs ', 'AED' => 'AED ', 'SAR' => 'SAR '][strtoupper($cur)] ?? (strtoupper($cur) . ' ');
    return $sym . number_format((float) $amount, payment_zero_decimal($cur) ? 0 : 2);
}

/** Is payment collection on for this form, and which methods are usable? */
function payment_enabled_methods(array $fs)
{
    $p = $fs['payment'];
    if (($p['enabled'] ?? '0') !== '1') {
        return [];
    }
    $out = [];
    foreach ((array) $p['methods'] as $m) {
        if ($m === 'stripe' && setting('stripe_secret_key') === '') {
            continue;
        }
        if ($m === 'paypal' && (setting('paypal_client_id') === '' || setting('paypal_secret') === '')) {
            continue;
        }
        if (isset(payment_method_labels()[$m])) {
            $out[] = $m;
        }
    }
    return $out;
}

/** Total = fixed amount + price per member x number of repeater groups (tickets). */
function payment_amount(array $fs, $groupCount)
{
    $p = $fs['payment'];
    $total = (float) $p['base_amount'] + (float) $p['per_member'] * max(0, (int) $groupCount);
    return round(max(0, $total), 2);
}

/* ---------------- HTTP helper ---------------- */

function payment_http($method, $url, array $headers = [], $body = null, $basicAuth = null)
{
    if (!function_exists('curl_init')) {
        return [0, ['error' => ['message' => 'The PHP cURL extension is required for online payments.']]];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    if ($basicAuth) {
        curl_setopt($ch, CURLOPT_USERPWD, $basicAuth);
    }
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($res === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return [0, ['error' => ['message' => 'Connection error: ' . $err]]];
    }
    curl_close($ch);
    $json = json_decode($res, true);
    return [$code, is_array($json) ? $json : ['raw' => $res]];
}

/* ---------------- records ---------------- */

function payment_create_record($submissionId, $method, $amount, $currency)
{
    $id = db_exec('INSERT INTO payments (submission_id, method, amount, currency, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
        [(int) $submissionId, $method, (float) $amount, $currency, 'pending']);
    db_exec("UPDATE form_submissions SET payment_status = 'pending', payment_method = ?, amount = ?, currency = ? WHERE id = ?",
        [$method, (float) $amount, $currency, (int) $submissionId]);
    return $id;
}

/** Set a payment's status and mirror it on the submission. */
function payment_set_status($paymentId, $status, $txn = '', $raw = null, $note = '')
{
    $p = db_row('SELECT * FROM payments WHERE id = ?', [(int) $paymentId]);
    if (!$p) {
        return false;
    }
    if ($p['status'] === 'paid' && $status === 'paid') {
        return true; // idempotent (return page + webhook)
    }
    db_exec('UPDATE payments SET status = ?, transaction_id = IF(? <> \'\', ?, transaction_id), raw_response = IFNULL(?, raw_response), note = IF(? <> \'\', ?, note), paid_at = ' . ($status === 'paid' ? 'NOW()' : 'paid_at') . ' WHERE id = ?',
        [$status, $txn, $txn, $raw === null ? null : json_encode($raw), $note, $note, (int) $paymentId]);
    db_exec('UPDATE form_submissions SET payment_status = ? WHERE id = ?', [$status, (int) $p['submission_id']]);
    if ($status === 'paid') {
        db_exec("UPDATE form_submissions SET status = 'confirmed' WHERE id = ? AND status IN ('new','pending')", [(int) $p['submission_id']]);
    }
    log_submission($p['submission_id'], 'payment_' . $status, ucfirst($p['method']) . ' payment ' . money($p['amount'], $p['currency']) . ' marked ' . $status . ($txn ? ' (ref ' . $txn . ')' : '') . ($note ? ' - ' . $note : ''));
    return true;
}

function payment_latest($submissionId)
{
    return db_row('SELECT * FROM payments WHERE submission_id = ? ORDER BY id DESC LIMIT 1', [(int) $submissionId]);
}

function payment_return_url($provider, $paymentId)
{
    $sig = substr(hash_hmac('sha256', $provider . '|' . (int) $paymentId, app_secret()), 0, 24);
    return url('payment-return.php') . '?provider=' . $provider . '&pid=' . (int) $paymentId . '&sig=' . $sig;
}

function payment_check_sig($provider, $paymentId, $sig)
{
    $good = substr(hash_hmac('sha256', $provider . '|' . (int) $paymentId, app_secret()), 0, 24);
    return is_string($sig) && hash_equals($good, $sig);
}

/* ---------------- Stripe Checkout ---------------- */

function stripe_minor($amount, $cur)
{
    return payment_zero_decimal($cur) ? (int) round($amount) : (int) round($amount * 100);
}

/** Returns [checkout_url|null, error|null] */
function stripe_create_checkout(array $form, array $sub, array $payment, $itemName)
{
    $ret = payment_return_url('stripe', $payment['id']);
    $params = [
        'mode'                 => 'payment',
        'success_url'          => $ret . '&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'           => $ret . '&cancel=1',
        'client_reference_id'  => (string) $sub['id'],
        'metadata[submission_id]' => (string) $sub['id'],
        'metadata[submission_uid]' => $sub['submission_uid'],
        'metadata[payment_id]' => (string) $payment['id'],
        'line_items[0][quantity]' => '1',
        'line_items[0][price_data][currency]' => strtolower($payment['currency']),
        'line_items[0][price_data][unit_amount]' => (string) stripe_minor($payment['amount'], $payment['currency']),
        'line_items[0][price_data][product_data][name]' => mb_substr($itemName, 0, 250),
        'line_items[0][price_data][product_data][description]' => 'Reference ' . $sub['submission_uid'] . ($sub['ticket_count'] ? ' - ' . (int) $sub['ticket_count'] . ' ticket(s)' : ''),
    ];
    if (filter_var($sub['email'], FILTER_VALIDATE_EMAIL)) {
        $params['customer_email'] = $sub['email'];
    }
    // keep {CHECKOUT_SESSION_ID} un-encoded
    $body = str_replace('%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', http_build_query($params));
    list($code, $res) = payment_http('POST', 'https://api.stripe.com/v1/checkout/sessions',
        ['Authorization: Bearer ' . setting('stripe_secret_key'), 'Content-Type: application/x-www-form-urlencoded'], $body);
    if ($code >= 200 && $code < 300 && !empty($res['url'])) {
        db_exec('UPDATE payments SET provider_ref = ? WHERE id = ?', [$res['id'], $payment['id']]);
        return [$res['url'], null];
    }
    log_error('Stripe create session failed: ' . json_encode($res));
    return [null, $res['error']['message'] ?? 'Could not start card payment.'];
}

/** Verify a Checkout Session with Stripe and update our record. Returns status string. */
function stripe_verify_session(array $payment, $sessionId)
{
    if ($payment['provider_ref'] !== '' && $payment['provider_ref'] !== $sessionId) {
        return 'failed';
    }
    list($code, $res) = payment_http('GET', 'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($sessionId),
        ['Authorization: Bearer ' . setting('stripe_secret_key')]);
    if ($code !== 200) {
        return 'error';
    }
    $expected = stripe_minor($payment['amount'], $payment['currency']);
    if (($res['payment_status'] ?? '') === 'paid' && (int) ($res['amount_total'] ?? 0) === $expected
        && (string) ($res['client_reference_id'] ?? '') === (string) $payment['submission_id']) {
        payment_set_status($payment['id'], 'paid', (string) ($res['payment_intent'] ?? $sessionId), ['id' => $res['id'], 'amount_total' => $res['amount_total'], 'currency' => $res['currency']]);
        return 'paid';
    }
    return 'pending';
}

/* ---------------- PayPal Orders v2 ---------------- */

function paypal_base()
{
    return setting('paypal_mode', 'sandbox') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
}

function paypal_token()
{
    list($code, $res) = payment_http('POST', paypal_base() . '/v1/oauth2/token',
        ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'], 'grant_type=client_credentials',
        setting('paypal_client_id') . ':' . setting('paypal_secret'));
    return $code === 200 ? ($res['access_token'] ?? null) : null;
}

function paypal_value($amount, $cur)
{
    return number_format((float) $amount, payment_zero_decimal($cur) ? 0 : 2, '.', '');
}

/** Returns [approve_url|null, error|null] */
function paypal_create_order(array $form, array $sub, array $payment, $itemName)
{
    $token = paypal_token();
    if (!$token) {
        return [null, 'Could not connect to PayPal. Please check the PayPal API credentials.'];
    }
    $ret = payment_return_url('paypal', $payment['id']);
    $order = [
        'intent' => 'CAPTURE',
        'purchase_units' => [[
            'reference_id' => $sub['submission_uid'],
            'custom_id'    => (string) $payment['id'],
            'description'  => mb_substr($itemName . ' - ' . $sub['submission_uid'], 0, 127),
            'amount'       => ['currency_code' => strtoupper($payment['currency']), 'value' => paypal_value($payment['amount'], $payment['currency'])],
        ]],
        'application_context' => [
            'brand_name'          => mb_substr(setting('site_name', 'Form Portal'), 0, 127),
            'user_action'         => 'PAY_NOW',
            'shipping_preference' => 'NO_SHIPPING',
            'return_url'          => $ret,
            'cancel_url'          => $ret . '&cancel=1',
        ],
    ];
    list($code, $res) = payment_http('POST', paypal_base() . '/v2/checkout/orders',
        ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'PayPal-Request-Id: fb-' . $payment['id'] . '-' . time()], json_encode($order));
    if ($code >= 200 && $code < 300 && !empty($res['id'])) {
        foreach ($res['links'] ?? [] as $l) {
            if (($l['rel'] ?? '') === 'approve' || ($l['rel'] ?? '') === 'payer-action') {
                db_exec('UPDATE payments SET provider_ref = ? WHERE id = ?', [$res['id'], $payment['id']]);
                return [$l['href'], null];
            }
        }
    }
    log_error('PayPal create order failed: ' . json_encode($res));
    return [null, $res['message'] ?? 'Could not start PayPal payment.'];
}

/** Capture an approved order. Returns status string. */
function paypal_capture(array $payment, $orderId)
{
    if ($payment['provider_ref'] !== '' && $payment['provider_ref'] !== $orderId) {
        return 'failed';
    }
    $token = paypal_token();
    if (!$token) {
        return 'error';
    }
    list($code, $res) = payment_http('POST', paypal_base() . '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture',
        ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'PayPal-Request-Id: fb-cap-' . $payment['id']], '{}');
    if ($code === 422 && strpos(json_encode($res), 'ORDER_ALREADY_CAPTURED') !== false) {
        list($code, $res) = payment_http('GET', paypal_base() . '/v2/checkout/orders/' . rawurlencode($orderId), ['Authorization: Bearer ' . $token]);
    }
    if ($code >= 200 && $code < 300 && ($res['status'] ?? '') === 'COMPLETED') {
        $cap = $res['purchase_units'][0]['payments']['captures'][0] ?? [];
        $paidValue = $cap['amount']['value'] ?? ($res['purchase_units'][0]['amount']['value'] ?? '');
        $paidCur = $cap['amount']['currency_code'] ?? ($res['purchase_units'][0]['amount']['currency_code'] ?? '');
        if ($paidValue === paypal_value($payment['amount'], $payment['currency']) && strtoupper($paidCur) === strtoupper($payment['currency'])) {
            payment_set_status($payment['id'], 'paid', $cap['id'] ?? $orderId, ['order' => $orderId, 'capture' => $cap['id'] ?? '', 'amount' => $paidValue . ' ' . $paidCur]);
            return 'paid';
        }
        payment_set_status($payment['id'], 'failed', $cap['id'] ?? $orderId, null, 'Amount mismatch: ' . $paidValue . ' ' . $paidCur);
        return 'failed';
    }
    log_error('PayPal capture failed: ' . json_encode($res));
    return 'error';
}

/** Start the chosen payment right after a submission was saved. Returns array for the JSON response. */
function payment_start(array $form, array $fs, $submissionId, $method)
{
    $sub = db_row('SELECT * FROM form_submissions WHERE id = ?', [(int) $submissionId]);
    $amount = payment_amount($fs, $sub['ticket_count']);
    if ($amount <= 0) {
        return [];
    }
    $cur = strtoupper($fs['payment']['currency'] ?: 'USD');
    $pid = payment_create_record($sub['id'], $method, $amount, $cur);
    $payment = db_row('SELECT * FROM payments WHERE id = ?', [$pid]);
    $item = $fs['payment']['item_name'] !== '' ? $fs['payment']['item_name'] : $form['title'];
    $out = ['payment' => ['method' => $method, 'label' => payment_method_labels()[$method], 'amount' => money($amount, $cur)]];

    if ($method === 'stripe' || $method === 'paypal') {
        list($urlOut, $err) = $method === 'stripe'
            ? stripe_create_checkout($form, $sub, $payment, $item)
            : paypal_create_order($form, $sub, $payment, $item);
        if ($urlOut) {
            $out['payment_url'] = $urlOut;
        } else {
            payment_set_status($pid, 'failed', '', null, $err);
            $out['payment_error'] = $err . ' Your registration was saved (' . $sub['submission_uid'] . '). Please contact us to complete the payment.';
        }
        return $out;
    }
    $details = $method === 'bank' ? setting('bank_details') : setting('cheque_details');
    $out['payment_instructions'] = '<div class="fb-pay-instructions"><h4>' . e(payment_method_labels()[$method]) . ' &mdash; ' . e(money($amount, $cur)) . '</h4><p>'
        . nl2br(e(str_replace(['{submission_id}', '{amount}'], [$sub['submission_uid'], money($amount, $cur)], $details))) . '</p>'
        . '<p class="fb-pay-ref">Payment reference: <strong>' . e($sub['submission_uid']) . '</strong></p></div>';
    return $out;
}
