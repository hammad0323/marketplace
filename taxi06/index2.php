<?php
/* Home page - Design 2 (always shows this design) */
if (!file_exists(__DIR__ . '/uploads/.installed')) { header('Location: install.php'); exit; }
$design = 2; $forceDesign = true;
require __DIR__ . '/includes/render-home.php';
