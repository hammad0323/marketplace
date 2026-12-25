<?php
/* =========================================================
   Automatic database updates.
   Runs once on an existing database (installed with an older
   version) and adds the new home page sections.
   ========================================================= */
function new_sections_v2(): array {
    $j = fn($a) => json_encode($a, JSON_UNESCAPED_UNICODE);
    return [
        ['features', 'Info bar (under carousel)', '', '', '', '', $j([
            ['icon' => 'bi-telephone-fill', 'title' => 'Appel ou texto', 'text' => '819 550-6240'],
            ['icon' => 'bi-clock-fill', 'title' => 'Ouvert 24/7', 'text' => '7 jours sur 7, jour et nuit'],
            ['icon' => 'bi-geo-alt-fill', 'title' => 'Val-d\'Or et région', 'text' => 'Abitibi-Témiscamingue'],
            ['icon' => 'bi-shield-fill-check', 'title' => 'Service fiable', 'text' => 'Ponctuel et sécuritaire'],
        ]), '', ''],
        ['booking', 'Quick booking form', 'Réservez votre course en 1 minute', 'Réservation rapide',
            "Remplissez le formulaire : votre demande s'ouvre dans votre application de messagerie, prête à être envoyée au 819 550-6240. Nous vous répondons rapidement pour confirmer la disponibilité.",
            'assets/img/hero-2.jpg', $j([
            ['icon' => 'bi-lightning-charge-fill', 'title' => 'Réponse rapide', 'text' => 'Par texto ou par appel'],
            ['icon' => 'bi-calendar-check', 'title' => 'Course immédiate ou planifiée', 'text' => 'Choisissez la date et l\'heure'],
            ['icon' => 'bi-signpost-split', 'title' => 'Local ou interurbain', 'text' => 'Partout en Abitibi-Témiscamingue'],
        ]), '', ''],
        ['faq', 'FAQ', 'Questions fréquentes', 'FAQ', 'Tout ce qu\'il faut savoir avant de réserver votre taxi à Val-d\'Or.', '', $j([
            ['icon' => '', 'title' => 'Comment réserver un taxi ?', 'text' => 'Appelez ou textez le 819 550-6240, 24 h sur 24, 7 jours sur 7. Vous pouvez aussi utiliser le formulaire de réservation rapide sur cette page : il prépare un texto avec votre trajet.'],
            ['icon' => '', 'title' => 'Êtes-vous disponibles la nuit et la fin de semaine ?', 'text' => 'Oui. Taxi 06 est disponible 7 jours sur 7, tôt le matin, tard le soir et la fin de semaine.'],
            ['icon' => '', 'title' => 'Faites-vous des trajets hors de Val-d\'Or ?', 'text' => 'Oui, nous faisons des trajets interurbains partout en Abitibi-Témiscamingue : Rouyn-Noranda, Amos, Malartic, Senneterre, La Sarre et plus.'],
            ['icon' => '', 'title' => 'Combien coûte une course ?', 'text' => 'Le prix dépend de la distance et du trajet. Contactez-nous pour connaître le prix de votre course avant de partir.'],
            ['icon' => '', 'title' => 'Pouvez-vous m\'attendre pendant un rendez-vous ou des commissions ?', 'text' => 'Oui, nous pouvons vous conduire à votre rendez-vous ou faire vos commissions avec vous, puis vous ramener à la maison. Précisez-le lors de la réservation.'],
        ]), '', ''],
    ];
}

function run_migrations(): void {
    $v = (int)setting('schema_version', '1');
    if ($v >= 3) return;
    if ($v < 2) run_migration_v2();
    run_migration_v3();
}

function run_migration_v2(): void {
    $ins = db()->prepare('INSERT IGNORE INTO sections (skey,label,title,subtitle,body,image,items,btn_text,btn_link,sort_order) VALUES (?,?,?,?,?,?,?,?,?,0)');
    foreach (new_sections_v2() as $row) $ins->execute($row);
    // new default order: hero > info bar > about > services > why > stats > steps > booking > area > testimonials > faq > cta
    $order = ['features', 'about', 'services', 'why', 'stats', 'steps', 'booking', 'area', 'testimonials', 'faq', 'cta'];
    $up = db()->prepare('UPDATE sections SET sort_order = ? WHERE skey = ?');
    foreach ($order as $i => $k) $up->execute([$i + 1, $k]);
    save_setting('schema_version', '2');
    settings_all(true);
}

/* ---------- Version 3: inner pages (À propos, Services, Zone desservie, Contact) ---------- */
function v3_has_column(string $table, string $col): bool {
    return (bool)db()->query("SHOW COLUMNS FROM `$table` LIKE " . db()->quote($col))->fetch();
}

function pages_v3(): array {
    // page key => [label, meta title, meta description, keywords, hero title, hero subtitle, hero image, priority]
    return [
        'a-propos' => ['À propos', "À propos de Taxi 06 | Taxi local à Val-d'Or", "Taxi 06, service de taxi local à Val-d'Or dirigé par Madjid Haddadi : ponctuel, sécuritaire et fiable, 24 h sur 24 en Abitibi-Témiscamingue.", "taxi Val-d'Or, chauffeur Val-d'Or, Taxi 06, Madjid Haddadi",
            'À propos de Taxi 06', "Votre chauffeur de confiance à Val-d'Or et partout en Abitibi-Témiscamingue.", 'assets/img/hero-3.jpg', '0.8'],
        'services' => ['Services', "Services de taxi à Val-d'Or | Taxi 06", "Courses locales, rendez-vous médicaux, commissions, trajets interurbains et transport aéroport à Val-d'Or. Réservez au 819 550-6240, 24/7.", "services taxi Val-d'Or, taxi rendez-vous, taxi aéroport Val-d'Or, taxi interurbain",
            'Nos services de taxi', "Un service complet pour tous vos déplacements, de jour comme de nuit.", 'assets/img/hero-2.jpg', '0.9'],
        'zone-desservie' => ['Zone desservie', "Zone desservie : Val-d'Or et Abitibi | Taxi 06", "Taxi 06 dessert Val-d'Or, Malartic, Amos, Rouyn-Noranda, Senneterre, La Sarre et toute l'Abitibi-Témiscamingue. Trajets locaux et interurbains.", "taxi Malartic, taxi Amos, taxi Rouyn-Noranda, taxi Senneterre, taxi Abitibi",
            'Zone desservie', "Basés à Val-d'Or, nous vous conduisons partout en Abitibi-Témiscamingue.", 'assets/img/area.jpg', '0.8'],
        'contact' => ['Contact', "Contact et réservation | Taxi 06 Val-d'Or", "Réservez votre taxi à Val-d'Or : appelez ou textez le 819 550-6240, 24/7, ou écrivez à taxi07896@gmail.com.", "réserver taxi Val-d'Or, contact taxi Val-d'Or, numéro taxi Val-d'Or",
            'Contactez-nous', "Réservation 24/7 par appel, par texto ou par courriel.", 'assets/img/cta.jpg', '0.9'],
    ];
}

function sections_v3(): array {
    $j = fn($a) => json_encode($a, JSON_UNESCAPED_UNICODE);
    // skey, label, title, subtitle, body, image, items, btn text, btn link
    return [
        ['p_about_story', 'À propos – Notre histoire', 'Un taxi local, au service de sa communauté', 'Qui sommes-nous',
            "Taxi 06 est un service de taxi local de Val-d'Or, dirigé par Madjid Haddadi. Notre objectif est simple : vous offrir un transport ponctuel, sécuritaire et fiable, à toute heure du jour ou de la nuit.\n\nQue ce soit pour aller au travail, à un rendez-vous médical, faire vos commissions ou voyager vers une autre ville de la région, nous prenons le temps de bien vous accueillir et de vous conduire à destination en toute tranquillité.\n\nNous connaissons bien Val-d'Or et l'Abitibi-Témiscamingue, leurs routes et leurs hivers. Vous pouvez compter sur nous, 7 jours sur 7.",
            'assets/img/business-card.jpg', $j([
                ['icon' => 'bi-check2-circle', 'title' => 'Entreprise locale de Val-d\'Or', 'text' => ''],
                ['icon' => 'bi-check2-circle', 'title' => 'Disponible 24 h sur 24, 7 jours sur 7', 'text' => ''],
                ['icon' => 'bi-check2-circle', 'title' => 'Réservation par appel ou par texto', 'text' => ''],
                ['icon' => 'bi-check2-circle', 'title' => 'Trajets locaux et interurbains', 'text' => ''],
            ]), 'Nous contacter', 'contact.php'],
        ['p_about_values', 'À propos – Nos valeurs', 'Ce qui nous guide chaque jour', 'Nos valeurs',
            "Chaque course compte. Voici notre engagement envers chacun de nos clients.", '', $j([
                ['icon' => 'bi-clock-history', 'title' => 'Ponctualité', 'text' => 'Nous arrivons à l\'heure convenue, pour que vous ne manquiez jamais un rendez-vous.'],
                ['icon' => 'bi-shield-check', 'title' => 'Sécurité', 'text' => 'Une conduite prudente, adaptée à la route et à la météo, été comme hiver.'],
                ['icon' => 'bi-hand-thumbs-up', 'title' => 'Fiabilité', 'text' => 'Un service constant, jour et nuit, sur lequel vous pouvez compter.'],
                ['icon' => 'bi-emoji-smile', 'title' => 'Courtoisie', 'text' => 'Un accueil chaleureux et à l\'écoute de vos besoins, du départ à l\'arrivée.'],
            ]), '', ''],
        ['p_services_intro', 'Services – Introduction', 'Un taxi pour chaque déplacement', 'Ce que nous faisons',
            "Taxi 06 vous accompagne dans tous vos déplacements à Val-d'Or et en Abitibi-Témiscamingue. Choisissez votre service, puis appelez ou textez-nous pour réserver.", '', '[]', '', ''],
        ['p_area_trips', 'Zone desservie – Trajets interurbains', 'Trajets interurbains en Abitibi-Témiscamingue', 'Hors de Val-d\'Or',
            "Besoin d'aller dans une autre ville de la région ? Nous faisons des trajets aller simple ou aller-retour, sur réservation. Contactez-nous pour connaître le prix de votre trajet avant de partir.", '', $j([
                ['icon' => 'bi-geo-alt-fill', 'title' => 'Malartic', 'text' => 'Trajets quotidiens pour le travail, les rendez-vous et les visites.'],
                ['icon' => 'bi-geo-alt-fill', 'title' => 'Amos', 'text' => 'Allers-retours pour vos rendez-vous, études ou visites en famille.'],
                ['icon' => 'bi-geo-alt-fill', 'title' => 'Rouyn-Noranda', 'text' => 'Trajets confortables vers la plus grande ville de la région.'],
                ['icon' => 'bi-geo-alt-fill', 'title' => 'Senneterre', 'text' => 'Transport sur réservation, de jour comme de nuit.'],
                ['icon' => 'bi-geo-alt-fill', 'title' => 'La Sarre', 'text' => 'Longs trajets en toute tranquillité, sur réservation.'],
                ['icon' => 'bi-geo-alt-fill', 'title' => 'Ville-Marie', 'text' => 'Trajets vers le Témiscamingue, sur réservation.'],
            ]), 'Demander un prix', 'contact.php'],
        ['p_contact_info', 'Contact – Introduction', 'Parlons de votre prochain trajet', 'Nous joindre',
            "Pour une course immédiate, appelez ou textez-nous : c'est le plus rapide. Pour une réservation à l'avance, une demande de prix ou une question, vous pouvez aussi nous écrire.", '', '[]', '', ''],
        ['p_contact_form', 'Contact – Formulaire', 'Écrivez-nous', 'Formulaire de contact',
            "Remplissez le formulaire et nous vous répondrons dès que possible. Pour une course immédiate, appelez plutôt le 819 550-6240.", '', '[]', '', ''],
    ];
}

/* Longer texts for the service pages (only replaces the original short texts) */
function service_texts_v3(): array {
    return [
        'courses-locales' => "Besoin de vous déplacer en ville ? Taxi 06 vous conduit partout à Val-d'Or et dans les environs : travail, école, centre commercial, restaurants, sorties entre amis. Prise en charge rapide, 24 h sur 24.\n\nAppelez ou textez-nous avec votre adresse de départ et votre destination : nous vous confirmons rapidement l'heure d'arrivée de votre taxi.\n\nC'est la solution simple pour vos déplacements de tous les jours, sans vous soucier du stationnement ni de la route en hiver.",
        'rendez-vous' => "Nous vous conduisons à vos rendez-vous médicaux, professionnels ou administratifs et pouvons revenir vous chercher. Un service ponctuel et attentionné, idéal pour les aînés.\n\nIndiquez-nous l'heure de votre rendez-vous lors de la réservation : nous planifions la prise en charge pour que vous arriviez à l'heure, sans stress.\n\nHôpital, clinique, dentiste, bureau ou service gouvernemental : nous nous occupons du transport, vous vous occupez de l'essentiel.",
        'commissions' => "Faites vos commissions en toute simplicité : épicerie, pharmacie, banque ou bureau de poste. Votre chauffeur vous attend et vous aide avec vos sacs.\n\nPrécisez lors de la réservation que vous avez plusieurs arrêts : nous pouvons vous attendre pendant vos achats, puis vous ramener à la maison.\n\nUn service pratique pour les personnes sans voiture, les aînés ou lorsque la météo ne s'y prête pas.",
        'trajets-interurbains' => "Rouyn-Noranda, Amos, Malartic, Senneterre, La Sarre, Ville-Marie… Taxi 06 assure vos trajets interurbains en tout confort. Contactez-nous pour connaître le prix.\n\nAller simple ou aller-retour, nous planifions votre trajet à l'heure qui vous convient. Réservez à l'avance pour les longs trajets.\n\nVous voyagez directement d'une porte à l'autre, sans correspondance ni attente.",
        'transport-aeroport' => "Ne manquez jamais votre vol. Nous assurons vos transferts vers et depuis l'aéroport de Val-d'Or, avec aide pour vos bagages.\n\nDonnez-nous l'heure de votre vol lors de la réservation : nous prévoyons la prise en charge pour que vous arriviez à l'aéroport avec de l'avance.\n\nAu retour, nous pouvons aussi venir vous chercher à votre arrivée et vous conduire jusqu'à votre porte.",
        'service-24-7' => "Tôt le matin, tard le soir ou la fin de semaine, Taxi 06 est disponible. Appelez ou textez le 819 550-6240 en tout temps.\n\nQuart de travail de nuit, sortie en soirée, départ très tôt ou retour imprévu : nous sommes là quand vous en avez besoin.\n\nPour les courses à heure fixe, vous pouvez aussi réserver à l'avance par texto.",
    ];
}

function run_migration_v3(): void {
    $pdo = db();
    // 1. page banner columns
    foreach (['hero_title' => 'VARCHAR(255)', 'hero_sub' => 'VARCHAR(320)', 'hero_image' => 'VARCHAR(255)'] as $col => $type) {
        if (!v3_has_column('pages_seo', $col)) $pdo->exec("ALTER TABLE pages_seo ADD COLUMN $col $type DEFAULT ''");
    }
    // 2. the pages
    $ins = $pdo->prepare('INSERT IGNORE INTO pages_seo (page,label,meta_title,meta_desc,meta_keywords,og_image,in_sitemap,changefreq,priority,hero_title,hero_sub,hero_image) VALUES (?,?,?,?,?,\'\',1,\'monthly\',?,?,?,?)');
    foreach (pages_v3() as $page => [$label, $mt, $md, $mk, $ht, $hs, $hi, $prio]) $ins->execute([$page, $label, $mt, $md, $mk, $prio, $ht, $hs, $hi]);
    // 3. page content blocks
    $ins = $pdo->prepare('INSERT IGNORE INTO sections (skey,label,title,subtitle,body,image,items,btn_text,btn_link,sort_order) VALUES (?,?,?,?,?,?,?,?,?,100)');
    foreach (sections_v3() as $row) $ins->execute($row);
    // keep the inner-page blocks after the home blocks (Home Page Editor ordering)
    $pdo->exec("UPDATE sections SET sort_order = 200 + sort_order WHERE (skey LIKE 'p\\_%' OR skey IN ('booking','faq')) AND sort_order < 200");
    // the info bar was only used by the removed designs 5-8
    $pdo->exec("DELETE FROM sections WHERE skey = 'features'");
    // 4. messages from the contact form
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        phone VARCHAR(40) DEFAULT '',
        email VARCHAR(160) DEFAULT '',
        subject VARCHAR(120) DEFAULT '',
        message TEXT,
        ip VARCHAR(45) DEFAULT '',
        is_read TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // 5. longer service texts (only if still the original text)
    $up = $pdo->prepare('UPDATE services SET description = ? WHERE slug = ? AND CHAR_LENGTH(description) < 260');
    foreach (service_texts_v3() as $slug => $txt) $up->execute([$txt, $slug]);
    // 6. switch the menu on, with real links (only if it is still the default "#" menu)
    $menu = json_decode(setting('menu_items', '[]'), true) ?: [];
    $allHash = $menu && !array_filter($menu, fn($m) => trim($m['link'] ?? '#') !== '#');
    if ($allHash || !$menu) {
        $links = ['Accueil' => '/', 'À propos' => 'a-propos.php', 'Services' => 'services.php', 'Zone desservie' => 'zone-desservie.php', 'Contact' => 'contact.php'];
        $new = [];
        foreach ($links as $label => $link) $new[] = ['label' => $label, 'link' => $link];
        save_setting('menu_items', json_encode($new, JSON_UNESCAPED_UNICODE));
        save_setting('menu_disabled', '0');
    }
    // 7. buttons that still pointed to "#"
    $btn = [
        ['slides', 'btn2_link', 'btn2_text', 'Réserver en ligne', 'contact.php#reservation'],
        ['slides', 'btn2_link', 'btn2_text', 'Nos services', 'services.php'],
        ['slides', 'btn1_link', 'btn1_text', 'Demander un prix', 'contact.php'],
        ['slides', 'btn2_link', 'btn2_text', 'Zone desservie', 'zone-desservie.php'],
    ];
    foreach ($btn as [$t, $lc, $tc, $text, $link]) $pdo->prepare("UPDATE $t SET $lc = ? WHERE $tc = ? AND ($lc = '#' OR $lc = '')")->execute([$link, $text]);
    $sec = ['about' => 'a-propos.php', 'services' => 'services.php', 'steps' => 'contact.php#reservation', 'area' => 'zone-desservie.php'];
    $up = $pdo->prepare("UPDATE sections SET btn_link = ? WHERE skey = ? AND (btn_link = '#' OR btn_link = '')");
    foreach ($sec as $k => $l) $up->execute([$l, $k]);
    // the home "Service area" button now leads to the full page
    $pdo->prepare("UPDATE sections SET btn_text = 'Voir la zone desservie' WHERE skey = 'area' AND btn_text = 'Demander un trajet'")->execute();
    save_setting('active_design', '1');
    save_setting('schema_version', '3');
    settings_all(true);
    // 8. sitemap with the new pages
    require_once __DIR__ . '/../admin/inc/seo-tools.php';
    try { write_sitemap(); } catch (Throwable $e) { /* folder not writable */ }
}
