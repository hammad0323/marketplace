<?php
/**
 * Public form submission endpoint (AJAX, returns JSON).
 * Security: signed one-time token, honeypot, rate limit, full server-side
 * validation, transactional save with ticket row locking.
 */
require __DIR__ . '/includes/bootstrap.php';

header('X-Content-Type-Options: nosniff');
if (!is_post()) {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower(post('form_slug')));
$form = $slug ? db_row('SELECT * FROM forms WHERE slug = ?', [$slug]) : null;
if (!$form) {
    json_out(['ok' => false, 'message' => 'Form not found.'], 404);
}
$fs = form_settings($form);
$isPreview = post('preview') === '1' && current_admin();

list($open, $closedMsg) = form_is_open($form, $fs);
if (!$open && !$isPreview) {
    json_out(['ok' => false, 'message' => $closedMsg], 403);
}

// honeypot (bots fill every field)
if (post('fb_website') !== '') {
    json_out(['ok' => true, 'message' => 'Thank you.', 'html' => sanitize_html($fs['success_message'])]);
}

// signed token (works in cross-site iframes; one-time use via UNIQUE submit_token)
$nonce = form_token_verify(post('fb_token'), $form['id']);
if ($nonce === false) {
    json_out(['ok' => false, 'message' => 'Your session expired. Please reload the page and try again.', 'reload' => true], 419);
}
if (db_val('SELECT id FROM form_submissions WHERE submit_token = ?', [$nonce])) {
    json_out(['ok' => false, 'message' => 'This form has already been submitted. Reload the page to submit another response.', 'reload' => true], 409);
}

// rate limiting per IP + form
$limit = max(1, (int) setting('rate_limit', '10'));
if (!$isPreview && rate_hits('submit', 10, $form['id']) >= $limit) {
    json_out(['ok' => false, 'message' => 'Too many submissions from your network. Please wait a few minutes and try again.'], 429);
}

$tree = load_form_fields($form['id']);
$parsed = process_submission_input($form, $tree);

// payment method (amount is calculated on the server from the number of groups)
$payMethod = '';
$payAmount = 0;
if (payment_enabled_options($fs)) {
    $valMap = [];
    foreach ($parsed['values'] as $n => $it) {
        $valMap[$n] = is_array($it['value']) ? '' : $it['value'];
    }
    $payAmount = payment_amount($fs, $parsed['core']['ticket_count'], $valMap);
    $min = (float) ($fs['payment']['min_amount'] ?? 0);
    if (($fs['payment']['amount_source'] ?? '') === 'field' && $min > 0 && $payAmount > 0 && $payAmount < $min) {
        $parsed['errors']['f__' . $fs['payment']['amount_field']] = 'The minimum amount is ' . money($min, $fs['payment']['currency']) . '.';
    }
    if ($payAmount > 0) {
        $payMethod = post('payment_method');
        if (!payment_option($fs, $payMethod)) {
            $parsed['errors']['payment_method'] = 'Please choose a payment method.';
        }
    }
}
if ($parsed['errors']) {
    json_out(['ok' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $parsed['errors']], 422);
}

$res = save_submission($form, $parsed, 0, 'public', $nonce);
if (!$res['ok']) {
    $out = ['ok' => false, 'message' => $res['message'], 'errors' => $res['errors'] ?? []];
    if (!empty($res['ticket_conflict'])) {
        $out['tickets'] = ['taken' => tickets_taken_map(tree_ticket_pools($tree))];
    }
    json_out($out, 409);
}

rate_hit('submit', $form['id']);
try {
    notify_submission($form, $res['id']);
} catch (Throwable $e) {
    log_error('notify: ' . $e->getMessage());
}

$pay = $payMethod ? payment_start($form, $fs, $res['id'], $payMethod, $payAmount) : [];

// confirmation screen: message + description of the chosen payment method + closing text + button
$uidSafe = e($res['uid']);
$html = str_replace('{submission_id}', $uidSafe, sanitize_html($fs['success_message']));
if (!empty($pay['payment_description'])) {
    $html .= '<div class="fb-success-desc">' . $pay['payment_description'] . '</div>';
}
if (!empty($pay['payment_error'])) {
    $html .= '<div class="fb-form-message fb-show">' . e($pay['payment_error']) . '</div>';
}
if (trim(strip_tags($fs['success_footer'])) !== '') {
    $html .= '<div class="fb-success-footer">' . str_replace('{submission_id}', $uidSafe, sanitize_html($fs['success_footer'])) . '</div>';
}
if ($fs['show_reference'] === '1') {
    $html .= '<div class="fb-success-id">Reference: <strong>' . $uidSafe . '</strong></div>';
}
// buttons, side by side: [payment or "register again"] [return to homepage]
$buttons = [];
$homeIcon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/></svg>';
if (!empty($pay['payment_url'])) {
    $btn = ($pay['button_text'] ?? '') !== '' ? $pay['button_text'] : ($fs['pay_button_text'] ?: 'Proceed to Payment');
    $buttons[] = '<a class="fb-btn-submit fb-success-btn" href="' . e($pay['payment_url']) . '" target="_top" rel="noopener">' . e($btn) . '</a>';
} else {
    if ($fs['show_again_button'] === '1') {
        $buttons[] = '<a class="fb-btn-submit fb-success-btn" href="#" data-fb-again>' . e($fs['again_button_text'] ?: 'Submit Another Response') . '</a>';
    }
    if ($fs['show_home_button'] === '1') {
        $home = filter_var($fs['home_url'], FILTER_VALIDATE_URL) ? $fs['home_url'] : preg_replace('#^(https?://[^/]+).*$#', '$1/', BASE_URL);
        $btn = ($pay['button_text'] ?? '') !== '' ? $pay['button_text'] : ($fs['home_button_text'] ?: 'Return to Homepage');
        $buttons[] = '<a class="fb-btn-submit fb-success-btn' . ($buttons ? ' fb-btn-outline' : '') . '" href="' . e($home) . '" target="_top">' . ($buttons ? $homeIcon : '') . '<span>' . e($btn) . '</span></a>';
    }
}
if ($buttons) {
    $html .= '<div class="fb-success-actions' . (count($buttons) > 1 ? ' fb-actions-row' : '') . '">' . implode('', $buttons) . '</div>';
}
unset($pay['payment_description']);

json_out($pay + [
    'ok'       => true,
    'id'       => $res['uid'],
    'message'  => 'Submitted successfully.',
    'html'     => $html,
    'show_icon' => $fs['success_icon'] === '1',
    'icon_style' => $fs['success_icon_style'] === 'outline' ? 'outline' : 'solid',
    'icon_color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $fs['success_icon_color']) ? $fs['success_icon_color'] : '',
    'redirect' => (!$pay && filter_var($fs['redirect_url'], FILTER_VALIDATE_URL)) ? $fs['redirect_url'] : '',
]);
