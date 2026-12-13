<?php
/** GET widget_designs.php[?widget_key=] -> {designs:[{id, widget_key, name, design_key, preview_image, default_properties}]} */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
ds_auth();
$key = ds_str($_GET['widget_key'] ?? null, 50);
$sql = "SELECT d.*, w.widget_key FROM th_display_widget_designs d
          JOIN th_display_widgets w ON w.id = d.widget_id
         WHERE d.status = 'active' AND w.status = 'active'";
$rows = $key === null
    ? db_all($sql . ' ORDER BY w.sort_order, d.sort_order, d.id')
    : db_all($sql . ' AND w.widget_key = ? ORDER BY d.sort_order, d.id', 's', [$key]);
ds_success(['designs' => array_map(fn($d) => [
    'id' => (int) $d['id'],
    'widget_key' => $d['widget_key'],
    'name' => $d['name'],
    'design_key' => $d['design_key'],
    'preview_image' => $d['preview_image'],
    'default_properties' => ds_obj(ds_json_array($d['configuration_json'])),
], $rows)]);
