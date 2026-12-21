<?php require_once __DIR__ . '/_cols.php'; ?>
<!-- FOOTER 6 : Sunshine Pro -->
<footer class="site-footer">
    <div class="container f6-cards">
        <a href="<?= e(tel_link()) ?>" class="f6-card"><i class="bi bi-telephone-fill"></i><span><small>Appelez-nous</small><?= e(setting('phone')) ?></span></a>
        <a href="<?= e(sms_link()) ?>" class="f6-card"><i class="bi bi-chat-dots-fill"></i><span><small>Envoyez un texto</small><?= e(setting('phone')) ?></span></a>
        <a href="mailto:<?= e(setting('email')) ?>" class="f6-card"><i class="bi bi-envelope-fill"></i><span><small>Écrivez-nous</small><?= e(setting('email')) ?></span></a>
    </div>
    <div class="container f-grid">
        <div class="f-col f-about">
            <div class="f-brand"><img src="<?= e(media('assets/img/logo.png')) ?>" alt="" class="f-logo"><strong>TAXI<em>06</em></strong></div>
            <p><?= e(setting('footer_about')) ?></p>
            <?php footer_social(); ?>
        </div>
        <?php footer_links_col('Liens rapides'); ?>
        <?php footer_services_col('Nos services'); ?>
        <div class="f-col">
            <h4>Heures d'ouverture</h4>
            <ul class="f6-hours">
                <li><span>Lundi – Vendredi</span><b>24 h</b></li>
                <li><span>Samedi</span><b>24 h</b></li>
                <li><span>Dimanche</span><b>24 h</b></li>
                <li><span>Jours fériés</span><b>Ouvert</b></li>
            </ul>
        </div>
    </div>
    <div class="f-bottom"><div class="container"><span><?= footer_copy() ?></span><span><?= e(setting('tagline')) ?></span></div></div>
</footer>
