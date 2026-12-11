<?php
/**
 * POST player/register.php {device_uid, platform?, ...}
 *   -> {device_token, status, claim_code, claim_url, claim_expires_at, screen_code}
 *
 * Flow B. An unpaired TV registers itself and shows the claim code and QR.
 * Someone types the code (or scans the QR) in the web panel and picks a screen.
 * The TV polls player/status.php and starts playing as soon as it is claimed.
 */
require __DIR__ . '/../lib/bootstrap.php';
ds_require_method('POST');

$body = ds_body();
$uid = ds_clean_device_uid($body['device_uid'] ?? '');
$meta = ds_device_meta($body);

// Housekeeping: forget pending devices that were never claimed within a week.
db_exec("DELETE FROM th_display_devices WHERE status = 'pending' AND created_at < (NOW() - INTERVAL 7 DAY)");

$device = db_one('SELECT * FROM th_display_devices WHERE device_uid = ? LIMIT 1', 's', [$uid]);
if ($device === null || $device['status'] === 'revoked') {
    $recent = db_one(
        "SELECT COUNT(*) c FROM th_display_devices WHERE last_ip = ? AND status = 'pending' AND created_at > (NOW() - INTERVAL 1 HOUR)",
        's',
        [ds_client_ip()]
    );
    if ((int) ($recent['c'] ?? 0) >= 30) {
        ds_error('Too many new displays from this network. Please try again later.', [], 429);
    }
    $token = ds_generate_token();
    if ($device === null) {
        [, $id] = db_exec(
            "INSERT INTO th_display_devices (device_uid, device_token, platform, user_agent, app_version, screen_width, screen_height, status, last_seen_at, last_ip)
             VALUES (?,?,?,?,?,?,?, 'pending', NOW(), ?)",
            'sssssiis',
            [$uid, $token, $meta['platform'], $meta['user_agent'], $meta['app_version'], $meta['screen_width'], $meta['screen_height'], ds_client_ip()]
        );
    } else {
        $id = (int) $device['id'];
        db_exec(
            "UPDATE th_display_devices SET device_token = ?, status = 'pending', venue_id = NULL, screen_id = NULL, last_seen_at = NOW(), last_ip = ? WHERE id = ?",
            'ssi',
            [$token, ds_client_ip(), $id]
        );
    }
    $device = db_one('SELECT * FROM th_display_devices WHERE id = ?', 'i', [$id]);
}

if ($device['status'] === 'pending' && (empty($device['claim_code']) || strtotime((string) $device['claim_expires_at']) < time())) {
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
    'device_token' => $device['device_token'],
    'status' => $device['status'],
    'claim_code' => $device['status'] === 'pending' ? $device['claim_code'] : null,
    'claim_expires_at' => $device['status'] === 'pending' ? $device['claim_expires_at'] : null,
    'claim_url' => $device['status'] === 'pending' ? rtrim(DS_ADMIN_URL_BASE, '/') . '/#/devices/claim/' . $device['claim_code'] : null,
    'screen_code' => $screenCode,
]);
