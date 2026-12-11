<?php
/** GET widgets.php -> {widgets:[{id, widget_key, name, description, icon, is_dynamic, category, schema}]} */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
ds_auth();
const DS_MOSQUE_WIDGETS = ['prayer_times', 'next_prayer', 'jummah', 'mosque_logo', 'mosque_info', 'mosque_announcements', 'programs', 'events', 'services'];
$rows = db_all("SELECT * FROM th_display_widgets WHERE status = 'active' ORDER BY sort_order, id");
ds_success(['widgets' => array_map(fn($w) => [
    'id' => (int) $w['id'],
    'widget_key' => $w['widget_key'],
    'name' => $w['name'],
    'description' => $w['description'],
    'icon' => $w['icon'],
    'is_dynamic' => (int) $w['is_dynamic'] === 1,
    'category' => in_array($w['widget_key'], DS_MOSQUE_WIDGETS, true) ? 'mosque' : 'general',
    'schema' => ds_json_decode($w['configuration_schema_json']) ?? (object) ['common' => [], 'fields' => []],
], $rows)]);
