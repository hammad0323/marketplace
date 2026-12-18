<?php
/**
 * Public tabbed-forms page.
 *   /form/t/{slug}            full page
 *   /form/tabs-embed/{slug}   for an iframe / WordPress (transparent, auto height)
 * Every tab shows its form in its own iframe (loaded when the tab is first opened).
 */
require __DIR__ . '/includes/bootstrap.php';
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: frame-ancestors *');

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower(get('slug')));
$embed = get('embed') === '1';
$tableOk = (bool) db_val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tab_groups'");
$g = ($tableOk && $slug) ? db_row('SELECT * FROM tab_groups WHERE slug = ?', [$slug]) : null;
if (!$g) {
    http_response_code(404);
    $why = !$tableOk
        ? 'The database has not been updated for Tabbed Forms yet. Open the admin once (it updates automatically) or run updates/v1.5-tabbed-forms.sql in phpMyAdmin.'
        : ($slug === '' ? 'No tab group was given in the link.' : 'There is no tab group with the link name "' . $slug . '". Check the name under Admin &rarr; Tabbed Forms.');
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Not found</title></head><body style="font-family:Arial,sans-serif;padding:40px;color:#333">'
        . '<h2 style="margin-top:0">Tabs not found</h2><p>' . (current_admin() ? $why : 'This page is not available.') . '</p></body></html>');
}
$s = tab_group_settings($g);
$tabs = [];
foreach (tab_group_tabs($g) as $t) {
    $form = $t['form_id'] ? get_form($t['form_id']) : null;
    $tabs[] = ['title' => $t['title'], 'src' => $form && $form['status'] === 'active' ? form_embed_direct_url($form) : '', 'form' => $form];
}
$default = max(1, min(count($tabs), (int) (get('tab') !== '' ? get('tab') : $s['default_tab']))) - 1;
$clr = function ($v, $def) {
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $v) ? $v : $def;
};
$num = function ($v, $def) {
    return is_numeric($v) ? (float) $v : $def;
};
$font = preg_replace('/[^a-zA-Z0-9 ,\'"\-]/', '', $s['font_family']);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($g['name']) ?></title>
<style>
:root{
  --tb-bar:<?= $clr($s['bar_bg'], '#011E5B') ?>;--tb-active-bg:<?= $clr($s['active_bg'], '#ffffff') ?>;--tb-active-text:<?= $clr($s['active_text'], '#1a1a1a') ?>;--tb-text:<?= $clr($s['text'], '#ffffff') ?>;
  --tb-fs:<?= $num($s['font_size'], 18) ?>px;--tb-weight:<?= in_array((string) $s['font_weight'], ['400', '500', '600', '700', '800', '900'], true) ? $s['font_weight'] : '700' ?>;
  --tb-radius:<?= $num($s['bar_radius'], 22) ?>px;--tb-pad:<?= $num($s['bar_padding'], 8) ?>px;--tb-h:<?= $num($s['tab_height'], 56) ?>px;--tb-gap:<?= $num($s['gap_below'], 24) ?>px;
  --tb-max:<?= (float) $s['max_width'] > 0 ? (float) $s['max_width'] . 'px' : 'none' ?>;--tb-card-bg:<?= $clr($s['card_bg'], '#ffffff') ?>;--tb-card-border:<?= $clr($s['card_border'], '#e3e3e3') ?>;
  --tb-card-radius:<?= $num($s['card_radius'], 24) ?>px;--tb-card-pad:<?= $num($s['card_padding'], 20) ?>px;
}
*,*::before,*::after{box-sizing:border-box}
html,body{margin:0;padding:0}
body{font-family:<?= $font ?: 'Helvetica, Arial, sans-serif' ?>;background:<?= $embed ? 'transparent' : $clr($s['page_bg'], '#ffffff') ?>;color:#1a1a1a}
.tb-wrap{padding:<?= $embed ? '0' : '30px 16px' ?>}
.tb-card{max-width:var(--tb-max);margin:0 auto;<?= $s['card'] === '1' ? 'background:var(--tb-card-bg);border:1px solid var(--tb-card-border);border-radius:var(--tb-card-radius);padding:var(--tb-card-pad);' : '' ?>}
.tb-bar{display:flex;gap:6px;background:var(--tb-bar);border-radius:var(--tb-radius);padding:var(--tb-pad);margin-bottom:var(--tb-gap);overflow-x:auto;scrollbar-width:none}
.tb-bar::-webkit-scrollbar{display:none}
.tb-tab{flex:1 1 0;min-width:120px;min-height:var(--tb-h);border:0;border-radius:calc(var(--tb-radius) - var(--tb-pad) / 2);background:transparent;color:var(--tb-text);
  font:inherit;font-size:var(--tb-fs);font-weight:var(--tb-weight);cursor:pointer;padding:6px 18px;transition:background-color .2s ease,color .2s ease;white-space:nowrap}
.tb-tab:hover{background:rgba(255,255,255,.08)}
.tb-tab[aria-selected=true]{background:var(--tb-active-bg);color:var(--tb-active-text);box-shadow:0 1px 3px rgba(0,0,0,.08)}
.tb-tab:focus-visible{outline:3px solid var(--tb-active-bg);outline-offset:2px}
.tb-panel[hidden]{display:none}
.tb-panel iframe{display:block;width:100%;max-width:100%;border:0;overflow:hidden;height:<?= (int) $s['iframe_height'] ?>px}
.tb-missing{padding:30px;text-align:center;color:#777;border:1px dashed #ccc;border-radius:12px}
@media (max-width:600px){.tb-tab{font-size:calc(var(--tb-fs) * .85);min-width:0;padding:6px 10px}}
</style>
</head>
<body>
<div class="tb-wrap"><div class="tb-card">
<?php if (!$tabs): ?>
  <div class="tb-missing">No tabs have been added yet.</div>
<?php else: ?>
  <div class="tb-bar" role="tablist" aria-label="<?= e($g['name']) ?>">
    <?php foreach ($tabs as $i => $t): ?>
      <button type="button" class="tb-tab" role="tab" id="tb-tab-<?= $i ?>" aria-controls="tb-panel-<?= $i ?>" aria-selected="<?= $i === $default ? 'true' : 'false' ?>" tabindex="<?= $i === $default ? '0' : '-1' ?>" data-i="<?= $i ?>"><?= e($t['title']) ?></button>
    <?php endforeach; ?>
  </div>
  <?php foreach ($tabs as $i => $t): ?>
    <div class="tb-panel" role="tabpanel" id="tb-panel-<?= $i ?>" aria-labelledby="tb-tab-<?= $i ?>"<?= $i === $default ? '' : ' hidden' ?>>
      <?php if ($t['src']): ?>
        <iframe title="<?= e($t['title']) ?>" scrolling="no" data-src="<?= e($t['src']) ?>"<?= $i === $default ? ' src="' . e($t['src']) . '"' : '' ?>></iframe>
      <?php else: ?>
        <div class="tb-missing">This form is not available right now.</div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
</div></div>
<script>
(function () {
  var tabs = Array.prototype.slice.call(document.querySelectorAll('.tb-tab'));
  var slug = <?= json_encode($g['slug']) ?>;
  function show(i, focus) {
    tabs.forEach(function (t, k) {
      var on = k === i, panel = document.getElementById('tb-panel-' + k);
      t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1;
      panel.hidden = !on;
      var fr = panel.querySelector('iframe');
      if (on && fr && !fr.getAttribute('src')) { fr.setAttribute('src', fr.getAttribute('data-src')); }
    });
    if (focus) { tabs[i].focus(); }
    try { history.replaceState(null, '', location.pathname + location.search.replace(/([?&])tab=\d+&?/, '$1').replace(/[?&]$/, '') + '#tab-' + (i + 1)); } catch (e) {}
    postHeight();
  }
  tabs.forEach(function (t, k) {
    t.addEventListener('click', function () { show(k); });
    t.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { show((k + 1) % tabs.length, true); e.preventDefault(); }
      if (e.key === 'ArrowLeft') { show((k - 1 + tabs.length) % tabs.length, true); e.preventDefault(); }
    });
  });
  var m = location.hash.match(/^#tab-(\d+)$/);
  if (m && tabs[m[1] - 1]) { show(m[1] - 1); }

  // auto-height: each form iframe reports its height; this page reports its own to a parent page
  var last = 0;
  function postHeight() {
    if (window.parent === window) { return; }
    var h = Math.ceil(document.querySelector('.tb-wrap').getBoundingClientRect().bottom + (window.pageYOffset || 0));
    if (Math.abs(h - last) < 2) { return; }
    last = h;
    try { window.parent.postMessage({ fbFormHeight: h, slug: slug }, '*'); } catch (e) {}
  }
  window.addEventListener('message', function (e) {
    var d = e.data || {};
    document.querySelectorAll('.tb-panel iframe').forEach(function (fr) {
      if (fr.contentWindow !== e.source) { return; }
      if (d.fbFormHeight) {
        var nh = Math.max(200, Math.min(20000, parseInt(d.fbFormHeight, 10) || 0));
        if (Math.abs(nh - fr.offsetHeight) > 2) { fr.style.height = nh + 'px'; postHeight(); }
      }
      if (d.fbFormSubmitted) {
        // a form was submitted: hide the toggle so only its confirmation is shown
        var bar = document.querySelector('.tb-bar');
        if (bar) { bar.style.display = 'none'; }
        window.scrollTo(0, 0);
        if (window.parent !== window) { try { window.parent.postMessage({ fbFormScroll: 0, slug: slug }, '*'); } catch (x) {} }
        postHeight();
      }
      if (d.fbFormScroll !== undefined) {
        var top = fr.getBoundingClientRect().top + (window.pageYOffset || 0) + d.fbFormScroll;
        if (window.parent !== window) { try { window.parent.postMessage({ fbFormScroll: top, slug: slug }, '*'); } catch (x) {} }
        else if (top - 20 < window.pageYOffset) { window.scrollTo({ top: top - 20, behavior: 'smooth' }); }
      }
    });
  });
  if (window.ResizeObserver) { new ResizeObserver(postHeight).observe(document.querySelector('.tb-wrap')); }
  window.addEventListener('load', postHeight);
  postHeight();
})();
</script>
</body>
</html>
