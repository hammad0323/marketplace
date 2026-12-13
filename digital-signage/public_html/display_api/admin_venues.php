<?php
/** GET admin_venues.php?q= -> {venues:[{venue_id, venue_title, city, screens, enabled, screen_limit}]} — super admin only. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
ds_require_admin();
$q = ds_str($_GET['q'] ?? null, 100);
$params = [];
$types = '';
$where = "v.venue_title IS NOT NULL AND v.venue_title <> ''";
if ($q !== null) {
    $where .= ' AND (v.venue_title LIKE ? OR v.venue_id = ?)';
    $params = ['%' . $q . '%', (int) $q];
    $types = 'si';
}
$rows = db_all(
    "SELECT v.venue_id, v.venue_title, v.profile_image, ci.city_title,
            (SELECT COUNT(*) FROM th_display_screens s WHERE s.venue_id = v.venue_id AND s.deleted_at IS NULL) screens,
            vs.enabled, vs.screen_limit
       FROM th_venue v
       LEFT JOIN th_city ci ON ci.city_id = v.city_id
       LEFT JOIN th_display_venue_settings vs ON vs.venue_id = v.venue_id
      WHERE $where
      ORDER BY screens DESC, v.venue_title
      LIMIT 50",
    $types,
    $params
);
ds_success(['venues' => array_map(fn($v) => [
    'venue_id' => (int) $v['venue_id'],
    'venue_title' => $v['venue_title'],
    'city' => $v['city_title'],
    'profile_image_url' => ds_typed_image_url($v['profile_image'], DS_VENUE_IMAGE_BASE_URL),
    'screens' => (int) $v['screens'],
    'enabled' => $v['enabled'] === null ? true : (int) $v['enabled'] === 1,
    'screen_limit' => $v['screen_limit'] !== null ? (int) $v['screen_limit'] : ds_setting_int('default_screen_limit', 5),
], $rows)]);
