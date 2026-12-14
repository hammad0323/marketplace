<?php
/**
 * Screens: unique codes, JSON shaping, configuration validation, versioning
 * and publishing.
 *
 * Configuration format: unchanged from the existing app (see the Flutter
 * models/screen_models.dart): {canvas, background, grid, widgets[],
 * grid_border_width, grid_border_color}. Widget x/y/w/h are percentages of
 * their grid area. New optional per-widget playback properties (all inside
 * `properties`, so older app versions simply ignore them):
 *   duration_seconds  > 0 => the widget takes turns with the other timed
 *                         widgets in the same area (a zone playlist).
 *   animation         none | fade | slide_up | slide_left | zoom
 *   schedule_days     [0..6] (0 = Sunday); empty = every day
 *   schedule_start / schedule_end  "HH:MM" daily time window
 */

const DS_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I, easy to read on a TV
const DS_SCREEN_CODE_LENGTH = 8;
const DS_MAX_CONFIG_BYTES = 2097152; // 2 MB
const DS_MAX_WIDGETS = 120;
/** Design columns joined onto screen rows (alias d = th_display_designs). */
const DS_SCREEN_DESIGN_COLUMNS = 'd.name AS design_name, d.version AS design_version, d.published_version AS design_published_version, d.orientation AS design_orientation, p.name AS playlist_name';
// Joins that go with DS_SCREEN_DESIGN_COLUMNS.
const DS_SCREEN_JOINS = ' LEFT JOIN th_display_designs d ON d.id = s.design_id AND d.deleted_at IS NULL
           LEFT JOIN th_display_playlists p ON p.id = s.playlist_id AND p.deleted_at IS NULL ';

function ds_random_code(int $length, string $alphabet = DS_CODE_ALPHABET): string
{
    $out = '';
    $max = strlen($alphabet) - 1;
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

function ds_random_digits(int $length): string
{
    $out = (string) random_int(1, 9);
    for ($i = 1; $i < $length; $i++) {
        $out .= (string) random_int(0, 9);
    }
    return $out;
}

/**
 * Gives a screen a screen_code and pairing_code if it has none (screens made
 * before the upgrade get theirs the first time they are read). The unique
 * indexes make a collision impossible; on one we simply retry.
 */
function ds_ensure_codes(array &$row): void
{
    for ($attempt = 0; $attempt < 8 && empty($row['screen_code']); $attempt++) {
        $code = ds_random_code(DS_SCREEN_CODE_LENGTH);
        [$affected] = db_exec('UPDATE th_display_screens SET screen_code = ? WHERE id = ? AND screen_code IS NULL', 'si', [$code, (int) $row['id']]);
        if ($affected === 1) {
            $row['screen_code'] = $code;
        } elseif ($affected === 0) {
            $fresh = db_one('SELECT screen_code FROM th_display_screens WHERE id = ?', 'i', [(int) $row['id']]);
            $row['screen_code'] = $fresh['screen_code'] ?? null;
        }
    }
    if (empty($row['pairing_code'])) {
        ds_rotate_pairing_code($row);
    }
}

/** Issues a new 6-digit pairing code (old one stops working immediately). */
function ds_rotate_pairing_code(array &$row): void
{
    for ($attempt = 0; $attempt < 12; $attempt++) {
        $code = ds_random_digits(6);
        [$affected] = db_exec(
            'UPDATE th_display_screens SET pairing_code = ?, pairing_code_created_at = NOW() WHERE id = ?',
            'si',
            [$code, (int) $row['id']]
        );
        if ($affected >= 0) {
            $row['pairing_code'] = $code;
            $row['pairing_code_created_at'] = db_now();
            return;
        }
    }
    ds_error('Could not generate a pairing code. Please try again.', [], 500);
}

function ds_public_url(?string $screenCode): ?string
{
    return $screenCode ? rtrim(DS_DISPLAY_URL_BASE, '/') . '/' . $screenCode : null;
}

/**
 * What the dashboard QR encodes. Scanning it (phone camera, or the camera
 * scanner on the /display pairing page) opens this exact screen and pairs the
 * device. It carries BOTH codes and the server checks they belong to the same
 * screen, so a QR can never pair a device with a different screen.
 */
function ds_pairing_url(array $row): ?string
{
    $url = ds_public_url($row['screen_code'] ?? null);
    return $url && !empty($row['pairing_code']) ? $url . '?pair=' . $row['pairing_code'] : $url;
}

/** Loads a non-deleted screen that belongs to the venue, or exits with 404. */
function ds_owned_screen(int $venueId, ?int $id): array
{
    if ($id === null) {
        ds_error('id is required.', ['id' => 'Required'], 422);
    }
    $row = db_one(
        'SELECT s.*, t.name AS template_name, ' . DS_SCREEN_DESIGN_COLUMNS . ' FROM th_display_screens s
           LEFT JOIN th_display_templates t ON t.id = s.template_id
          ' . DS_SCREEN_JOINS . '
          WHERE s.id = ? AND s.venue_id = ? AND s.deleted_at IS NULL LIMIT 1',
        'ii',
        [$id, $venueId]
    );
    if ($row === null) {
        ds_error('Screen not found.', [], 404);
    }
    ds_ensure_codes($row);
    return $row;
}

function ds_device_counts(int $venueId): array
{
    $threshold = ds_setting_int('device_online_threshold_seconds', 180);
    $rows = db_all(
        "SELECT screen_id, COUNT(*) total,
                SUM(CASE WHEN last_seen_at > (NOW() - INTERVAL ? SECOND) THEN 1 ELSE 0 END) online
           FROM th_display_devices
          WHERE venue_id = ? AND status = 'paired' AND screen_id IS NOT NULL
          GROUP BY screen_id",
        'ii',
        [$threshold, $venueId]
    );
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['screen_id']] = ['total' => (int) $r['total'], 'online' => (int) $r['online']];
    }
    return $out;
}

function ds_has_unpublished_changes(array $row): bool
{
    if (!empty($row['playlist_id']) && ($row['playlist_name'] ?? null) !== null) {
        return false;
    }
    if (!empty($row['design_id']) && array_key_exists('design_version', $row) && $row['design_version'] !== null) {
        return $row['design_published_version'] === null || (int) $row['design_published_version'] !== (int) $row['design_version'];
    }
    if ($row['published_configuration_json'] === null) {
        return true;
    }
    return ds_json_array($row['configuration_json']) != ds_json_array($row['published_configuration_json']);
}

/** One row of screens.php (ScreenSummary.fromJson + new fields). */
function ds_screen_summary(array $row, array $deviceCounts = []): array
{
    $id = (int) $row['id'];
    $cfg = ds_json_array($row['configuration_json']);
    return [
        'id' => $id,
        'name' => $row['name'],
        'status' => $row['status'] ?: 'draft',
        'thumbnail' => $row['thumbnail'],
        'template_name' => $row['template_name'] ?? null,
        'template_id' => $row['template_id'] !== null ? (int) $row['template_id'] : null,
        'grid_id' => $row['grid_id'] !== null ? (int) $row['grid_id'] : null,
        'current_version' => (int) $row['current_version'],
        'published_version' => $row['published_version'] !== null ? (int) $row['published_version'] : null,
        'published_at' => $row['published_at'],
        'has_unpublished_changes' => ds_has_unpublished_changes($row),
        'design_id' => !empty($row['design_id']) && ($row['design_name'] ?? null) !== null ? (int) $row['design_id'] : null,
        'design_name' => $row['design_name'] ?? null,
        'design_orientation' => $row['design_orientation'] ?? null,
        'layout' => !empty($row['playlist_id']) && ($row['playlist_name'] ?? null) !== null ? 'playlist'
            : (!empty($row['design_id']) && ($row['design_name'] ?? null) !== null ? 'design' : 'classic'),
        'playlist_id' => !empty($row['playlist_id']) && ($row['playlist_name'] ?? null) !== null ? (int) $row['playlist_id'] : null,
        'playlist_name' => $row['playlist_name'] ?? null,
        'widgets_count' => count($cfg['widgets'] ?? []),
        'canvas' => $cfg['canvas'] ?? ['width' => 1920, 'height' => 1080],
        'screen_code' => $row['screen_code'],
        'pairing_code' => $row['pairing_code'],
        'public_url' => ds_public_url($row['screen_code']),
        'pairing_url' => ds_pairing_url($row),
        'devices_count' => $deviceCounts[$id]['total'] ?? 0,
        'online_devices' => $deviceCounts[$id]['online'] ?? 0,
        'last_viewed_at' => $row['last_viewed_at'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

/** screen.php (ScreenDetail.fromJson + new fields). */
function ds_screen_detail(array $row): array
{
    $counts = ds_device_counts((int) $row['venue_id']);
    return array_merge(ds_screen_summary($row, $counts), [
        'venue_id' => (int) $row['venue_id'],
        'configuration' => ds_json_decode($row['configuration_json']) ?? (object) [],
        'settings' => ds_screen_settings($row),
    ]);
}

function ds_screen_settings(array $row): array
{
    $s = ds_json_array($row['settings_json'] ?? null);
    return [
        'sync_interval_seconds' => max(15, (int) ($s['sync_interval_seconds'] ?? ds_setting_int('player_sync_interval_seconds', 60))),
        'orientation' => in_array($s['orientation'] ?? '', ['landscape', 'portrait', 'auto'], true) ? $s['orientation'] : 'auto',
        'show_offline_badge' => (bool) ($s['show_offline_badge'] ?? true),
        'cursor_hidden' => (bool) ($s['cursor_hidden'] ?? true),
        'transition_ms' => max(0, min(3000, (int) ($s['transition_ms'] ?? 600))),
        // The TV's resolution, as chosen when the screen was created (informational:
        // designs scale to fit any screen).
        'width' => isset($s['width']) ? max(320, min(7680, (int) $s['width'])) : null,
        'height' => isset($s['height']) ? max(320, min(7680, (int) $s['height'])) : null,
    ];
}

function ds_clean_settings($input): array
{
    $input = is_array($input) ? $input : [];
    $row = ['settings_json' => ds_json_encode($input)];
    return ds_screen_settings($row);
}

/* --------------------------------------------------------------------------
 * Configuration validation / normalisation
 * ------------------------------------------------------------------------ */

function ds_num($v, float $default, float $min, float $max): float
{
    $f = is_numeric($v) ? (float) $v : $default;
    return max($min, min($max, $f));
}

/** Arrays that must be JSON objects ({}), even when empty. */
function ds_obj($value)
{
    if (is_array($value) && $value === []) {
        return (object) [];
    }
    if (is_array($value) && array_keys($value) === range(0, count($value) - 1)) {
        return (object) [];
    }
    return is_array($value) ? $value : (object) [];
}

function ds_valid_widget_keys(): array
{
    static $keys = null;
    if ($keys === null) {
        $keys = array_column(db_all('SELECT widget_key FROM th_display_widgets'), 'widget_key');
    }
    return $keys;
}

/**
 * Validates and normalises a configuration coming from a client. Returns the
 * cleaned array or exits with 422. Unknown extra keys are kept (forward
 * compatibility with newer app versions), known ones are type-checked.
 */
function ds_normalize_configuration($cfg): array
{
    if (!is_array($cfg)) {
        ds_error('configuration must be an object.', ['configuration' => 'Invalid'], 422);
    }
    $canvas = is_array($cfg['canvas'] ?? null) ? $cfg['canvas'] : [];
    $cfg['canvas'] = [
        'width' => (int) ds_num($canvas['width'] ?? 1920, 1920, 320, 7680),
        'height' => (int) ds_num($canvas['height'] ?? 1080, 1080, 320, 7680),
    ];

    $bg = is_array($cfg['background'] ?? null) ? $cfg['background'] : [];
    $cfg['background'] = array_merge($bg, [
        'type' => in_array($bg['type'] ?? 'color', ['color', 'image', 'video'], true) ? ($bg['type'] ?? 'color') : 'color',
        'color' => is_string($bg['color'] ?? null) ? substr($bg['color'], 0, 32) : '#0B1B2B',
        'image_media_id' => ds_int($bg['image_media_id'] ?? null),
        'image_url' => is_string($bg['image_url'] ?? null) ? substr($bg['image_url'], 0, 500) : null,
        'fit' => in_array($bg['fit'] ?? 'cover', ['cover', 'contain', 'fill'], true) ? ($bg['fit'] ?? 'cover') : 'cover',
        'opacity' => ds_num($bg['opacity'] ?? 1, 1, 0, 1),
    ]);

    $grid = is_array($cfg['grid'] ?? null) ? $cfg['grid'] : [];
    $cols = (int) ds_num($grid['cols'] ?? 12, 12, 1, 48);
    $rows = (int) ds_num($grid['rows'] ?? 12, 12, 1, 48);
    $areas = [];
    $seen = [];
    foreach ((is_array($grid['areas'] ?? null) ? $grid['areas'] : []) as $a) {
        if (!is_array($a)) {
            continue;
        }
        $key = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($a['key'] ?? ''));
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $x = (int) ds_num($a['x'] ?? 0, 0, 0, $cols - 1);
        $y = (int) ds_num($a['y'] ?? 0, 0, 0, $rows - 1);
        $areas[] = [
            'key' => $key,
            'label' => mb_substr((string) ($a['label'] ?? $key), 0, 80),
            'x' => $x,
            'y' => $y,
            'w' => (int) ds_num($a['w'] ?? 1, 1, 1, $cols - $x),
            'h' => (int) ds_num($a['h'] ?? 1, 1, 1, $rows - $y),
            'background_color' => is_string($a['background_color'] ?? null) ? substr($a['background_color'], 0, 32) : null,
        ];
    }
    if ($areas === []) {
        $areas[] = ['key' => 'main', 'label' => 'Main', 'x' => 0, 'y' => 0, 'w' => $cols, 'h' => $rows, 'background_color' => null];
    }
    $cfg['grid'] = ['cols' => $cols, 'rows' => $rows, 'areas' => $areas];

    $validTypes = ds_valid_widget_keys();
    $widgets = [];
    $ids = [];
    foreach ((is_array($cfg['widgets'] ?? null) ? $cfg['widgets'] : []) as $i => $w) {
        if (!is_array($w)) {
            continue;
        }
        $type = (string) ($w['type'] ?? '');
        if (!in_array($type, $validTypes, true)) {
            ds_error("Unknown widget type \"$type\".", ['widgets' => "Invalid type at index $i"], 422);
        }
        $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($w['id'] ?? ''));
        if ($id === '' || isset($ids[$id])) {
            $id = 'w' . bin2hex(random_bytes(4));
        }
        $ids[$id] = true;
        $areaKey = isset($w['area_key']) && isset($seen[$w['area_key']]) ? (string) $w['area_key'] : ($areas[0]['key']);
        $widgets[] = array_merge($w, [
            'id' => $id,
            'type' => $type,
            'design_key' => is_string($w['design_key'] ?? null) ? substr($w['design_key'], 0, 100) : 'default',
            'area_key' => $areaKey,
            'x' => round(ds_num($w['x'] ?? 0, 0, -50, 150), 2),
            'y' => round(ds_num($w['y'] ?? 0, 0, -50, 150), 2),
            'w' => round(ds_num($w['w'] ?? 100, 100, 1, 200), 2),
            'h' => round(ds_num($w['h'] ?? 100, 100, 1, 200), 2),
            'z_index' => (int) ds_num($w['z_index'] ?? 1, 1, 0, 9999),
            'visible' => !isset($w['visible']) || filter_var($w['visible'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false,
            'properties' => ds_obj($w['properties'] ?? []),
        ]);
        if (count($widgets) > DS_MAX_WIDGETS) {
            ds_error('A screen can hold at most ' . DS_MAX_WIDGETS . ' widgets.', [], 422);
        }
    }
    $cfg['widgets'] = $widgets;
    $cfg['grid_border_width'] = ds_num($cfg['grid_border_width'] ?? 0, 0, 0, 40);
    $cfg['grid_border_color'] = is_string($cfg['grid_border_color'] ?? null) ? substr($cfg['grid_border_color'], 0, 32) : '#FFFFFF';

    if (strlen(ds_json_encode($cfg)) > DS_MAX_CONFIG_BYTES) {
        ds_error('This screen is too large to save.', [], 413);
    }
    return $cfg;
}

/** An empty configuration on the given grid. */
function ds_blank_configuration(array $gridConfig, ?array $canvas = null): array
{
    return [
        'canvas' => $canvas ?? ['width' => 1920, 'height' => 1080],
        'background' => ['type' => 'color', 'color' => '#0B1B2B', 'image_media_id' => null, 'image_url' => null, 'fit' => 'cover', 'opacity' => 1],
        'grid' => $gridConfig,
        'widgets' => [],
        'grid_border_width' => 0,
        'grid_border_color' => '#FFFFFF',
    ];
}

/** Grid config for a grid id the venue may use (system grids + its own custom grids). */
function ds_grid_config_for(int $venueId, int $gridId): ?array
{
    $g = db_one(
        "SELECT grid_config_json FROM th_display_grids
          WHERE id = ? AND (created_by_venue_id = ? OR (status = 'active' AND is_published = 1)) LIMIT 1",
        'ii',
        [$gridId, $venueId]
    );
    return $g ? ds_json_array($g['grid_config_json']) : null;
}

/** Saves a new working-copy version. Returns the new version number. */
function ds_save_configuration(array $row, array $cfg, ?string $name = null): int
{
    $json = ds_json_encode($cfg);
    $current = (int) $row['current_version'];
    if ($json === $row['configuration_json']) {
        if ($name !== null) {
            db_exec('UPDATE th_display_screens SET name = ? WHERE id = ?', 'si', [$name, (int) $row['id']]);
        }
        return $current;
    }
    // Autosaves seconds apart fold into one version, so history stays readable:
    // the latest version is updated in place while it is unpublished and recent.
    $latest = db_one(
        'SELECT id, created_at FROM th_display_screen_versions WHERE screen_id = ? AND version_number = ?',
        'ii',
        [(int) $row['id'], $current]
    );
    $foldable = $latest !== null
        && $current !== (int) ($row['published_version'] ?? 0)
        && strtotime($latest['created_at']) > time() - 120;
    if ($foldable) {
        $version = $current;
        db_exec('UPDATE th_display_screen_versions SET configuration_json = ? WHERE id = ?', 'si', [$json, (int) $latest['id']]);
    } else {
        $version = $current + 1;
        db_exec(
            'INSERT INTO th_display_screen_versions (screen_id, version_number, configuration_json) VALUES (?,?,?)',
            'iis',
            [(int) $row['id'], $version, $json]
        );
    }
    db_exec(
        'UPDATE th_display_screens SET configuration_json = ?, current_version = ?, name = COALESCE(?, name), updated_at = NOW() WHERE id = ?',
        'sisi',
        [$json, $version, $name, (int) $row['id']]
    );
    return $version;
}

/** Copies the working copy to the published snapshot players read. */
function ds_publish_screen(int $screenId): void
{
    db_exec(
        "UPDATE th_display_screens
            SET published_configuration_json = configuration_json,
                published_version = current_version,
                published_at = NOW(),
                status = 'published'
          WHERE id = ?",
        'i',
        [$screenId]
    );
}

function ds_screen_count(int $venueId): int
{
    $r = db_one('SELECT COUNT(*) c FROM th_display_screens WHERE venue_id = ? AND deleted_at IS NULL', 'i', [$venueId]);
    return (int) ($r['c'] ?? 0);
}

function ds_enforce_screen_limit(int $venueId): void
{
    [$limit, $unlimited] = ds_venue_limits($venueId);
    if (!$unlimited && ds_screen_count($venueId) >= $limit) {
        ds_error("You've reached your limit of $limit screens. Delete a screen or contact The Hashir to raise the limit.", ['limit' => $limit], 403);
    }
}

/** Inserts a screen row and returns it (with codes). */
function ds_insert_screen(int $venueId, string $name, ?int $templateId, ?int $gridId, array $cfg, ?array $settings = null): array
{
    $json = ds_json_encode($cfg);
    [, $id] = db_exec(
        "INSERT INTO th_display_screens (venue_id, name, template_id, grid_id, configuration_json, settings_json, status, current_version)
         VALUES (?,?,?,?,?,?, 'draft', 1)",
        'isiiss',
        [$venueId, $name, $templateId, $gridId, $json, $settings === null ? null : ds_json_encode($settings)]
    );
    db_exec('INSERT INTO th_display_screen_versions (screen_id, version_number, configuration_json) VALUES (?,?,?)', 'iis', [$id, 1, $json]);
    return ds_owned_screen($venueId, $id);
}
