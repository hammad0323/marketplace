<?php
/**
 * POST save_playlist.php {id?, name, items:[{design_id, duration, transition, transition_ms}], settings?}
 * Creates a playlist, or updates one (TVs playing it pick up the change).
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$body = ds_body();
$name = ds_str($body['name'] ?? null, 150);
if ($name === null) {
    ds_error('Give the playlist a name.', ['name' => 'Required'], 422);
}
$items = ds_clean_playlist_items($body['items'] ?? [], $venueId);
$settings = ds_json_encode(is_array($body['settings'] ?? null) ? $body['settings'] : []);
$id = ds_int($body['id'] ?? null);
if ($id !== null) {
    $p = ds_owned_playlist($venueId, $id);
    db_exec(
        'UPDATE th_display_playlists SET name = ?, items_json = ?, settings_json = ?, version = version + 1 WHERE id = ?',
        'sssi',
        [$name, ds_json_encode($items), $settings, $id]
    );
    // Designs in a playlist that were never published are published now, so the TV has something to show.
    foreach (ds_playlist_designs($venueId, $items) as $d) {
        if ($d['published_document_json'] === null) {
            ds_publish_design($d);
        }
    }
    ds_audit('playlist.update', 'playlist', $id);
    ds_success(ds_playlist_json(ds_owned_playlist($venueId, $id)), 'Playlist saved.');
}
$count = db_one('SELECT COUNT(*) c FROM th_display_playlists WHERE venue_id = ? AND deleted_at IS NULL', 'i', [$venueId]);
if ((int) $count['c'] >= 50) {
    ds_error('You have reached the limit of 50 playlists. Delete one you no longer use.', [], 409);
}
[, $id] = db_exec(
    'INSERT INTO th_display_playlists (venue_id, name, items_json, settings_json) VALUES (?,?,?,?)',
    'isss',
    [$venueId, $name, ds_json_encode($items), $settings]
);
foreach (ds_playlist_designs($venueId, $items) as $d) {
    if ($d['published_document_json'] === null) {
        ds_publish_design($d);
    }
}
ds_audit('playlist.create', 'playlist', $id);
ds_success(ds_playlist_json(ds_owned_playlist($venueId, $id)), 'Playlist created.', 201);
