<?php
/* Old link of design 1: the website now has one design, shown on the main address */
require_once __DIR__ . '/includes/functions.php';
header('Location: ' . base_path(), true, 301);
exit;
