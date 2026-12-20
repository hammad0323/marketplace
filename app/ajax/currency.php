<?php
/**
 * Change the visitor's display currency.
 * AJAX: returns JSON. Plain form post (no JavaScript): redirects back.
 */
if (!is_post()) {
    json_response(['ok' => false], 405);
}
require_csrf();
// Automatic detection from the device time zone (sent once per visit by app.js).
if (input('action') === 'detect') {
    $before = current_currency()['code'];
    if (empty($_SESSION['tz_checked']) && empty($_COOKIE[CURRENCY_COOKIE]) && empty($_SESSION['currency'])) {
        $_SESSION['tz_checked'] = 1;
        $cc = country_from_timezone(mb_substr(input('tz'), 0, 64));
        if ($cc !== '') {
            $_SESSION['tz_country'] = $cc;
        }
        $after = setting_bool('currency_auto_detect', true) ? currency_for_country($cc)['code'] : $before;
        json_response(['ok' => true, 'country' => $cc, 'currency' => $after, 'reload' => $after !== $before]);
    }
    json_response(['ok' => true, 'reload' => false]);
}
$ok = set_display_currency(input('code'));
if (!is_ajax()) {
    $back = (string) input('back', '/');
    // Only same-site relative paths, never another host.
    if (!preg_match('#^/(?!/)[^\s]*$#', $back)) {
        $back = path_url('');
    }
    redirect($back);
}
json_response(['ok' => $ok, 'message' => $ok ? '' : 'That currency is not available.'], $ok ? 200 : 422);
