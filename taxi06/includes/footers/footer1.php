<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 1 : Black & Gold -->
<footer class="site-footer">
    <div class="checker-strip"></div>
    <div class="container f-grid">
        <div class="f-col f-about">
            <img src="<?= e(media(setting('logo'))) ?>" alt="<?= e(setting('site_name')) ?>" class="f-logo">
            <p><?= e(setting('footer_about')) ?></p>
            <?php footer_social(); ?>
        </div>
        <?php footer_links_col('Navigation'); ?>
        <?php footer_services_col('Services'); ?>
        <?php footer_contact_col('Contact'); ?>
    </div>
    <div class="f-tagline"><div class="container"><span class="checker-mini"></span><em><?= e(setting('tagline')) ?></em><span class="checker-mini"></span></div></div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><span><?= e(setting('values_line')) ?></span></div></div>
</footer>
