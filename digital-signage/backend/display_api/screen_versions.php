<?php
/**
 * GET  screen_versions.php?id=          -> {versions:[{version_number, created_at, widgets_count}]}
 * POST screen_versions.php {id, version} -> restores that version as a new working-copy version.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET', 'POST');
$venueId = ds_auth_venue();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $row = ds_owned_screen($venueId, ds_int($_GET['id'] ?? null));
    $rows = db_all(
        'SELECT version_number, created_at, configuration_json FROM th_display_screen_versions WHERE screen_id = ? ORDER BY version_number DESC LIMIT 30',
        'i',
        [(int) $row['id']]
    );
    ds_success(['versions' => array_map(fn($v) => [
        'version_number' => (int) $v['version_number'],
        'created_at' => $v['created_at'],
        'widgets_count' => count(ds_json_array($v['configuration_json'])['widgets'] ?? []),
        'is_published' => (int) $v['version_number'] === (int) $row['published_version'],
    ], $rows)]);
}
$body = ds_body();
$row = ds_owned_screen($venueId, ds_int($body['id'] ?? null));
$v = db_one('SELECT configuration_json FROM th_display_screen_versions WHERE screen_id = ? AND version_number = ?', 'ii',
    [(int) $row['id'], (int) ($body['version'] ?? 0)]);
if ($v === null) {
    ds_error('Version not found.', [], 404);
}
$version = ds_save_configuration($row, ds_normalize_configuration(ds_json_array($v['configuration_json'])));
ds_audit('screen.restore_version', 'screen', (int) $row['id'], null, ['restored' => (int) $body['version'], 'new_version' => $version]);
ds_success(ds_screen_detail(ds_owned_screen($venueId, (int) $row['id'])), 'Version restored as a draft.');
