<?php
/** GET designs.php[?include=documents] -> {designs:[...]} ("My Designs", newest first) */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$withDocs = ($_GET['include'] ?? 'documents') === 'documents';
$screens = [];
foreach (db_all('SELECT id, name, design_id FROM th_display_screens WHERE venue_id = ? AND design_id IS NOT NULL AND deleted_at IS NULL ORDER BY name', 'i', [$venueId]) as $s) {
    $screens[(int) $s['design_id']][] = ['id' => (int) $s['id'], 'name' => $s['name']];
}
$out = [];
foreach (db_all('SELECT * FROM th_display_designs WHERE venue_id = ? AND deleted_at IS NULL ORDER BY updated_at DESC, id DESC', 'i', [$venueId]) as $d) {
    $out[] = ds_design_json($d, $withDocs, $screens[(int) $d['id']] ?? []);
}
ds_success(['designs' => $out]);
