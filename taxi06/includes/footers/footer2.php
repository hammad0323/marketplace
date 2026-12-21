<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 2 : White / Yellow / Black -->
<footer class="site-footer">
    <div class="container">
        <div class="f-band">
            <div><i class="bi bi-headset"></i><span><small>Réservation 24/7</small><strong><?= e(setting('phone')) ?></strong></span></div>
            <div class="f-band-btns">
                <a href="<?= e(tel_link()) ?>" class="btn btn-dark"><i class="bi bi-telephone"></i> Appeler</a>
                <a href="<?= e(sms_link()) ?>" class="btn btn-light"><i class="bi bi-chat-dots"></i> Texto</a>
            </div>
        </div>
    </div>
    <div class="container f-grid">
        <div class="f-col f-about">
            <div class="f-brand"><img src="<?= e(media('assets/img/logo.png')) ?>" alt="" class="f-logo"><strong>TAXI<em>06</em></strong></div>
            <p><?= e(setting('footer_about')) ?></p>
            <?php footer_social(); ?>
        </div>
        <?php footer_links_col('Liens rapides'); ?>
        <?php footer_services_col('Nos services'); ?>
        <?php footer_contact_col('Nous joindre'); ?>
    </div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><span><?= e(setting('tagline')) ?></span></div></div>
</footer>
