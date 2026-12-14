<?php
/**
 * POST assign_design.php {screen_id, design_id|null}
 * Plays a design on a screen. A design that was never published is published
 * now, so the TV has something to show. design_id null returns the screen to
 * its classic layout.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$body = ds_body();
$screen = ds_owned_screen($venueId, ds_int($body['screen_id'] ?? null));
$designId = ds_int($body['design_id'] ?? null);
$message = 'Screen returned to its classic layout.';
if ($designId !== null) {
    $d = ds_owned_design($venueId, $designId);
    if ($d['published_document_json'] === null) {
        ds_publish_design($d);
    }
    db_exec("UPDATE th_display_screens SET design_id = ?, playlist_id = NULL, status = IF(status = 'inactive', 'inactive', 'published'), published_at = NOW() WHERE id = ?", 'ii', [$designId, (int) $screen['id']]);
    $message = '"' . $d['name'] . '" is now playing on "' . $screen['name'] . '".';
} else {
    db_exec('UPDATE th_display_screens SET design_id = NULL WHERE id = ?', 'i', [(int) $screen['id']]);
}
ds_audit('screen.assign_design', 'screen', (int) $screen['id'], ['design_id' => $screen['design_id']], ['design_id' => $designId]);
ds_success(ds_screen_detail(ds_owned_screen($venueId, (int) $screen['id'])), $message);
