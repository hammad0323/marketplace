<?php
/**
 * GET  grids.php -> {grids:[{id,name,slug,description,category,is_default,is_custom,grid_config}]}
 * POST grids.php {name, description?, grid_config} -> {id}  (custom layout owned by this mosque)
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET', 'POST');
$venueId = ds_auth_venue();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = db_all(
        "SELECT * FROM th_display_grids
          WHERE (status = 'active' AND is_published = 1 AND created_by_venue_id IS NULL) OR created_by_venue_id = ?
          ORDER BY created_by_venue_id IS NOT NULL, is_default DESC, id",
        'i',
        [$venueId]
    );
    ds_success(['grids' => array_map(fn($g) => [
        'id' => (int) $g['id'],
        'name' => $g['name'],
        'slug' => $g['slug'],
        'description' => $g['description'],
        'category' => $g['category'],
        'is_default' => (int) $g['is_default'] === 1,
        'is_custom' => $g['created_by_venue_id'] !== null,
        'grid_config' => ds_json_decode($g['grid_config_json']),
    ], $rows)]);
}

$body = ds_body();
$name = ds_str($body['name'] ?? null, 150);
if ($name === null || !is_array($body['grid_config'] ?? null)) {
    ds_error('name and grid_config are required.', [], 422);
}
// Reuse the configuration validator for the areas.
$grid = ds_normalize_configuration(['grid' => $body['grid_config'], 'widgets' => []])['grid'];
$slug = 'custom-' . $venueId . '-' . bin2hex(random_bytes(4));
[, $id] = db_exec(
    "INSERT INTO th_display_grids (name, slug, description, category, grid_config_json, is_default, status, is_published, created_by_venue_id)
     VALUES (?,?,?, 'custom', ?, 0, 'active', 0, ?)",
    'ssssi',
    [$name, $slug, ds_str($body['description'] ?? null, 500), ds_json_encode($grid), $venueId]
);
ds_audit('grid.create_custom', 'grid', $id, null, ['name' => $name]);
ds_success(['id' => $id], 'Layout saved.', 201);
