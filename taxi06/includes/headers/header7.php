<!-- HEADER 7 : Editorial Mono -->
<header class="site-header" data-sticky>
    <div class="container header-inner">
        <a href="#" class="brand" data-top>
            <img src="<?= e(media('assets/img/logo.png')) ?>" alt="<?= e(setting('site_name')) ?> logo">
            <span class="brand-text"><strong>Taxi 06</strong><small><?= e(setting('values_line')) ?></small></span>
        </a>
        <nav class="main-nav" data-nav>
            <?php foreach (menu_items() as $i => $m) echo nav_a($m, $i === 0 ? 'active' : ''); ?>
            <a href="<?= e(tel_link()) ?>" class="btn btn-dark nav-mobile-cta"><i class="bi bi-telephone"></i> <?= e(setting('phone')) ?></a>
        </nav>
        <div class="header-actions">
            <span class="h7-open hide-sm"><i></i> Ouvert 24/7</span>
            <a href="<?= e(tel_link()) ?>" class="btn btn-dark btn-sm"><i class="bi bi-telephone"></i> <span class="hide-sm"><?= e(setting('phone')) ?></span></a>
            <button class="nav-toggle" data-nav-toggle aria-label="Menu"><span></span><span></span><span></span></button>
        </div>
    </div>
</header>
