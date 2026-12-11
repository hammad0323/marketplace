<?php
/**
 * POST save_design_template.php {design_id, name, category?, description?, scope?}
 * Saves a design as a reusable template: the mosque's own (default), or, for
 * The Hashir administrators with scope "system", a built-in one for everyone.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$session = ds_auth();
$venueId = ds_auth_venue();
$body = ds_body();
$d = ds_owned_design($venueId, ds_int($body['design_id'] ?? null));
$name = ds_str($body['name'] ?? null, 150) ?? $d['name'];
$category = array_key_exists($body['category'] ?? '', DS_TEMPLATE_CATEGORIES) && ($body['category'] ?? '') !== 'my' ? $body['category'] : 'mosque';
$system = ($body['scope'] ?? '') === 'system';
if ($system && $session['actor'] !== 'admin') {
    ds_error('Only The Hashir administrators can add built-in templates.', [], 403);
}
$doc = ds_normalize_document($d['document_json']);
[, $id] = db_exec(
    'INSERT INTO th_display_design_templates (venue_id, name, description, category, orientation, width, height, document_json, is_dynamic, created_by_type, created_by_id)
     VALUES (?,?,?,?,?,?,?,?,?,?,?)',
    'issssiisisi',
    [
        $system ? null : $venueId, $name, ds_str($body['description'] ?? null, 255), $category, ds_doc_orientation($doc),
        $doc['canvas']['width'], $doc['canvas']['height'], ds_json_encode($doc), ds_doc_is_dynamic($doc) ? 1 : 0,
        $system ? 'admin' : 'venue', $system ? $session['admin_id'] : $venueId,
    ]
);
ds_audit('template.save', 'design_template', $id, null, ['design_id' => (int) $d['id'], 'system' => $system]);
ds_success(ds_template_json(db_one('SELECT * FROM th_display_design_templates WHERE id = ?', 'i', [$id]), true), $system ? 'Added to the built-in templates.' : 'Saved to My Templates.', 201);
