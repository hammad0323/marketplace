<?php
/**
 * Change the visitor's display currency.
 * AJAX: returns JSON. Plain form post (no JavaScript): redirects back.
 */
if (!is_post()) {
    json_response(['ok' => false], 405);
}
require_csrf();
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
