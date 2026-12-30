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

// confirmation screen (shared with the admin preview)
$html = render_confirmation_html($fs, $pay, $res['uid']);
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
