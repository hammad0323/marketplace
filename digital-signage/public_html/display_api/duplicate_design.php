<?php
/** POST duplicate_design.php {id} -> the copy (with document) */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$d = ds_owned_design($venueId, ds_int(ds_body()['id'] ?? null));
$copy = ds_insert_design($venueId, ds_unique_design_name($venueId, $d['name'] . ' (copy)'), ds_normalize_document($d['document_json']), $d['source_template_id'] !== null ? (int) $d['source_template_id'] : null);
ds_audit('design.duplicate', 'design', (int) $copy['id'], null, ['from' => (int) $d['id']]);
ds_success(ds_design_json($copy), 'Design duplicated.', 201);
