<?php
/** POST login.php {username, password, device_label?} -> {token, expires_at, venue} (mosque account). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
ds_login_throttle();

$body = ds_body();
$username = ds_str($body['username'] ?? null, 200);
$password = (string) ($body['password'] ?? '');
if ($username === null || $password === '') {
    ds_error('Username and password are required.', ['username' => 'Required', 'password' => 'Required'], 422);
}

$venue = db_one('SELECT * FROM th_venue WHERE username = ? LIMIT 1', 's', [$username]);
if ($venue === null || !ds_password_matches($venue['password'], $password)) {
    ds_audit('auth.login_failed', 'venue', $venue ? (int) $venue['venue_id'] : null, null, ['username' => $username],
        ['actor' => 'venue', 'venue_id' => $venue ? (int) $venue['venue_id'] : null]);
    ds_error('Incorrect username or password.', [], 401);
}
$venueId = (int) $venue['venue_id'];
[, , $enabled] = ds_venue_limits($venueId);
if (!$enabled) {
    ds_error('Digital signage is disabled for this mosque. Please contact The Hashir.', [], 403);
}

$token = ds_generate_token();
$ttl = ds_setting_int('auth_token_ttl_days', 90);
$expires = date('Y-m-d H:i:s', time() + $ttl * 86400);
db_exec(
    'INSERT INTO th_display_auth_tokens (venue_id, token, device_label, expires_at) VALUES (?,?,?,?)',
    'isss',
    [$venueId, $token, ds_str($body['device_label'] ?? null, 150), $expires]
);
ds_audit('auth.login', 'venue', $venueId, null, null, ['actor' => 'venue', 'venue_id' => $venueId]);

ds_success(['token' => $token, 'expires_at' => $expires, 'role' => 'venue', 'venue' => ds_venue_session_json($venue)], 'Signed in.');
