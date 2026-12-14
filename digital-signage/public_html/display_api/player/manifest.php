<?php
/**
 * GET player/manifest.php?code={SCREEN_CODE}[&device_token=][&since={content_hash}][&cache={"cached":n,"total":m,"bytes":b}]
 *
 * Everything a display needs to play a screen offline, in one response:
 * the published design, widget design defaults, the next N days of prayer
 * times, Jummah, mosque details, announcements, events, programs, services,
 * and the list of media files to pre-download.
 *
 * Players poll this every sync interval with since=<content_hash>. When
 * nothing changed the reply is a tiny {unchanged: true}, so polling costs
 * almost nothing and no media is downloaded again.
 */
require __DIR__ . '/../lib/bootstrap.php';
ds_require_method('GET');

$code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['code'] ?? '')));
$since = preg_match('/^[a-f0-9]{40}$/', (string) ($_GET['since'] ?? '')) ? $_GET['since'] : null;
$token = strtolower((string) ($_GET['device_token'] ?? ''));

$screen = $code === '' ? null : db_one('SELECT * FROM th_display_screens WHERE screen_code = ? LIMIT 1', 's', [$code]);

// ---- device heartbeat / remote re-assignment --------------------------------
$deviceOut = null;
$device = ds_device_by_token($token !== '' ? $token : null);
if ($token !== '' && $device === null) {
    $deviceOut = ['revoked' => true];
}
if ($device !== null) {
    $cache = ds_json_array($_GET['cache'] ?? null);
    $cacheJson = $cache ? ds_json_encode(array_intersect_key($cache, array_flip(['cached', 'total', 'bytes', 'quota', 'sw', 'offline_ready']))) : $device['cache_status_json'];
    db_exec(
        'UPDATE th_display_devices SET last_seen_at = NOW(), last_ip = ?, cache_status_json = ?, last_content_hash = ? WHERE id = ?',
        'sssi',
        [ds_client_ip(), $cacheJson, $since, (int) $device['id']]
    );
    $deviceOut = ['id' => (int) $device['id'], 'name' => $device['name'], 'status' => $device['status']];
    if ($device['status'] === 'paired' && $device['screen_id'] !== null && $screen !== null && (int) $device['screen_id'] !== (int) $screen['id']) {
        $assigned = db_one('SELECT screen_code FROM th_display_screens WHERE id = ? AND deleted_at IS NULL', 'i', [(int) $device['screen_id']]);
        if ($assigned && $assigned['screen_code']) {
            $deviceOut['redirect_code'] = $assigned['screen_code'];
        }
    }
}

if ($screen === null) {
    ds_error('Screen not found. Check the address.', ['code' => 'Unknown'], 404);
}

// ---- screen state -----------------------------------------------------------
$venueId = (int) $screen['venue_id'];
// A screen with an assigned design plays the design's published version
// (template-based designer); otherwise its own classic layout.
$design = null;
if (!empty($screen['design_id'])) {
    $design = db_one('SELECT id, name, published_document_json, published_version, published_at FROM th_display_designs WHERE id = ? AND venue_id = ? AND deleted_at IS NULL', 'ii', [(int) $screen['design_id'], $venueId]);
}
// A playlist (several designs in turn) wins over a single design.
$playlist = null;
$playlistCfg = null;
if (!empty($screen['playlist_id'])) {
    $playlist = db_one('SELECT * FROM th_display_playlists WHERE id = ? AND venue_id = ? AND deleted_at IS NULL', 'ii', [(int) $screen['playlist_id'], $venueId]);
    $playlistCfg = $playlist !== null ? ds_playlist_configuration($playlist) : null;
}
$publishedJson = $playlistCfg !== null ? ds_json_encode($playlistCfg)
    : ($design !== null ? $design['published_document_json'] : $screen['published_configuration_json']);
[, , $enabled] = ds_venue_limits($venueId);
if ($screen['deleted_at'] !== null) {
    $state = 'deleted';
} elseif (!$enabled || $screen['status'] === 'inactive') {
    $state = 'inactive';
} elseif ($publishedJson === null) {
    $state = 'not_published';
} else {
    $state = 'playing';
}

// Throttled "last viewed" stamp.
if ($state === 'playing' && ($screen['last_viewed_at'] === null || strtotime($screen['last_viewed_at']) < time() - 300)) {
    db_exec('UPDATE th_display_screens SET last_viewed_at = NOW() WHERE id = ?', 'i', [(int) $screen['id']]);
}

$payload = [
    'state' => $state,
    'screen' => [
        'id' => (int) $screen['id'],
        'code' => $screen['screen_code'],
        'name' => $screen['name'],
        'version' => $design !== null ? ($design['published_version'] !== null ? (int) $design['published_version'] : null) : ($screen['published_version'] !== null ? (int) $screen['published_version'] : null),
        'published_at' => $design !== null ? $design['published_at'] : $screen['published_at'],
        'design_id' => $design !== null ? (int) $design['id'] : null,
        'design_name' => $design !== null ? $design['name'] : null,
        'playlist_id' => $playlistCfg !== null ? (int) $playlist['id'] : null,
        'playlist_name' => $playlistCfg !== null ? $playlist['name'] : null,
        'settings' => ds_screen_settings($screen),
    ],
    'media_base_url' => rtrim(DS_SITE_BASE_URL, '/') . '/',
    'configuration' => null,
    'design_defaults' => (object) [],
    'venue' => null,
    'media' => [],
];

if ($state === 'playing') {
    $cfg = ds_json_decode($publishedJson);
    $payload['configuration'] = $cfg;

    $defaults = [];
    foreach (db_all(
        "SELECT d.design_key, d.configuration_json, w.widget_key FROM th_display_widget_designs d
           JOIN th_display_widgets w ON w.id = d.widget_id WHERE d.status = 'active'"
    ) as $d) {
        $defaults[$d['widget_key']][$d['design_key']] = ds_obj(ds_json_array($d['configuration_json']));
    }
    $payload['design_defaults'] = $defaults ?: (object) [];

    $days = max(1, min(14, ds_setting_int('player_prayer_days_ahead', 7)));
    $payload['venue'] = ds_venue_bundle($venueId, $days);

    // Media to pre-download: every media_url / image_url in the design plus
    // the images the mosque widgets will show.
    $urls = [];
    $walk = function ($node) use (&$walk, &$urls) {
        if (is_array($node) || is_object($node)) {
            foreach ($node as $k => $v) {
                if (is_string($v) && $v !== '' && in_array($k, ['media_url', 'image_url', 'src', 'poster'], true)) {
                    $urls[] = ds_site_url($v);
                } else {
                    $walk($v);
                }
            }
        }
    };
    $walk($cfg);
    $types = [];
    foreach (($cfg->widgets ?? []) as $w) {
        $types[$w->type ?? ''] = true;
    }
    // Designs (version 2): feeds name their source; images may show the logo.
    $feedTypes = ['announcements' => 'mosque_announcements', 'events' => 'events', 'programs' => 'programs', 'services' => 'services'];
    // A playlist holds several design documents: look at all their elements.
    $allElements = $cfg->elements ?? [];
    foreach (($cfg->items ?? []) as $item) {
        $allElements = array_merge($allElements, $item->document->elements ?? []);
    }
    foreach ($allElements as $el) {
        $p = $el->props ?? new stdClass();
        if (($el->type ?? '') === 'feed' && isset($feedTypes[$p->source ?? ''])) {
            $types[$feedTypes[$p->source]] = true;
        }
        if (($p->bind ?? '') === 'mosque.logo') {
            $types['mosque_logo'] = true;
        }
        if (($p->bind ?? '') === 'mosque.cover' && !empty($payload['venue']['profile']['cover_image_url'])) {
            $urls[] = $payload['venue']['profile']['cover_image_url'];
        }
    }
    $v = $payload['venue'];
    if (isset($types['mosque_logo']) && $v['profile']['profile_image_url']) {
        $urls[] = $v['profile']['profile_image_url'];
    }
    foreach (['mosque_announcements' => 'announcements', 'events' => 'events', 'programs' => 'programs', 'services' => 'services'] as $t => $k) {
        if (isset($types[$t])) {
            foreach ($v[$k] as $item) {
                if (!empty($item['image'])) {
                    $urls[] = $item['image'];
                }
            }
        }
    }
    $payload['media'] = array_values(array_unique(array_filter($urls)));
}

$hash = sha1(ds_json_encode($payload));
if ($since !== null && hash_equals($hash, $since)) {
    ds_success(['unchanged' => true, 'content_hash' => $hash, 'server_time' => date('c'), 'device' => $deviceOut, 'app_version' => DS_APP_VERSION]);
}
ds_success(array_merge($payload, [
    'unchanged' => false,
    'content_hash' => $hash,
    'server_time' => date('c'),
    'device' => $deviceOut,
    'app_version' => DS_APP_VERSION,
]));
