<?php
/** GET playlist.php?id= -> playlist with each design's document (for previews). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
ds_success(ds_playlist_json(ds_owned_playlist($venueId, ds_int($_GET['id'] ?? null)), true));
