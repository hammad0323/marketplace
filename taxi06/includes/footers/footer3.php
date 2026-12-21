<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 3 : White & Black -->
<footer class="site-footer">
    <div class="container f-top">
        <h2 class="f-big"><?= e(setting('tagline')) ?></h2>
        <a href="<?= e(tel_link()) ?>" class="f-phone"><?= e(setting('phone')) ?> <i class="bi bi-arrow-up-right"></i></a>
    </div>
    <div class="container f-grid">
        <div class="f-col f-about">
            <div class="f-brand"><img src="<?= e(media('assets/img/logo.png')) ?>" alt="" class="f-logo"><strong>TAXI 06</strong></div>
            <p><?= e(setting('footer_about')) ?></p>
        </div>
        <?php footer_links_col('Menu'); ?>
        <?php footer_services_col('Services'); ?>
        <?php footer_contact_col('Contact'); ?>
    </div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><?php footer_social(); ?></div></div>
</footer>
