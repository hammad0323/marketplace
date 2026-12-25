<?php
/* Contact */
require __DIR__ . '/includes/installed-check.php';
require_once __DIR__ . '/includes/page.php';
require __DIR__ . '/includes/contact-handler.php';
$form = contact_form_state();
page_open('contact', ['noindex' => !empty($form['sent'])]);
sec_contact_cards();
sec_contact_form($form);
sec_booking('a');
sec_faq('a');
page_close();
