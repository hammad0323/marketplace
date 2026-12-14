<?php
/** GET playlists.php -> {playlists:[...]} (no design documents). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$out = [];
foreach (db_all('SELECT * FROM th_display_playlists WHERE venue_id = ? AND deleted_at IS NULL ORDER BY updated_at DESC, id DESC', 'i', [$venueId]) as $p) {
    $out[] = ds_playlist_json($p);
}
ds_success(['playlists' => $out]);
