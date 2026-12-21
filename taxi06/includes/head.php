<?php
/** @var int $design */
$seo   = page_seo('home');
$title = $seo['meta_title'] ?? '' ?: setting('seo_default_title', setting('site_name'));
$desc  = $seo['meta_desc'] ?? '' ?: setting('seo_default_desc');
$keys  = $seo['meta_keywords'] ?? '' ?: setting('seo_keywords');
$og    = ($seo['og_image'] ?? '') ?: setting('og_image');
$canon = site_url('');
$ogUrl = $og ? (preg_match('~^https?://~', $og) ? $og : site_url($og)) : '';
$fonts = [
    1 => 'family=Montserrat:wght@500;600;700;800&family=Inter:wght@400;500;600',
    2 => 'family=Poppins:wght@400;500;600;700;800',
    3 => 'family=Plus+Jakarta+Sans:wght@400;500;600;700;800',
    4 => 'family=Oswald:wght@500;600;700&family=Inter:wght@400;500;600',
    5 => 'family=Outfit:wght@400;500;600;700;800&family=Inter:wght@400;500;600',
    6 => 'family=Manrope:wght@400;500;600;700;800',
    7 => 'family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;600;700',
    8 => 'family=Barlow+Condensed:wght@500;600;700;800&family=Barlow:wght@400;500;600',
];
$schema = [
    '@context' => 'https://schema.org',
    '@type' => 'TaxiService',
    'name' => setting('site_name'),
    'url' => $canon,
    'telephone' => setting('phone_raw'),
    'email' => setting('email'),
    'image' => $ogUrl,
    'logo' => site_url(setting('logo')),
    'priceRange' => setting('price_range', '$$'),
    'areaServed' => ['Val-d\'Or', 'Abitibi-Témiscamingue'],
    'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Val-d\'Or', 'addressRegion' => 'QC', 'addressCountry' => 'CA'],
    'openingHoursSpecification' => [['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'], 'opens' => '00:00', 'closes' => '23:59']],
    'sameAs' => array_values(array_filter([setting('facebook_url'), setting('instagram_url')])),
    'provider' => ['@type' => 'LocalBusiness', 'name' => setting('site_name'), 'telephone' => setting('phone_raw'), 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Val-d\'Or', 'addressRegion' => 'QC', 'addressCountry' => 'CA']],
];
?><!DOCTYPE html>
<html lang="fr-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($keys): ?><meta name="keywords" content="<?= e($keys) ?>"><?php endif; ?>
<meta name="robots" content="<?= ($isPreview ?? false) ? 'noindex, follow' : 'index, follow' ?>">
<link rel="canonical" href="<?= e($canon) ?>">
<meta name="theme-color" content="<?= in_array($design, [1, 4, 5, 8]) ? '#0b0b0b' : '#ffffff' ?>">
<meta name="geo.region" content="CA-QC"><meta name="geo.placename" content="Val-d'Or">
<meta property="og:type" content="website">
<meta property="og:locale" content="fr_CA">
<meta property="og:site_name" content="<?= e(setting('site_name')) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($canon) ?>">
<?php if ($ogUrl): ?><meta property="og:image" content="<?= e($ogUrl) ?>"><meta name="twitter:image" content="<?= e($ogUrl) ?>"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($title) ?>">
<meta name="twitter:description" content="<?= e($desc) ?>">
<?php if ($gv = setting('google_verification')): ?><meta name="google-site-verification" content="<?= e($gv) ?>"><?php endif; ?>
<link rel="icon" href="<?= e(media(setting('favicon'))) ?>">
<link rel="apple-touch-icon" href="<?= e(media('assets/img/logo.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?<?= $fonts[$design] ?>&display=swap" rel="stylesheet">
<link href="<?= e(asset_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset_url('assets/css/base.css')) ?>">
<?php if ($design >= 5): ?><link rel="stylesheet" href="<?= e(asset_url('assets/css/pro.css')) ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset_url('assets/css/design' . $design . '.css')) ?>">
<script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php if ($ga = setting('ga_id')): ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($ga) ?>"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','<?= e($ga) ?>');</script>
<?php endif; ?>
</head>
<body class="d<?= (int)$design ?>">
