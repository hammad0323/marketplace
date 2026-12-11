<?php
/** GET design_template.php?id= | ?key=  -> template with its document */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth()['venue_id'];
$key = ds_str($_GET['key'] ?? null, 80);
if ($key !== null) {
    $t = db_one("SELECT * FROM th_display_design_templates WHERE template_key = ? AND status = 'active' AND deleted_at IS NULL", 's', [$key]);
} else {
    $t = db_one(
        "SELECT * FROM th_display_design_templates WHERE id = ? AND status = 'active' AND deleted_at IS NULL AND (venue_id IS NULL OR venue_id = ?)",
        'ii',
        [ds_int($_GET['id'] ?? null) ?? 0, $venueId ?? 0]
    );
}
if ($t === null) {
    ds_error('Template not found.', [], 404);
}
ds_success(ds_template_json($t, true));
