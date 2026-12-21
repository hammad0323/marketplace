<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 7 : Editorial Mono -->
<footer class="site-footer">
    <div class="container f-grid">
        <div class="f-col f-about">
            <h4>Taxi 06</h4>
            <p><?= e(setting('footer_about')) ?></p>
            <a href="<?= e(tel_link()) ?>" class="f7-phone"><?= e(setting('phone')) ?> <i class="bi bi-arrow-up-right"></i></a>
        </div>
        <?php footer_links_col('Menu'); ?>
        <?php footer_services_col('Services'); ?>
        <?php footer_contact_col('Contact'); ?>
    </div>
    <div class="container"><div class="f7-word" aria-hidden="true">TAXI 06</div></div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><?php footer_social(); ?></div></div>
</footer>
