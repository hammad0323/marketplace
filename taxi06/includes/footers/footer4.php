<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 4 : Night Yellow -->
<footer class="site-footer">
    <div class="f-hero">
        <div class="container f-hero-inner">
            <img src="<?= e(media(setting('logo'))) ?>" alt="<?= e(setting('site_name')) ?>" class="f-logo-xl">
            <div>
                <span class="eyebrow">Appel ou texto · <?= e(setting('hours')) ?></span>
                <a href="<?= e(tel_link()) ?>" class="f-phone-xl"><?= e(setting('phone')) ?></a>
                <p><?= e(setting('values_line')) ?></p>
            </div>
        </div>
    </div>
    <div class="container f-grid">
        <div class="f-col f-about"><h4>Taxi 06</h4><p><?= e(setting('footer_about')) ?></p><?php footer_social(); ?></div>
        <?php footer_links_col('Explorer'); ?>
        <?php footer_services_col('Services'); ?>
        <?php footer_contact_col('Coordonnées'); ?>
    </div>
    <div class="checker-strip"></div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><span>Val-d'Or · Abitibi-Témiscamingue</span></div></div>
</footer>
