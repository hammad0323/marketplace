<?php
/** th_display_media shaping. */

function ds_media_json(array $m): array
{
    return [
        'id' => (int) $m['id'],
        'file_type' => $m['file_type'],
        'url' => $m['file_path'],
        'file_path' => $m['file_path'],
        'absolute_url' => ds_site_url($m['file_path']),
        'file_name' => $m['file_name'],
        'mime_type' => $m['mime_type'],
        'file_size' => (int) $m['file_size'],
        'duration_seconds' => $m['duration_seconds'] !== null ? (int) $m['duration_seconds'] : null,
        'width' => $m['width'] !== null ? (int) $m['width'] : null,
        'height' => $m['height'] !== null ? (int) $m['height'] : null,
        'created_at' => $m['created_at'],
    ];
}
