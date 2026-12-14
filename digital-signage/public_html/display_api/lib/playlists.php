<?php
/**
 * Playlists: several of a mosque's designs played one after another on a
 * screen, each with its own duration and entrance effect.
 * items_json = [{design_id, duration (s), transition, transition_ms}]
 */

const DS_PLAYLIST_TRANSITIONS = ['fade', 'slide-left', 'slide-right', 'slide-up', 'slide-down', 'zoom-in', 'zoom-out', 'flip', 'blur', 'none'];
const DS_PLAYLIST_MAX_ITEMS = 50;

function ds_owned_playlist(int $venueId, ?int $id): array
{
    if ($id === null) {
        ds_error('id is required.', ['id' => 'Required'], 422);
    }
    $p = db_one('SELECT * FROM th_display_playlists WHERE id = ? AND venue_id = ? AND deleted_at IS NULL LIMIT 1', 'ii', [$id, $venueId]);
    if ($p === null) {
        ds_error('Playlist not found.', [], 404);
    }
    return $p;
}

/** Validates the items a client sent; every design must belong to the venue. */
function ds_clean_playlist_items($items, int $venueId): array
{
    if (!is_array($items)) {
        ds_error('items must be a list.', ['items' => 'Invalid'], 422);
    }
    $out = [];
    foreach (array_slice($items, 0, DS_PLAYLIST_MAX_ITEMS) as $it) {
        $it = (array) $it;
        $designId = ds_int($it['design_id'] ?? null);
        if ($designId === null) {
            continue;
        }
        ds_owned_design($venueId, $designId);
        $tr = in_array($it['transition'] ?? '', DS_PLAYLIST_TRANSITIONS, true) ? $it['transition'] : 'fade';
        $out[] = [
            'design_id' => $designId,
            'duration' => (int) max(3, min(86400, (int) ($it['duration'] ?? 15))),
            'transition' => $tr,
            'transition_ms' => (int) max(0, min(5000, (int) ($it['transition_ms'] ?? 900))),
        ];
    }
    return $out;
}

/** Design rows used by a set of playlist items: [design_id => row]. */
function ds_playlist_designs(int $venueId, array $items): array
{
    $ids = array_values(array_unique(array_map(function ($i) { return (int) $i['design_id']; }, $items)));
    if (!$ids) {
        return [];
    }
    $rows = db_all(
        'SELECT * FROM th_display_designs WHERE venue_id = ? AND deleted_at IS NULL AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
        'i' . str_repeat('i', count($ids)),
        array_merge([$venueId], $ids)
    );
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

function ds_playlist_json(array $p, bool $withDocuments = false): array
{
    $items = ds_json_array($p['items_json']);
    $designs = ds_playlist_designs((int) $p['venue_id'], $items);
    $outItems = [];
    $total = 0;
    foreach ($items as $it) {
        $d = $designs[(int) $it['design_id']] ?? null;
        if ($d === null) {
            continue; // design was deleted
        }
        $total += (int) $it['duration'];
        $row = $it + [
            'name' => $d['name'],
            'orientation' => $d['orientation'],
            'is_published' => $d['published_document_json'] !== null,
        ];
        if ($withDocuments) {
            $row['document'] = ds_json_decode($d['published_document_json'] ?? $d['document_json']);
        }
        $outItems[] = $row;
    }
    $screens = [];
    foreach (db_all('SELECT id, name FROM th_display_screens WHERE venue_id = ? AND playlist_id = ? AND deleted_at IS NULL ORDER BY name', 'ii', [(int) $p['venue_id'], (int) $p['id']]) as $s) {
        $screens[] = ['id' => (int) $s['id'], 'name' => $s['name']];
    }
    return [
        'id' => (int) $p['id'],
        'name' => $p['name'],
        'items' => $outItems,
        'total_seconds' => $total,
        'settings' => ds_obj(ds_json_array($p['settings_json'] ?? '')),
        'version' => (int) $p['version'],
        'screens' => $screens,
        'created_at' => $p['created_at'],
        'updated_at' => $p['updated_at'],
    ];
}

/**
 * What a TV plays for a playlist: each design's published version (designs
 * that were never published play their current version).
 */
function ds_playlist_configuration(array $p): ?array
{
    $items = ds_json_array($p['items_json']);
    $designs = ds_playlist_designs((int) $p['venue_id'], $items);
    $out = [];
    $canvas = null;
    foreach ($items as $it) {
        $d = $designs[(int) $it['design_id']] ?? null;
        if ($d === null) {
            continue;
        }
        $doc = ds_json_decode($d['published_document_json'] ?? $d['document_json']);
        if (!$doc) {
            continue;
        }
        $canvas = $canvas ?? ($doc->canvas ?? null);
        $out[] = [
            'design_id' => (int) $d['id'],
            'name' => $d['name'],
            'duration' => (int) $it['duration'],
            'transition' => $it['transition'],
            'transition_ms' => (int) $it['transition_ms'],
            'document' => $doc,
        ];
    }
    if (!$out) {
        return null;
    }
    return ['kind' => 'playlist', 'version' => 2, 'canvas' => $canvas, 'items' => $out];
}
