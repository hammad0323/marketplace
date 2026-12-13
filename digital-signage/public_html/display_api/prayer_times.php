<?php
/** GET prayer_times.php?date=YYYY-MM-DD[&days=N] -> {date, available, islamic_date, day, prayer_times} (+ days[] when days > 1). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth_venue();
$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    ds_error('date must be YYYY-MM-DD.', ['date' => 'Invalid format'], 422);
}
$days = max(1, min(31, (int) ($_GET['days'] ?? 1)));
$list = ds_prayer_days($venueId, $date, $days);
$out = $list[0];
if ($days > 1) {
    $out['days'] = $list;
}
ds_success($out);
