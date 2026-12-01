<?php
/**
 * Small public JSON API.
 *   api.php?action=tickets   -> current taken ticket numbers (for live availability)
 */
require __DIR__ . '/includes/bootstrap.php';

header('Cache-Control: no-store');
$action = get('action');

if ($action === 'tickets') {
    $exclude = 0;
    if (get('exclude') !== '' && current_admin()) {
        $exclude = (int) get('exclude');
    }
    json_out(['ok' => true, 'taken' => tickets_taken($exclude)]);
}

json_out(['ok' => false, 'message' => 'Unknown action'], 400);
