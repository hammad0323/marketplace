<?php
/**
 * POST create_design.php {template_id? , document?, name?, orientation?}
 *   -> design (with document)
 * "Use template": copies the template into a new design the mosque can edit.
 * Without a template it starts a blank canvas (landscape 1920x1080 or
 * portrait 1080x1920).
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$body = ds_body();
$templateId = ds_int($body['template_id'] ?? null);
$name = ds_str($body['name'] ?? null, 150);
if ($templateId !== null) {
    $t = ds_usable_template($venueId, $templateId);
    $doc = ds_normalize_document($t['document_json']);
    $name = $name ?? $t['name'];
} elseif (isset($body['document'])) {
    $doc = ds_normalize_document($body['document']);
} else {
    $portrait = ($body['orientation'] ?? '') === 'portrait';
    $doc = ds_normalize_document([
        'canvas' => ['width' => $portrait ? 1080 : 1920, 'height' => $portrait ? 1920 : 1080],
        'background' => ['type' => 'gradient', 'color' => '#015957', 'gradient' => ['angle' => 160, 'from' => '#016b68', 'to' => '#013d3c']],
        'elements' => [],
    ]);
}
$d = ds_insert_design($venueId, ds_unique_design_name($venueId, $name ?? 'Untitled design'), $doc, $templateId);
ds_audit('design.create', 'design', (int) $d['id'], null, ['template_id' => $templateId]);
ds_success(ds_design_json($d), 'Design created.', 201);
