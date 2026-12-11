<?php
/** POST delete_screen.php {id} — soft delete (row and versions are kept). The screen code is never reused, so an old TV URL shows a standby page rather than someone else's screen. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$row = ds_owned_screen($venueId, ds_int(ds_body()['id'] ?? null));
db_exec(
    "UPDATE th_display_screens SET status = 'inactive', deleted_at = NOW(), pairing_code = NULL WHERE id = ?",
    'i',
    [(int) $row['id']]
);
db_exec('UPDATE th_display_devices SET screen_id = NULL WHERE screen_id = ?', 'i', [(int) $row['id']]);
ds_audit('screen.delete', 'screen', (int) $row['id'], ['name' => $row['name'], 'screen_code' => $row['screen_code']]);
ds_success([], 'Screen deleted.');
