<?php
/**
 * GET dashboard.php -> {venue_title, profile_image, screens:{total,active,draft,inactive,online,offline,limit,unlimited},
 *                       devices:{total,online}, designs:{total,published}, templates:{total,own}, activity:[...]}
 */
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
// A screen is online when at least one of its TVs synced recently.
$screenOnline = db_one(
    "SELECT COUNT(DISTINCT s.id) online FROM th_display_screens s
       JOIN th_display_devices dv ON dv.screen_id = s.id AND dv.status = 'paired' AND dv.last_seen_at > (NOW() - INTERVAL ? SECOND)
      WHERE s.venue_id = ? AND s.deleted_at IS NULL",
    'ii',
    [$threshold, $venueId]
);
$designs = db_one(
    'SELECT COUNT(*) total, SUM(CASE WHEN published_document_json IS NOT NULL THEN 1 ELSE 0 END) published
       FROM th_display_designs WHERE venue_id = ? AND deleted_at IS NULL',
    'i',
    [$venueId]
);
$templates = db_one(
    "SELECT COUNT(*) total, SUM(CASE WHEN venue_id IS NOT NULL THEN 1 ELSE 0 END) own
       FROM th_display_design_templates WHERE status = 'active' AND deleted_at IS NULL AND (venue_id IS NULL OR venue_id = ?)",
    'i',
    [$venueId]
);
$labels = [
    'design.create' => 'Created design', 'design.publish' => 'Published design', 'design.duplicate' => 'Duplicated design',
    'design.delete' => 'Deleted design', 'design.reset' => 'Reset design to its template', 'template.save' => 'Saved a template',
    'screen.create' => 'Created screen', 'screen.update' => 'Updated screen', 'screen.delete' => 'Deleted screen',
    'screen.assign_design' => 'Changed the design on screen', 'screen.publish' => 'Published screen',
    'device.pair' => 'A TV connected', 'device.claim' => 'A TV connected', 'device.unpair' => 'A TV was disconnected',
    'auth.login' => 'Signed in', 'auth.sso' => 'Signed in from the dashboard', 'media.upload' => 'Uploaded media',
];
$activity = [];
foreach (db_all(
    'SELECT l.action, l.entity_type, l.entity_id, l.actor_type, l.created_at, s.name screen_name, d.name design_name
       FROM th_display_audit_logs l
       LEFT JOIN th_display_screens s ON l.entity_type = \'screen\' AND s.id = l.entity_id
       LEFT JOIN th_display_designs d ON l.entity_type = \'design\' AND d.id = l.entity_id
      WHERE l.venue_id = ? AND l.action IN (\'' . implode("','", array_keys($labels)) . '\')
      ORDER BY l.id DESC LIMIT 12',
    'i',
    [$venueId]
) as $a) {
    $activity[] = [
        'action' => $a['action'],
        'label' => $labels[$a['action']],
        'subject' => $a['design_name'] ?? $a['screen_name'],
        'entity_type' => $a['entity_type'],
        'entity_id' => $a['entity_id'] !== null ? (int) $a['entity_id'] : null,
        'at' => $a['created_at'],
    ];
}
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
        'online' => (int) $screenOnline['online'],
        'offline' => max(0, (int) $counts['total'] - (int) $screenOnline['online']),
        'limit' => $limit,
        'unlimited' => $unlimited,
    ],
    'devices' => ['total' => (int) $dev['total'], 'online' => (int) $dev['online']],
    'designs' => ['total' => (int) $designs['total'], 'published' => (int) $designs['published']],
    'templates' => ['total' => (int) $templates['total'], 'own' => (int) $templates['own']],
    'activity' => $activity,
]);
