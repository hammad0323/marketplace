<?php
/** POST reset_design.php {id} -> design (with document). Back to the original template; keeps the name. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$d = ds_owned_design($venueId, ds_int(ds_body()['id'] ?? null));
if ($d['source_template_id'] === null) {
    ds_error('This design was not made from a template.', [], 422);
}
$t = db_one('SELECT * FROM th_display_design_templates WHERE id = ? AND (venue_id IS NULL OR venue_id = ?)', 'ii', [(int) $d['source_template_id'], $venueId]);
if ($t === null || $t['deleted_at'] !== null) {
    ds_error('The original template is no longer available.', [], 404);
}
$doc = ds_normalize_document($t['document_json']);
$bump = $d['published_version'] !== null && (int) $d['published_version'] === (int) $d['version'];
db_exec(
    'UPDATE th_display_designs SET document_json = ?, orientation = ?, width = ?, height = ?, version = version + ? WHERE id = ?',
    'ssiiii',
    [ds_json_encode($doc), ds_doc_orientation($doc), $doc['canvas']['width'], $doc['canvas']['height'], $bump ? 1 : 0, (int) $d['id']]
);
ds_audit('design.reset', 'design', (int) $d['id'], null, ['template_id' => (int) $t['id']]);
ds_success(ds_design_json(db_one('SELECT * FROM th_display_designs WHERE id = ?', 'i', [(int) $d['id']])), 'Reset to the original template.');
