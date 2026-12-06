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

function seed_donation_pledge_forms()
{
    if (!db_val("SELECT id FROM forms WHERE slug = 'donation-form'")) {
        $tree = contact_fields('Contributor Information');
        $tree[] = ['type' => 'heading', 'label' => 'Contribution Details', 'name' => 'contribution_details', 'width' => 100, 'config' => ['heading_level' => 'h3']];
        $tree[] = ['type' => 'number', 'label' => 'Contribution Amount', 'name' => 'contribution_amount', 'width' => 50, 'config' => ['required' => true, 'min' => '1', 'step' => '0.01', 'placeholder' => '0.00']];
        $tree[] = ['type' => 'select', 'label' => 'Contribution Type', 'name' => 'contribution_type', 'width' => 50, 'config' => ['placeholder' => 'Select'],
            'options' => opts(['General Donation', 'Zakat', 'Sadaqah', 'Fitrana', 'Building Fund', 'Education Fund', 'Other'])];
        $tree[] = ['type' => 'select', 'label' => 'Contribution Frequency', 'name' => 'contribution_frequency', 'width' => 50, 'config' => ['placeholder' => 'Select'],
            'options' => opts(['One-time', 'Weekly', 'Monthly', 'Quarterly', 'Yearly'])];
        $tree[] = ['type' => 'payment', 'label' => 'Payment Method', 'name' => 'payment_method', 'width' => 50, 'config' => ['display' => 'select', 'placeholder' => 'Select', 'show_total' => false]];
        $tree[] = ['type' => 'heading', 'label' => 'Additional Information', 'name' => 'additional_information_heading', 'width' => 100, 'config' => ['heading_level' => 'h3']];
        $tree[] = ['type' => 'textarea', 'label' => 'Additional Information', 'name' => 'additional_information', 'width' => 100, 'config' => ['hide_label' => true, 'rows' => '6']];
        $id = create_form('Donation Form', 'Make a contribution.', [
            'submit_text'     => 'Donate Now',
            'success_message' => '<p>Thank you for your generous contribution!</p>',
            'payment'         => array_merge(payment_form_defaults(), ['enabled' => '1', 'currency' => 'USD', 'amount_source' => 'field', 'amount_field' => 'contribution_amount', 'min_amount' => '1', 'options' => seed_payment_options(false), 'title' => 'Payment']),
        ], 1, 'donation-form');
        save_form_fields($id, $tree);
    }
    if (!db_val("SELECT id FROM forms WHERE slug = 'pledge-form'")) {
        $tree = contact_fields('Pledger Information', true);
        $tree[] = ['type' => 'heading', 'label' => 'Pledge Details', 'name' => 'pledge_details', 'width' => 100, 'config' => ['heading_level' => 'h3']];
        $tree[] = ['type' => 'number', 'label' => 'Pledge Amount', 'name' => 'pledge_amount', 'width' => 50, 'config' => ['required' => true, 'min' => '1', 'step' => '0.01', 'placeholder' => '0.00']];
        $tree[] = ['type' => 'select', 'label' => 'Pledge Type', 'name' => 'pledge_type', 'width' => 50, 'config' => ['placeholder' => 'Select'],
            'options' => opts(['General Pledge', 'Building Fund', 'Education Fund', 'Zakat', 'Sadaqah', 'Other'])];
        $tree[] = ['type' => 'select', 'label' => 'Pledge Frequency', 'name' => 'pledge_frequency', 'width' => 50, 'config' => ['placeholder' => 'Select'],
            'options' => opts(['One-time', 'Weekly', 'Monthly', 'Quarterly', 'Yearly'])];
        $tree[] = ['type' => 'date', 'label' => 'Expected Contribution Date', 'name' => 'expected_contribution_date', 'width' => 50, 'config' => ['placeholder' => 'Choose Date']];
        $tree[] = ['type' => 'payment', 'label' => 'Preferred Payment Method', 'name' => 'preferred_payment_method', 'width' => 50, 'config' => ['display' => 'select', 'placeholder' => 'Select', 'show_total' => false]];
        $tree[] = ['type' => 'heading', 'label' => 'Additional Information', 'name' => 'additional_information_heading', 'width' => 100, 'config' => ['heading_level' => 'h3', 'new_row' => true]];
        $tree[] = ['type' => 'textarea', 'label' => 'Additional Information', 'name' => 'additional_information', 'width' => 100, 'config' => ['hide_label' => true, 'rows' => '6']];
        $id = create_form('Pledge Form', 'Make a pledge.', [
            'submit_text'     => 'Submit Pledge',
            'success_message' => '<p>Thank you for your pledge! We will be in touch.</p>',
            'payment'         => array_merge(payment_form_defaults(), ['enabled' => '1', 'currency' => 'USD', 'amount_source' => 'field', 'amount_field' => 'pledge_amount', 'min_amount' => '1', 'options' => seed_payment_options(true), 'title' => 'Payment']),
        ], 1, 'pledge-form');
        save_form_fields($id, $tree);
    }
}
