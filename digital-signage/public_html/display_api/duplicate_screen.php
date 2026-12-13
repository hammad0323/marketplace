<?php
/** POST duplicate_screen.php {id, name?} -> {id, screen_code, ...} — copies design and settings, with new codes. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
ds_enforce_screen_limit($venueId);
$body = ds_body();
$src = ds_owned_screen($venueId, ds_int($body['id'] ?? null));
$name = ds_str($body['name'] ?? null, 150) ?? mb_substr($src['name'] . ' - Copy', 0, 150);
$cfg = ds_json_array($src['configuration_json']);
$row = ds_insert_screen(
    $venueId,
    $name,
    $src['template_id'] !== null ? (int) $src['template_id'] : null,
    $src['grid_id'] !== null ? (int) $src['grid_id'] : null,
    ds_normalize_configuration($cfg),
    ds_json_array($src['settings_json']) ?: null
);
ds_audit('screen.duplicate', 'screen', (int) $row['id'], ['source_id' => (int) $src['id']], ['name' => $name]);
ds_success([
    'id' => (int) $row['id'],
    'screen_code' => $row['screen_code'],
    'pairing_code' => $row['pairing_code'],
    'public_url' => ds_public_url($row['screen_code']),
], 'Screen duplicated.', 201);
