<?php
/**
 * Template-based designs (format version 2).
 *
 * A design document is a free-positioned canvas, rendered the same way by the
 * web editor, the TV player (display/assets/design-renderer.js) and the app
 * (lib/mosque_admin/design/design_renderer.dart):
 *
 *   {
 *     "version": 2,
 *     "canvas": {"width": 1920, "height": 1080},
 *     "background": {"type": "color|gradient|image|video", "color": "#015957",
 *                    "gradient": {"angle": 160, "from": "#015957", "to": "#012e2d"},
 *                    "src": "", "fit": "cover", "overlay": "rgba(0,0,0,0.35)"},
 *     "settings": {"time_format": "12ampm", "hijri_adjust": 0, "ramadan_start": ""},
 *     "elements": [
 *       {"id": "e1", "type": "text", "name": "Title", "x": 80, "y": 60, "w": 900, "h": 120,
 *        "rotation": 0, "opacity": 1, "locked": false, "hidden": false,
 *        "props": {"text": "{{mosque.name}}", "font_family": "Poppins", ...}}
 *     ]
 *   }
 *
 * x/y/w/h are canvas pixels. Array order is stacking order (last = on top).
 * Text may contain live fields such as {{mosque.name}}, {{prayer.fajr}},
 * {{next.countdown}}; see docs/DESIGNER.md for the full list.
 */

const DS_DESIGN_MAX_BYTES = 2097152;
const DS_DESIGN_MAX_ELEMENTS = 400;
const DS_DESIGN_ELEMENT_TYPES = [
    'text', 'shape', 'image', 'video', 'icon', 'qr',
    'prayer_table', 'prayer_cards', 'next_prayer', 'jummah', 'feed', 'ticker',
];
const DS_TEMPLATE_CATEGORIES = [
    'mosque' => 'Mosque Displays',
    'islamic_announcements' => 'Islamic Announcements',
    'prayer_times' => 'Daily Prayer Times',
    'jummah' => 'Jummah Timings',
    'ramadan' => 'Ramadan Displays',
    'ramadan_countdown' => 'Ramadan Countdown',
    'islamic_events' => 'Islamic Events',
    'programs' => 'Mosque Programs',
    'announcements' => 'General Announcements',
    'welcome' => 'Welcome Screens',
    'information' => 'Information Boards',
    'news' => 'News and Updates',
    'media' => 'Image and Video Displays',
    'clock' => 'Clock and Date Displays',
    'my' => 'My Templates',
];

function ds_doc_num($v, float $default, float $min, float $max): float
{
    $n = is_numeric($v) ? (float) $v : $default;
    if (!is_finite($n)) {
        $n = $default;
    }
    return max($min, min($max, $n));
}

/**
 * Checks and tidies a design document. Unknown keys inside `props` are kept
 * (the renderers ignore what they don't know), but structure, sizes and
 * element types are enforced, and URLs are limited to http(s) or site paths.
 */
function ds_normalize_document($doc): array
{
    if (is_string($doc)) {
        $doc = json_decode($doc, true);
    }
    if (!is_array($doc)) {
        ds_error('The design is not valid.', ['document' => 'Invalid JSON'], 422);
    }
    $w = (int) ds_doc_num($doc['canvas']['width'] ?? 1920, 1920, 320, 7680);
    $h = (int) ds_doc_num($doc['canvas']['height'] ?? 1080, 1080, 320, 7680);

    $bg = is_array($doc['background'] ?? null) ? $doc['background'] : [];
    $bgType = in_array($bg['type'] ?? '', ['color', 'gradient', 'image', 'video'], true) ? $bg['type'] : 'color';
    $bg['type'] = $bgType;
    if (isset($bg['src'])) {
        $bg['src'] = ds_clean_url($bg['src']);
    }

    $elements = [];
    $ids = [];
    foreach (array_slice(is_array($doc['elements'] ?? null) ? $doc['elements'] : [], 0, DS_DESIGN_MAX_ELEMENTS) as $el) {
        if (!is_array($el) || !in_array($el['type'] ?? '', DS_DESIGN_ELEMENT_TYPES, true)) {
            continue;
        }
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($el['id'] ?? ''));
        if ($id === '' || isset($ids[$id])) {
            $id = 'e' . bin2hex(random_bytes(4));
        }
        $ids[$id] = true;
        $props = is_array($el['props'] ?? null) ? $el['props'] : [];
        foreach (['src', 'poster'] as $k) {
            if (isset($props[$k])) {
                $props[$k] = ds_clean_url($props[$k]);
            }
        }
        $elements[] = [
            'id' => $id,
            'type' => $el['type'],
            'name' => mb_substr((string) ($el['name'] ?? ''), 0, 80),
            'x' => round(ds_doc_num($el['x'] ?? 0, 0, -20000, 20000), 2),
            'y' => round(ds_doc_num($el['y'] ?? 0, 0, -20000, 20000), 2),
            'w' => round(ds_doc_num($el['w'] ?? 200, 200, 1, 20000), 2),
            'h' => round(ds_doc_num($el['h'] ?? 100, 100, 1, 20000), 2),
            'rotation' => round(ds_doc_num($el['rotation'] ?? 0, 0, -360, 360), 2),
            'opacity' => round(ds_doc_num($el['opacity'] ?? 1, 1, 0, 1), 3),
            'locked' => !empty($el['locked']),
            'hidden' => !empty($el['hidden']),
            'props' => (object) $props,
        ];
    }

    $out = [
        'version' => 2,
        'canvas' => ['width' => $w, 'height' => $h],
        'background' => (object) $bg,
        'settings' => (object) (is_array($doc['settings'] ?? null) ? $doc['settings'] : []),
        'elements' => $elements,
    ];
    if (strlen(ds_json_encode($out)) > DS_DESIGN_MAX_BYTES) {
        ds_error('This design is too large to save.', ['document' => 'Too large'], 413);
    }
    return $out;
}

/** http(s) URLs and site-relative paths only (no javascript:, data: etc.). */
function ds_clean_url($v): string
{
    $v = trim((string) $v);
    if ($v === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $v) || preg_match('#^/?[A-Za-z0-9_\-./%~ ]+$#', $v)) {
        return mb_substr($v, 0, 1000);
    }
    return '';
}

function ds_doc_orientation(array $doc): string
{
    return $doc['canvas']['height'] > $doc['canvas']['width'] ? 'portrait' : 'landscape';
}

/** True when the document shows live mosque data. */
function ds_doc_is_dynamic(array $doc): bool
{
    foreach ($doc['elements'] as $el) {
        if (in_array($el['type'], ['prayer_table', 'prayer_cards', 'next_prayer', 'jummah'], true)) {
            return true;
        }
        $p = (array) $el['props'];
        if ($el['type'] === 'feed' && ($p['source'] ?? 'custom') !== 'custom') {
            return true;
        }
        if (isset($p['text']) && is_string($p['text']) && strpos($p['text'], '{{') !== false) {
            return true;
        }
        if (($p['bind'] ?? '') !== '') {
            return true;
        }
    }
    return false;
}

function ds_thumbnail_url(?string $thumb): ?string
{
    if ($thumb === null || $thumb === '') {
        return null;
    }
    if (preg_match('#^https?://#', $thumb)) {
        return $thumb;
    }
    // Built-in template pictures live in signage/, next to display_api/.
    $thumb = ltrim($thumb, '/');
    return strpos($thumb, 'signage/') === 0
        ? DS_FOLDER_URL . '/' . $thumb
        : rtrim(DS_SITE_BASE_URL, '/') . '/' . $thumb;
}

/** Template list/detail JSON. */
function ds_template_json(array $t, bool $withDocument): array
{
    $out = [
        'id' => (int) $t['id'],
        'key' => $t['template_key'],
        'name' => $t['name'],
        'description' => $t['description'],
        'category' => $t['venue_id'] !== null ? 'my' : $t['category'],
        'base_category' => $t['category'],
        'category_label' => DS_TEMPLATE_CATEGORIES[$t['venue_id'] !== null ? 'my' : $t['category']] ?? ucfirst($t['category']),
        'tags' => $t['tags'] ? array_values(array_filter(array_map('trim', explode(',', $t['tags'])))) : [],
        'orientation' => $t['orientation'],
        'width' => (int) $t['width'],
        'height' => (int) $t['height'],
        'thumbnail_url' => ds_thumbnail_url($t['thumbnail']),
        'is_dynamic' => (bool) $t['is_dynamic'],
        'is_own' => $t['venue_id'] !== null,
        'is_system' => $t['venue_id'] === null,
        'created_by' => $t['created_by_type'],
        'updated_at' => $t['updated_at'],
    ];
    if ($withDocument) {
        $out['document'] = ds_json_decode($t['document_json']) ?? (object) [];
    }
    return $out;
}

/** A template this venue may use: built-in, or its own. */
function ds_usable_template(int $venueId, ?int $id): array
{
    if ($id === null) {
        ds_error('template_id is required.', ['template_id' => 'Required'], 422);
    }
    $t = db_one(
        "SELECT * FROM th_display_design_templates
          WHERE id = ? AND status = 'active' AND deleted_at IS NULL AND (venue_id IS NULL OR venue_id = ?) LIMIT 1",
        'ii',
        [$id, $venueId]
    );
    if ($t === null) {
        ds_error('Template not found.', [], 404);
    }
    return $t;
}

function ds_owned_design(int $venueId, ?int $id): array
{
    if ($id === null) {
        ds_error('id is required.', ['id' => 'Required'], 422);
    }
    $d = db_one('SELECT * FROM th_display_designs WHERE id = ? AND venue_id = ? AND deleted_at IS NULL LIMIT 1', 'ii', [$id, $venueId]);
    if ($d === null) {
        ds_error('Design not found.', [], 404);
    }
    return $d;
}

/** Screens of this venue that play the design: [id => name]. */
function ds_design_screens(int $venueId, int $designId): array
{
    $out = [];
    foreach (db_all('SELECT id, name FROM th_display_screens WHERE venue_id = ? AND design_id = ? AND deleted_at IS NULL ORDER BY name', 'ii', [$venueId, $designId]) as $r) {
        $out[] = ['id' => (int) $r['id'], 'name' => $r['name']];
    }
    return $out;
}

function ds_design_template_thumb(?int $templateId): ?string
{
    static $cache = [];
    if ($templateId === null) {
        return null;
    }
    if (!array_key_exists($templateId, $cache)) {
        $r = db_one('SELECT thumbnail FROM th_display_design_templates WHERE id = ?', 'i', [$templateId]);
        $cache[$templateId] = $r ? ds_thumbnail_url($r['thumbnail']) : null;
    }
    return $cache[$templateId];
}

function ds_design_json(array $d, bool $withDocument = true, ?array $screens = null): array
{
    $out = [
        'id' => (int) $d['id'],
        'name' => $d['name'],
        'orientation' => $d['orientation'],
        'width' => (int) $d['width'],
        'height' => (int) $d['height'],
        'version' => (int) $d['version'],
        'published_version' => $d['published_version'] !== null ? (int) $d['published_version'] : null,
        'published_at' => $d['published_at'],
        'is_published' => $d['published_document_json'] !== null,
        'has_unpublished_changes' => $d['published_version'] === null || (int) $d['published_version'] !== (int) $d['version'],
        'source_template_id' => $d['source_template_id'] !== null ? (int) $d['source_template_id'] : null,
        // Picture of the template the design started from (the apps use it as a quick thumbnail).
        'template_thumbnail_url' => ds_design_template_thumb($d['source_template_id'] !== null ? (int) $d['source_template_id'] : null),
        'screens' => $screens ?? ds_design_screens((int) $d['venue_id'], (int) $d['id']),
        'created_at' => $d['created_at'],
        'updated_at' => $d['updated_at'],
    ];
    if ($withDocument) {
        $out['document'] = ds_json_decode($d['document_json']) ?? (object) [];
        // What the screens show right now (null until the first publish).
        $out['published_document'] = $d['published_document_json'] !== null ? ds_json_decode($d['published_document_json']) : null;
    }
    return $out;
}

function ds_insert_design(int $venueId, string $name, array $doc, ?int $templateId): array
{
    $limit = ds_setting_int('max_designs_per_venue', 100);
    $count = db_one('SELECT COUNT(*) c FROM th_display_designs WHERE venue_id = ? AND deleted_at IS NULL', 'i', [$venueId]);
    if ((int) $count['c'] >= $limit) {
        ds_error("You have reached the limit of $limit designs. Delete a design you no longer use.", [], 409);
    }
    [, $id] = db_exec(
        'INSERT INTO th_display_designs (venue_id, name, orientation, width, height, document_json, source_template_id) VALUES (?,?,?,?,?,?,?)',
        'issiisi',
        [$venueId, $name, ds_doc_orientation($doc), $doc['canvas']['width'], $doc['canvas']['height'], ds_json_encode($doc), $templateId]
    );
    return db_one('SELECT * FROM th_display_designs WHERE id = ?', 'i', [$id]);
}

function ds_publish_design(array $d): array
{
    db_exec(
        'UPDATE th_display_designs SET published_document_json = document_json, published_version = version, published_at = NOW() WHERE id = ?',
        'i',
        [(int) $d['id']]
    );
    // Screens that play this design count as published.
    db_exec(
        "UPDATE th_display_screens SET status = 'published', published_at = NOW() WHERE design_id = ? AND deleted_at IS NULL AND status = 'draft'",
        'i',
        [(int) $d['id']]
    );
    return db_one('SELECT * FROM th_display_designs WHERE id = ?', 'i', [(int) $d['id']]);
}

/** "Untitled design", "Untitled design 2", ... unique within the venue. */
function ds_unique_design_name(int $venueId, string $base): string
{
    $base = mb_substr(trim($base) !== '' ? trim($base) : 'Untitled design', 0, 140);
    $name = $base;
    for ($i = 2; $i < 200; $i++) {
        if (db_one('SELECT id FROM th_display_designs WHERE venue_id = ? AND name = ? AND deleted_at IS NULL LIMIT 1', 'is', [$venueId, $name]) === null) {
            return $name;
        }
        $name = $base . ' ' . $i;
    }
    return $base . ' ' . date('His');
}
