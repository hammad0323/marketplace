<?php
/**
 * GET api/hashir/feed.php?venue_id=ID
 * Live data for the Masjid widgets, read directly from the Hashir tables (th_venue, prayer_timings,
 * th_jummah_prayers, th_announcement, th_details). Public: the same data is public on thehashir.com.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');
$vid = (int)($_GET['venue_id'] ?? 0);
if ($vid <= 0) fail('venue_id is required', 400, 'VALIDATION');
if (!hashir_enabled()) fail('The Hashir connection is not configured', 503, 'NOT_CONFIGURED');
$data = hashir_feed($vid);
if (!$data) fail('This mosque is not published on The Hashir', 404, 'NOT_FOUND');
header('Cache-Control: public, max-age=60');
$data['stale'] = false;
ok($data);
