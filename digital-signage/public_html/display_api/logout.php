<?php
/** POST logout.php — revokes the current session token. */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('POST');
$s = ds_auth();
if ($s['actor'] === 'admin') {
    db_exec('DELETE FROM th_display_admin_tokens WHERE token = ?', 's', [$s['token']]);
} else {
    db_exec('DELETE FROM th_display_auth_tokens WHERE token = ?', 's', [$s['token']]);
}
ds_audit('auth.logout', $s['actor'] === 'admin' ? 'admin' : 'venue', $s['actor'] === 'admin' ? $s['admin_id'] : $s['venue_id']);
ds_success([], 'Signed out.');
