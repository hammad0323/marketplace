<?php
/* =========================================================
   Section renderers used by the home page and the inner
   pages (À propos, Services, Zone desservie, Contact).
   ========================================================= */

function sec_head(array $s, string $align = 'center'): void { ?>
    <div class="sec-head sec-head--<?= e($align) ?> reveal">
        <?php if ($s['subtitle']): ?><span class="eyebrow"><?= e($s['subtitle']) ?></span><?php endif; ?>
        <?php if ($s['title']): ?><h2 class="sec-title"><?= e($s['title']) ?></h2><?php endif; ?>
        <?php if (!empty($s['body']) && $s['skey'] !== 'about'): ?><div class="sec-lead"><?= nl2p($s['body']) ?></div><?php endif; ?>
    </div>
<?php }

function img_tag(string $src, string $alt, string $class = ''): string {
    if ($src === '') return '';
    return '<img src="' . e(media($src)) . '" alt="' . e($alt) . '" class="' . e($class) . '" loading="lazy" onerror="this.closest(\'.media-box\')&&this.closest(\'.media-box\').classList.add(\'no-img\');this.remove()">';
}

/* ---------- 1. HERO CAROUSEL ---------- */
function sec_hero(string $variant = 'fade'): void {
    $slides = slides();
    if (!$slides) return;
    $logo = media(setting('logo')); ?>
    <section class="hero hero--<?= e($variant) ?>" id="accueil" aria-label="Carrousel">
        <div class="carousel" data-carousel data-interval="6000">
            <?php foreach ($slides as $i => $sl): $bg = $sl['bg_image'] ? media($sl['bg_image']) : ''; ?>
            <div class="slide<?= $i === 0 ? ' is-active' : '' ?> align-<?= e($sl['text_align']) ?><?= $bg ? '' : ' no-bg' ?>">
                <div class="slide-bg"<?= $bg ? ' style="background-image:url(\'' . e($bg) . '\')"' : '' ?>></div>
                <div class="slide-overlay" style="opacity:<?= max(0, min(95, (int)$sl['overlay'])) / 100 ?>"></div>
                <?php if (!$bg): ?><img class="slide-logo" src="<?= e($logo) ?>" alt=""><?php endif; ?>
                <div class="container slide-inner">
                    <div class="slide-content">
                        <?php if ($sl['tagline']): ?><span class="slide-tag"><?= e($sl['tagline']) ?></span><?php endif; ?>
                        <?php if ($i === 0): ?><h1 class="slide-title"><?= e($sl['heading']) ?></h1>
                        <?php else: ?><h2 class="slide-title"><?= e($sl['heading']) ?></h2><?php endif; ?>
                        <?php if ($sl['subheading']): ?><p class="slide-sub"><?= e($sl['subheading']) ?></p><?php endif; ?>
                        <div class="slide-btns">
                            <?php if ($sl['btn1_text']): ?><a <?= btn_attrs($sl['btn1_link']) ?> class="btn btn-primary"><?= e($sl['btn1_text']) ?></a><?php endif; ?>
                            <?php if ($sl['btn2_text']): ?><a <?= btn_attrs($sl['btn2_link']) ?> class="btn btn-ghost"><?= e($sl['btn2_text']) ?></a><?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if (count($slides) > 1): ?>
            <button class="car-arrow car-prev" data-prev aria-label="Précédent"><i class="bi bi-chevron-left"></i></button>
            <button class="car-arrow car-next" data-next aria-label="Suivant"><i class="bi bi-chevron-right"></i></button>
            <div class="car-dots" data-dots></div>
            <?php endif; ?>
        </div>
        <?php if ($variant === 'card'): ?>
        <div class="container hero-card-wrap">
            <div class="hero-card reveal">
                <div class="hero-card-head"><i class="bi bi-telephone-fill"></i> Réservez votre course</div>
                <p><?= e(setting('booking_notice')) ?></p>
                <a href="<?= e(tel_link()) ?>" class="hero-card-phone"><?= e(setting('phone')) ?></a>
                <div class="hero-card-btns">
                    <a href="<?= e(tel_link()) ?>" class="btn btn-dark"><i class="bi bi-telephone"></i> Appeler</a>
                    <a href="<?= e(sms_link()) ?>" class="btn btn-primary"><i class="bi bi-chat-dots"></i> Texto</a>
                </div>
                <ul class="hero-card-list">
                    <li><i class="bi bi-clock"></i> <?= e(setting('hours')) ?></li>
                    <li><i class="bi bi-geo-alt"></i> <?= e(setting('region')) ?></li>
                </ul>
            </div>
        </div>
        <?php endif; ?>
    </section>
<?php }

/* ---------- QUICK BOOKING (form -> pre-filled text message) ---------- */
function sec_booking(string $v = 'a'): void {
    $s = section('booking'); if (!$s) return;
    $num = preg_replace('~[^0-9+]~', '', setting('phone_raw', setting('phone'))); ?>
    <section class="sec sec-booking sec-booking--<?= e($v) ?>" id="reservation"<?= $s['image'] ? ' style="--book-bg:url(\'' . e(media($s['image'])) . '\')"' : '' ?>>
        <div class="container book-grid">
            <div class="book-text reveal">
                <?php if ($s['subtitle']): ?><span class="eyebrow"><?= e($s['subtitle']) ?></span><?php endif; ?>
                <h2 class="sec-title"><?= e($s['title']) ?></h2>
                <div class="sec-lead"><?= nl2p($s['body'] ?? '') ?></div>
                <ul class="book-points">
                    <?php foreach ($s['items_arr'] as $it): ?><li><i class="bi <?= e($it['icon'] ?: 'bi-check2-circle') ?>"></i><span><b><?= e($it['title']) ?></b><?php if ($it['text']): ?><small><?= e($it['text']) ?></small><?php endif; ?></span></li><?php endforeach; ?>
                </ul>
                <a href="<?= e(tel_link()) ?>" class="book-phone"><i class="bi bi-telephone-fill"></i><span><small>Ou appelez directement</small><?= e(setting('phone')) ?></span></a>
            </div>
            <form class="book-form reveal" data-book-form data-number="<?= e($num) ?>" novalidate>
                <div class="book-form-head"><i class="bi bi-taxi-front-fill"></i><div><b>Demande de course</b><small>Réponse rapide par texto</small></div></div>
                <div class="bf-row">
                    <label class="bf"><span>Votre nom</span><input name="nom" type="text" placeholder="Nom complet" autocomplete="name" required></label>
                    <label class="bf"><span>Téléphone</span><input name="tel" type="tel" placeholder="819 ..." autocomplete="tel"></label>
                </div>
                <label class="bf bf-icon"><span>Départ</span><i class="bi bi-record-circle"></i><input name="depart" type="text" placeholder="Adresse de prise en charge" required></label>
                <label class="bf bf-icon"><span>Destination</span><i class="bi bi-geo-alt-fill"></i><input name="destination" type="text" placeholder="Où allez-vous ?" required></label>
                <div class="bf-row bf-row-3">
                    <label class="bf"><span>Date</span><input name="date" type="date"></label>
                    <label class="bf"><span>Heure</span><input name="heure" type="time"></label>
                    <label class="bf"><span>Passagers</span><select name="passagers"><option>1</option><option>2</option><option>3</option><option>4</option><option>5+</option></select></label>
                </div>
                <label class="bf"><span>Note (bagages, fauteuil roulant…)</span><textarea name="note" rows="2" placeholder="Facultatif"></textarea></label>
                <p class="bf-error" data-book-error hidden>Indiquez votre nom, le départ et la destination.</p>
                <div class="bf-actions">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-chat-dots-fill"></i> Envoyer par texto</button>
                    <a href="<?= e(tel_link()) ?>" class="btn btn-outline"><i class="bi bi-telephone"></i> Appeler</a>
                </div>
                <p class="bf-note"><i class="bi bi-info-circle"></i> Votre application de messagerie s'ouvre avec la demande prête à envoyer au <?= e(setting('phone')) ?>.</p>
            </form>
        </div>
    </section>
<?php }

/* ---------- FAQ ---------- */
function sec_faq(string $v = 'a'): void {
    $s = section('faq'); if (!$s || !$s['items_arr']) return;
    $schema = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => []];
    foreach ($s['items_arr'] as $it) $schema['mainEntity'][] = ['@type' => 'Question', 'name' => $it['title'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $it['text']]]; ?>
    <section class="sec sec-faq sec-faq--<?= e($v) ?>" id="faq">
        <div class="container faq-grid">
            <div class="faq-side reveal">
                <?php if ($s['subtitle']): ?><span class="eyebrow"><?= e($s['subtitle']) ?></span><?php endif; ?>
                <h2 class="sec-title"><?= e($s['title']) ?></h2>
                <div class="sec-lead"><?= nl2p($s['body'] ?? '') ?></div>
                <div class="faq-help">
                    <i class="bi bi-headset"></i>
                    <div><b>Une autre question ?</b><span>Appelez ou textez-nous, 24/7.</span><a href="<?= e(tel_link()) ?>"><?= e(setting('phone')) ?></a></div>
                </div>
            </div>
            <div class="faq-list">
                <?php foreach ($s['items_arr'] as $i => $it): ?>
                <details class="faq-item reveal" style="--d:<?= $i * 60 ?>ms"<?= $i === 0 ? ' open' : '' ?>>
                    <summary><span class="faq-n"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><span class="faq-q"><?= e($it['title']) ?></span><i class="bi bi-plus-lg faq-ic"></i></summary>
                    <div class="faq-a"><?= nl2p($it['text']) ?></div>
                </details>
                <?php endforeach; ?>
            </div>
        </div>
        <script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
    </section>
<?php }

/* ---------- 2. ABOUT ---------- */
function sec_about(string $v = 'a', string $key = 'about'): void {
    $s = section($key); if (!$s) return; ?>
    <section class="sec sec-about sec-about--<?= e($v) ?>" id="<?= $key === 'about' ? 'a-propos' : 'histoire' ?>">
        <div class="container about-grid">
            <div class="about-media reveal">
                <div class="media-box"><?= img_tag($s['image'] ?: 'assets/img/business-card.jpg', $s['title']) ?></div>
                <div class="about-badge"><strong>24/7</strong><span>7 sur 7</span></div>
            </div>
            <div class="about-text reveal">
                <?php if ($s['subtitle']): ?><span class="eyebrow"><?= e($s['subtitle']) ?></span><?php endif; ?>
                <h2 class="sec-title"><?= e($s['title']) ?></h2>
                <div class="about-body"><?= nl2p($s['body'] ?? '') ?></div>
                <?php if ($s['items_arr']): ?>
                <ul class="check-list">
                    <?php foreach ($s['items_arr'] as $it): ?><li><i class="bi <?= e($it['icon'] ?: 'bi-check2-circle') ?>"></i> <?= e($it['title']) ?></li><?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <div class="about-actions">
                    <?php if ($s['btn_text']): ?><a <?= btn_attrs($s['btn_link']) ?> class="btn btn-primary"><?= e($s['btn_text']) ?></a><?php endif; ?>
                    <a href="<?= e(tel_link()) ?>" class="about-call"><i class="bi bi-telephone-fill"></i><span><small>Appelez-nous</small><?= e(setting('phone')) ?></span></a>
                </div>
            </div>
        </div>
    </section>
<?php }

/* ---------- 3. SERVICES ---------- */
function sec_services(string $v = 'cards'): void {
    $s = section('services'); if (!$s) return;
    $list = services_list(); ?>
    <section class="sec sec-services sec-services--<?= e($v) ?>" id="services">
        <div class="container">
            <?php sec_head($s); ?>
            <div class="svc-grid">
                <?php foreach ($list as $i => $sv): ?>
                <article class="svc reveal" style="--d:<?= $i * 80 ?>ms">
                    <?php if ($v === 'image' && $sv['image']): ?><div class="svc-img media-box"><?= img_tag($sv['image'], $sv['title']) ?></div><?php endif; ?>
                    <div class="svc-body">
                        <span class="svc-num"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                        <div class="svc-icon"><i class="bi <?= e($sv['icon']) ?>"></i></div>
                        <h3><a href="<?= e(service_url($sv)) ?>" class="svc-link"><?= e($sv['title']) ?></a></h3>
                        <p><?= e($sv['short_desc']) ?></p>
                        <span class="svc-more">En savoir plus <i class="bi bi-arrow-right"></i></span>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php if ($s['btn_text']): ?><div class="sec-foot reveal"><a <?= btn_attrs($s['btn_link']) ?> class="btn btn-outline"><?= e($s['btn_text']) ?></a></div><?php endif; ?>
        </div>
    </section>
<?php }

/* ---------- 4. WHY CHOOSE US ---------- */
function sec_why(string $v = 'a', string $key = 'why'): void {
    $s = section($key); if (!$s) return; ?>
    <section class="sec sec-why sec-why--<?= e($v) ?>" id="<?= $key === 'why' ? 'pourquoi' : 'valeurs' ?>">
        <?php if ($v === 'split' && $s['image']): ?><div class="why-bg media-box"><?= img_tag($s['image'], $s['title']) ?></div><?php endif; ?>
        <div class="container">
            <?php sec_head($s, $v === 'split' ? 'left' : 'center'); ?>
            <div class="why-grid">
                <?php foreach ($s['items_arr'] as $i => $it): ?>
                <div class="why-item reveal" style="--d:<?= $i * 90 ?>ms">
                    <div class="why-icon"><i class="bi <?= e($it['icon']) ?>"></i></div>
                    <div><h3><?= e($it['title']) ?></h3><p><?= e($it['text']) ?></p></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php }

/* ---------- 5. STATS ---------- */
function sec_stats(string $v = 'a'): void {
    $s = section('stats'); if (!$s || !$s['items_arr']) return; ?>
    <section class="sec-stats sec-stats--<?= e($v) ?>">
        <div class="container stats-grid">
            <?php foreach ($s['items_arr'] as $it): ?>
            <div class="stat reveal">
                <i class="bi <?= e($it['icon']) ?>"></i>
                <strong data-count="<?= e($it['title']) ?>"><?= e($it['title']) ?></strong>
                <span><?= e($it['text']) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php }

/* ---------- 6. HOW TO BOOK ---------- */
function sec_steps(string $v = 'a'): void {
    $s = section('steps'); if (!$s) return; ?>
    <section class="sec sec-steps sec-steps--<?= e($v) ?>" id="reserver">
        <div class="container">
            <?php sec_head($s); ?>
            <div class="steps">
                <?php foreach ($s['items_arr'] as $i => $it): ?>
                <div class="step reveal" style="--d:<?= $i * 120 ?>ms">
                    <div class="step-num"><?= $i + 1 ?></div>
                    <div class="step-icon"><i class="bi <?= e($it['icon']) ?>"></i></div>
                    <h3><?= e($it['title']) ?></h3>
                    <p><?= e($it['text']) ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="sec-foot reveal">
                <a href="<?= e(tel_link()) ?>" class="btn btn-primary"><i class="bi bi-telephone"></i> <?= e(setting('phone')) ?></a>
                <a href="<?= e(sms_link()) ?>" class="btn btn-outline"><i class="bi bi-chat-dots"></i> Texto</a>
            </div>
        </div>
    </section>
<?php }

/* ---------- 7. SERVICE AREA ---------- */
function sec_area(string $v = 'a', bool $button = true): void {
    $s = section('area'); if (!$s) return; ?>
    <section class="sec sec-area sec-area--<?= e($v) ?>" id="zone">
        <div class="container area-grid">
            <div class="area-text reveal">
                <?php if ($s['subtitle']): ?><span class="eyebrow"><?= e($s['subtitle']) ?></span><?php endif; ?>
                <h2 class="sec-title"><?= e($s['title']) ?></h2>
                <div class="sec-lead"><?= nl2p($s['body'] ?? '') ?></div>
                <ul class="city-list">
                    <?php foreach ($s['items_arr'] as $it): ?><li><i class="bi <?= e($it['icon'] ?: 'bi-geo-alt-fill') ?>"></i><?= e($it['title']) ?></li><?php endforeach; ?>
                </ul>
                <?php if ($button && $s['btn_text']): ?><a <?= btn_attrs($s['btn_link']) ?> class="btn btn-primary"><?= e($s['btn_text']) ?></a><?php endif; ?>
            </div>
            <div class="area-map reveal">
                <?php $map = setting('map_embed'); if ($map): ?>
                <iframe src="<?= e($map) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Carte Val-d'Or"></iframe>
                <?php else: ?><div class="media-box"><?= img_tag($s['image'], $s['title']) ?></div><?php endif; ?>
            </div>
        </div>
    </section>
<?php }

/* ---------- 8. TESTIMONIALS ---------- */
function sec_testimonials(string $v = 'a'): void {
    $s = section('testimonials'); if (!$s) return;
    $list = testimonials_list(); if (!$list) return; ?>
    <section class="sec sec-testi sec-testi--<?= e($v) ?>" id="avis">
        <div class="container">
            <?php sec_head($s); ?>
            <div class="testi-grid">
                <?php foreach ($list as $i => $t): ?>
                <figure class="testi reveal" style="--d:<?= $i * 90 ?>ms">
                    <i class="bi bi-quote testi-q"></i>
                    <div class="testi-stars"><?= stars((int)$t['rating']) ?></div>
                    <blockquote><?= e($t['text']) ?></blockquote>
                    <figcaption>
                        <span class="testi-avatar"><?= e(mb_strtoupper(mb_substr($t['name'], 0, 1))) ?></span>
                        <span><strong><?= e($t['name']) ?></strong><?php if ($t['location']): ?><small><?= e($t['location']) ?></small><?php endif; ?></span>
                    </figcaption>
                </figure>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php }

/* ---------- 9. CALL TO ACTION ---------- */
function sec_cta(string $v = 'a'): void {
    $s = section('cta'); if (!$s) return;
    $bg = $s['image'] ? media($s['image']) : ''; ?>
    <section class="sec-cta sec-cta--<?= e($v) ?>" id="contact"<?= $bg ? ' style="--cta-bg:url(\'' . e($bg) . '\')"' : '' ?>>
        <div class="container cta-inner reveal">
            <div>
                <?php if ($s['subtitle']): ?><span class="eyebrow"><?= e($s['subtitle']) ?></span><?php endif; ?>
                <h2><?= e($s['title']) ?></h2>
                <?= nl2p($s['body'] ?? '') ?>
            </div>
            <div class="cta-btns">
                <?php if ($s['btn_text']): ?><a <?= btn_attrs($s['btn_link']) ?> class="btn btn-primary btn-lg"><i class="bi bi-telephone-fill"></i> <?= e($s['btn_text']) ?></a><?php endif; ?>
                <a href="<?= e(sms_link()) ?>" class="btn btn-ghost btn-lg"><i class="bi bi-chat-dots-fill"></i> Envoyer un texto</a>
            </div>
        </div>
    </section>
<?php }

/* =========================================================
   INNER PAGES
   ========================================================= */

/** Simple centred heading from any block (eyebrow + title + text) */
function sec_intro(string $key, string $class = ''): void {
    $s = section($key); if (!$s) return; ?>
    <section class="sec sec-intro <?= e($class) ?>">
        <div class="container"><?php sec_head($s); ?></div>
    </section>
<?php }

/** Services page: every service with its full text */
function sec_services_full(): void {
    $s = section('p_services_intro');
    $list = services_list(); ?>
    <section class="sec sec-svc-full" id="services">
        <div class="container">
            <?php if ($s) sec_head($s); ?>
            <div class="svc-big-grid">
                <?php foreach ($list as $i => $sv):
                    $paras = preg_split('/\R\s*\R/', trim((string)$sv['description'])); ?>
                <article class="svc-big reveal" id="<?= e($sv['slug']) ?>" style="--d:<?= ($i % 2) * 90 ?>ms">
                    <div class="svc-big-top">
                        <span class="svc-big-icon"><i class="bi <?= e($sv['icon']) ?>"></i></span>
                        <span class="svc-big-num"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                    </div>
                    <h3><a href="<?= e(service_url($sv)) ?>"><?= e($sv['title']) ?></a></h3>
                    <p class="svc-big-short"><?= e($sv['short_desc']) ?></p>
                    <?php if ($paras[0] !== ''): ?><p class="svc-big-desc"><?= e($paras[0]) ?></p><?php endif; ?>
                    <div class="svc-big-actions">
                        <a href="<?= e(service_url($sv)) ?>" class="btn btn-primary btn-sm">Voir le service <i class="bi bi-arrow-right"></i></a>
                        <a href="<?= e(tel_link()) ?>" class="btn btn-outline btn-sm"><i class="bi bi-telephone"></i> Réserver</a>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php }

/** One service's own page */
function sec_service_detail(array $sv): void {
    $steps = section('steps');
    $others = array_filter(services_list(), fn($o) => $o['id'] !== $sv['id']); ?>
    <section class="sec sec-svc-detail">
        <div class="container svc-detail-grid">
            <div class="svc-detail-main reveal">
                <span class="svc-big-icon"><i class="bi <?= e($sv['icon']) ?>"></i></span>
                <span class="eyebrow">Service Taxi 06</span>
                <h2 class="sec-title"><?= e($sv['title']) ?></h2>
                <p class="svc-detail-lead"><?= e($sv['short_desc']) ?></p>
                <div class="svc-detail-text"><?= nl2p((string)$sv['description']) ?></div>
                <?php if ($sv['image']): ?><div class="media-box svc-detail-img"><?= img_tag($sv['image'], $sv['title']) ?></div><?php endif; ?>
                <?php if ($steps && $steps['items_arr']): ?>
                <h3 class="svc-detail-h3">Comment réserver</h3>
                <ol class="mini-steps">
                    <?php foreach ($steps['items_arr'] as $i => $it): ?>
                    <li><span class="mini-n"><?= $i + 1 ?></span><div><b><?= e($it['title']) ?></b><span><?= e($it['text']) ?></span></div></li>
                    <?php endforeach; ?>
                </ol>
                <?php endif; ?>
            </div>
            <aside class="svc-aside">
                <div class="aside-card aside-book reveal">
                    <h3>Réservez ce service</h3>
                    <p>Appelez ou textez-nous, 24 h sur 24, 7 jours sur 7.</p>
                    <a href="<?= e(tel_link()) ?>" class="btn btn-primary w-full"><i class="bi bi-telephone-fill"></i> <?= e(setting('phone')) ?></a>
                    <a href="<?= e(sms_link()) ?>" class="btn btn-outline w-full"><i class="bi bi-chat-dots"></i> Envoyer un texto</a>
                    <a href="<?= e(base_path() . 'contact.php#reservation') ?>" class="aside-link">Réserver en ligne <i class="bi bi-arrow-right"></i></a>
                    <ul class="aside-info">
                        <li><i class="bi bi-clock"></i><?= e(setting('hours')) ?></li>
                        <li><i class="bi bi-geo-alt"></i><?= e(setting('region')) ?></li>
                    </ul>
                </div>
                <?php if ($others): ?>
                <div class="aside-card reveal">
                    <h3>Autres services</h3>
                    <ul class="aside-services">
                        <?php foreach ($others as $o): ?><li><a href="<?= e(service_url($o)) ?>"><i class="bi <?= e($o['icon']) ?>"></i><span><?= e($o['title']) ?></span><i class="bi bi-chevron-right"></i></a></li><?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
            </aside>
        </div>
    </section>
<?php }

/** Zone desservie page: cards for the intercity trips */
function sec_trips(): void {
    $s = section('p_area_trips'); if (!$s) return; ?>
    <section class="sec sec-trips" id="interurbain">
        <div class="container">
            <?php sec_head($s); ?>
            <div class="trip-grid">
                <?php foreach ($s['items_arr'] as $i => $it): ?>
                <div class="trip reveal" style="--d:<?= ($i % 3) * 80 ?>ms">
                    <div class="trip-top"><span class="trip-from">Val-d'Or</span><i class="bi bi-arrow-right"></i><span class="trip-to"><?= e($it['title']) ?></span></div>
                    <i class="bi <?= e($it['icon'] ?: 'bi-geo-alt-fill') ?> trip-icon"></i>
                    <h3><?= e($it['title']) ?></h3>
                    <?php if ($it['text']): ?><p><?= e($it['text']) ?></p><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if ($s['btn_text']): ?><div class="sec-foot reveal"><a <?= btn_attrs($s['btn_link']) ?> class="btn btn-primary"><?= e($s['btn_text']) ?></a><a href="<?= e(sms_link()) ?>" class="btn btn-outline"><i class="bi bi-chat-dots"></i> Texto</a></div><?php endif; ?>
        </div>
    </section>
<?php }

/** Contact page: ways to reach us */
function sec_contact_cards(): void {
    $s = section('p_contact_info');
    $cards = [
        ['bi-telephone-fill', 'Par téléphone', setting('phone'), tel_link(), '24 h sur 24, 7 jours sur 7'],
        ['bi-chat-dots-fill', 'Par texto', setting('phone'), sms_link(), 'Réponse rapide'],
        ['bi-envelope-fill', 'Par courriel', setting('email'), 'mailto:' . setting('email'), 'Pour les réservations à l\'avance'],
    ];
    if (setting('facebook_url')) $cards[] = ['bi-facebook', 'Sur Facebook', 'Taxi 06', setting('facebook_url'), 'Suivez-nous et écrivez-nous']; ?>
    <section class="sec sec-contact-cards">
        <div class="container">
            <?php if ($s) sec_head($s); ?>
            <div class="cc-grid cc-<?= count($cards) ?>">
                <?php foreach ($cards as $i => [$icon, $label, $value, $href, $note]): ?>
                <a href="<?= e($href) ?>" class="cc reveal" style="--d:<?= $i * 80 ?>ms"<?= strpos($href, 'http') === 0 ? ' target="_blank" rel="noopener"' : '' ?>>
                    <span class="cc-icon"><i class="bi <?= e($icon) ?>"></i></span>
                    <small><?= e($label) ?></small>
                    <strong><?= e($value) ?></strong>
                    <span class="cc-note"><?= e($note) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php }

/** Contact page: message form (saved in Admin > Messages and sent by e-mail) */
function sec_contact_form(array $state): void {
    $s = section('p_contact_form');
    $v = $state['values'] ?? [];
    $err = $state['errors'] ?? [];
    $subjects = ['Réservation à l\'avance', 'Demande de prix', 'Trajet interurbain', 'Question', 'Autre']; ?>
    <section class="sec sec-contact-form" id="formulaire">
        <div class="container cf-grid">
            <div class="cf-side reveal">
                <?php if ($s && $s['subtitle']): ?><span class="eyebrow"><?= e($s['subtitle']) ?></span><?php endif; ?>
                <h2 class="sec-title"><?= e($s['title'] ?? 'Écrivez-nous') ?></h2>
                <div class="sec-lead"><?= nl2p($s['body'] ?? '') ?></div>
                <ul class="cf-hours">
                    <li><span>Lundi – Vendredi</span><b>24 h</b></li>
                    <li><span>Samedi</span><b>24 h</b></li>
                    <li><span>Dimanche</span><b>24 h</b></li>
                    <li><span>Jours fériés</span><b>Ouvert</b></li>
                </ul>
                <div class="cf-map">
                    <?php $map = setting('map_embed'); if ($map): ?><iframe src="<?= e($map) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Carte Val-d'Or"></iframe><?php endif; ?>
                </div>
            </div>
            <div class="cf-box reveal">
                <?php if (!empty($state['sent'])): ?>
                <div class="cf-success" role="status">
                    <i class="bi bi-check-circle-fill"></i>
                    <h3>Merci, votre message a été envoyé !</h3>
                    <p>Nous vous répondrons dès que possible. Pour une course immédiate, appelez le <a href="<?= e(tel_link()) ?>"><?= e(setting('phone')) ?></a>.</p>
                    <a href="<?= e(base_path() . 'contact.php#formulaire') ?>" class="btn btn-outline">Envoyer un autre message</a>
                </div>
                <?php else: ?>
                <form method="post" action="<?= e(base_path() . 'contact.php#formulaire') ?>" class="book-form contact-form" novalidate>
                    <div class="book-form-head"><i class="bi bi-envelope-paper-fill"></i><div><b>Envoyer un message</b><small>Les champs * sont obligatoires</small></div></div>
                    <?php if ($err): ?><div class="cf-alert" role="alert"><i class="bi bi-exclamation-triangle-fill"></i> <?= e(implode(' ', $err)) ?></div><?php endif; ?>
                    <input type="hidden" name="csrf" value="<?= e(front_csrf()) ?>">
                    <div class="hp" aria-hidden="true"><label>Site web <input name="website" type="text" tabindex="-1" autocomplete="off"></label></div>
                    <div class="bf-row">
                        <label class="bf"><span>Nom *</span><input name="name" type="text" maxlength="120" required autocomplete="name" value="<?= e($v['name'] ?? '') ?>"></label>
                        <label class="bf"><span>Téléphone</span><input name="phone" type="tel" maxlength="40" autocomplete="tel" placeholder="819 ..." value="<?= e($v['phone'] ?? '') ?>"></label>
                    </div>
                    <div class="bf-row">
                        <label class="bf"><span>Courriel</span><input name="email" type="email" maxlength="160" autocomplete="email" value="<?= e($v['email'] ?? '') ?>"></label>
                        <label class="bf"><span>Sujet</span><select name="subject"><?php foreach ($subjects as $sj): ?><option<?= ($v['subject'] ?? '') === $sj ? ' selected' : '' ?>><?= e($sj) ?></option><?php endforeach; ?></select></label>
                    </div>
                    <label class="bf"><span>Message *</span><textarea name="message" rows="5" maxlength="3000" required placeholder="Date, heure, départ, destination, nombre de passagers…"><?= e($v['message'] ?? '') ?></textarea></label>
                    <p class="bf-note cf-note"><i class="bi bi-info-circle"></i> Indiquez un téléphone ou un courriel pour que nous puissions vous répondre.</p>
                    <div class="bf-actions"><button type="submit" class="btn btn-primary"><i class="bi bi-send-fill"></i> Envoyer le message</button></div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php }

/** Renders all active sections in the order chosen in the admin, with per-design variants */
function render_sections(array $variants): void {
    foreach (section_order() as $key) {
        if (!array_key_exists($key, $variants)) continue;
        $fn = 'sec_' . $key;
        if (function_exists($fn)) $fn($variants[$key] ?? 'a');
        // optional extra block after a section, e.g. 'after_features' => 'ticker'
        if (!empty($variants['after_' . $key]) && function_exists('sec_' . $variants['after_' . $key])) {
            ('sec_' . $variants['after_' . $key])($variants[$key] ?? 'a');
        }
    }
}
