<!-- HEADER 8 : Midnight Cab (floating glass bar) -->
<header class="site-header" data-sticky>
    <div class="container">
        <div class="h8-bar">
            <a href="#" class="brand" data-top>
                <img src="<?= e(media(setting('logo'))) ?>" alt="<?= e(setting('site_name')) ?> logo">
                <span class="brand-text"><strong>TAXI<em>06</em></strong><small>Val-d'Or 24/7</small></span>
            </a>
            <nav class="main-nav" data-nav>
                <?php foreach (menu_items() as $i => $m) echo nav_a($m, $i === 0 ? 'active' : ''); ?>
                <a href="<?= e(tel_link()) ?>" class="btn btn-primary nav-mobile-cta"><i class="bi bi-telephone"></i> <?= e(setting('phone')) ?></a>
            </nav>
            <div class="header-actions">
                <a href="<?= e(sms_link()) ?>" class="icon-btn hide-sm" aria-label="Texto"><i class="bi bi-chat-dots"></i></a>
                <a href="<?= e(tel_link()) ?>" class="btn btn-primary btn-sm"><i class="bi bi-telephone-fill"></i> <span class="hide-sm">Appeler</span></a>
                <button class="nav-toggle" data-nav-toggle aria-label="Menu"><span></span><span></span><span></span></button>
            </div>
        </div>
    </div>
</header>
