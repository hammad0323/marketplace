<?php
/**
 * POST update_screen.php {id, name?, configuration?, status?, settings?, save_as_draft?}
 *
 * Saving a screen that is already published also publishes the change
 * (that is how the existing mobile app's "Apply" works). The web editor sends
 * save_as_draft: true to keep edits private until "Publish".
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$body = ds_body();
$row = ds_owned_screen($venueId, ds_int($body['id'] ?? null));
$id = (int) $row['id'];

$name = array_key_exists('name', $body) ? ds_str($body['name'], 150) : null;
if (array_key_exists('name', $body) && $name === null) {
    ds_error('Screen name cannot be empty.', ['name' => 'Required'], 422);
}

$version = (int) $row['current_version'];
if (array_key_exists('configuration', $body)) {
    $cfg = ds_normalize_configuration($body['configuration']);
    $version = ds_save_configuration($row, $cfg, $name);
} elseif ($name !== null) {
    db_exec('UPDATE th_display_screens SET name = ? WHERE id = ?', 'si', [$name, $id]);
}

if (array_key_exists('settings', $body)) {
    db_exec('UPDATE th_display_screens SET settings_json = ? WHERE id = ?', 'si', [ds_json_encode(ds_clean_settings($body['settings'])), $id]);
}

$status = $body['status'] ?? null;
$draftOnly = filter_var($body['save_as_draft'] ?? false, FILTER_VALIDATE_BOOLEAN);
// Older app versions send status "draft" with the design for "Save Draft"
// (a bare status "draft" is still "Deactivate"). On a screen that
// is live on TVs that means "save without publishing", not "take it off air".
if ($status === 'draft' && array_key_exists('configuration', $body) && $row['status'] === 'published' && $row['published_configuration_json'] !== null) {
    $status = null;
    $draftOnly = true;
}
if ($status !== null) {
    if (!in_array($status, ['draft', 'published', 'inactive'], true)) {
        ds_error('Invalid status.', ['status' => 'draft|published|inactive'], 422);
    }
    if ($status === 'published') {
        ds_publish_screen($id);
    } else {
        db_exec('UPDATE th_display_screens SET status = ? WHERE id = ?', 'si', [$status, $id]);
    }
} elseif (!$draftOnly && $row['status'] === 'published' && array_key_exists('configuration', $body)) {
    ds_publish_screen($id);
}

ds_audit('screen.update', 'screen', $id, null, ['version' => $version, 'name' => $name, 'status' => $status, 'draft' => $draftOnly]);
$fresh = ds_owned_screen($venueId, $id);
ds_success(ds_screen_detail($fresh), 'Screen saved.');
