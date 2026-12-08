<?php
/** Page chrome: responsive sidebar (desktop) / bottom navigation (mobile). */
function web_page_start(string $title, string $active, array $user, array $opts = []): void
{
    $isAdmin = $user['role_key'] === ROLE_SUPER_ADMIN;
    $adminArea = str_starts_with($active, 'admin');
    $nav = $adminArea ? [
        ['admin', 'admin/index.php', 'space_dashboard', 'Dashboard'],
        ['admin-users', 'admin/users.php', 'group', 'Users'],
        ['admin-templates', 'admin/templates.php', 'auto_awesome_mosaic', 'Templates'],
        ['admin-plans', 'admin/plans.php', 'workspace_premium', 'Plans'],
        ['admin-media', 'media.php?shared=1', 'perm_media', 'Shared media'],
        ['admin-settings', 'admin/settings.php', 'settings', 'Settings'],
    ] : [
        ['home', 'dashboard.php', 'tv_signin', 'Overview'],
        ['screens', 'screens.php', 'dashboard', 'Screens'],
        ['playlists', 'playlists.php', 'playlist_play', 'Playlists'],
        ['displays', 'displays.php', 'tv', 'Displays'],
        ['media', 'media.php', 'photo_library', 'Media'],
        ['profile', 'profile.php', 'tune', 'Settings'],
    ];
    $base = web_base();
    // The Hashir side of the menu: the mosque portal, or Super Admin for Hashir admins
    $venueId = hashir_venue_of_user((int)$user['user_id']);
    $hashirNav = [];
    if ($venueId && SIGNAGE_IN_HASHIR_SITE) {
        $isMosque = (int)($_SESSION['venue']['role_id'] ?? 1) === 1;
        $hashirNav = array_values(array_filter([
            ['dashboard', 'space_dashboard', 'Dashboard'], ['profile', 'mosque', 'Profile'],
            ['details?gc=2', 'menu_book', 'Programs'], ['details?gc=1', 'event', 'Events'], ['announcements', 'campaign', 'Announcements'],
            $isMosque ? ['prayer', 'schedule', 'Prayer times'] : null, $isMosque ? ['jummah', 'groups', 'Jumu\'ah'] : null,
        ]));
        $hashirBase = PORTAL_PATH;
        $hashirLabel = 'Portal';
    } elseif (SIGNAGE_IN_HASHIR_SITE && hashir_admin_of_user((int)$user['user_id'])) {
        $hashirNav = [['dashboard', 'space_dashboard', 'Dashboard'], ['venues?type=mosque', 'mosque', 'Mosques'], ['prayer', 'schedule', 'Prayer times']];
        $hashirBase = ADMIN_PATH;
        $hashirLabel = 'Super Admin';
    }
    $logo = rtrim(HASHIR_MEDIA_URL, '/') . '/images/logos/hashirLogo.png';      // same logo as the Hashir portal
    $logoFallback = hashir_site_url('/assets/img/logo.svg');
    $favicon = rtrim(HASHIR_MEDIA_URL, '/') . '/images/logos/hashirLogosite.png';
    $cfg = ['api' => $base . '/api/', 'web' => $base . '/web/', 'token' => $_SESSION['api_token'] ?? '', 'csrf' => web_csrf(),
        'user' => ['user_id' => (int)$user['user_id'], 'full_name' => $user['full_name'], 'role_key' => $user['role_key'],
            'hashir_venue_id' => hashir_venue_of_user((int)$user['user_id']) ?: null]];
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title) ?> · Digital screens · The Hashir</title>
<meta name="robots" content="noindex, nofollow">
<link rel="icon" href="<?= h($favicon) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=<?= $fonts ?>&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0">
<link rel="stylesheet" href="<?= h(web_asset('web.css')) ?>">
<script>window.SIGNAGE = <?= json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= h(web_asset('vendor/qrcode.js')) ?>"></script>
<script src="<?= h(web_asset('app.js')) ?>"></script>
<script src="<?= h(web_asset('vendor/mp4box.all.min.js')) ?>"></script>
<script src="<?= h(web_asset('render.js')) ?>"></script>
<script src="<?= h(web_asset('player.js')) ?>"></script>
<?php foreach ($opts['scripts'] ?? [] as $s): ?><script src="<?= h(web_asset($s)) ?>"></script><?php endforeach; ?>
</head>
<body class="<?= h($opts['body_class'] ?? '') ?>">
<?php if (empty($opts['bare'])): ?>
<header class="th-topbar">
  <a class="th-logo" href="<?= h($hashirNav ? hashir_site_url($hashirBase . '/dashboard') : web_url('dashboard.php')) ?>"><img src="<?= h($logo) ?>" alt="The Hashir" onerror="this.onerror=null;this.src='<?= h($logoFallback) ?>'"></a>
  <span class="th-area">Digital screens</span>
  <?php if ($hashirNav): ?><a class="btn sm" href="<?= h(hashir_site_url($hashirBase . '/dashboard')) ?>"><span class="ms">arrow_back</span><?= h($hashirLabel) ?></a><?php endif; ?>
</header>
<aside class="sidebar">
  <a class="brand th-brand" href="<?= h($hashirNav ? hashir_site_url($hashirBase . '/dashboard') : web_url('dashboard.php')) ?>"><img src="<?= h($logo) ?>" alt="The Hashir" onerror="this.onerror=null;this.src='<?= h($logoFallback) ?>'"><span class="th-area"><?= h($hashirNav ? $hashirLabel : 'Digital screens') ?></span></a>
  <nav>
    <?php if ($hashirNav): ?>
      <?php foreach ($hashirNav as [$href, $icon, $label]): ?>
        <a href="<?= h(hashir_site_url($hashirBase . '/' . $href)) ?>"><span class="ms"><?= $icon ?></span><span><?= h($label) ?></span></a>
      <?php endforeach; ?>
      <div class="side-label th-section"><?= $adminArea ? 'Digital screens · admin' : 'Digital screens' ?></div>
    <?php elseif ($adminArea): ?><div class="side-label">Super admin</div><?php endif; ?>
    <?php foreach ($nav as [$key, $href, $icon, $label]): ?>
      <a class="<?= $active === $key ? 'on' : '' ?>" href="<?= h(web_url($href)) ?>"><span class="ms"><?= $icon ?></span><span><?= h($label) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="side-foot">
    <?php if ($isAdmin): ?>
      <a href="<?= h(web_url($adminArea ? 'dashboard.php' : 'admin/index.php')) ?>"><span class="ms"><?= $adminArea ? 'dashboard_customize' : 'admin_panel_settings' ?></span><span><?= $adminArea ? 'My screens' : 'Screens admin' ?></span></a>
    <?php endif; ?>
    <a href="<?= h(hashir_site_url('/')) ?>" target="_blank" rel="noopener"><span class="ms">public</span><span>Website</span></a>
    <a href="#" data-theme-toggle><span class="ms">dark_mode</span><span>Dark mode</span></a>
    <a href="<?= h(web_url('logout.php')) ?>"><span class="ms">logout</span><span>Log out</span></a>
  </div>
</aside>
<nav class="bottom-nav">
  <?php foreach (array_slice($nav, 0, 5) as [$key, $href, $icon, $label]): ?>
    <a class="<?= $active === $key ? 'on' : '' ?>" href="<?= h(web_url($href)) ?>"><span class="ms"><?= $icon ?></span><span><?= h($label) ?></span></a>
  <?php endforeach; ?>
</nav>
<main class="main">
<?php else: ?>
<main class="main bare">
<?php endif;
}

function web_page_end(): void
{
    echo "</main>\n<div id=\"toast\"></div>\n</body>\n</html>";
}
