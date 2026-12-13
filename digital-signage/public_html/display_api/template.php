<?php
/** GET template.php?id= -> {id, name, grid, template:{canvas, background, widgets}} (TemplateDetail.fromJson). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$id = ds_int($_GET['id'] ?? null);
$t = $id === null ? null : db_one("SELECT * FROM th_display_templates WHERE id = ? AND status = 'active' AND is_published = 1", 'i', [$id]);
if ($t === null) {
    ds_error('Template not found.', [], 404);
}
ds_success([
    'id' => (int) $t['id'],
    'name' => $t['name'],
    'grid_id' => (int) $t['grid_id'],
    'grid' => ds_grid_config_for($venueId, (int) $t['grid_id']) ?? ['cols' => 12, 'rows' => 12, 'areas' => []],
    'template' => ds_json_decode($t['template_config_json']) ?? (object) [],
]);
