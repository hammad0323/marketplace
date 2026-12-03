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
    $pools = array_filter(array_map('intval', explode(',', get('pools', '1'))));
    json_out(['ok' => true, 'taken' => tickets_taken_map(array_slice($pools ?: [1], 0, 20), $exclude)]);
}

json_out(['ok' => false, 'message' => 'Unknown action'], 400);
