<?php
/* À propos */
require __DIR__ . '/includes/installed-check.php';
require __DIR__ . '/includes/page.php';
page_open('a-propos');
sec_about('a', 'p_about_story');
sec_why('a', 'p_about_values');
sec_stats('a');
sec_testimonials('a');
sec_cta('a');
page_close();
