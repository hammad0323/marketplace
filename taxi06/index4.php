<?php
/* Home page - Design 4 (always shows this design) */
if (!file_exists(__DIR__ . '/uploads/.installed')) { header('Location: install.php'); exit; }
$design = 4; $forceDesign = true;
require __DIR__ . '/includes/render-home.php';
