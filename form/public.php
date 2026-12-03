<?php
/**
 * Public form page.
 *   /form/f/{slug}        full page
 *   /form/embed/{slug}    iframe / WordPress embed (no chrome, transparent, auto-height)
 *   /form/public.php?slug={slug}[&embed=1][&preview=1]
 */
require __DIR__ . '/includes/bootstrap.php';

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower(get('slug')));
$embed = get('embed') === '1';
$form = $slug ? db_row('SELECT * FROM forms WHERE slug = ?', [$slug]) : null;

$isAdminPreview = false;
if ($form && get('preview') === '1') {
    $isAdminPreview = (bool) current_admin();
}

if (!$form || ($form['status'] !== 'active' && !$isAdminPreview)) {
    http_response_code(404);
}

header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: frame-ancestors *');

$fs = $form ? form_settings($form) : form_settings_defaults();
$GLOBALS['FB_FS'] = $fs;
$tree = $form ? load_form_fields($form['id']) : [];
list($open, $closedMsg) = $form ? form_is_open($form, $fs) : [false, 'Form not found.'];
if ($isAdminPreview) {
    $open = true;
}
$hasTickets = tree_has_type($tree, 'ticket');
$hasRich = tree_has_type($tree, 'richtext');
$hasIntl = false;
foreach (flatten_fields($tree) as $ff) {
    if ($ff['type'] === 'phone' && !empty($ff['config']['intl_phone'])) {
        $hasIntl = true;
    }
}
$d = $fs['design'];
$pageBg = preg_match('/^#[0-9a-fA-F]{3,8}$/', $d['page_bg']) ? $d['page_bg'] : '#ffffff';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="<?= $embed ? 'noindex' : 'index,follow' ?>">
<title><?= e($form ? $form['title'] : 'Form not found') ?> - <?= e(setting('site_name')) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/css/select2.min.css">
<?php if ($hasIntl): ?><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/css/intlTelInput.css"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/form.css')) ?>">
<style>
<?= form_design_css($fs) ?>
body{background:<?= $embed ? 'transparent' : e($pageBg) ?>;}
<?php if ($d['form_shadow'] === '1'): ?>.fb-form{box-shadow:0 10px 40px rgba(0,0,0,.08);}<?php endif; ?>
<?= str_ireplace('</style', '', (string) $fs['custom_css']) ?>
</style>
</head>
<body class="fb-body<?= $embed ? ' fb-embed' : '' ?> fb-labels-<?= e($d['label_position']) ?>">
<div class="fb-wrap">
<?php if ($isAdminPreview && $form['status'] !== 'active'): ?>
  <div class="fb-preview-bar">Preview mode &mdash; this form is inactive and not visible to the public.</div>
<?php endif; ?>
<?php if (!$form): ?>
  <div class="fb-form fb-closed"><h2>Form not found</h2><p>The form you are looking for does not exist or has been removed.</p></div>
<?php else: ?>
  <div class="fb-form" id="fb-form-<?= (int) $form['id'] ?>">
    <?php if (!empty($fs['logo'])): ?><div class="fb-logo"><img src="<?= e(url($fs['logo'])) ?>" alt="<?= e($form['title']) ?>"></div><?php endif; ?>
    <?php if (trim(strip_tags($fs['header_html'], '<img>')) !== ''): ?><div class="fb-header"><?= sanitize_html($fs['header_html']) ?></div><?php endif; ?>
    <?php if ($fs['show_title'] === '1'): ?>
      <h1 class="fb-title"><?= e($form['title']) ?></h1>
      <?php if (trim((string) $form['description']) !== ''): ?><div class="fb-description"><?= sanitize_html($form['description']) ?></div><?php endif; ?>
    <?php endif; ?>

    <?php if (!$open): ?>
      <div class="fb-closed-msg"><?= e($closedMsg) ?></div>
    <?php else: ?>
      <form class="fb-form-el" method="post" action="<?= e(url('submit.php')) ?>" enctype="multipart/form-data" novalidate
            data-slug="<?= e($form['slug']) ?>" data-preview="<?= $isAdminPreview ? '1' : '0' ?>">
        <input type="hidden" name="form_slug" value="<?= e($form['slug']) ?>">
        <input type="hidden" name="fb_token" value="<?= e(form_token_make($form['id'])) ?>">
        <div class="fb-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="fb_website" tabindex="-1" autocomplete="off"></label></div>

        <?= render_form_fields($tree) ?>
        <?= render_payment_block($fs, $tree) ?>

        <div class="fb-submit-row">
          <button type="submit" class="fb-btn-submit"><span class="fb-btn-label"><?= e($fs['submit_text'] ?: 'Submit') ?></span><span class="fb-spinner" aria-hidden="true"></span></button>
        </div>
        <div class="fb-form-message" role="alert"></div>
      </form>
      <div class="fb-success" hidden></div>
    <?php endif; ?>
    <?php if (trim(strip_tags($fs['footer_html'], '<img>')) !== ''): ?><div class="fb-footer"><?= sanitize_html($fs['footer_html']) ?></div><?php endif; ?>
  </div>
<?php endif; ?>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<?php if ($hasRich): ?><script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js" referrerpolicy="origin"></script><?php endif; ?>
<?php if ($hasIntl): ?><script src="https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/js/intlTelInput.min.js"></script><?php endif; ?>
<?php if ($form && $open): ?>
<script>
window.FB_FORM = <?= json_encode([
    'slug'        => $form['slug'],
    'submitUrl'   => url('submit.php'),
    'apiUrl'      => url('api.php'),
    'embed'       => $embed,
    'redirect'    => $fs['redirect_url'],
    'tickets'     => $hasTickets ? ['pools' => tickets_js_data($tree), 'mode' => $fs['ticket_display']] : null,
    'payment'     => payment_enabled_options($fs) ? ['source' => $fs['payment']['amount_source'] ?? 'calculated', 'field' => $fs['payment']['amount_field'] ?? '', 'base' => (float) $fs['payment']['base_amount'], 'per' => (float) $fs['payment']['per_member'], 'currency' => strtoupper($fs['payment']['currency']), 'decimals' => payment_zero_decimal($fs['payment']['currency']) ? 0 : 2, 'symbol' => trim(str_replace('0', '', money(0, $fs['payment']['currency'])), '.,')] : null,
    'intlUtils'   => 'https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/js/utils.js',
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="<?= e(asset('js/form.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
