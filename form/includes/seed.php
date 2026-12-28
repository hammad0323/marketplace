<?php
/**
 * Installation helpers: create tables and seed the two prebuilt forms.
 */
require_once __DIR__ . '/schema.php';

function install_schema()
{
    foreach (schema_sql() as $sql) {
        mysqli_query(db(), $sql);
    }
    foreach (settings_defaults() as $k => $v) {
        db_exec('INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)', [$k, $v]);
    }
}

function relationship_options()
{
    $out = [];
    foreach (['Self', 'Spouse', 'Child', 'Grand Child', 'Relative', 'Friend', 'Other'] as $r) {
        $out[] = ['label' => $r, 'value' => $r];
    }
    return $out;
}

/** Field tree shared by both prebuilt forms. */
function prebuilt_tree($withTickets)
{
    $children = [];
    if ($withTickets) {
        $children[] = ['type' => 'ticket', 'label' => 'Ticket Number', 'name' => 'ticket_number', 'width' => 33,
            'config' => ['required' => true, 'placeholder' => 'Ticket Number']];
    }
    // compact rows: widths are relative column sizes (33 : 50 : 50 : 33 : 25)
    $children[] = ['type' => 'first_name', 'label' => 'First Name', 'name' => 'first_name', 'width' => 50, 'config' => ['required' => true]];
    $children[] = ['type' => 'last_name', 'label' => 'Last Name', 'name' => 'last_name', 'width' => 50, 'config' => ['required' => true]];
    $children[] = ['type' => 'select', 'label' => 'Relationship', 'name' => 'relationship', 'width' => 33,
        'config' => ['required' => true, 'placeholder' => 'Relationship'], 'options' => relationship_options()];
    $children[] = ['type' => 'select', 'label' => 'Age', 'name' => 'age', 'width' => 25,
        'config' => ['options_source' => 'range', 'range_start' => '6', 'range_end' => '99', 'range_step' => '1', 'searchable' => true]];

    $tree = [];
    $tree[] = [
        'type' => 'repeater', 'label' => 'Additional Ticket Details', 'name' => 'tickets', 'width' => 100,
        'config' => [
            'required'          => true,
            'number_label'      => 'How Much Tickets You Have',
            'rep_mode'          => 'both',
            'layout'            => 'table',
            'min_groups'        => '1',
            'max_groups'        => '20',
            'default_groups'    => '1',
            'repeater_title'    => '',
            'group_heading'     => 'Ticket Detail {n}',
            'group_description' => '',
            'allow_add_remove'  => true,
            'add_button_text'   => 'Add Additional Members',
            'remove_button_text' => 'Remove',
            'position'          => 'end',
            'help'              => 'Enter the number of tickets - a detail section will appear for each one.',
        ],
        'children' => $children,
    ];
    if ($withTickets) {
        $tree[] = ['type' => 'ticket', 'label' => 'Ticket Number', 'name' => 'ticket_number', 'width' => 100,
            'config' => ['required' => true, 'placeholder' => 'Ticket Number',
                'note' => 'If you do not have a ticket yet, kindly contact us to purchase one before completing this form.', 'note_bold' => true]];
    }
    $tree[] = ['type' => 'first_name', 'label' => 'First Name', 'name' => 'first_name', 'width' => 50, 'config' => ['required' => true]];
    $tree[] = ['type' => 'last_name', 'label' => 'Last Name', 'name' => 'last_name', 'width' => 50, 'config' => ['required' => true]];
    $tree[] = ['type' => 'email', 'label' => 'Email Address', 'name' => 'email', 'width' => 50, 'config' => ['required' => true]];
    $tree[] = ['type' => 'phone', 'label' => 'Phone Number', 'name' => 'phone', 'width' => 50, 'config' => ['required' => true]];
    $tree[] = ['type' => 'text', 'label' => 'Reference', 'name' => 'reference', 'width' => 50,
        'config' => ['placeholder' => "(e.g. Student's Name, Inviting Person, or Event Organizer)"]];
    $tree[] = ['type' => 'select', 'label' => 'Age', 'name' => 'age', 'width' => 50,
        'config' => ['required' => true, 'options_source' => 'range', 'range_start' => '6', 'range_end' => '99', 'range_step' => '1', 'searchable' => true]];
    return $tree;
}

function seed_prebuilt_forms()
{
    if (!db_val("SELECT id FROM forms WHERE slug = 'ticket-registration'")) {
        $id = create_form('Ticket Registration Form', 'Register your tickets and the details of every ticket holder.', ['ticket_display' => 'disable'], 1, 'ticket-registration');
        save_form_fields($id, prebuilt_tree(true));
    }
    if (!db_val("SELECT id FROM forms WHERE slug = 'general-registration'")) {
        $id = create_form('General Registration Form', 'Register yourself and the people coming with you.', [], 1, 'general-registration');
        save_form_fields($id, prebuilt_tree(false));
    }
    if (!db_val('SELECT id FROM ticket_pools WHERE id = 1')) {
        db_exec("INSERT INTO ticket_pools (id, name, prefix, pad, created_at) VALUES (1, 'Main Ticket Pool', '', 4, NOW())");
    }
    if ((int) db_val('SELECT COUNT(*) FROM ticket_numbers') === 0) {
        tickets_generate(1, 700, 1);
    }
    seed_donation_pledge_forms();
    require_once APP_ROOT . '/includes/migrate.php';
    apply_ticket_confirmation();
    require_once APP_ROOT . '/includes/tabs.php';
    seed_tab_groups();
    set_setting('prebuilt_seeded', '1');
    set_setting('db_version', (string) FB_DB_VERSION);
}

function opts(array $labels)
{
    return array_map(function ($l) {
        return ['label' => $l, 'value' => $l];
    }, $labels);
}

/** Contact block shared by the donation and pledge forms. */
function contact_fields($heading, $countryFirst = false)
{
    $f = [
        ['type' => 'heading', 'label' => $heading, 'name' => keyify($heading), 'width' => 100, 'config' => ['heading_level' => 'h3']],
        ['type' => 'full_name', 'label' => 'Full Name', 'name' => 'full_name', 'width' => 100, 'config' => ['required' => true]],
        ['type' => 'email', 'label' => 'Email Address', 'name' => 'email', 'width' => 100, 'config' => ['required' => true]],
        ['type' => 'phone', 'label' => 'Phone Number', 'name' => 'phone', 'width' => 100, 'config' => ['required' => true]],
        ['type' => 'text', 'label' => 'Street Address', 'name' => 'street_address', 'width' => 100, 'config' => ['required' => true]],
        ['type' => 'text', 'label' => 'City', 'name' => 'city', 'width' => 50, 'config' => []],
        ['type' => 'text', 'label' => 'Province / State', 'name' => 'province', 'width' => 50, 'config' => []],
    ];
    $postal = ['type' => 'text', 'label' => 'Postal Code / ZIP Code', 'name' => 'postal_code', 'width' => 50, 'config' => []];
    $country = ['type' => 'text', 'label' => 'Country', 'name' => 'country', 'width' => 50, 'config' => []];
    if ($countryFirst) {
        array_push($f, $country, $postal);
    } else {
        array_push($f, $postal, $country);
    }
    return $f;
}

function seed_payment_options($pledge)
{
    $thanks = $pledge ? 'Thank you for your pledge of {amount}!' : 'Thank you for your donation of {amount}!';
    return [
        ['key' => 'card', 'label' => 'Credit / Debit Card', 'action' => 'stripe', 'hint' => 'You will be taken to a secure card payment page after submitting.', 'message' => '', 'url' => ''],
        ['key' => 'paypal', 'label' => 'PayPal', 'action' => 'paypal', 'hint' => 'You will be taken to PayPal after submitting.', 'message' => '', 'url' => ''],
        ['key' => 'cash', 'label' => 'Cash', 'action' => 'message', 'hint' => 'Pay in cash at our office.',
            'message' => $thanks . " Please bring your cash payment to our office and mention your reference number {submission_id}.", 'url' => ''],
        ['key' => 'cheque', 'label' => 'Cheque', 'action' => 'message', 'hint' => '',
            'message' => $thanks . "\n" . setting('cheque_details'), 'url' => ''],
        ['key' => 'bank', 'label' => 'Bank Transfer', 'action' => 'message', 'hint' => '',
            'message' => $thanks . "\n" . setting('bank_details'), 'url' => ''],
    ];
}

/* ---------------- Al Kitab Academy: Donation & Pledge forms ---------------- */

function alkitab_address()
{
    return "Al Kitab Academy Inc.\n7575 Danbro Crescent\nMississauga, Ontario L5N 6P9";
}

/** Contact block with every field required (as in the reference document). */
function alkitab_contact_fields($heading)
{
    $f = [['type' => 'heading', 'label' => $heading, 'name' => keyify($heading), 'width' => 100, 'config' => ['heading_level' => 'h3']]];
    foreach ([['full_name', 'Full Name', 'full_name', 100], ['email', 'Email Address', 'email', 100], ['phone', 'Phone Number', 'phone', 100],
        ['text', 'Street Address', 'street_address', 100], ['text', 'City', 'city', 50], ['text', 'Province / State', 'province', 50],
        ['text', 'Postal Code / ZIP Code', 'postal_code', 50], ['text', 'Country', 'country', 50]] as $c) {
        $f[] = ['type' => $c[0], 'label' => $c[1], 'name' => $c[2], 'width' => $c[3], 'config' => ['required' => true]];
    }
    return $f;
}

function alkitab_option($key, $label, $action, $message, $button = '')
{
    return ['key' => $key, 'label' => $label, 'action' => $action, 'hint' => '', 'message' => $message, 'url' => '', 'auto_redirect' => '0', 'button_text' => $button];
}

/** Returns [title, description, settings, field tree] for slug donation-form or pledge-form. */
function alkitab_form_definition($slug)
{
    $jazak = '<p><strong>Jazakum Allahu Khayran!</strong></p>';
    $common = [
        'show_title' => '1', 'success_icon' => '0', 'show_reference' => '0', 'show_home_button' => '1',
        'home_button_text' => 'Return to Homepage', 'pay_button_text' => 'Proceed to Payment', 'success_footer' => $jazak,
        'notify_submitter' => '0',
    ];
    if ($slug === 'donation-form') {
        $verify = 'Our Finance Team will review your submission, verify your payment, and contact you if any additional information is required.';
        $online = "Please proceed to the secure payment page to enter your payment details and complete your transaction.\n\n" . $verify;
        $type = 'Kindly specify the donation type (e.g., General Donation, Sadaqah, or Zakah)';
        $options = [
            alkitab_option('debit_card', 'Debit Card', 'moneris', $online, 'Proceed to Payment'),
            alkitab_option('credit_card', 'Credit Card', 'moneris', $online, 'Proceed to Payment'),
            alkitab_option('paypal', 'PayPal', 'moneris', $online, 'Proceed to Payment'),
            alkitab_option('interac', 'Interac e-Transfer', 'message',
                "Please complete your donation via Interac e-Transfer using your online or mobile banking service.\n\nRecipient Email: info@alkitabacademy.com\n\nWhen submitting your e-Transfer, please specify the donation type (e.g., General Donation, Sadaqah, or Zakah) in the message field to ensure your payment is correctly allocated.\n\n" . $verify),
            alkitab_option('pad', 'Pre-Authorized Debit', 'message',
                "To establish a Pre-Authorized Debit (PAD) arrangement for your donation, please contact our Finance Team by phone or text at +1 (647) 404-6622 or by email at info@alkitabacademy.com. We will provide the necessary guidelines for securely submitting your banking information and completing the required authorization.\n\nFor your privacy and security, please do not disclose your banking information via email or text message."),
            alkitab_option('cheque', 'Cheque or Bank Draft', 'message',
                "Please make your cheque or bank draft payable to Al Kitab Academy Inc. " . $type . " on the memo line to ensure your donation is correctly allocated.\n\nOur Finance Team will review your submission and contact you to coordinate the pickup of your cheque or bank draft.\n\nAlternatively, you may mail your cheque or bank draft to the following address:\n" . alkitab_address()),
            alkitab_option('cash', 'Cash', 'message',
                "Our Finance Team will review your submission and contact you to coordinate the pickup of your cash donation.\n\nAlternatively, you may deliver your cash donation in person to the following address:\n" . alkitab_address()),
        ];
        $tree = alkitab_contact_fields('Contributor Information');
        $tree[] = ['type' => 'heading', 'label' => 'Contribution Details', 'name' => 'contribution_details', 'width' => 100, 'config' => ['heading_level' => 'h3']];
        $tree[] = ['type' => 'number', 'label' => 'Contribution Amount', 'name' => 'contribution_amount', 'width' => 50, 'config' => ['required' => true, 'min' => '1', 'step' => '0.01', 'placeholder' => '0.00']];
        $tree[] = ['type' => 'select', 'label' => 'Contribution Type', 'name' => 'contribution_type', 'width' => 50, 'config' => ['required' => true, 'placeholder' => 'Select'], 'options' => opts(['General Donation', 'Sadaqah', 'Zakah'])];
        $tree[] = ['type' => 'select', 'label' => 'Contribution Frequency', 'name' => 'contribution_frequency', 'width' => 50, 'config' => ['required' => true, 'placeholder' => 'Select'], 'options' => opts(['One-Time', 'Monthly', 'Yearly'])];
        $tree[] = ['type' => 'payment', 'label' => 'Preferred Payment Method', 'name' => 'payment_method', 'width' => 50, 'config' => ['display' => 'select', 'placeholder' => 'Select', 'show_total' => false]];
        $tree[] = ['type' => 'heading', 'label' => 'Additional Information', 'name' => 'additional_information_heading', 'width' => 100, 'config' => ['heading_level' => 'h3']];
        $tree[] = ['type' => 'textarea', 'label' => 'Additional Information', 'name' => 'additional_information', 'width' => 100, 'config' => ['hide_label' => true, 'rows' => '6', 'placeholder' => 'Message or Special Instructions (Optional)']];
        return ['Donation Form',
            '<p><strong>Thank you for your generous support.</strong></p><p>May Allāh accept your contribution, bless your sustenance, reward you abundantly, and grant you His pleasure.</p>',
            $common + [
                'submit_text'     => 'Submit',
                'success_message' => '<h3>Thank you for your generous support.</h3><p>May Allāh accept your contribution, bless your sustenance, reward you abundantly, and grant you His pleasure.</p>',
                'payment'         => array_merge(payment_form_defaults(), ['enabled' => '1', 'currency' => 'CAD', 'amount_source' => 'field', 'amount_field' => 'contribution_amount', 'min_amount' => '1', 'options' => $options, 'title' => 'Payment', 'item_name' => 'Donation - Al Kitab Academy']),
            ],
            $tree];
    }
    // pledge
    $received = 'Your pledge has been successfully received. Our team will review your submission and contact you regarding the next steps and any additional documentation required to complete the process.';
    $options = [];
    foreach (['debit_card' => 'Debit Card', 'credit_card' => 'Credit Card', 'paypal' => 'PayPal', 'interac' => 'Interac e-Transfer', 'pad' => 'Pre-Authorized Debit',
        'cheque' => 'Cheque or Bank Draft', 'cash' => 'Cash', 'bank_deposit' => 'Direct Bank Deposit', 'tbd' => 'To Be Determined'] as $k => $l) {
        $options[] = alkitab_option($k, $l, 'message', $received);
    }
    $tree = alkitab_contact_fields('Pledger Information');
    $tree[] = ['type' => 'heading', 'label' => 'Pledge Details', 'name' => 'pledge_details', 'width' => 100, 'config' => ['heading_level' => 'h3']];
    $tree[] = ['type' => 'number', 'label' => 'Pledge Amount', 'name' => 'pledge_amount', 'width' => 50, 'config' => ['required' => true, 'min' => '1', 'step' => '0.01', 'placeholder' => '0.00']];
    $tree[] = ['type' => 'select', 'label' => 'Pledge Type', 'name' => 'pledge_type', 'width' => 50, 'config' => ['required' => true, 'placeholder' => 'Select'], 'options' => opts(['General', 'Sadaqah', 'Zakah'])];
    $tree[] = ['type' => 'select', 'label' => 'Pledge Frequency', 'name' => 'pledge_frequency', 'width' => 50, 'config' => ['required' => true, 'placeholder' => 'Select'], 'options' => opts(['One-Time', 'Monthly', 'Yearly'])];
    $tree[] = ['type' => 'date', 'label' => 'Expected Contribution Date', 'name' => 'expected_contribution_date', 'width' => 50, 'config' => ['required' => true]];
    $tree[] = ['type' => 'payment', 'label' => 'Preferred Payment Method', 'name' => 'preferred_payment_method', 'width' => 50, 'config' => ['display' => 'select', 'placeholder' => 'Select', 'show_total' => false]];
    $tree[] = ['type' => 'heading', 'label' => 'Additional Information', 'name' => 'additional_information_heading', 'width' => 100, 'config' => ['heading_level' => 'h3', 'new_row' => true]];
    $tree[] = ['type' => 'textarea', 'label' => 'Additional Information', 'name' => 'additional_information', 'width' => 100, 'config' => ['hide_label' => true, 'rows' => '6', 'placeholder' => 'Message or Special Instructions (Optional)']];
    return ['Pledge Form',
        '<p><strong>Thank you for your noble commitment.</strong></p><p>May Allāh accept your sincere intention, bless your sustenance, enable you to fulfil your pledge, and grant you His pleasure.</p>',
        $common + [
            'submit_text'     => 'Submit',
            'success_message' => '<h3>Thank you for your noble commitment.</h3><p>May Allāh accept your sincere intention, bless your sustenance, enable you to fulfil your pledge, and grant you His pleasure.</p>',
            'payment'         => array_merge(payment_form_defaults(), ['enabled' => '1', 'currency' => 'CAD', 'amount_source' => 'field', 'amount_field' => 'pledge_amount', 'min_amount' => '1', 'options' => $options, 'title' => 'Payment', 'item_name' => 'Pledge - Al Kitab Academy']),
        ],
        $tree];
}

function seed_donation_pledge_forms()
{
    foreach (['donation-form', 'pledge-form'] as $slug) {
        if (!db_val('SELECT id FROM forms WHERE slug = ?', [$slug])) {
            list($title, $desc, $settings, $tree) = alkitab_form_definition($slug);
            $id = create_form($title, $desc, $settings, 1, $slug);
            save_form_fields($id, $tree);
        }
    }
}

/**
 * Upgrade existing Donation / Pledge forms to the reference layout.
 * Keeps the design, submit button text, notifications, custom CSS, header / footer and logo.
 */
function update_donation_pledge_forms()
{
    foreach (['donation-form', 'pledge-form'] as $slug) {
        $form = db_row('SELECT * FROM forms WHERE slug = ?', [$slug]);
        if (!$form) {
            continue;
        }
        list($title, $desc, $new, $tree) = alkitab_form_definition($slug);
        $fs = form_settings($form);
        $keep = ['submit_text', 'notify_admin', 'notify_email', 'custom_css', 'header_html', 'footer_html', 'logo', 'design', 'ticket_display', 'start_at', 'end_at', 'max_submissions', 'closed_message'];
        $settings = array_merge($fs, $new);
        foreach ($keep as $k) {
            $settings[$k] = $fs[$k];
        }
        db_exec('UPDATE forms SET title = ?, description = ?, settings = ? WHERE id = ?', [$title, $desc, json_encode($settings, JSON_UNESCAPED_UNICODE), (int) $form['id']]);
        save_form_fields($form['id'], $tree);
    }
}
