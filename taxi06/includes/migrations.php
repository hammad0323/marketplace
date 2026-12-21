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
    if ((int)setting('schema_version', '1') >= 2) return;
    $ins = db()->prepare('INSERT IGNORE INTO sections (skey,label,title,subtitle,body,image,items,btn_text,btn_link,sort_order) VALUES (?,?,?,?,?,?,?,?,?,0)');
    foreach (new_sections_v2() as $row) $ins->execute($row);
    // new default order: hero > info bar > about > services > why > stats > steps > booking > area > testimonials > faq > cta
    $order = ['features', 'about', 'services', 'why', 'stats', 'steps', 'booking', 'area', 'testimonials', 'faq', 'cta'];
    $up = db()->prepare('UPDATE sections SET sort_order = ? WHERE skey = ?');
    foreach ($order as $i => $k) $up->execute([$i + 1, $k]);
    save_setting('schema_version', '2');
    settings_all(true);
}
