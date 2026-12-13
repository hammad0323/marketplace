<?php
/**
 * GET  devices.php -> {devices:[...]} — this mosque's paired displays with online status.
 * POST devices.php {action, ...}
 *   claim   {code, screen_id, name?}  pair a TV that is showing a device code (flow B)
 *   assign  {id, screen_id}           switch which screen a TV plays (takes effect on its next sync)
 *   rename  {id, name}
 *   unpair  {id}                      the TV returns to its pairing screen
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET', 'POST');
$venueId = ds_auth_venue();

$screenNames = [];
foreach (db_all('SELECT id, name FROM th_display_screens WHERE venue_id = ? AND deleted_at IS NULL', 'i', [$venueId]) as $s) {
    $screenNames[(int) $s['id']] = $s['name'];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = db_all(
        "SELECT * FROM th_display_devices WHERE venue_id = ? AND status = 'paired' ORDER BY last_seen_at DESC, id DESC",
        'i',
        [$venueId]
    );
    ds_success(['devices' => array_map(fn($d) => ds_device_json($d, $screenNames), $rows)]);
}

$body = ds_body();
$action = $body['action'] ?? '';

$ownedDevice = function () use ($body, $venueId): array {
    $d = db_one("SELECT * FROM th_display_devices WHERE id = ? AND venue_id = ? AND status = 'paired'", 'ii', [ds_int($body['id'] ?? null), $venueId]);
    if ($d === null) {
        ds_error('Display not found.', [], 404);
    }
    return $d;
};

switch ($action) {
    case 'claim':
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['code'] ?? '')));
        $screen = ds_owned_screen($venueId, ds_int($body['screen_id'] ?? null));
        $d = $code === '' ? null : db_one(
            "SELECT * FROM th_display_devices WHERE claim_code = ? AND claim_expires_at > NOW() AND status = 'pending' LIMIT 1",
            's',
            [$code]
        );
        if ($d === null) {
            ds_error('That display code was not found or has expired. Check the code shown on the TV.', ['code' => 'Invalid'], 404);
        }
        $name = ds_str($body['name'] ?? null, 150) ?? (($d['platform'] ?: 'Display') . ' - ' . $screen['name']);
        db_exec(
            "UPDATE th_display_devices SET venue_id = ?, screen_id = ?, status = 'paired', claim_code = NULL, claim_expires_at = NULL,
                    name = ?, paired_at = NOW() WHERE id = ?",
            'iisi',
            [$venueId, (int) $screen['id'], $name, (int) $d['id']]
        );
        ds_audit('device.claim', 'device', (int) $d['id'], null, ['screen_id' => (int) $screen['id']]);
        $d = db_one('SELECT * FROM th_display_devices WHERE id = ?', 'i', [(int) $d['id']]);
        ds_success(ds_device_json($d, $screenNames), 'Display connected. It will start playing within a few seconds.');

    case 'assign':
        $d = $ownedDevice();
        $screen = ds_owned_screen($venueId, ds_int($body['screen_id'] ?? null));
        db_exec('UPDATE th_display_devices SET screen_id = ? WHERE id = ?', 'ii', [(int) $screen['id'], (int) $d['id']]);
        ds_audit('device.assign', 'device', (int) $d['id'], ['screen_id' => $d['screen_id']], ['screen_id' => (int) $screen['id']]);
        $d['screen_id'] = $screen['id'];
        ds_success(ds_device_json($d, $screenNames), 'The display will switch on its next sync.');

    case 'rename':
        $d = $ownedDevice();
        $name = ds_str($body['name'] ?? null, 150);
        if ($name === null) {
            ds_error('Name is required.', [], 422);
        }
        db_exec('UPDATE th_display_devices SET name = ? WHERE id = ?', 'si', [$name, (int) $d['id']]);
        $d['name'] = $name;
        ds_success(ds_device_json($d, $screenNames), 'Renamed.');

    case 'unpair':
        $d = $ownedDevice();
        db_exec("UPDATE th_display_devices SET status = 'revoked', screen_id = NULL WHERE id = ?", 'i', [(int) $d['id']]);
        ds_audit('device.unpair', 'device', (int) $d['id']);
        ds_success([], 'Display disconnected.');

    default:
        ds_error('Unknown action.', ['action' => 'claim|assign|rename|unpair'], 422);
}
