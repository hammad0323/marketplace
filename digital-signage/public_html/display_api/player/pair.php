<?php
/**
 * POST player/pair.php {pairing_code, screen_code?, device_uid, platform?, app_version?, screen_width?, screen_height?}
 *   -> {device_token, screen_code, screen_name, public_url}
 *
 * Flow A. The 6-digit pairing code identifies exactly one screen. When the
 * request also carries a screen_code (the QR always does), both must belong
 * to the SAME screen, so a QR can never pair a TV with another screen.
 */
require __DIR__ . '/../lib/bootstrap.php';
ds_require_method('POST');

$failures = db_one(
    "SELECT COUNT(*) c FROM th_display_audit_logs WHERE action = 'device.pair_failed' AND ip_address = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)",
    's',
    [ds_client_ip()]
);
if ((int) ($failures['c'] ?? 0) >= 20) {
    ds_error('Too many wrong codes. Please wait 15 minutes and try again.', [], 429);
}

$body = ds_body();
$uid = ds_clean_device_uid($body['device_uid'] ?? '');
$pairing = preg_replace('/\D/', '', (string) ($body['pairing_code'] ?? ''));
$screenCode = isset($body['screen_code']) ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $body['screen_code'])) : null;

$screen = strlen($pairing) === 6
    ? db_one('SELECT * FROM th_display_screens WHERE pairing_code = ? AND deleted_at IS NULL LIMIT 1', 's', [$pairing])
    : null;

if ($screen === null || ($screenCode !== null && $screenCode !== '' && !hash_equals((string) $screen['screen_code'], $screenCode))) {
    ds_audit('device.pair_failed', 'screen', $screen ? (int) $screen['id'] : null, null, ['screen_code' => $screenCode], ['actor' => 'device']);
    ds_error('That pairing code is not valid. Check the code on the dashboard (it changes if someone issued a new one).', ['pairing_code' => 'Invalid'], 404);
}
[, , $enabled] = ds_venue_limits((int) $screen['venue_id']);
if (!$enabled) {
    ds_error('Digital signage is disabled for this mosque.', [], 403);
}

$device = ds_bind_device($uid, $screen, ds_device_meta($body), ds_str($body['name'] ?? null, 150));
ds_audit('device.pair', 'device', (int) $device['id'], null, ['screen_id' => (int) $screen['id']], ['actor' => 'device', 'venue_id' => (int) $screen['venue_id']]);

ds_success([
    'device_id' => (int) $device['id'],
    'device_token' => $device['device_token'],
    'device_name' => $device['name'],
    'screen_code' => $screen['screen_code'],
    'screen_name' => $screen['name'],
    'public_url' => ds_public_url($screen['screen_code']),
], 'Paired. Starting playback.');
