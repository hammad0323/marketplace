<?php
/**
 * Single sign-on from The Hashir portal: /web/sso.php?token=...
 * The token is signed with HASHIR_SECRET, valid for 2 minutes and usable once.
 * The mosque's signage account is created on first use and linked to its Hashir profile.
 */
require __DIR__ . '/_bootstrap.php';
$p = hashir_verify_sso((string)($_GET['token'] ?? ''));
if (!$p || !hashir_enabled()) {
    http_response_code(403);
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Link expired</title>'
        . '<body style="font-family:sans-serif;padding:2rem;max-width:520px;margin:auto"><h1>This link has expired</h1><p>Please go back to The Hashir portal and open Screen Studio again.</p>'
        . '<p><a href="' . h(HASHIR_URL . '/portal/signage') . '">Back to The Hashir</a></p></body>';
    exit;
}
$venue = hashir_venue((int)$p['v']);   // details come from th_venue, not from the link
if (!$venue) { http_response_code(404); exit('Profile not found'); }
$u = hashir_link_venue($venue);
if ($problem = user_account_problem($u)) {
    http_response_code(403);
    exit(h($problem[0]));
}
hashir_web_sign_in($u, ($p['by'] ?? '') === 'admin' ? 'The Hashir admin' : 'The Hashir portal');
$next = preg_match('#^[a-z0-9_\-/]+\.php(\?[A-Za-z0-9=&_\-]*)?$#', (string)($p['next'] ?? '')) ? $p['next'] : 'dashboard.php';
header('Location: ' . web_url($next));
