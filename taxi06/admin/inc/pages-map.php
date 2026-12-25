<?php
/** Website pages and the content blocks shown on each (in page order). */
function site_pages(): array {
    return [
        'home'           => ['Accueil',        '',                   'bi-house',        ['carousel', 'about', 'services', 'why', 'stats', 'steps', 'area', 'testimonials', 'cta']],
        'a-propos'       => ['À propos',       'a-propos.php',       'bi-info-circle',  ['p_about_story', 'p_about_values', 'stats', 'testimonials', 'cta']],
        'services'       => ['Services',       'services.php',       'bi-taxi-front',   ['p_services_intro', 'services_list', 'steps', 'why', 'faq', 'cta']],
        'zone-desservie' => ['Zone desservie', 'zone-desservie.php', 'bi-geo-alt',      ['area', 'p_area_trips', 'steps', 'cta']],
        'contact'        => ['Contact',        'contact.php',        'bi-envelope',     ['p_contact_info', 'p_contact_form', 'booking', 'faq']],
    ];
}
/** Keys used by more than one page (editing them changes every page that shows them) */
function shared_block_pages(string $skey): array {
    $out = [];
    foreach (site_pages() as $k => [$label, , , $blocks]) if (in_array($skey, $blocks, true)) $out[] = $label;
    return $out;
}
