<?php
/**
 * POST assign_playlist.php {screen_id, playlist_id|null}
 * Plays a playlist on a screen. null stops the playlist (the screen shows its design again).
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$body = ds_body();
$screen = ds_owned_screen($venueId, ds_int($body['screen_id'] ?? null));
$playlistId = ds_int($body['playlist_id'] ?? null);
if ($playlistId !== null) {
    $p = ds_owned_playlist($venueId, $playlistId);
    if (ds_playlist_configuration($p) === null) {
        ds_error('Add at least one design to the playlist first.', [], 422);
    }
    db_exec("UPDATE th_display_screens SET playlist_id = ?, status = IF(status = 'inactive', 'inactive', 'published'), published_at = NOW() WHERE id = ?", 'ii', [$playlistId, (int) $screen['id']]);
    $message = 'Playlist "' . $p['name'] . '" is now playing on "' . $screen['name'] . '".';
} else {
    db_exec('UPDATE th_display_screens SET playlist_id = NULL WHERE id = ?', 'i', [(int) $screen['id']]);
    $message = 'Playlist removed from "' . $screen['name'] . '".';
}
ds_audit('screen.assign_playlist', 'screen', (int) $screen['id'], null, ['playlist_id' => $playlistId]);
ds_success(ds_screen_detail(ds_owned_screen($venueId, (int) $screen['id'])), $message);
