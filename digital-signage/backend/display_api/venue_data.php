<?php
/** GET venue_data.php -> {profile, prayer_days, jummah, announcements, events, programs, services} for the mosque widgets. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
ds_success(ds_venue_bundle($venueId, max(1, min(14, (int) ($_GET['days'] ?? 1)))));
