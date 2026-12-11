<?php
/** GET player/status.php?device_token= -> {status, screen_code, claim_code, claim_expires_at} — polled by an unpaired TV. */
require __DIR__ . '/../lib/bootstrap.php';
ds_require_method('GET');
$token = strtolower((string) ($_GET['device_token'] ?? ''));
$device = preg_match('/^[a-f0-9]{64}$/', $token) ? db_one('SELECT * FROM th_display_devices WHERE device_token = ? LIMIT 1', 's', [$token]) : null;
if ($device === null) {
    ds_error('Unknown display. Please reload.', [], 404);
}
db_exec('UPDATE th_display_devices SET last_seen_at = NOW(), last_ip = ? WHERE id = ?', 'si', [ds_client_ip(), (int) $device['id']]);

if ($device['status'] === 'pending' && strtotime((string) $device['claim_expires_at']) < time()) {
    [$code, $exp] = ds_issue_claim_code((int) $device['id']);
    $device['claim_code'] = $code;
    $device['claim_expires_at'] = $exp;
}
$screenCode = null;
if ($device['status'] === 'paired' && $device['screen_id'] !== null) {
    $s = db_one('SELECT screen_code FROM th_display_screens WHERE id = ? AND deleted_at IS NULL', 'i', [(int) $device['screen_id']]);
    $screenCode = $s['screen_code'] ?? null;
}
ds_success([
    'status' => $device['status'],
    'screen_code' => $screenCode,
    'device_name' => $device['name'],
    'claim_code' => $device['status'] === 'pending' ? $device['claim_code'] : null,
    'claim_expires_at' => $device['status'] === 'pending' ? $device['claim_expires_at'] : null,
    'claim_url' => $device['status'] === 'pending' ? rtrim(DS_ADMIN_URL_BASE, '/') . '/#/devices/claim/' . $device['claim_code'] : null,
]);
