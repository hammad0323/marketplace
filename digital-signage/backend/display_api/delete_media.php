<?php
/**
 * POST delete_media.php {id} — removes the item from the library. The file
 * stays on disk because published screens (and TVs that cached them) may
 * still reference it.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$id = ds_int(ds_body()['id'] ?? null);
[$affected] = db_exec("UPDATE th_display_media SET status = 'deleted' WHERE id = ? AND venue_id = ?", 'ii', [$id, $venueId]);
if ($affected < 1) {
    ds_error('Media not found.', [], 404);
}
ds_audit('media.delete', 'media', $id);
ds_success([], 'Removed from library.');
