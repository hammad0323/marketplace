<?php
/** POST delete_design.php {id}. Refused while a screen plays the design. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$d = ds_owned_design($venueId, ds_int(ds_body()['id'] ?? null));
$screens = ds_design_screens($venueId, (int) $d['id']);
if ($screens) {
    $names = implode(', ', array_map(fn($s) => '"' . $s['name'] . '"', $screens));
    ds_error("This design is playing on $names. Assign another design to " . (count($screens) > 1 ? 'those screens' : 'that screen') . ' first.', ['screens' => 'In use'], 409);
}
db_exec('UPDATE th_display_designs SET deleted_at = NOW() WHERE id = ?', 'i', [(int) $d['id']]);
ds_audit('design.delete', 'design', (int) $d['id']);
ds_success(['id' => (int) $d['id']], 'Design deleted.');
