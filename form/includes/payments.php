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
        'moneris' => 'Credit / Debit Card (Moneris)',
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

/** What can happen when a visitor picks a payment option. */
function payment_actions()
{
    return [
        'stripe'   => 'Open card payment (Stripe checkout)',
        'paypal'   => 'Open PayPal checkout',
        'moneris'  => 'Open card payment (Moneris Checkout)',
        'message'  => 'Show a message (cash, cheque, bank transfer, pledge...)',
        'redirect' => 'Redirect to a URL (your own payment link / page)',
    ];
}

/** Default options for a new form. */
function payment_default_options()
{
    return [
        ['key' => 'card', 'label' => 'Credit / Debit Card', 'action' => 'stripe', 'hint' => '', 'message' => '', 'url' => ''],
        ['key' => 'paypal', 'label' => 'PayPal', 'action' => 'paypal', 'hint' => '', 'message' => '', 'url' => ''],
        ['key' => 'bank', 'label' => 'Direct Bank Transfer', 'action' => 'message', 'hint' => '', 'message' => setting('bank_details'), 'url' => ''],
        ['key' => 'cheque', 'label' => 'Cheque', 'action' => 'message', 'hint' => '', 'message' => setting('cheque_details'), 'url' => ''],
        ['key' => 'cash', 'label' => 'Cash', 'action' => 'message', 'hint' => '', 'message' => "Thank you! Please pay {amount} in cash at our office and mention your reference {submission_id}.", 'url' => ''],
    ];
}

/** All configured payment options of a form (converts the old 4-method format). */
function payment_options(array $fs)
{
    $p = $fs['payment'];
    if (!empty($p['options']) && is_array($p['options'])) {
        $out = [];
        foreach ($p['options'] as $o) {
            if (!is_array($o) || trim($o['label'] ?? '') === '') {
                continue;
            }
            $out[] = array_merge(['key' => keyify($o['label']), 'action' => 'message', 'hint' => '', 'message' => '', 'url' => '', 'auto_redirect' => '1', 'button_text' => ''], $o);
        }
        return $out;
    }
    // legacy: methods = [stripe, paypal, bank, cheque]
    $map = ['stripe' => 'card', 'paypal' => 'paypal', 'bank' => 'bank', 'cheque' => 'cheque'];
    $defaults = [];
    foreach (payment_default_options() as $o) {
        $defaults[$o['key']] = $o;
    }
    $out = [];
    foreach ((array) ($p['methods'] ?? []) as $m) {
        if (isset($map[$m])) {
            $o = $defaults[$map[$m]];
            $o['key'] = $m;
            $out[] = $o;
        }
    }
    return $out;
}

function payment_gateway_ready($action)
{
    if ($action === 'stripe') {
        return setting('stripe_secret_key') !== '';
    }
    if ($action === 'paypal') {
        return setting('paypal_client_id') !== '' && setting('paypal_secret') !== '';
    }
    if ($action === 'moneris') {
        return setting('moneris_store_id') !== '' && setting('moneris_api_token') !== '' && setting('moneris_checkout_id') !== '';
    }
    return true;
}

/** Options shown to visitors (payment on + gateway configured). */
function payment_enabled_options(array $fs)
{
    if (($fs['payment']['enabled'] ?? '0') !== '1') {
        return [];
    }
    return array_values(array_filter(payment_options($fs), function ($o) {
        return payment_gateway_ready($o['action']) || trim((string) $o['message']) !== '';
    }));
}

/** Backwards compatible name. */
function payment_enabled_methods(array $fs)
{
    return array_column(payment_enabled_options($fs), 'key');
}

function payment_option(array $fs, $key)
{
    foreach (payment_enabled_options($fs) as $o) {
        if ($o['key'] === $key) {
            return $o;
        }
    }
    return null;
}

/**
 * Amount due.
 *  amount_source = calculated : fixed amount + price per member x number of repeater groups
 *  amount_source = field      : value of a Number field (e.g. Contribution Amount) + fixed amount
 */
function payment_amount(array $fs, $groupCount, array $values = [])
{
    $p = $fs['payment'];
    if (($p['amount_source'] ?? 'calculated') === 'field') {
        $v = $values[$p['amount_field'] ?? ''] ?? 0;
        $total = (float) (is_numeric($v) ? $v : 0) + (float) $p['base_amount'];
    } else {
        $total = (float) $p['base_amount'] + (float) $p['per_member'] * max(0, (int) $groupCount);
    }
    return round(max(0, $total), 2);
}

/** Replace {submission_id} {amount} {name} {email} {method} in a text. */
/** Does a description contain HTML from the text editor (otherwise it is plain text)? */
function fb_is_html($text)
{
    return (bool) preg_match('/<(p|br|strong|b|em|i|u|s|ul|ol|li|a|h[1-6]|div|span|blockquote)\b/i', (string) $text);
}

/** Description of a payment option as safe HTML (editor HTML or plain text), with placeholders filled. */
function payment_description_html($text, array $sub, $amount, $cur, $label)
{
    if (trim(strip_tags((string) $text)) === '') {
        return '';
    }
    if (fb_is_html($text)) {
        // values typed by the visitor are escaped before they go into the HTML
        $vals = [
            '{submission_id}' => e($sub['submission_uid']), '{amount}' => e(money($amount, $cur)), '{currency}' => e($cur),
            '{name}' => e(trim($sub['first_name'] . ' ' . $sub['last_name'])), '{email}' => e($sub['email']), '{phone}' => e($sub['phone']), '{method}' => e($label),
        ];
        return sanitize_html(strtr((string) $text, $vals));
    }
    return fb_text_html(payment_placeholders($text, $sub, $amount, $cur, $label));
}

function payment_placeholders($text, array $sub, $amount, $cur, $label, $urlEncode = false)
{
    $vals = [
        '{submission_id}' => $sub['submission_uid'],
        '{amount}'        => $urlEncode ? number_format((float) $amount, 2, '.', '') : money($amount, $cur),
        '{currency}'      => $cur,
        '{name}'          => trim($sub['first_name'] . ' ' . $sub['last_name']),
        '{email}'         => $sub['email'],
        '{phone}'         => $sub['phone'],
        '{method}'        => $label,
    ];
    if ($urlEncode) {
        $vals = array_map('rawurlencode', $vals);
    }
    return strtr((string) $text, $vals);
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

function payment_create_record($submissionId, $method, $amount, $currency, $label = '')
{
    $label = $label !== '' ? $label : (payment_method_labels()[$method] ?? ucfirst($method));
    $id = db_exec('INSERT INTO payments (submission_id, method, method_label, amount, currency, status, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
        [(int) $submissionId, $method, mb_substr($label, 0, 120), (float) $amount, $currency, 'pending']);
    db_exec("UPDATE form_submissions SET payment_status = 'pending', payment_method = ?, amount = ?, currency = ? WHERE id = ?",
        [mb_substr($label, 0, 120), (float) $amount, $currency, (int) $submissionId]);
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
    log_submission($p['submission_id'], 'payment_' . $status, ($p['method_label'] ?? '' ?: ucfirst($p['method'])) . ' payment ' . money($p['amount'], $p['currency']) . ' marked ' . $status . ($txn ? ' (ref ' . $txn . ')' : '') . ($note ? ' - ' . $note : ''));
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

/**
 * Run the action of the chosen payment option right after a submission was saved.
 * Returns extra keys for the JSON response.
 */
function payment_start(array $form, array $fs, $submissionId, $optionKey, $amount)
{
    $opt = payment_option($fs, $optionKey);
    $sub = db_row('SELECT * FROM form_submissions WHERE id = ?', [(int) $submissionId]);
    if (!$opt || !$sub || $amount <= 0) {
        return [];
    }
    $cur = strtoupper($fs['payment']['currency'] ?: 'USD');
    $action = $opt['action'];
    $online = in_array($action, ['stripe', 'paypal', 'moneris'], true);
    $ready = !$online || payment_gateway_ready($action);
    $type = $online && $ready ? $action : ($action === 'redirect' ? 'redirect' : 'manual');
    $pid = payment_create_record($sub['id'], $type, $amount, $cur, $opt['label']);
    $payment = db_row('SELECT * FROM payments WHERE id = ?', [$pid]);
    $item = $fs['payment']['item_name'] !== '' ? $fs['payment']['item_name'] : $form['title'];
    $msg = trim((string) $opt['message']) !== '' ? payment_placeholders($opt['message'], $sub, $amount, $cur, $opt['label']) : '';
    $out = [
        'payment'             => ['method' => $opt['key'], 'label' => $opt['label'], 'amount' => money($amount, $cur)],
        'payment_description' => payment_description_html($opt['message'], $sub, $amount, $cur, $opt['label']),
        'auto_redirect'       => ($opt['auto_redirect'] ?? '1') === '1',
        'button_text'         => trim((string) ($opt['button_text'] ?? '')),
    ];
    if ($online && !$ready) {
        log_error('Payment option "' . $opt['label'] . '" uses ' . $action . ' but the gateway is not configured (Settings > Payment gateways).');
        $out['payment_description'] .= '<p class="fb-help">Online payment is not available at the moment. Our team will contact you to complete your payment.</p>';
        return $out;
    }
    if ($type === 'moneris') {
        // our own page hosts the Moneris Checkout widget; the ticket is created there
        $out['payment_url'] = moneris_pay_url($pid);
        return $out;
    }
    if ($type === 'stripe' || $type === 'paypal') {
        list($urlOut, $err) = $type === 'stripe'
            ? stripe_create_checkout($form, $sub, $payment, $item)
            : paypal_create_order($form, $sub, $payment, $item);
        if ($urlOut) {
            $out['payment_url'] = $urlOut;
        } else {
            payment_set_status($pid, 'failed', '', null, $err);
            $out['payment_error'] = $err . ' Your submission was saved (' . $sub['submission_uid'] . '). Please contact us to complete the payment.';
        }
        return $out;
    }
    if ($type === 'redirect') {
        $u = payment_placeholders($opt['url'], $sub, $amount, $cur, $opt['label'], true);
        if (filter_var($u, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $u)) {
            $out['payment_url'] = $u;
        }
    }
    return $out;
}

/** Plain text -> safe HTML: blank line = new paragraph, single line break = <br>. */
function fb_text_html($text)
{
    $text = trim(str_replace("\r", '', (string) $text));
    if ($text === '') {
        return '';
    }
    $html = '';
    foreach (preg_split("/\n\s*\n/", $text) as $para) {
        $html .= '<p>' . nl2br(e(trim($para))) . '</p>';
    }
    return $html;
}

/* ---------------- Moneris Checkout (Canada) ---------------- */

function moneris_env()
{
    return setting('moneris_mode', 'qa') === 'prod' ? 'prod' : 'qa';
}

function moneris_request_url()
{
    global $CONFIG;
    if (!empty($CONFIG['moneris_request_url'])) { // optional override (testing / proxies)
        return $CONFIG['moneris_request_url'];
    }
    return moneris_env() === 'prod'
        ? 'https://gateway.moneris.com/chktv2/request/request.php'
        : 'https://gatewayt.moneris.com/chktv2/request/request.php';
}

function moneris_js_url()
{
    return moneris_env() === 'prod'
        ? 'https://gateway.moneris.com/chktv2/js/chkt_v2.00.js'
        : 'https://gatewayt.moneris.com/chktv2/js/chkt_v2.00.js';
}

function moneris_pay_url($paymentId)
{
    $sig = substr(hash_hmac('sha256', 'moneris-pay|' . (int) $paymentId, app_secret()), 0, 24);
    return url('moneris-pay.php') . '?pid=' . (int) $paymentId . '&sig=' . $sig;
}

function moneris_pay_sig_ok($paymentId, $sig)
{
    $good = substr(hash_hmac('sha256', 'moneris-pay|' . (int) $paymentId, app_secret()), 0, 24);
    return is_string($sig) && hash_equals($good, $sig);
}

function moneris_call(array $body)
{
    $body = array_merge([
        'store_id'    => setting('moneris_store_id'),
        'api_token'   => setting('moneris_api_token'),
        'checkout_id' => setting('moneris_checkout_id'),
        'environment' => moneris_env(),
    ], $body);
    list($code, $res) = payment_http('POST', moneris_request_url(), ['Content-Type: application/json', 'Accept: application/json'], json_encode($body));
    return $res['response'] ?? ['success' => 'false', 'error' => $res];
}

/** Create a Moneris Checkout ticket for a payment. Returns [ticket|null, error|null]. */
function moneris_preload(array $payment, array $sub)
{
    $parts = preg_split('/\s+/', trim($sub['first_name'] . ' ' . $sub['last_name']), 2);
    // order numbers must be unique at Moneris, so add a timestamp for retries
    $orderNo = substr($sub['submission_uid'] . '-' . (int) $payment['id'] . '-' . time(), 0, 50);
    $res = moneris_call([
        'action'    => 'preload',
        'txn_total' => number_format((float) $payment['amount'], 2, '.', ''),
        'order_no'  => $orderNo,
        'cust_id'   => $sub['submission_uid'],
        'language'  => 'en',
        'contact_details' => [
            'first_name' => mb_substr($parts[0] ?? '', 0, 30),
            'last_name'  => mb_substr($parts[1] ?? '', 0, 30),
            'email'      => mb_substr($sub['email'], 0, 50),
            'phone'      => mb_substr(preg_replace('/[^0-9+]/', '', $sub['phone']), 0, 30),
        ],
    ]);
    if (($res['success'] ?? '') === 'true' && !empty($res['ticket'])) {
        db_exec('UPDATE payments SET provider_ref = ? WHERE id = ?', [$res['ticket'], (int) $payment['id']]);
        return [$res['ticket'], null];
    }
    log_error('Moneris preload failed: ' . json_encode($res));
    $err = 'Could not start the Moneris card payment.';
    if (!empty($res['error']) && is_array($res['error'])) {
        $first = reset($res['error']);
        if (is_array($first) && !empty($first['message'])) {
            $err .= ' (' . $first['message'] . ')';
        }
    }
    return [null, $err];
}

/** Ask Moneris for the receipt of a ticket and update the payment. Returns status string. */
function moneris_verify(array $payment, $ticket)
{
    if ($payment['provider_ref'] === '' || !hash_equals((string) $payment['provider_ref'], (string) $ticket)) {
        return 'failed';
    }
    $res = moneris_call(['action' => 'receipt', 'ticket' => $ticket]);
    if (($res['success'] ?? '') !== 'true') {
        log_error('Moneris receipt failed: ' . json_encode($res));
        return 'error';
    }
    $rc = $res['receipt'] ?? [];
    $cc = $rc['cc'] ?? [];
    $result = $rc['result'] ?? ($cc['result'] ?? '');
    $paidAmount = number_format((float) ($cc['amount'] ?? 0), 2, '.', '');
    if ($result === 'a' && $paidAmount === number_format((float) $payment['amount'], 2, '.', '')) {
        payment_set_status($payment['id'], 'paid', (string) ($cc['reference_no'] ?? ($cc['transaction_no'] ?? $ticket)), [
            'order_no' => $cc['order_no'] ?? '', 'transaction_no' => $cc['transaction_no'] ?? '', 'approval_code' => $cc['approval_code'] ?? '',
            'amount' => $paidAmount, 'card' => ($cc['card_type'] ?? '') . ' ' . substr((string) ($cc['first6last4'] ?? ''), -4),
        ]);
        return 'paid';
    }
    if ($result === 'a') {
        payment_set_status($payment['id'], 'failed', (string) ($cc['reference_no'] ?? ''), null, 'Amount mismatch: ' . $paidAmount);
        return 'failed';
    }
    payment_set_status($payment['id'], 'failed', '', null, 'Card declined at Moneris');
    return 'failed';
}
