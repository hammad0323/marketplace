<?php
/** POST publish_screen.php {id, status: published|draft|inactive} — "published" pushes the current design to every display. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$body = ds_body();
$row = ds_owned_screen($venueId, ds_int($body['id'] ?? null));
$status = $body['status'] ?? 'published';
if (!in_array($status, ['draft', 'published', 'inactive'], true)) {
    ds_error('Invalid status.', ['status' => 'draft|published|inactive'], 422);
}
if ($status === 'published') {
    ds_publish_screen((int) $row['id']);
} else {
    db_exec('UPDATE th_display_screens SET status = ? WHERE id = ?', 'si', [$status, (int) $row['id']]);
}
ds_audit('screen.' . ($status === 'published' ? 'publish' : 'status'), 'screen', (int) $row['id'], ['status' => $row['status']], ['status' => $status]);
ds_success(ds_screen_detail(ds_owned_screen($venueId, (int) $row['id'])), $status === 'published' ? 'Published to all displays.' : 'Status updated.');
