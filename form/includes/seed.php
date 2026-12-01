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
                'note' => 'If you do not have a ticket yet, kindly contact us to purchase one before completing this form.']];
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
    if ((int) db_val('SELECT COUNT(*) FROM ticket_numbers') === 0) {
        tickets_generate(1, 700);
    }
    set_setting('prebuilt_seeded', '1');
}
