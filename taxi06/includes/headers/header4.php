<!-- HEADER 4 : Night Yellow (transparent over hero) -->
<header class="site-header is-transparent" data-sticky>
    <div class="checker-strip"></div>
    <div class="container header-inner">
        <a href="#" class="brand" data-top>
            <img src="<?= e(media(setting('logo'))) ?>" alt="<?= e(setting('site_name')) ?> logo">
            <span class="brand-text"><strong>TAXI<em>06</em></strong></span>
        </a>
        <nav class="main-nav" data-nav>
            <?php foreach (menu_items() as $i => $m) echo nav_a($m, $i === 0 ? 'active' : ''); ?>
        </nav>
        <div class="header-actions">
            <span class="live-dot hide-sm"><i></i> Disponible maintenant</span>
            <a href="<?= e(tel_link()) ?>" class="pill-call"><i class="bi bi-telephone-fill"></i> <span><?= e(setting('phone')) ?></span></a>
            <button class="nav-toggle" data-nav-toggle aria-label="Menu"><span></span><span></span><span></span></button>
        </div>
    </div>
</header>
