<?php
/**
 * POST create_screen.php {name, template_id?, grid_id?, widgets?, configuration?, canvas?, settings?}
 *   -> {id, screen_code, pairing_code, public_url, pairing_url}
 * Every new screen gets a unique screen code (public URL) and pairing code.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
ds_enforce_screen_limit($venueId);

$body = ds_body();
$name = ds_str($body['name'] ?? null, 150);
if ($name === null) {
    ds_error('Screen name is required.', ['name' => 'Required'], 422);
}
$templateId = ds_int($body['template_id'] ?? null);
$gridId = ds_int($body['grid_id'] ?? null);
$canvas = is_array($body['canvas'] ?? null) ? $body['canvas'] : null;

if (is_array($body['configuration'] ?? null)) {
    $cfg = $body['configuration'];
} elseif ($templateId !== null) {
    $t = db_one("SELECT * FROM th_display_templates WHERE id = ? AND status = 'active' AND is_published = 1", 'i', [$templateId]);
    if ($t === null) {
        ds_error('Template not found.', ['template_id' => 'Invalid'], 404);
    }
    $gridId = $gridId ?? (int) $t['grid_id'];
    $gridCfg = ds_grid_config_for($venueId, $gridId) ?? ['cols' => 12, 'rows' => 12, 'areas' => []];
    $cfg = array_merge(ds_blank_configuration($gridCfg), ds_json_array($t['template_config_json']));
    $cfg['grid'] = $gridCfg;
} else {
    $gridCfg = $gridId !== null ? ds_grid_config_for($venueId, $gridId) : null;
    if ($gridId !== null && $gridCfg === null) {
        ds_error('Layout not found.', ['grid_id' => 'Invalid'], 404);
    }
    $cfg = ds_blank_configuration($gridCfg ?? ['cols' => 12, 'rows' => 12, 'areas' => [['key' => 'main', 'label' => 'Main', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 12]]]);
}
if (is_array($body['widgets'] ?? null)) {
    $cfg['widgets'] = $body['widgets'];
}
if ($canvas !== null) {
    $cfg['canvas'] = $canvas;
}
$cfg = ds_normalize_configuration($cfg);

$row = ds_insert_screen($venueId, $name, $templateId, $gridId, $cfg, is_array($body['settings'] ?? null) ? ds_clean_settings($body['settings']) : null);
ds_audit('screen.create', 'screen', (int) $row['id'], null, ['name' => $name, 'template_id' => $templateId, 'grid_id' => $gridId]);

ds_success([
    'id' => (int) $row['id'],
    'screen_code' => $row['screen_code'],
    'pairing_code' => $row['pairing_code'],
    'public_url' => ds_public_url($row['screen_code']),
    'pairing_url' => ds_pairing_url($row),
], 'Screen created.', 201);
