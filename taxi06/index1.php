<?php
/* Home page - Design 1 (always shows this design) */
if (!file_exists(__DIR__ . '/uploads/.installed')) { header('Location: install.php'); exit; }
$design = 1; $forceDesign = true;
require __DIR__ . '/includes/render-home.php';
