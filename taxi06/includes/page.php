<?php
/* =========================================================
   Shared page layout: <head>, header, page banner, footer.
   Every public page does:
       require __DIR__ . '/includes/installed-check.php';
       require __DIR__ . '/includes/page.php';
       page_open('contact');   ... content ...   page_close();
   ========================================================= */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/sections.php';
require_once __DIR__ . '/migrations.php';
run_migrations();

// first visit after a manual database import: create sitemap.xml + robots.txt
if (!file_exists(__DIR__ . '/../sitemap.xml') || !file_exists(__DIR__ . '/../robots.txt')) {
    require_once __DIR__ . '/../admin/inc/seo-tools.php';
    try {
        if (!file_exists(__DIR__ . '/../sitemap.xml')) write_sitemap();
        if (!file_exists(__DIR__ . '/../robots.txt')) write_robots();
    } catch (Throwable $e) { /* folder not writable */ }
}

/**
 * Start a page.
 * $key  = row in pages_seo ('home', 'a-propos', 'services', 'zone-desservie', 'contact')
 * $opt  = optional overrides: title, desc, keywords, canonical, og_image,
 *         hero_title, hero_sub, hero_image, crumbs (label => link, last one = current page),
 *         schema (extra JSON-LD array), status (HTTP code)
 */
function page_open(string $key, array $opt = []): void {
    global $pageKey, $pageMeta, $design;
    $pageKey  = $key;
    $pageMeta = $opt;
    $design   = 1;
    if (!empty($opt['status'])) http_response_code((int)$opt['status']);
    require __DIR__ . '/head.php';
    require __DIR__ . '/headers/header1.php';
    echo '<main id="main">';
    if ($key !== 'home') page_hero($key, $opt);
}

function page_close(): void { ?>
</main>
<?php require __DIR__ . '/footers/footer1.php'; ?>
<a href="<?= e(tel_link()) ?>" class="float-call" aria-label="Appeler"><i class="bi bi-telephone-fill"></i></a>
<div class="toast-disabled" id="toastDisabled">Page bientôt disponible</div>
<script src="<?= e(asset_url('assets/js/main.js')) ?>"></script>
</body>
</html>
<?php }

/** The breadcrumb of the current page: [label => url] (last item = current page, no link) */
function page_crumbs(string $key, array $opt): array {
    if (!empty($opt['crumbs'])) return ['Accueil' => base_path()] + $opt['crumbs'];
    $seo = page_seo($key);
    return ['Accueil' => base_path(), ($seo['label'] ?? '') ?: ucfirst($key) => ''];
}

/** Banner at the top of an inner page */
function page_hero(string $key, array $opt): void {
    $seo   = page_seo($key);
    $title = ($opt['hero_title'] ?? '') ?: (($seo['hero_title'] ?? '') ?: ($seo['label'] ?? ''));
    $sub   = $opt['hero_sub'] ?? ($seo['hero_sub'] ?? '');
    $img   = ($opt['hero_image'] ?? '') ?: (($seo['hero_image'] ?? '') ?: 'assets/img/hero-3.jpg');
    $crumbs = page_crumbs($key, $opt); ?>
    <section class="page-hero" style="--ph-bg:url('<?= e(media($img)) ?>')">
        <div class="container page-hero-in">
            <nav class="crumbs" aria-label="Fil d'Ariane">
                <?php $n = count($crumbs); $i = 0; foreach ($crumbs as $label => $url): $i++; ?>
                    <?php if ($i < $n && $url !== ''): ?><a href="<?= e($url) ?>"><?= e($label) ?></a><i class="bi bi-chevron-right"></i>
                    <?php else: ?><span aria-current="page"><?= e($label) ?></span><?php endif; ?>
                <?php endforeach; ?>
            </nav>
            <h1><?= e($title) ?></h1>
            <?php if ($sub): ?><p class="page-hero-sub"><?= e($sub) ?></p><?php endif; ?>
            <div class="page-hero-actions">
                <a href="<?= e(tel_link()) ?>" class="btn btn-primary"><i class="bi bi-telephone-fill"></i> <?= e(setting('phone')) ?></a>
                <a href="<?= e(sms_link()) ?>" class="btn btn-ghost"><i class="bi bi-chat-dots-fill"></i> Texto</a>
            </div>
        </div>
    </section>
<?php }
