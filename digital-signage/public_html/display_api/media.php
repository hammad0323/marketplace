<?php
/** GET media.php[?file_type=image|video] -> {media:[...]} — this mosque's media library. */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/media.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$type = $_GET['file_type'] ?? null;
$rows = in_array($type, ['image', 'video'], true)
    ? db_all("SELECT * FROM th_display_media WHERE venue_id = ? AND status = 'active' AND file_type = ? ORDER BY id DESC", 'is', [$venueId, $type])
    : db_all("SELECT * FROM th_display_media WHERE venue_id = ? AND status = 'active' ORDER BY id DESC", 'i', [$venueId]);
ds_success(['media' => array_map('ds_media_json', $rows)]);
