<?php
/** /portal/signage — "Digital screens" in the portal menu: opens the mosque's screens (same login, same session). */
require_venue();
if (!signage_enabled()) {
    bo_start('venue', 'Digital screens');
    echo '<div class="alert alert-info">Digital screens are not installed on this website yet. Please contact The Hashir team.</div>';
    bo_end();
    exit;
}
$pages = array('screens' => 'screens.php', 'new' => 'screens.php?new=1', 'playlists' => 'playlists.php', 'displays' => 'displays.php', 'media' => 'media.php');
$go = isset($_GET['go'], $pages[$_GET['go']]) ? $pages[$_GET['go']] : 'dashboard.php';
header('Location: ' . signage_url($go), true, 302);
exit;
