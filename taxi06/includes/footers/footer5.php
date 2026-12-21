<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 5 : Prestige Gold -->
<footer class="site-footer">
    <div class="container">
        <div class="f5-cta">
            <div class="f5-cta-l"><img src="<?= e(media(setting('logo'))) ?>" alt=""><div><span class="eyebrow">Disponible 24/7</span><h3>Votre taxi à Val-d'Or, en un appel.</h3></div></div>
            <div class="f5-cta-r"><a href="<?= e(tel_link()) ?>" class="btn btn-primary"><i class="bi bi-telephone-fill"></i> <?= e(setting('phone')) ?></a><a href="<?= e(sms_link()) ?>" class="btn btn-ghost"><i class="bi bi-chat-dots"></i> Texto</a></div>
        </div>
    </div>
    <div class="container f-grid">
        <div class="f-col f-about">
            <div class="f-brand"><strong>TAXI <em>06</em></strong><small><?= e(setting('owner_name')) ?></small></div>
            <p><?= e(setting('footer_about')) ?></p>
            <?php footer_social(); ?>
        </div>
        <?php footer_links_col('Navigation'); ?>
        <?php footer_services_col('Services'); ?>
        <?php footer_contact_col('Contact'); ?>
    </div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><span class="f5-values"><?= e(setting('values_line')) ?></span></div></div>
</footer>
