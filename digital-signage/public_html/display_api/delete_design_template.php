<?php
/** POST delete_design_template.php {id}. Mosques delete their own; administrators may also retire built-in ones. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$session = ds_auth();
$id = ds_int(ds_body()['id'] ?? null) ?? 0;
$t = db_one('SELECT * FROM th_display_design_templates WHERE id = ? AND deleted_at IS NULL', 'i', [$id]);
$mine = $t !== null && $t['venue_id'] !== null && (int) $t['venue_id'] === (int) $session['venue_id'];
if ($t === null || (!$mine && !($session['actor'] === 'admin'))) {
    ds_error('Template not found.', [], 404);
}
db_exec('UPDATE th_display_design_templates SET deleted_at = NOW() WHERE id = ?', 'i', [$id]);
ds_audit('template.delete', 'design_template', $id);
ds_success(['id' => $id], 'Template deleted.');
