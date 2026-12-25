<?php
/* One service: service.php?s=courses-locales */
require __DIR__ . '/includes/installed-check.php';
require __DIR__ . '/includes/page.php';
$sv = service_by_slug((string)($_GET['s'] ?? ''));
if (!$sv) {
    page_open('services', ['status' => 404, 'noindex' => true, 'title' => 'Service introuvable | Taxi 06',
        'hero_title' => 'Service introuvable', 'hero_sub' => 'Ce service n\'existe pas ou n\'est plus offert. Voici tous nos services.',
        'crumbs' => ['Services' => base_path() . 'services.php', 'Service introuvable' => '']]);
    sec_services_full();
    page_close();
    exit;
}
$url = site_url('service.php?s=' . rawurlencode($sv['slug']));
page_open('services', [
    'title'      => $sv['meta_title'] ?: $sv['title'] . " à Val-d'Or | Taxi 06",
    'desc'       => $sv['meta_desc'] ?: mb_substr($sv['short_desc'] . ' ' . strtok((string)$sv['description'], "\n"), 0, 158),
    'canonical'  => $url,
    'og_image'   => $sv['image'],
    'hero_title' => $sv['title'],
    'hero_sub'   => $sv['short_desc'],
    'hero_image' => $sv['image'] ?: 'assets/img/hero-2.jpg',
    'crumbs'     => ['Services' => base_path() . 'services.php', $sv['title'] => ''],
    'schema'     => ['@context' => 'https://schema.org', '@type' => 'Service', 'name' => $sv['title'], 'serviceType' => 'Taxi', 'description' => $sv['short_desc'], 'url' => $url,
                     'areaServed' => ['Val-d\'Or', 'Abitibi-Témiscamingue'],
                     'provider' => ['@type' => 'TaxiService', 'name' => setting('site_name'), 'telephone' => setting('phone_raw'), 'url' => site_url('')]],
]);
sec_service_detail($sv);
sec_testimonials('a');
sec_cta('a');
page_close();
