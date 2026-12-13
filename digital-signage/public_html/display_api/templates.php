<?php
/** GET templates.php -> {templates:[{id,name,slug,description,grid_id,thumbnail,category,is_default,sort_order}]} */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
ds_auth();
$rows = db_all("SELECT * FROM th_display_templates WHERE status = 'active' AND is_published = 1 ORDER BY sort_order, id");
ds_success(['templates' => array_map(fn($t) => [
    'id' => (int) $t['id'],
    'name' => $t['name'],
    'slug' => $t['slug'],
    'description' => $t['description'],
    'grid_id' => (int) $t['grid_id'],
    'thumbnail' => $t['thumbnail'],
    'category' => $t['category'],
    'is_default' => (int) $t['is_default'] === 1,
    'sort_order' => (int) $t['sort_order'],
], $rows)]);
