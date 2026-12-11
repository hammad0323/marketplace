<?php
/** GET dashboard.php -> {venue_title, profile_image, screens:{total,active,draft,limit,unlimited}, devices:{total,online}} */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$v = ds_venue_row($venueId);
$counts = db_one(
    "SELECT COUNT(*) total,
            SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) active,
            SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) draft,
            SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) inactive
       FROM th_display_screens WHERE venue_id = ? AND deleted_at IS NULL",
    'i',
    [$venueId]
);
$threshold = ds_setting_int('device_online_threshold_seconds', 180);
$dev = db_one(
    "SELECT COUNT(*) total, SUM(CASE WHEN last_seen_at > (NOW() - INTERVAL ? SECOND) THEN 1 ELSE 0 END) online
       FROM th_display_devices WHERE venue_id = ? AND status = 'paired'",
    'ii',
    [$threshold, $venueId]
);
[$limit, $unlimited] = ds_venue_limits($venueId);
ds_success([
    'venue_id' => $venueId,
    'venue_title' => $v['venue_title'] ?? '',
    'profile_image' => $v['profile_image'] ?? null,
    'profile_image_url' => ds_typed_image_url($v['profile_image'] ?? null, DS_VENUE_IMAGE_BASE_URL),
    'screens' => [
        'total' => (int) $counts['total'],
        'active' => (int) $counts['active'],
        'draft' => (int) $counts['draft'],
        'inactive' => (int) $counts['inactive'],
        'limit' => $limit,
        'unlimited' => $unlimited,
    ],
    'devices' => ['total' => (int) $dev['total'], 'online' => (int) $dev['online']],
]);
