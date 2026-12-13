<?php
/** GET profile.php -> {read_only:{venue_id, venue_title, ...}} — mosque details come from the Hashir directory (th_venue). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
ds_success(['read_only' => ds_venue_profile($venueId)]);
