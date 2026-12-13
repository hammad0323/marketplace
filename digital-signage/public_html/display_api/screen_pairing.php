<?php
/** POST screen_pairing.php {id} — issues a new pairing code (the old one and its QR stop working). Paired TVs stay paired. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$row = ds_owned_screen($venueId, ds_int(ds_body()['id'] ?? null));
ds_rotate_pairing_code($row);
ds_audit('screen.pairing_code_rotate', 'screen', (int) $row['id']);
ds_success([
    'id' => (int) $row['id'],
    'screen_code' => $row['screen_code'],
    'pairing_code' => $row['pairing_code'],
    'public_url' => ds_public_url($row['screen_code']),
    'pairing_url' => ds_pairing_url($row),
], 'New pairing code issued.');
