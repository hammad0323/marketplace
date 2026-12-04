<?php
/**
 * GET api/hashir/feed.php?venue_id=ID
 * Live masjid data (prayer times, Jumu'ah, profile, announcements, events) from The Hashir, cached on this
 * server for HASHIR_FEED_TTL seconds. If The Hashir can't be reached, the last good copy is returned
 * (with "stale": true) so screens keep showing times. Public: the data is public on thehashir.com too.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');
$vid = (int)($_GET['venue_id'] ?? 0);
if ($vid <= 0) fail('venue_id is required', 400, 'VALIDATION');
$dir = rtrim(STORAGE_PATH, '/') . '/cache/hashir';
if (!is_dir($dir)) @mkdir($dir, 0775, true);
$file = $dir . '/feed-' . $vid . '.json';
$ttl = max(30, (int)HASHIR_FEED_TTL);
$cached = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
$fresh = $cached && (time() - (int)($cached['_fetched'] ?? 0)) < $ttl;
if (!$fresh) {
    $res = hashir_http(HASHIR_URL . '/api/signage/feed?venue=' . $vid . '&days=8');
    $j = json_decode($res['body'], true);
    if ($res['status'] === 200 && is_array($j) && !empty($j['ok'])) {
        $j['_fetched'] = time();
        @file_put_contents($file . '.tmp', json_encode($j, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        @rename($file . '.tmp', $file);
        $cached = $j;
        $fresh = true;
    } elseif ($res['status'] === 404) {
        fail('This mosque is not published on The Hashir', 404, 'NOT_FOUND');
    } elseif (!$cached) {
        fail('The Hashir is not reachable right now', 503, 'HASHIR_UNAVAILABLE');
    }
}
header('Cache-Control: public, max-age=60');
$data = $cached;
$data['stale'] = !$fresh;
unset($data['_fetched'], $data['ok']);
ok($data);
