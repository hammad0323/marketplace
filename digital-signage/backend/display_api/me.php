<?php
/** GET me.php — who is signed in (used by the web panel on reload). */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$s = ds_auth();
$out = ['role' => $s['actor'], 'venue' => null, 'admin' => null];
if ($s['actor'] === 'admin') {
    $a = db_one('SELECT admin_id, admin_name FROM th_admin_table WHERE admin_id = ?', 'i', [$s['admin_id']]);
    $out['admin'] = ['admin_id' => $s['admin_id'], 'name' => $a['admin_name'] ?? 'Admin'];
}
if ($s['venue_id'] !== null) {
    $v = ds_venue_row($s['venue_id']);
    $out['venue'] = $v ? ds_venue_session_json($v) : null;
}
ds_success($out);
