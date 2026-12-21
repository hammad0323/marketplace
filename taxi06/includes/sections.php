<?php
/* =========================================================
   Home page section renderers.
   Every design calls the same functions with its own
   variant, so content edited in the Home Page Editor shows
   up in all 4 designs.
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

/* ---------- PRO BANNER (designs 5-8) ----------
   One markup, 4 very different layouts set in design5-8.css:
   split (5), panel (6), duo (7), tabs (8)                    */
function sec_hero_pro(string $variant): void {
    $slides = slides();
    if (!$slides) return;
    $n = count($slides); ?>
    <section class="hpro hpro--<?= e($variant) ?>" id="accueil" aria-label="Carrousel">
        <div class="carousel" data-carousel data-interval="6500">
            <?php foreach ($slides as $i => $sl): $bg = $sl['bg_image'] ? media($sl['bg_image']) : ''; ?>
            <div class="slide<?= $i === 0 ? ' is-active' : '' ?> align-<?= e($sl['text_align']) ?><?= $bg ? '' : ' no-bg' ?>">
                <div class="slide-media">
                    <div class="slide-bg"<?= $bg ? ' style="background-image:url(\'' . e($bg) . '\')"' : '' ?>></div>
                    <div class="slide-overlay" style="opacity:<?= max(0, min(95, (int)$sl['overlay'])) / 100 ?>"></div>
                </div>
                <div class="container slide-inner">
                    <div class="slide-content">
                        <span class="slide-num"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?><small>/<?= str_pad((string)$n, 2, '0', STR_PAD_LEFT) ?></small></span>
                        <?php if ($sl['tagline']): ?><span class="slide-tag"><?= e($sl['tagline']) ?></span><?php endif; ?>
                        <?php if ($i === 0): ?><h1 class="slide-title"><?= e($sl['heading']) ?></h1>
                        <?php else: ?><h2 class="slide-title"><?= e($sl['heading']) ?></h2><?php endif; ?>
                        <?php if ($sl['subheading']): ?><p class="slide-sub"><?= e($sl['subheading']) ?></p><?php endif; ?>
                        <div class="slide-btns">
                            <?php if ($sl['btn1_text']): ?><a <?= btn_attrs($sl['btn1_link']) ?> class="btn btn-primary"><?= e($sl['btn1_text']) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
                            <?php if ($sl['btn2_text']): ?><a <?= btn_attrs($sl['btn2_link']) ?> class="btn btn-ghost"><?= e($sl['btn2_text']) ?></a><?php endif; ?>
                        </div>
                        <ul class="trust-row">
                            <li><i class="bi bi-clock-history"></i> <?= e(setting('hours')) ?></li>
                            <li><i class="bi bi-geo-alt"></i> Val-d'Or &amp; région</li>
                            <li><i class="bi bi-shield-check"></i> Chauffeur local</li>
                        </ul>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if ($n > 1): ?>
            <div class="hpro-tabs">
                <div class="container hpro-tabs-in">
                    <?php foreach ($slides as $i => $sl): ?>
                    <button type="button" class="hpro-tab<?= $i === 0 ? ' is-active' : '' ?>" data-slide-to="<?= $i ?>">
                        <span class="tab-thumb"<?= $sl['bg_image'] ? ' style="background-image:url(\'' . e(media($sl['bg_image'])) . '\')"' : '' ?>></span>
                        <span class="tab-txt"><b><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></b><span><?= e($sl['heading']) ?></span></span>
                        <i class="tab-bar"><span></span></i>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <button class="car-arrow car-prev" data-prev aria-label="Précédent"><i class="bi bi-arrow-left"></i></button>
            <button class="car-arrow car-next" data-next aria-label="Suivant"><i class="bi bi-arrow-right"></i></button>
            <?php endif; ?>
            <a href="<?= e(tel_link()) ?>" class="hpro-call"><i class="bi bi-telephone-fill"></i><span><small>Appel ou texto 24/7</small><?= e(setting('phone')) ?></span></a>
        </div>
    </section>
    <div id="main-start"></div>
<?php }

/* ---------- INFO BAR (features) ---------- */
function sec_features(string $v = 'a'): void {
    $s = section('features'); if (!$s || !$s['items_arr']) return; ?>
    <section class="sec-features sec-features--<?= e($v) ?>" aria-label="Infos rapides">
        <div class="container">
            <div class="feat-grid">
                <?php foreach ($s['items_arr'] as $i => $it):
                    $isPhone = stripos($it['icon'], 'telephone') !== false; ?>
                <<?= $isPhone ? 'a href="' . e(tel_link()) . '"' : 'div' ?> class="feat reveal" style="--d:<?= $i * 80 ?>ms">
                    <span class="feat-icon"><i class="bi <?= e($it['icon']) ?>"></i></span>
                    <span class="feat-txt"><strong><?= e($it['title']) ?></strong><small><?= e($it['text']) ?></small></span>
                </<?= $isPhone ? 'a' : 'div' ?>>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php }

/* ---------- CITY TICKER (uses the Service area list) ---------- */
function sec_ticker(string $v = 'a'): void {
    $s = section('area'); if (!$s || !$s['items_arr']) return;
    $items = '';
    foreach ($s['items_arr'] as $it) $items .= '<span><i class="bi bi-geo-alt-fill"></i>' . e($it['title']) . '</span>';
    $items .= '<span><i class="bi bi-telephone-fill"></i>' . e(setting('phone')) . '</span>'; ?>
    <div class="ticker ticker--<?= e($v) ?>" aria-hidden="true"><div class="ticker-track"><?= $items . $items ?></div></div>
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
function sec_about(string $v = 'a'): void {
    $s = section('about'); if (!$s) return; ?>
    <section class="sec sec-about sec-about--<?= e($v) ?>" id="a-propos">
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
                        <h3><?= e($sv['title']) ?></h3>
                        <p><?= e($sv['short_desc']) ?></p>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php if ($s['btn_text']): ?><div class="sec-foot reveal"><a <?= btn_attrs($s['btn_link']) ?> class="btn btn-outline"><?= e($s['btn_text']) ?></a></div><?php endif; ?>
        </div>
    </section>
<?php }

/* ---------- 4. WHY CHOOSE US ---------- */
function sec_why(string $v = 'a'): void {
    $s = section('why'); if (!$s) return; ?>
    <section class="sec sec-why sec-why--<?= e($v) ?>" id="pourquoi">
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
function sec_area(string $v = 'a'): void {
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
                <?php if ($s['btn_text']): ?><a <?= btn_attrs($s['btn_link']) ?> class="btn btn-primary"><?= e($s['btn_text']) ?></a><?php endif; ?>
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
