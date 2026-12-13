<?php
/** GET screens.php -> {screens:[ScreenSummary + screen_code, pairing_code, public_url, devices]} */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$rows = db_all(
    'SELECT s.*, t.name AS template_name, ' . DS_SCREEN_DESIGN_COLUMNS . ' FROM th_display_screens s
       LEFT JOIN th_display_templates t ON t.id = s.template_id
       LEFT JOIN th_display_designs d ON d.id = s.design_id AND d.deleted_at IS NULL
      WHERE s.venue_id = ? AND s.deleted_at IS NULL
      ORDER BY s.updated_at DESC, s.id DESC',
    'i',
    [$venueId]
);
$counts = ds_device_counts($venueId);
$out = [];
foreach ($rows as $row) {
    ds_ensure_codes($row);
    $out[] = ds_screen_summary($row, $counts);
}
ds_success(['screens' => $out]);
