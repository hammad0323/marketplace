<!-- HEADER 3 : White & Black (centred logo) -->
<header class="site-header" data-sticky>
    <div class="container header-top">
        <div class="ht-left hide-sm">
            <a href="mailto:<?= e(setting('email')) ?>"><i class="bi bi-envelope"></i> <?= e(setting('email')) ?></a>
        </div>
        <a href="#" class="brand" data-top>
            <img src="<?= e(media('assets/img/logo.png')) ?>" alt="<?= e(setting('site_name')) ?> logo">
            <span class="brand-text"><strong>TAXI 06</strong><small><?= e(setting('values_line')) ?></small></span>
        </a>
        <div class="ht-right">
            <a href="<?= e(tel_link()) ?>" class="btn btn-dark btn-sm"><i class="bi bi-telephone"></i> <span class="hide-sm"><?= e(setting('phone')) ?></span></a>
            <button class="nav-toggle" data-nav-toggle aria-label="Menu"><span></span><span></span><span></span></button>
        </div>
    </div>
    <div class="header-nav-row">
        <nav class="container main-nav" data-nav>
            <?php foreach (menu_items() as $i => $m) echo nav_a($m, $i === 0 ? 'active' : ''); ?>
        </nav>
    </div>
</header>
