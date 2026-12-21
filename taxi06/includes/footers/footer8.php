<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 8 : Midnight Cab -->
<footer class="site-footer">
    <div class="checker-strip"></div>
    <div class="container f8-top">
        <div class="f8-box"><i class="bi bi-telephone-fill"></i><span><small>Appel ou texto</small><a href="<?= e(tel_link()) ?>"><?= e(setting('phone')) ?></a></span></div>
        <div class="f8-box"><i class="bi bi-clock-fill"></i><span><small>Horaire</small><b><?= e(setting('hours')) ?></b></span></div>
        <div class="f8-box"><i class="bi bi-geo-alt-fill"></i><span><small>Zone</small><b>Val-d'Or &amp; Abitibi-Témiscamingue</b></span></div>
    </div>
    <div class="container f-grid">
        <div class="f-col f-about">
            <div class="f-brand"><img src="<?= e(media(setting('logo'))) ?>" alt="" class="f-logo"><strong>TAXI<em>06</em></strong></div>
            <p><?= e(setting('footer_about')) ?></p>
            <?php footer_social(); ?>
        </div>
        <?php footer_links_col('Explorer'); ?>
        <?php footer_services_col('Services'); ?>
        <?php footer_contact_col('Coordonnées'); ?>
    </div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><span><?= e(setting('values_line')) ?></span></div></div>
</footer>
