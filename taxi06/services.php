<?php
/* Services: all services with their full text */
require __DIR__ . '/includes/installed-check.php';
require __DIR__ . '/includes/page.php';
$items = [];
foreach (services_list() as $i => $sv) $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => site_url('service.php?s=' . rawurlencode($sv['slug'])), 'name' => $sv['title']];
page_open('services', ['schema' => ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Services Taxi 06', 'itemListElement' => $items]]);
sec_services_full();
sec_steps('a');
sec_why('split');
sec_faq('a');
sec_cta('a');
page_close();
