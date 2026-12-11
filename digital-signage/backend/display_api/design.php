<?php
/** GET design.php?id= -> design with its document */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
ds_success(ds_design_json(ds_owned_design($venueId, ds_int($_GET['id'] ?? null))));
