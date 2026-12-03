<?php
/**
 * Field type registry + loading / saving the database-driven field tree.
 */

function field_types()
{
    return [
        'text'        => ['label' => 'Single Line Text', 'icon' => 'bi-input-cursor-text', 'group' => 'Basic'],
        'first_name'  => ['label' => 'First Name',       'icon' => 'bi-person',            'group' => 'Basic'],
        'last_name'   => ['label' => 'Last Name',        'icon' => 'bi-person-badge',      'group' => 'Basic'],
        'full_name'   => ['label' => 'Full Name',        'icon' => 'bi-person-vcard',      'group' => 'Basic'],
        'email'       => ['label' => 'Email Address',    'icon' => 'bi-envelope',          'group' => 'Basic'],
        'phone'       => ['label' => 'Phone Number',     'icon' => 'bi-telephone',         'group' => 'Basic'],
        'number'      => ['label' => 'Number',           'icon' => 'bi-123',               'group' => 'Basic'],
        'textarea'    => ['label' => 'Textarea',         'icon' => 'bi-textarea-t',        'group' => 'Basic'],
        'richtext'    => ['label' => 'Rich Textarea',    'icon' => 'bi-file-richtext',     'group' => 'Basic'],
        'date'        => ['label' => 'Date Picker',      'icon' => 'bi-calendar-event',    'group' => 'Basic'],
        'select'      => ['label' => 'Dropdown',         'icon' => 'bi-menu-button-wide',  'group' => 'Choice'],
        'multiselect' => ['label' => 'Multiple Select',  'icon' => 'bi-ui-checks',         'group' => 'Choice'],
        'radio'       => ['label' => 'Radio Buttons',    'icon' => 'bi-ui-radios',         'group' => 'Choice'],
        'checkbox'    => ['label' => 'Checkboxes',       'icon' => 'bi-check2-square',     'group' => 'Choice'],
        'ticket'      => ['label' => 'Ticket Number',    'icon' => 'bi-ticket-perforated', 'group' => 'Choice'],
        'payment'     => ['label' => 'Payment Method',   'icon' => 'bi-credit-card',       'group' => 'Choice'],
        'file'        => ['label' => 'File Upload',      'icon' => 'bi-paperclip',         'group' => 'Advanced'],
        'hidden'      => ['label' => 'Hidden Field',     'icon' => 'bi-eye-slash',         'group' => 'Advanced'],
        'repeater'    => ['label' => 'Repeater Group',   'icon' => 'bi-collection',        'group' => 'Advanced'],
        'heading'     => ['label' => 'Heading',          'icon' => 'bi-type-h1',           'group' => 'Layout'],
        'paragraph'   => ['label' => 'Paragraph',        'icon' => 'bi-paragraph',         'group' => 'Layout'],
        'divider'     => ['label' => 'Divider',          'icon' => 'bi-hr',                'group' => 'Layout'],
    ];
}

function is_layout_type($t)
{
    return in_array($t, ['heading', 'paragraph', 'divider'], true);
}

function has_options_type($t)
{
    return in_array($t, ['select', 'multiselect', 'radio', 'checkbox'], true);
}

function is_multi_type($t)
{
    return in_array($t, ['multiselect', 'checkbox'], true);
}

function allowed_widths()
{
    return [25, 33, 50, 66, 75, 100];
}

/** Generated + manual options for a field: [['label'=>..,'value'=>..], ...] */
function field_options(array $f)
{
    $c = $f['config'];
    if (($c['options_source'] ?? 'manual') === 'range') {
        $start = (int) ($c['range_start'] ?? 1);
        $end = (int) ($c['range_end'] ?? 10);
        $step = max(1, (int) ($c['range_step'] ?? 1));
        $pad = (int) ($c['range_pad'] ?? 0);
        $out = [];
        if ($end - $start > 5000 * $step) {
            $end = $start + 5000 * $step;
        }
        for ($i = $start; $start <= $end ? $i <= $end : $i >= $end; $i += ($start <= $end ? $step : -$step)) {
            $v = $pad > 0 ? str_pad((string) $i, $pad, '0', STR_PAD_LEFT) : (string) $i;
            $out[] = ['label' => $v, 'value' => $v];
        }
        return $out;
    }
    return $f['options'] ?? [];
}

/**
 * Load all fields of a form as a tree. Repeater fields get ['children'].
 */
function load_form_fields($formId)
{
    $rows = db_all('SELECT * FROM form_fields WHERE form_id = ? ORDER BY sort_order, id', [(int) $formId]);
    if (!$rows) {
        return [];
    }
    $ids = array_column($rows, 'id');
    $opts = [];
    foreach (db_all('SELECT field_id, label, value FROM form_field_options WHERE field_id IN (' . db_in($ids) . ') ORDER BY sort_order, id', $ids) as $o) {
        $opts[$o['field_id']][] = ['label' => $o['label'], 'value' => $o['value']];
    }
    $byId = [];
    foreach ($rows as $r) {
        $cfg = json_decode($r['config'] ?? '', true);
        $byId[$r['id']] = [
            'id'        => (int) $r['id'],
            'parent_id' => $r['parent_id'] ? (int) $r['parent_id'] : null,
            'type'      => $r['field_type'],
            'label'     => $r['label'],
            'name'      => $r['name'],
            'width'     => (int) $r['width'],
            'config'    => is_array($cfg) ? $cfg : [],
            'options'   => $opts[$r['id']] ?? [],
            'children'  => [],
        ];
    }
    $tree = [];
    foreach ($byId as $id => $f) {
        if ($f['parent_id'] && isset($byId[$f['parent_id']])) {
            $byId[$f['parent_id']]['children'][] = &$byId[$id];
        }
    }
    foreach ($byId as $id => $f) {
        if (!$f['parent_id']) {
            $tree[] = &$byId[$id];
        }
    }
    // break references
    return json_decode(json_encode($tree), true);
}

/** Flatten tree into a list (top-level + children) */
function flatten_fields(array $tree)
{
    $out = [];
    foreach ($tree as $f) {
        $out[] = $f;
        foreach ($f['children'] ?? [] as $c) {
            $out[] = $c;
        }
    }
    return $out;
}

/** Clean a config array coming from the builder. */
function clean_field_config($type, $cfg)
{
    if (!is_array($cfg)) {
        $cfg = [];
    }
    $out = [];
    foreach ($cfg as $k => $v) {
        if (!preg_match('/^[a-z0-9_]{1,40}$/', $k)) {
            continue;
        }
        if (is_array($v)) {
            if ($k === 'conditional') {
                $out[$k] = [
                    'enabled'  => !empty($v['enabled']),
                    'action'   => ($v['action'] ?? 'show') === 'hide' ? 'hide' : 'show',
                    'field'    => keyify($v['field'] ?? ''),
                    'operator' => in_array($v['operator'] ?? '', ['is', 'is_not', 'contains', 'not_contains', 'empty', 'not_empty', 'gt', 'lt'], true) ? $v['operator'] : 'is',
                    'value'    => substr((string) ($v['value'] ?? ''), 0, 255),
                ];
            }
            continue;
        }
        if (is_bool($v)) {
            $out[$k] = $v;
            continue;
        }
        $v = (string) $v;
        if (in_array($k, ['content', 'group_description'], true)) {
            $out[$k] = sanitize_html($v);
        } else {
            $out[$k] = substr($v, 0, 2000);
        }
    }
    return $out;
}

/**
 * Save a field tree for a form (insert/update/delete), preserving IDs of
 * existing fields so existing submissions keep their references.
 * Returns map of client uid => database id.
 */
function save_form_fields($formId, array $tree)
{
    $formId = (int) $formId;
    $types = field_types();
    $existing = array_map('intval', array_column(db_all('SELECT id FROM form_fields WHERE form_id = ?', [$formId]), 'id'));
    $keep = [];
    $map = [];
    $errors = [];

    // validate names
    $check = function ($list, $scope) use (&$errors, $types) {
        $seen = [];
        foreach ($list as $f) {
            $type = $f['type'] ?? '';
            if (!isset($types[$type])) {
                $errors[] = 'Unknown field type: ' . $type;
                continue;
            }
            $name = keyify($f['name'] ?? ($f['label'] ?? $type));
            if (isset($seen[$name])) {
                $errors[] = 'Duplicate field name "' . $name . '" in ' . $scope . '. Every field needs a unique Field Name.';
            }
            $seen[$name] = true;
        }
    };
    $check($tree, 'the form');
    foreach ($tree as $f) {
        if (($f['type'] ?? '') === 'repeater') {
            $check($f['children'] ?? [], 'repeater "' . ($f['label'] ?? '') . '"');
        }
    }
    if ($errors) {
        return ['ok' => false, 'errors' => array_values(array_unique($errors))];
    }

    $upsert = function ($f, $parentId, $order) use (&$upsert, $formId, $existing, &$keep, &$map, $types) {
        $type = $f['type'];
        $name = keyify($f['name'] ?? ($f['label'] ?? $type));
        $label = substr(trim((string) ($f['label'] ?? '')), 0, 255);
        $width = (int) ($f['width'] ?? 100);
        if (!in_array($width, allowed_widths(), true)) {
            $width = 100;
        }
        $cfg = json_encode(clean_field_config($type, $f['config'] ?? []), JSON_UNESCAPED_UNICODE);
        $id = isset($f['id']) ? (int) $f['id'] : 0;
        if ($id && in_array($id, $existing, true)) {
            db_exec(
                'UPDATE form_fields SET parent_id = ?, field_type = ?, label = ?, name = ?, width = ?, sort_order = ?, config = ? WHERE id = ? AND form_id = ?',
                [$parentId, $type, $label, $name, $width, $order, $cfg, $id, $formId]
            );
        } else {
            $id = db_exec(
                'INSERT INTO form_fields (form_id, parent_id, field_type, label, name, width, sort_order, config, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [$formId, $parentId, $type, $label, $name, $width, $order, $cfg]
            );
        }
        $keep[] = $id;
        if (!empty($f['uid'])) {
            $map[$f['uid']] = $id;
        }
        db_exec('DELETE FROM form_field_options WHERE field_id = ?', [$id]);
        if (has_options_type($type) && is_array($f['options'] ?? null)) {
            $i = 0;
            foreach ($f['options'] as $o) {
                $ol = trim((string) ($o['label'] ?? ''));
                $ov = trim((string) ($o['value'] ?? ''));
                if ($ol === '' && $ov === '') {
                    continue;
                }
                db_exec('INSERT INTO form_field_options (field_id, label, value, sort_order) VALUES (?, ?, ?, ?)', [$id, substr($ol !== '' ? $ol : $ov, 0, 255), substr($ov !== '' ? $ov : $ol, 0, 255), $i++]);
            }
        }
        if ($type === 'repeater') {
            $ci = 0;
            foreach ($f['children'] ?? [] as $child) {
                if (($child['type'] ?? '') === 'repeater' || !isset($types[$child['type'] ?? ''])) {
                    continue;
                }
                $upsert($child, $id, $ci++);
            }
        }
    };

    db_begin();
    try {
        $order = 0;
        foreach ($tree as $f) {
            $upsert($f, null, $order++);
        }
        $remove = array_diff($existing, $keep);
        if ($remove) {
            $remove = array_values($remove);
            db_exec('DELETE FROM form_fields WHERE form_id = ? AND id IN (' . db_in($remove) . ')', array_merge([$formId], $remove));
        }
        db_exec('UPDATE forms SET updated_at = NOW() WHERE id = ?', [$formId]);
        db_commit();
    } catch (Throwable $e) {
        db_rollback();
        log_error('save_form_fields: ' . $e->getMessage());
        return ['ok' => false, 'errors' => ['Could not save fields: ' . $e->getMessage()]];
    }
    return ['ok' => true, 'map' => $map];
}

/** Create a new form; returns its id. */
function create_form($title, $description = '', array $settings = [], $prebuilt = 0, $slug = '')
{
    $s = form_settings_defaults();
    $s = array_merge($s, $settings);
    return db_exec(
        'INSERT INTO forms (title, slug, description, status, is_prebuilt, settings, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
        [$title, unique_slug($slug ?: $title), $description, 'active', (int) $prebuilt, json_encode($s, JSON_UNESCAPED_UNICODE)]
    );
}

/** Duplicate a form including its full field tree. */
function duplicate_form($formId)
{
    $form = get_form($formId);
    if (!$form) {
        return 0;
    }
    $newId = db_exec(
        'INSERT INTO forms (title, slug, description, status, is_prebuilt, settings, created_at) VALUES (?, ?, ?, ?, 0, ?, NOW())',
        [$form['title'] . ' (Copy)', unique_slug($form['slug'] . '-copy'), $form['description'], 'inactive', $form['settings']]
    );
    $tree = load_form_fields($formId);
    $strip = function ($list) use (&$strip) {
        foreach ($list as &$f) {
            unset($f['id'], $f['parent_id']);
            $f['children'] = $strip($f['children'] ?? []);
        }
        return $list;
    };
    save_form_fields($newId, $strip($tree));
    return $newId;
}
