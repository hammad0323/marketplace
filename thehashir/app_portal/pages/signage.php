<?php
/** /portal/signage — digital screens for the mosque: open Screen Studio (single sign-on), app and TV set-up. */
$me = require_venue();
$id = (int)$me['id'];
if (isset($_GET['go']) && signage_enabled()) {
    $next = array('studio' => 'dashboard.php', 'screens' => 'screens.php', 'displays' => 'displays.php', 'playlists' => 'playlists.php');
    $go = isset($next[$_GET['go']]) ? $next[$_GET['go']] : 'dashboard.php';
    log_me('signage.open_studio', 'venue', $id);
    header('Location: ' . signage_sso_url($id, $go), true, 302);
    exit;
}
$v = get_venue_any($id);
$isMosque = (int)$v['role_id'] === 1;
$feed = SITE_URL . url('/api/signage/feed?venue=' . $id);
bo_start('venue', 'Digital screens');
?>
<?php if (!signage_enabled()): ?>
  <div class="alert alert-info">Digital screens are not switched on for this website yet. Please contact The Hashir team.</div>
<?php else: ?>
<div class="signage-hero mb-4">
  <div>
    <h2 class="h4 mb-2">Show your prayer times on TV screens</h2>
    <p class="mb-3">Design screens for your masjid with live prayer times, the next-prayer countdown, Jumu'ah, announcements and events. They update automatically from your Hashir profile: change a time here and every screen follows.</p>
    <a class="btn btn-light btn-lg" href="<?= e(PORTAL_SELF . '?go=studio') ?>" target="_blank" rel="noopener"><i class="bi bi-display me-2" aria-hidden="true"></i>Open Screen Studio</a>
  </div>
  <i class="bi bi-tv signage-hero-icon d-none d-md-block" aria-hidden="true"></i>
</div>
<div class="row g-4">
  <div class="col-lg-4"><div class="card bo-card h-100"><div class="card-body">
    <h3 class="h6"><span class="step-n">1</span> Design a screen</h3>
    <p class="small text-muted">In Screen Studio choose a ready-made <strong>Masjid</strong> template (prayer board, Jumu'ah, announcements) or start blank and add the Masjid widgets. Your mosque is filled in automatically.</p>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(PORTAL_SELF . '?go=screens') ?>" target="_blank" rel="noopener">My screens</a>
  </div></div></div>
  <div class="col-lg-4"><div class="card bo-card h-100"><div class="card-body">
    <h3 class="h6"><span class="step-n">2</span> Publish &amp; get a display code</h3>
    <p class="small text-muted">Publish the screen (or a playlist of several screens) and open <strong>Display code</strong>. One code can run on any number of TVs.</p>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(PORTAL_SELF . '?go=playlists') ?>" target="_blank" rel="noopener">Playlists</a>
  </div></div></div>
  <div class="col-lg-4"><div class="card bo-card h-100"><div class="card-body">
    <h3 class="h6"><span class="step-n">3</span> Show it on a TV</h3>
    <p class="small text-muted">On an Android TV or TV box install the player app, or on any smart TV/PC browser open the web display and enter the code. Times keep running offline with the last downloaded data.</p>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(SIGNAGE_URL . '/web/display.php') ?>" target="_blank" rel="noopener">Web display</a>
    <a class="btn btn-sm btn-light" href="<?= e(PORTAL_SELF . '?go=displays') ?>" target="_blank" rel="noopener">Paired TVs</a>
  </div></div></div>
</div>
<div class="card bo-card mt-4"><div class="card-body small">
  <h3 class="h6">Mobile app</h3>
  <p class="mb-2">In the Screen Studio app tap <strong>Sign in with The Hashir</strong> and use your portal username and password.</p>
  <?php if (!$isMosque): ?><p class="text-muted mb-2">Prayer widgets need a mosque's timetable. As an organization you can still choose any mosque in the widget settings.</p><?php endif; ?>
  <p class="text-muted mb-0">What your screens show comes from your profile: <a href="<?= e(bo_url('venue', 'prayer')) ?>">prayer times</a>, <a href="<?= e(bo_url('venue', 'jummah')) ?>">Jumu'ah</a>, <a href="<?= e(bo_url('venue', 'announcements')) ?>">announcements</a> and <a href="<?= e(bo_url('venue', 'details?gc=1')) ?>">events</a>. <a href="<?= e($feed) ?>" target="_blank" rel="noopener">View the live data</a>.</p>
</div></div>
<?php endif;
bo_end();
