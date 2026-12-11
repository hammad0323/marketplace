<?php
/**
 * Display devices (TVs / browsers / Android boxes / the mobile app in player
 * mode) and the two pairing flows:
 *
 *  A. Screen code -> device. The dashboard shows a 6-digit pairing code and a
 *     QR code. The QR opens /display/{SCREEN_CODE}?pair={PAIRING_CODE}. The TV
 *     either scans it with its camera, or someone types the 6 digits with the
 *     remote. The server only pairs when the pairing code belongs to that exact
 *     screen code.
 *  B. Device code -> dashboard (for TVs with no camera and an awkward remote).
 *     The unpaired TV shows its own short claim code and a QR. The admin types
 *     the code, or scans the QR with a phone, in the web panel and picks the
 *     screen. The TV, which is polling, starts playing.
 */

function ds_device_by_token(?string $token): ?array
{
    if ($token === null || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return db_one("SELECT * FROM th_display_devices WHERE device_token = ? AND status <> 'revoked' LIMIT 1", 's', [$token]);
}

function ds_clean_device_uid($uid): string
{
    $uid = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string) $uid));
    if (strlen($uid) !== 32) {
        ds_error('A valid device_uid (32 hex characters) is required.', ['device_uid' => 'Invalid'], 422);
    }
    return $uid;
}

function ds_device_meta(array $body): array
{
    $ua = substr((string) ($body['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500);
    return [
        'platform' => ds_str($body['platform'] ?? ds_guess_platform($ua), 100),
        'user_agent' => $ua,
        'app_version' => ds_str($body['app_version'] ?? null, 30),
        'screen_width' => ds_int($body['screen_width'] ?? null),
        'screen_height' => ds_int($body['screen_height'] ?? null),
    ];
}

function ds_guess_platform(string $ua): string
{
    $map = [
        'Tizen' => 'Samsung Tizen TV', 'Web0S' => 'LG webOS TV', 'webOS' => 'LG webOS TV',
        'AFT' => 'Amazon Fire TV', 'BRAVIA' => 'Sony Bravia', 'Android TV' => 'Android TV',
        'CrKey' => 'Chromecast', 'Android' => 'Android', 'iPad' => 'iPad', 'iPhone' => 'iPhone',
        'Windows' => 'Windows', 'Macintosh' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux',
    ];
    foreach ($map as $needle => $label) {
        if (stripos($ua, $needle) !== false) {
            return $label;
        }
    }
    return 'Browser';
}

/**
 * Creates or re-binds the device row for $uid to a screen and returns the row.
 * A device that was paired before keeps its id (and name) but gets a new token.
 */
function ds_bind_device(string $uid, array $screenRow, array $meta, ?string $name = null): array
{
    $token = ds_generate_token();
    $existing = db_one('SELECT * FROM th_display_devices WHERE device_uid = ? LIMIT 1', 's', [$uid]);
    $defaultName = $name ?? ($existing['name'] ?? null) ?? (($meta['platform'] ?: 'Display') . ' - ' . $screenRow['name']);
    if ($existing) {
        db_exec(
            "UPDATE th_display_devices
                SET venue_id = ?, screen_id = ?, device_token = ?, status = 'paired', claim_code = NULL, claim_expires_at = NULL,
                    name = ?, platform = ?, user_agent = ?, app_version = ?, screen_width = ?, screen_height = ?,
                    paired_at = NOW(), last_seen_at = NOW(), last_ip = ?
              WHERE id = ?",
            'iisssssiisi',
            [(int) $screenRow['venue_id'], (int) $screenRow['id'], $token, $defaultName, $meta['platform'], $meta['user_agent'],
             $meta['app_version'], $meta['screen_width'], $meta['screen_height'], ds_client_ip(), (int) $existing['id']]
        );
        $id = (int) $existing['id'];
    } else {
        [, $id] = db_exec(
            "INSERT INTO th_display_devices
               (venue_id, screen_id, device_uid, device_token, name, platform, user_agent, app_version, screen_width, screen_height,
                status, paired_at, last_seen_at, last_ip)
             VALUES (?,?,?,?,?,?,?,?,?,?, 'paired', NOW(), NOW(), ?)",
            'iissssssiis',
            [(int) $screenRow['venue_id'], (int) $screenRow['id'], $uid, $token, $defaultName, $meta['platform'], $meta['user_agent'],
             $meta['app_version'], $meta['screen_width'], $meta['screen_height'], ds_client_ip()]
        );
    }
    return db_one('SELECT * FROM th_display_devices WHERE id = ?', 'i', [$id]);
}

/** Dashboard-facing device JSON (never includes the token). */
function ds_device_json(array $d, array $screenNames = []): array
{
    $threshold = ds_setting_int('device_online_threshold_seconds', 180);
    $lastSeen = $d['last_seen_at'] ? strtotime($d['last_seen_at']) : null;
    $sid = $d['screen_id'] !== null ? (int) $d['screen_id'] : null;
    return [
        'id' => (int) $d['id'],
        'name' => $d['name'],
        'status' => $d['status'],
        'online' => $lastSeen !== null && (time() - $lastSeen) <= $threshold,
        'last_seen_at' => $d['last_seen_at'],
        'screen_id' => $sid,
        'screen_name' => $sid !== null ? ($screenNames[$sid] ?? null) : null,
        'platform' => $d['platform'],
        'app_version' => $d['app_version'],
        'resolution' => $d['screen_width'] ? $d['screen_width'] . 'x' . $d['screen_height'] : null,
        'cache' => ds_json_decode($d['cache_status_json']),
        'paired_at' => $d['paired_at'],
        'last_ip' => $d['last_ip'],
    ];
}

/** A fresh claim code for an unpaired device (flow B). */
function ds_issue_claim_code(int $deviceId): array
{
    $ttl = ds_setting_int('claim_code_ttl_minutes', 30);
    for ($i = 0; $i < 12; $i++) {
        $code = ds_random_code(6);
        [$affected] = db_exec(
            'UPDATE th_display_devices SET claim_code = ?, claim_expires_at = (NOW() + INTERVAL ? MINUTE) WHERE id = ?',
            'sii',
            [$code, $ttl, $deviceId]
        );
        if ($affected >= 0) {
            return [$code, date('Y-m-d H:i:s', time() + $ttl * 60)];
        }
    }
    ds_error('Could not create a device code. Please reload.', [], 500);
    return ['', ''];
}
