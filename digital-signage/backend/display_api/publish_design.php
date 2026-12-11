<?php
/** POST publish_design.php {id} -> design. Sends the current design to every screen that plays it. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$venueId = ds_auth_venue();
$d = ds_publish_design(ds_owned_design($venueId, ds_int(ds_body()['id'] ?? null)));
ds_audit('design.publish', 'design', (int) $d['id'], null, ['version' => (int) $d['version']]);
$screens = ds_design_screens($venueId, (int) $d['id']);
$n = count($screens);
ds_success(ds_design_json($d, false, $screens), $n ? "Published to $n screen" . ($n > 1 ? 's' : '') . '.' : 'Published. Assign it to a screen to show it on a TV.');
