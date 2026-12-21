<?php
/* Shared bootstrap for index.php and index1-4.php */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/sections.php';

$design = (int)($design ?? setting('active_design', 1));
if ($design < 1 || $design > 4) $design = 1;
// index1-4.php are previews of the designs: tell search engines to index only the main home page
$isPreview = isset($forceDesign) && (int)setting('active_design', 1) !== $design;

require __DIR__ . '/head.php';
require __DIR__ . '/headers/header' . $design . '.php';
echo '<main id="main">';
require __DIR__ . '/homes/home' . $design . '.php';
echo '</main>';
require __DIR__ . '/footers/footer' . $design . '.php';
?>
<a href="<?= e(tel_link()) ?>" class="float-call" aria-label="Appeler"><i class="bi bi-telephone-fill"></i></a>
<div class="toast-disabled" id="toastDisabled">Page bientôt disponible</div>
<script src="<?= e(media('assets/js/main.js')) ?>?v=1"></script>
</body>
</html>
