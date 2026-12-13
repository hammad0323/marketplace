<?php
/** GET screen.php?id= -> ScreenDetail (+ codes, settings, published state). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$row = ds_owned_screen($venueId, ds_int($_GET['id'] ?? null));
ds_success(ds_screen_detail($row));
