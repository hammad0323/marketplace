<?php
/**
 * POST sso.php {token}  -> same response as login.php
 *
 * Single sign-on from the existing The Hashir mosque dashboard: the dashboard
 * links to /signage/#/sso/{token}, where token = base64url(payload) . "." .
 * base64url(hmac_sha256(payload, DS_SSO_SECRET)) and payload is
 * {"venue_id":123,"exp":<unix time, at most 5 minutes ahead>}.
 * See docs/INSTALL.md for the 6-line snippet to add to the dashboard.
 * Disabled unless DS_SSO_SECRET is set in config.local.php.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
if (!defined('DS_SSO_SECRET') || strlen((string) DS_SSO_SECRET) < 32) {
    ds_error('Single sign-on is not set up. Sign in with your username and password.', [], 501);
}
$raw = (string) (ds_body()['token'] ?? '');
$parts = explode('.', $raw);
$b64 = fn($s) => base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
if (count($parts) !== 2) {
    ds_error('This sign-in link is not valid.', [], 401);
}
$payloadJson = $b64($parts[0]);
$expected = hash_hmac('sha256', $payloadJson, DS_SSO_SECRET, true);
if (!hash_equals($expected, (string) $b64($parts[1]))) {
    ds_error('This sign-in link is not valid.', [], 401);
}
$payload = json_decode((string) $payloadJson, true);
$venueId = ds_int($payload['venue_id'] ?? null);
$exp = (int) ($payload['exp'] ?? 0);
if ($venueId === null || $exp < time() || $exp > time() + 600) {
    ds_error('This sign-in link has expired. Open Display Management from your dashboard again.', [], 401);
}
$venue = ds_venue_row($venueId);
if ($venue === null) {
    ds_error('Mosque not found.', [], 404);
}
[, , $enabled] = ds_venue_limits($venueId);
if (!$enabled) {
    ds_error('Digital signage is disabled for this mosque. Please contact The Hashir.', [], 403);
}
$token = ds_generate_token();
$expires = date('Y-m-d H:i:s', time() + ds_setting_int('auth_token_ttl_days', 90) * 86400);
db_exec('INSERT INTO th_display_auth_tokens (venue_id, token, device_label, expires_at) VALUES (?,?,?,?)', 'isss', [$venueId, $token, 'Dashboard sign-in', $expires]);
ds_audit('auth.sso', 'venue', $venueId, null, null, ['actor' => 'venue', 'venue_id' => $venueId]);
ds_success(['token' => $token, 'expires_at' => $expires, 'role' => 'venue', 'venue' => ds_venue_session_json($venue)], 'Signed in.');
