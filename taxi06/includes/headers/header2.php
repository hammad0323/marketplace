<!-- HEADER 2 : White / Yellow / Black -->
<div class="topbar">
    <div class="container topbar-inner">
        <span><i class="bi bi-lightning-charge-fill"></i> <?= e(setting('topbar_text')) ?></span>
        <span class="topbar-right">
            <a href="<?= e(tel_link()) ?>"><i class="bi bi-telephone-fill"></i> <?= e(setting('phone')) ?></a>
            <a href="mailto:<?= e(setting('email')) ?>" class="hide-sm"><i class="bi bi-envelope-fill"></i> <?= e(setting('email')) ?></a>
            <?php if (setting('facebook_url')): ?><a href="<?= e(setting('facebook_url')) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="bi bi-facebook"></i></a><?php endif; ?>
        </span>
    </div>
</div>
<header class="site-header" data-sticky>
    <div class="container header-inner">
        <a href="#" class="brand" data-top>
            <img src="<?= e(media('assets/img/logo.png')) ?>" alt="<?= e(setting('site_name')) ?> logo">
            <span class="brand-text"><strong>TAXI<em>06</em></strong><small>Val-d'Or · 24/7</small></span>
        </a>
        <nav class="main-nav" data-nav>
            <?php foreach (menu_items() as $i => $m) echo nav_a($m, $i === 0 ? 'active' : ''); ?>
            <a href="<?= e(tel_link()) ?>" class="btn btn-dark nav-mobile-cta"><i class="bi bi-telephone"></i> <?= e(setting('phone')) ?></a>
        </nav>
        <div class="header-actions">
            <a href="<?= e(sms_link()) ?>" class="icon-btn" aria-label="Texto"><i class="bi bi-chat-dots-fill"></i></a>
            <a href="<?= e(tel_link()) ?>" class="btn btn-dark hide-sm"><i class="bi bi-telephone-fill"></i> Réserver</a>
            <button class="nav-toggle" data-nav-toggle aria-label="Menu"><span></span><span></span><span></span></button>
        </div>
    </div>
</header>
