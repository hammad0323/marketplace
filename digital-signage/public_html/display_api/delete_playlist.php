<?php
/** POST delete_playlist.php {id}. Screens that played it go back to their design. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$p = ds_owned_playlist($venueId, ds_int(ds_body()['id'] ?? null));
db_exec('UPDATE th_display_playlists SET deleted_at = NOW() WHERE id = ?', 'i', [(int) $p['id']]);
db_exec('UPDATE th_display_screens SET playlist_id = NULL WHERE playlist_id = ? AND venue_id = ?', 'ii', [(int) $p['id'], $venueId]);
ds_audit('playlist.delete', 'playlist', (int) $p['id']);
ds_success(['id' => (int) $p['id']], 'Playlist deleted.');
