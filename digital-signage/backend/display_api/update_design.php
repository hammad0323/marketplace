<?php
/** POST update_design.php {id, name?, document?} -> design (without document). Autosave target. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$body = ds_body();
$d = ds_owned_design($venueId, ds_int($body['id'] ?? null));
$id = (int) $d['id'];
if (array_key_exists('name', $body)) {
    $name = ds_str($body['name'], 150);
    if ($name === null) {
        ds_error('Design name cannot be empty.', ['name' => 'Required'], 422);
    }
    db_exec('UPDATE th_display_designs SET name = ? WHERE id = ?', 'si', [$name, $id]);
}
if (array_key_exists('document', $body)) {
    $doc = ds_normalize_document($body['document']);
    $json = ds_json_encode($doc);
    if ($json !== $d['document_json']) {
        // A new version only after publishing; edits in between replace the draft.
        $bump = $d['published_version'] !== null && (int) $d['published_version'] === (int) $d['version'];
        db_exec(
            'UPDATE th_display_designs SET document_json = ?, orientation = ?, width = ?, height = ?, version = version + ? WHERE id = ?',
            'ssiiii',
            [$json, ds_doc_orientation($doc), $doc['canvas']['width'], $doc['canvas']['height'], $bump ? 1 : 0, $id]
        );
    }
}
$fresh = db_one('SELECT * FROM th_display_designs WHERE id = ?', 'i', [$id]);
ds_success(ds_design_json($fresh, false), 'Saved.');
