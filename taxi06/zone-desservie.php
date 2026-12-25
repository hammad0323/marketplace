<?php
/* Zone desservie */
require __DIR__ . '/includes/installed-check.php';
require __DIR__ . '/includes/page.php';
page_open('zone-desservie');
sec_area('a', false);
sec_trips();
sec_steps('a');
sec_cta('a');
page_close();
