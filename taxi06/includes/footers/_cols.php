<?php /* footer columns */ ?>
<?php function footer_links_col(string $title): void { ?>
    <div class="f-col">
        <h4><?= e($title) ?></h4>
        <ul class="f-links"><?php foreach (menu_items() as $m) echo '<li>' . nav_a($m) . '</li>'; ?></ul>
    </div>
<?php } ?>
<?php function footer_services_col(string $title): void { ?>
    <div class="f-col">
        <h4><?= e($title) ?></h4>
        <ul class="f-links"><?php foreach (array_slice(services_list(), 0, 6) as $s) echo '<li>' . nav_a(['label' => $s['title'], 'link' => 'service.php?s=' . rawurlencode($s['slug'])]) . '</li>'; ?></ul>
    </div>
<?php } ?>
<?php function footer_contact_col(string $title): void { ?>
    <div class="f-col">
        <h4><?= e($title) ?></h4>
        <ul class="f-contact">
            <li><i class="bi bi-telephone"></i><a href="<?= e(tel_link()) ?>"><?= e(setting('phone')) ?></a></li>
            <li><i class="bi bi-chat-dots"></i><a href="<?= e(sms_link()) ?>">Texto : <?= e(setting('phone')) ?></a></li>
            <li><i class="bi bi-envelope"></i><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></li>
            <li><i class="bi bi-geo-alt"></i><span><?= e(setting('region')) ?></span></li>
            <li><i class="bi bi-clock"></i><span><?= e(setting('hours')) ?></span></li>
        </ul>
    </div>
<?php } ?>
<?php function footer_social(): void { ?>
    <div class="f-social">
        <?php if (setting('facebook_url')): ?><a href="<?= e(setting('facebook_url')) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="bi bi-facebook"></i></a><?php endif; ?>
        <?php if (setting('instagram_url')): ?><a href="<?= e(setting('instagram_url')) ?>" target="_blank" rel="noopener" aria-label="Instagram"><i class="bi bi-instagram"></i></a><?php endif; ?>
        <a href="<?= e(tel_link()) ?>" aria-label="Téléphone"><i class="bi bi-telephone"></i></a>
        <a href="mailto:<?= e(setting('email')) ?>" aria-label="Courriel"><i class="bi bi-envelope"></i></a>
    </div>
<?php } ?>
<?php function footer_copy(): string { return '© ' . date('Y') . ' ' . e(setting('site_name')) . ' · ' . e(setting('owner_name')) . '. Tous droits réservés. · <a href="' . e(media('credits.html')) . '">Crédits photos</a>'; } ?>
