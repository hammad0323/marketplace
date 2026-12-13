<?php
/** GET jummah.php -> {jummah:[{id, azan_time, iqama_time, place, imam_name, from_date, to_date}]} */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
ds_success(['jummah' => ds_jummah($venueId, date('Y-m-d'), max(1, min(31, (int) ($_GET['days'] ?? 1))))]);
