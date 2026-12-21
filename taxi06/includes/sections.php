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
        $fn = 'sec_' . $key;
        if (function_exists($fn)) $fn($variants[$key] ?? 'a');
    }
}
