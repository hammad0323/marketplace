<?php
/* Main home page: shows the design selected in Admin > Designs */
if (!file_exists(__DIR__ . '/uploads/.installed')) { header('Location: install.php'); exit; }
require __DIR__ . '/includes/render-home.php';
