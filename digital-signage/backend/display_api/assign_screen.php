<?php
/**
 * POST assign_screen.php {id, venue_id} — super admin only: moves a screen to
 * another mosque. Its code and URL stay the same; displays paired to it are
 * released because they belong to the previous mosque.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
ds_require_admin();
$body = ds_body();
$id = ds_int($body['id'] ?? null);
$target = ds_int($body['venue_id'] ?? null);
$screen = $id === null ? null : db_one('SELECT * FROM th_display_screens WHERE id = ? AND deleted_at IS NULL', 'i', [$id]);
if ($screen === null) {
    ds_error('Screen not found.', [], 404);
}
if ($target === null || ds_venue_row($target) === null) {
    ds_error('Mosque not found.', ['venue_id' => 'Invalid'], 404);
}
db_exec('UPDATE th_display_screens SET venue_id = ? WHERE id = ?', 'ii', [$target, $id]);
db_exec("UPDATE th_display_devices SET screen_id = NULL WHERE screen_id = ? AND venue_id <> ?", 'ii', [$id, $target]);
ds_audit('screen.assign_venue', 'screen', $id, ['venue_id' => (int) $screen['venue_id']], ['venue_id' => $target]);
ds_success(['id' => $id, 'venue_id' => $target], 'Screen assigned.');
