<?php
/** th_display_settings (global) and th_display_venue_settings (per mosque). */

function ds_setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db_all('SELECT setting_key, setting_value FROM th_display_settings') as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }
    return $cache[$key] ?? $default;
}

function ds_setting_int(string $key, int $default): int
{
    $v = ds_int(ds_setting($key));
    return $v ?? $default;
}

/** [limit, unlimited, enabled] for a venue. screen_limit NULL in venue settings means "use the global default". */
function ds_venue_limits(int $venueId): array
{
    $row = db_one('SELECT screen_limit, enabled FROM th_display_venue_settings WHERE venue_id = ? LIMIT 1', 'i', [$venueId]);
    $default = ds_setting_int('default_screen_limit', 5);
    $limit = $row !== null && $row['screen_limit'] !== null ? (int) $row['screen_limit'] : $default;
    $enabled = $row === null ? true : ((int) $row['enabled'] === 1);
    // A limit of 0 or less is treated as unlimited.
    return [$limit, $limit <= 0, $enabled];
}
