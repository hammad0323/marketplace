<?php
/**
 * Public form renderer. Every field is rendered from its database
 * configuration - nothing here is hard-coded per form.
 */

/** Inline style for per-field spacing (Space above / below in the builder). */
function fb_space_style(array $c)
{
    $st = '';
    if (isset($c['space_above']) && $c['space_above'] !== '' && is_numeric($c['space_above'])) {
        $st .= 'margin-top:' . (int) $c['space_above'] . 'px;';
    }
    if (isset($c['space_below']) && $c['space_below'] !== '' && is_numeric($c['space_below'])) {
        $st .= 'margin-bottom:' . (int) $c['space_below'] . 'px;';
    }
    return $st !== '' ? ' style="' . $st . '"' : '';
}

/** Field note with optional per-field bold / italic / colour. */
function fb_note_html(array $c)
{
    if (($c['note'] ?? '') === '') {
        return '';
    }
    $cls = 'fb-note' . (!empty($c['note_bold']) ? ' fb-note-bold' : '') . (!empty($c['note_italic']) ? ' fb-note-italic' : '');
    $style = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($c['note_color'] ?? '')) ? ' style="color:' . $c['note_color'] . '"' : '';
    return '<div class="' . $cls . '"' . $style . '>' . nl2br(e($c['note'])) . '</div>';
}

function fb_width_class($w)
{
    $w = (int) $w;
    return 'fb-w-' . (in_array($w, allowed_widths(), true) ? $w : 100);
}

/**
 * Render a field wrapper.
 * $key   input name (without [] suffix)
 * $value prefilled value (string|array)
 */
function render_field(array $f, $key, $value = null, array $ctx = [])
{
    $t = $f['type'];
    $c = $f['config'];
    $id = 'fb_' . preg_replace('/[^a-z0-9_]/i', '_', $key);
    $width = fb_width_class($f['width']);
    $classes = ['fb-col', $width, 'fb-type-' . $t];
    if (!empty($c['css_class'])) {
        $classes[] = preg_replace('/[^a-zA-Z0-9_\- ]/', '', $c['css_class']);
    }
    $condAttr = '';
    if (!empty($c['conditional']['enabled']) && !empty($c['conditional']['field'])) {
        $condAttr = ' data-cond="' . e(json_encode($c['conditional'])) . '"';
    }
    $break = !empty($c['new_row']) ? '<div class="fb-break"></div>' : '';

    if ($t === 'payment') {
        return render_payment_field($f, 'payment_method', $value, $classes, $condAttr, $break);
    }

    // Layout elements
    if ($t === 'heading') {
        $lvl = in_array($c['heading_level'] ?? 'h3', ['h2', 'h3', 'h4', 'h5'], true) ? $c['heading_level'] : 'h3';
        $hs = '';
        if (is_numeric($c['font_size'] ?? '') && (int) $c['font_size'] >= 8) {
            $hs .= 'font-size:' . (int) $c['font_size'] . 'px;';
        }
        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($c['text_color'] ?? ''))) {
            $hs .= 'color:' . $c['text_color'] . ';';
        }
        if (in_array((string) ($c['font_weight'] ?? ''), ['300', '400', '500', '600', '700', '800', '900'], true)) {
            $hs .= 'font-weight:' . $c['font_weight'] . ';';
        }
        if (in_array($c['text_align'] ?? '', ['left', 'center', 'right'], true)) {
            $hs .= 'text-align:' . $c['text_align'] . ';';
        }
        if (!empty($c['italic'])) {
            $hs .= 'font-style:italic;';
        }
        if (!empty($c['uppercase'])) {
            $hs .= 'text-transform:uppercase;';
        }
        return $break . '<div class="' . e(implode(' ', $classes)) . '" data-field="' . e($f['name']) . '"' . $condAttr . fb_space_style($c) . '><' . $lvl . ' class="fb-heading"' . ($hs !== '' ? ' style="' . $hs . '"' : '') . '>' . e(($c['content'] ?? '') !== '' ? strip_tags($c['content']) : $f['label']) . '</' . $lvl . '></div>';
    }
    if ($t === 'paragraph') {
        return $break . '<div class="' . e(implode(' ', $classes)) . '" data-field="' . e($f['name']) . '"' . $condAttr . fb_space_style($c) . '><div class="fb-paragraph">' . sanitize_html($c['content'] ?? '') . '</div></div>';
    }
    if ($t === 'divider') {
        return $break . '<div class="' . e(implode(' ', $classes)) . '"' . $condAttr . fb_space_style($c) . '><hr class="fb-divider"></div>';
    }

    if ($value === null || $value === '') {
        $value = $c['default'] ?? '';
        if (is_multi_type($t) && $value !== '' && !is_array($value)) {
            $value = array_map('trim', explode(',', $value));
        }
    } elseif (is_string($value) && is_multi_type($t) && $value !== '' && $value[0] === '[') {
        $value = json_decode($value, true) ?: [];
    }

    $required = !empty($c['required']);
    $label = $f['label'];
    $ph = $c['placeholder'] ?? '';
    $req = $required ? ' required' : '';
    $common = ' id="' . e($id) . '" name="' . e($key) . '"' . ($ph !== '' ? ' placeholder="' . e($ph) . '"' : '') . $req;
    if (!empty($c['min_length'])) {
        $common .= ' minlength="' . (int) $c['min_length'] . '"';
    }
    if (!empty($c['max_length'])) {
        $common .= ' maxlength="' . (int) $c['max_length'] . '"';
    }
    $sval = is_array($value) ? '' : (string) $value;

    if ($t === 'hidden') {
        return '<input type="hidden" name="' . e($key) . '" value="' . e($sval) . '" data-field="' . e($f['name']) . '">';
    }

    $html = $break . '<div class="' . e(implode(' ', $classes)) . '" data-field="' . e($f['name']) . '" data-key="' . e($key) . '" data-type="' . e($t) . '"' . $condAttr . (empty($ctx['compact']) ? fb_space_style($c) : '') . '>';
    if (!empty($ctx['compact']) && $label !== '') {
        $html .= '<label class="fb-label fb-compact-label" for="' . e($id) . '">' . e($label) . ($required ? ' <span class="fb-required">*</span>' : '') . '</label>';
    } elseif (empty($c['hide_label']) && $label !== '') {
        $html .= '<label class="fb-label" for="' . e($id) . '">' . e($label) . ($required ? ' <span class="fb-required">*</span>' : '') . '</label>';
    }
    $html .= '<div class="fb-control">';

    switch ($t) {
        case 'email':
            $html .= '<input type="email" class="fb-input" autocomplete="email"' . $common . ' value="' . e($sval) . '">';
            break;
        case 'phone':
            $html .= '<input type="tel" class="fb-input' . (!empty($c['intl_phone']) ? ' fb-intl-phone' : '') . '" autocomplete="tel"' . $common . ' value="' . e($sval) . '"' . (!empty($c['default_country']) ? ' data-country="' . e(strtolower($c['default_country'])) . '"' : '') . '>';
            break;
        case 'number':
            $html .= '<input type="number" class="fb-input" inputmode="numeric"' . $common . ' value="' . e($sval) . '"'
                . (($c['min'] ?? '') !== '' ? ' min="' . e($c['min']) . '"' : '')
                . (($c['max'] ?? '') !== '' ? ' max="' . e($c['max']) . '"' : '')
                . (!empty($c['step']) ? ' step="' . e($c['step']) . '"' : '') . '>';
            break;
        case 'date':
            $html .= '<input type="date" class="fb-input"' . $common . ' value="' . e($sval) . '"'
                . (!empty($c['min_date']) ? ' min="' . e($c['min_date']) . '"' : '')
                . (!empty($c['max_date']) ? ' max="' . e($c['max_date']) . '"' : '') . '>';
            break;
        case 'textarea':
            $taH = (int) ($c['height'] ?? 0);
            $html .= '<textarea class="fb-input fb-textarea" rows="' . max(2, (int) ($c['rows'] ?? 4)) . '"' . ($taH >= 40 ? ' style="height:' . $taH . 'px;min-height:' . $taH . 'px"' : '') . $common . '>' . e($sval) . '</textarea>';
            break;
        case 'richtext':
            $taH = (int) ($c['height'] ?? 0);
            $html .= '<textarea class="fb-input fb-textarea fb-richtext" rows="6"' . ($taH >= 80 ? ' data-height="' . $taH . '" style="height:' . $taH . 'px"' : '') . $common . '>' . e($sval) . '</textarea>';
            break;
        case 'file':
            $accept = implode(',', array_map(function ($x) {
                return '.' . trim($x);
            }, array_filter(explode(',', $c['file_types'] ?? 'jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,txt'))));
            if ($sval !== '') {
                $html .= '<div class="fb-file-current">Current file: <a href="' . e(url($sval)) . '" target="_blank" rel="noopener">' . e(basename($sval)) . '</a> <small>(upload a new file to replace)</small></div>';
                $common = str_replace(' required', '', $common);
            }
            $html .= '<input type="file" class="fb-input fb-file" accept="' . e($accept) . '"' . $common . '>';
            break;
        case 'select':
        case 'multiselect':
            $multi = $t === 'multiselect';
            $vals = is_array($value) ? $value : ($sval !== '' ? [$sval] : []);
            $search = !empty($c['searchable']) ? '1' : '0';
            $html .= '<select class="fb-input fb-select js-select2"' . ($multi ? ' multiple' : '') . ' id="' . e($id) . '" name="' . e($key) . ($multi ? '[]' : '') . '"' . $req
                . ' data-search="' . $search . '" data-placeholder="' . e($ph !== '' ? $ph : ($multi ? 'Select options' : 'Select')) . '">';
            if (!$multi && $ph !== '') {
                $html .= '<option value="">' . e($ph) . '</option>';
            }
            foreach (field_options($f) as $o) {
                $html .= '<option value="' . e($o['value']) . '"' . (in_array((string) $o['value'], array_map('strval', $vals), true) ? ' selected' : '') . '>' . e($o['label']) . '</option>';
            }
            $html .= '</select>';
            break;
        case 'ticket':
            $html .= '<select class="fb-input fb-select fb-ticket js-select2" id="' . e($id) . '" name="' . e($key) . '"' . $req . ' data-pool="' . ((int) ($c['pool_id'] ?? 1) ?: 1) . '" data-search="1" data-placeholder="' . e($ph !== '' ? $ph : 'Ticket Number') . '">'
                . '<option value="">' . e($ph !== '' ? $ph : 'Ticket Number') . '</option>'
                . ($sval !== '' ? '<option value="' . e($sval) . '" selected>' . e($sval) . '</option>' : '')
                . '</select>';
            break;
        case 'radio':
        case 'checkbox':
            $vals = is_array($value) ? $value : ($sval !== '' ? [$sval] : []);
            $inline = !empty($c['inline']) ? ' fb-choices-inline' : '';
            $html .= '<div class="fb-choices' . $inline . '" id="' . e($id) . '">';
            foreach (field_options($f) as $i => $o) {
                $oid = $id . '_' . $i;
                $html .= '<label class="fb-choice" for="' . e($oid) . '"><input type="' . ($t === 'radio' ? 'radio' : 'checkbox') . '" id="' . e($oid) . '" name="' . e($key) . ($t === 'checkbox' ? '[]' : '') . '" value="' . e($o['value']) . '"'
                    . (in_array((string) $o['value'], array_map('strval', $vals), true) ? ' checked' : '') . ($t === 'radio' && $required ? ' required' : '') . '><span>' . e($o['label']) . '</span></label>';
            }
            $html .= '</div>';
            break;
        default: // text, first_name, last_name, full_name
            $ac = ['first_name' => 'given-name', 'last_name' => 'family-name', 'full_name' => 'name'][$t] ?? 'off';
            $html .= '<input type="text" class="fb-input" autocomplete="' . $ac . '"' . $common . ' value="' . e($sval) . '">';
    }
    $html .= '</div>';
    $html .= fb_note_html($c);
    if (($c['help'] ?? '') !== '') {
        $html .= '<div class="fb-help">' . nl2br(e($c['help'])) . '</div>';
    }
    $html .= '<div class="fb-error" role="alert"></div></div>';
    return $html;
}

/** Is this repeater using the compact "one header row + rows of fields" layout? */
function repeater_compact(array $rep)
{
    return ($rep['config']['layout'] ?? 'cards') === 'table';
}

/** CSS grid columns for compact rows: field widths are used as relative column sizes. */
function repeater_grid_columns(array $rep)
{
    $cols = [];
    foreach ($rep['children'] as $ch) {
        if (is_layout_type($ch['type']) || $ch['type'] === 'hidden') {
            continue;
        }
        $cols[] = 'minmax(0, ' . max(10, (int) $ch['width']) . 'fr)';
    }
    if (!empty($rep['config']['allow_add_remove'])) {
        $cols[] = '40px';
    }
    return implode(' ', $cols ?: ['1fr']);
}

/** Header row (column labels, shown once) for compact repeaters. */
function render_repeater_header(array $rep)
{
    $html = '<div class="fb-rep-header" style="grid-template-columns:' . e(repeater_grid_columns($rep)) . '" aria-hidden="true">';
    foreach ($rep['children'] as $ch) {
        if (is_layout_type($ch['type']) || $ch['type'] === 'hidden') {
            continue;
        }
        $html .= '<div class="fb-label">' . e($ch['label']) . (!empty($ch['config']['required']) ? ' <span class="fb-required">*</span>' : '') . '</div>';
    }
    if (!empty($rep['config']['allow_add_remove'])) {
        $html .= '<div></div>';
    }
    return $html . '</div>';
}

/** One repeated group (index can be "__IDX__" for the JS template). */
function render_repeater_group(array $rep, $index, array $values = [])
{
    $c = $rep['config'];
    if (repeater_compact($rep)) {
        $html = '<div class="fb-group fb-group-compact" data-index="' . e($index) . '" style="grid-template-columns:' . e(repeater_grid_columns($rep)) . '">';
        foreach ($rep['children'] as $ch) {
            if (is_layout_type($ch['type'])) {
                continue;
            }
            $key = 'c__' . $rep['name'] . '__' . $index . '__' . $ch['name'];
            $html .= render_field(array_merge($ch, ['config' => array_merge($ch['config'], ['new_row' => false])]), $key, $values[$ch['name']] ?? null, ['compact' => true]);
        }
        // header used on phones: "Ticket Detail 1" + the remove (x) button, side by side
        $hd = ($c['group_heading'] ?? '') !== '' ? $c['group_heading'] : 'Group {n}';
        $title = '<span class="fb-group-title fb-compact-title" data-heading="' . e($hd) . '">' . e(str_replace('{n}', is_int($index) ? (string) ($index + 1) : '__NUM__', $hd)) . '</span>';
        if (empty($c['allow_add_remove'])) {
            $html .= '<div class="fb-compact-head-only">' . $title . '</div>';
        }
        if (!empty($c['allow_add_remove'])) {
            $html .= '<div class="fb-compact-remove">' . $title . '<button type="button" class="fb-btn-remove fb-btn-remove-x" aria-label="' . e(($c['remove_button_text'] ?? '') !== '' ? $c['remove_button_text'] : 'Remove') . '" title="' . e(($c['remove_button_text'] ?? '') !== '' ? $c['remove_button_text'] : 'Remove') . '">&times;</button></div>';
        }
        return $html . '</div>';
    }
    $n = is_int($index) ? $index + 1 : '__NUM__';
    $heading = str_replace('{n}', (string) $n, ($c['group_heading'] ?? '') !== '' ? $c['group_heading'] : 'Group {n}');
    $allowRemove = !empty($c['allow_add_remove']);
    $html = '<div class="fb-group" data-index="' . e($index) . '">';
    $html .= '<div class="fb-group-head"><h4 class="fb-group-title" data-heading="' . e(($c['group_heading'] ?? '') !== '' ? $c['group_heading'] : 'Group {n}') . '">' . e($heading) . '</h4>';
    if ($allowRemove) {
        $html .= '<button type="button" class="fb-btn-remove" aria-label="Remove">' . e(($c['remove_button_text'] ?? '') !== '' ? $c['remove_button_text'] : 'Remove') . '</button>';
    }
    $html .= '</div>';
    if (($c['group_description'] ?? '') !== '') {
        $html .= '<div class="fb-group-desc">' . sanitize_html($c['group_description']) . '</div>';
    }
    $html .= '<div class="fb-row fb-group-row">';
    foreach ($rep['children'] as $ch) {
        $key = 'c__' . $rep['name'] . '__' . $index . '__' . $ch['name'];
        $html .= render_field($ch, $key, $values[$ch['name']] ?? null);
    }
    $html .= '</div></div>';
    return $html;
}

/** Number input / control part of a repeater. */
function render_repeater_control(array $f, $count)
{
    $c = $f['config'];
    $mode = $c['rep_mode'] ?? 'number';
    $min = max(0, (int) ($c['min_groups'] ?? 0));
    $max = min(FB_MAX_GROUPS_HARD, max($min, (int) ($c['max_groups'] ?? 10) ?: 10));
    $key = 'c__' . $f['name'] . '__count';
    $id = 'fb_' . $key;
    $condAttr = (!empty($c['conditional']['enabled']) && !empty($c['conditional']['field'])) ? ' data-cond="' . e(json_encode($c['conditional'])) . '"' : '';
    $break = !empty($c['new_row']) ? '<div class="fb-break"></div>' : '';
    if ($mode === 'button') {
        return '<input type="hidden" class="fb-rep-count" id="' . e($id) . '" name="' . e($key) . '" value="' . (int) $count . '" data-rep="' . e($f['name']) . '" data-min="' . $min . '" data-max="' . $max . '">';
    }
    $label = ($c['number_label'] ?? '') !== '' ? $c['number_label'] : $f['label'];
    $req = !empty($c['required']);
    $html = $break . '<div class="fb-col ' . fb_width_class($f['width']) . ' fb-type-repeater-count' . (!empty($c['css_class']) ? ' ' . e($c['css_class']) : '') . '" data-field="' . e($f['name']) . '" data-key="' . e($key) . '" data-type="repeater"' . $condAttr . '>';
    $html .= '<label class="fb-label" for="' . e($id) . '">' . e($label) . ($req ? ' <span class="fb-required">*</span>' : '') . '</label>';
    $html .= '<div class="fb-control"><input type="number" inputmode="numeric" class="fb-input fb-rep-count" id="' . e($id) . '" name="' . e($key) . '" value="' . (int) $count . '" min="' . $min . '" max="' . $max . '" step="1"' . ($req ? ' required' : '')
        . ' data-rep="' . e($f['name']) . '" data-min="' . $min . '" data-max="' . $max . '"' . (($c['placeholder'] ?? '') !== '' ? ' placeholder="' . e($c['placeholder']) . '"' : '') . '></div>';
    $html .= fb_note_html($c);
    if (($c['help'] ?? '') !== '') {
        $html .= '<div class="fb-help">' . nl2br(e($c['help'])) . '</div>';
    } else {
        $html .= '<div class="fb-help">Minimum ' . $min . ', maximum ' . $max . '.</div>';
    }
    return $html . '<div class="fb-error" role="alert"></div></div>';
}

/** Groups container + template for a repeater. */
function render_repeater_groups(array $f, $count, array $childValues = [])
{
    $c = $f['config'];
    $condAttr = (!empty($c['conditional']['enabled']) && !empty($c['conditional']['field'])) ? ' data-cond="' . e(json_encode($c['conditional'])) . '"' : '';
    $mode = $c['rep_mode'] ?? 'number';
    $allowAdd = !empty($c['allow_add_remove']) || $mode === 'button';
    $dz = ($GLOBALS['FB_FS']['design'] ?? []);
    $boxCls = (($dz['members_full_width'] ?? '1') === '1' ? ' fb-members-edge' : ' fb-members-inset');
    $btnOutside = ($dz['add_button_position'] ?? 'outside') !== 'inside';
    $html = '<div class="fb-col fb-w-100 fb-repeater' . ($btnOutside ? ' fb-add-outside' : ' fb-add-inside') . (repeater_compact($f) ? ' fb-repeater-compact' : '') . (!$count ? ' fb-rep-empty' : '') . '" data-rep-groups="' . e($f['name']) . '" data-field="' . e($f['name']) . '__groups"' . $condAttr . ' data-confirm="' . (!isset($c['confirm_remove']) || $c['confirm_remove'] ? '1' : '0') . '"' . fb_space_style($c) . '>';
    // coloured members box (rows); the add button sits inside or below it
    $html .= '<div class="fb-members-box' . $boxCls . '">';
    if (($c['repeater_title'] ?? '') !== '') {
        $html .= '<h3 class="fb-rep-title">' . e($c['repeater_title']) . '</h3>';
    }
    $compact = repeater_compact($f);
    if ($compact) {
        $html .= render_repeater_header($f);
    }
    $html .= '<div class="fb-rep-groups' . ($compact ? ' fb-rep-compact' : '') . '">';
    for ($i = 0; $i < $count; $i++) {
        $html .= render_repeater_group($f, $i, $childValues[$i] ?? []);
    }
    $html .= '</div>';
    if ($btnOutside) {
        $html .= '</div>'; // close members box before the button
    }
    if ($allowAdd) {
        $html .= '<button type="button" class="fb-btn-add">' . e(($c['add_button_text'] ?? '') !== '' ? $c['add_button_text'] : 'Add Additional Members') . '</button>';
    }
    if (!$btnOutside) {
        $html .= '</div>'; // close members box after the button
    }
    if ($mode === 'button') {
        $html .= '<div class="fb-error fb-rep-error" data-key="c__' . e($f['name']) . '__count" role="alert"></div>';
    }
    $html .= '<template class="fb-rep-template">' . render_repeater_group($f, '__IDX__') . '</template>';
    return $html . '</div>';
}

/**
 * Render all fields of a form.
 * $existing: submission_existing_map() output when editing.
 */
function render_form_fields(array $tree, $existing = null)
{
    $html = '<div class="fb-row fb-main-row">';
    $endGroups = '';
    foreach ($tree as $f) {
        if ($f['type'] === 'repeater') {
            $c = $f['config'];
            $min = max(0, (int) ($c['min_groups'] ?? 0));
            $max = min(FB_MAX_GROUPS_HARD, max($min, (int) ($c['max_groups'] ?? 10) ?: 10));
            if ($existing !== null) {
                $childValues = $existing['children'][$f['name']] ?? [];
                $count = count($childValues);
            } else {
                $childValues = [];
                $count = ($c['default_groups'] ?? '') !== '' ? (int) $c['default_groups'] : $min;
            }
            $count = max(0, min($count, $max));
            $html .= render_repeater_control($f, $count);
            $groups = render_repeater_groups($f, $count, $childValues);
            if (($c['position'] ?? 'inline') === 'end') {
                $endGroups .= $groups;
            } else {
                $html .= $groups;
            }
            continue;
        }
        $key = 'f__' . $f['name'];
        $html .= render_field($f, $key, $existing['values'][$f['name']] ?? null);
    }
    return $html . $endGroups . '</div>';
}

/** Does the tree use a given field type (incl. inside repeaters)? */
function tree_has_type(array $tree, $type)
{
    foreach (flatten_fields($tree) as $f) {
        if ($f['type'] === $type) {
            return true;
        }
    }
    return false;
}

/** CSS custom properties for a form's design settings. */
function form_design_css(array $fs, $scope = '.fb-form')
{
    $d = $fs['design'];
    $clr = function ($v, $def) {
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $v) ? $v : $def;
    };
    $num = function ($v, $def) {
        return is_numeric($v) ? (float) $v : $def;
    };
    $font = preg_replace('/[^a-zA-Z0-9 ,\'"\-]/', '', $d['font_family'] ?? 'Helvetica, Arial, sans-serif');
    $btnFont = preg_replace('/[^a-zA-Z0-9 ,\'"\-]/', '', $d['button_font_family'] ?? '');
    $weight = function ($v, $def) {
        return in_array((string) $v, ['300', '400', '500', '600', '700', '800', '900'], true) ? (string) $v : $def;
    };
    $css = $scope . '{'
        . '--fb-primary:' . $clr($d['primary'], '#011E5B') . ';'
        . '--fb-primary-hover:' . $clr($d['primary_hover'], '#00143f') . ';'
        . '--fb-btn-text:' . $clr($d['button_text'], '#ffffff') . ';'
        . '--fb-text:' . $clr($d['text_color'], '#1a1a1a') . ';'
        . '--fb-label:' . $clr($d['label_color'], '#1a1a1a') . ';'
        . '--fb-border:' . $clr($d['border_color'], '#d5d5d5') . ';'
        . '--fb-note:' . $clr($d['note_color'], '#e53935') . ';'
        . '--fb-required:' . $clr($d['required_color'], '#e53935') . ';'
        . '--fb-form-bg:' . $clr($d['form_bg'], '#ffffff') . ';'
        . '--fb-radius:' . $num($d['border_radius'], 15) . 'px;'
        . '--fb-font-size:' . $num($d['font_size'], 16) . 'px;'
        . '--fb-padding:' . $num($d['form_padding'], 30) . 'px;'
        . '--fb-max-width:' . $num($d['form_width'], 1000) . 'px;'
        . '--fb-row-gap:' . $num($d['field_spacing'], 20) . 'px;'
        . '--fb-gap:' . $num($d['column_gap'] ?? 20, 20) . 'px;'
        . '--fb-field-h:' . $num($d['field_height'] ?? 52, 52) . 'px;'
        . '--fb-field-px:' . $num($d['field_padding_x'] ?? 22, 22) . 'px;'
        . '--fb-label-fs:' . $num($d['label_font_size'] ?? 16, 16) . 'px;'
        . '--fb-heading:' . $clr($d['heading_color'] ?? '', '#011E5B') . ';'
        . '--fb-heading-fs:' . $num($d['heading_size'] ?? 24, 24) . 'px;'
        . '--fb-heading-weight:' . $weight($d['heading_weight'] ?? '700', '700') . ';'
        . '--fb-heading-style:' . (($d['heading_style'] ?? 'normal') === 'italic' ? 'italic' : 'normal') . ';'
        . '--fb-heading-transform:' . (($d['heading_transform'] ?? 'none') === 'uppercase' ? 'uppercase' : 'none') . ';'
        . '--fb-heading-align:' . (in_array($d['heading_align'] ?? 'left', ['left', 'center', 'right'], true) ? $d['heading_align'] : 'left') . ';'
        . '--fb-title-color:' . $clr($d['title_color'] ?? '', '#1a1a1a') . ';'
        . '--fb-title-fs:' . $num($d['title_size'] ?? 28, 28) . 'px;'
        . '--fb-title-weight:' . $weight($d['title_weight'] ?? '700', '700') . ';'
        . '--fb-title-align:' . (in_array($d['title_align'] ?? 'left', ['left', 'center', 'right'], true) ? $d['title_align'] : 'left') . ';'
        . '--fb-success-heading:' . $clr($d['success_heading_color'] ?? '', $clr($d['heading_color'] ?? '', '#011E5B')) . ';'
        . '--fb-success-heading-fs:' . $num($d['success_heading_size'] ?? 23, 23) . 'px;'
        . '--fb-success-heading-weight:' . $weight($d['success_heading_weight'] ?? '700', '700') . ';'
        . '--fb-success-border:' . (($d['success_border'] ?? '0') === '1' ? '1px solid ' . $clr($d['border_color'] ?? '', '#d5d5d5') : '0') . ';'
        . '--fb-success-pad:' . $num($d['success_padding'] ?? 30, 30) . 'px;'
        . '--fb-success-fs:' . $num($d['success_text_size'] ?? 16, 16) . 'px;'
        . '--fb-success-weight:' . $weight($d['success_text_weight'] ?? '400', '400') . ';'
        . '--fb-success-color:' . $clr($d['success_text_color'] ?? '', '#1a1a1a') . ';'
        . '--fb-success-lh:' . max(1, min(3, $num($d['success_line_height'] ?? 1.5, 1.5))) . ';'
        . '--fb-success-gap:' . $num($d['success_para_gap'] ?? 10, 10) . 'px;'
        . '--fb-success-footer-fs:' . $num($d['success_footer_size'] ?? 18, 18) . 'px;'
        . '--fb-success-footer-weight:' . $weight($d['success_footer_weight'] ?? '700', '700') . ';'
        . '--fb-success-footer-color:' . $clr($d['success_footer_color'] ?? '', $clr($d['success_heading_color'] ?? '', $clr($d['heading_color'] ?? '', '#011E5B'))) . ';'
        . '--fb-btn-h:' . $num($d['button_height'] ?? 66, 66) . 'px;'
        . '--fb-btn-w:' . max(10, min(100, $num($d['button_width'] ?? 100, 100))) . '%;'
        . '--fb-btn-fs:' . $num($d['button_font_size'] ?? 18, 18) . 'px;'
        . '--fb-btn-radius:' . $num($d['button_radius'] ?? 15, 15) . 'px;'
        . '--fb-btn-weight:' . (in_array((string) ($d['button_weight'] ?? '600'), ['400', '500', '600', '700', '800'], true) ? $d['button_weight'] : '600') . ';'
        . '--fb-btn-align:' . (in_array($d['button_align'] ?? 'center', ['left', 'center', 'right'], true) ? ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'][$d['button_align'] ?? 'center'] : 'center') . ';'
        . '--fb-btn-transform:' . (($d['button_uppercase'] ?? '0') === '1' ? 'uppercase' : 'none') . ';'
        . '--fb-add-h:' . $num($d['add_button_height'] ?? 56, 56) . 'px;'
        . '--fb-add-w:' . max(0, min(100, $num($d['add_button_width'] ?? 28, 28))) . '%;'
        . '--fb-add-fs:' . $num($d['add_button_font_size'] ?? 13, 13) . 'px;'
        . '--fb-add-weight:' . $weight($d['add_button_weight'] ?? '700', '700') . ';'
        . '--fb-add-ls:' . $num($d['add_button_letter_spacing'] ?? 3, 3) . 'px;'
        . '--fb-add-transform:' . (($d['add_button_uppercase'] ?? '1') === '1' ? 'uppercase' : 'none') . ';'
        . '--fb-add-radius:' . $num($d['add_button_radius'] ?? 12, 12) . 'px;'
        . '--fb-add-mt:' . $num($d['add_button_margin_top'] ?? 16, 16) . 'px;'
        . '--fb-add-mb:' . $num($d['add_button_margin_bottom'] ?? 0, 0) . 'px;'
        . '--fb-btn-ls:' . $num($d['button_letter_spacing'] ?? 0, 0) . 'px;'
        . '--fb-btn-font:' . ($btnFont !== '' ? $btnFont : 'inherit') . ';'
        . '--fb-btn-style:' . (($d['button_font_style'] ?? 'normal') === 'italic' ? 'italic' : 'normal') . ';'
        . '--fb-submit-mt:' . $num($d['submit_margin_top'] ?? 40, 40) . 'px;'
        . '--fb-members-bg:' . $clr($d['members_bg'] ?? '', 'transparent') . ';'
        . '--fb-members-py:' . $num($d['members_padding_y'] ?? 24, 24) . 'px;'
        . '--fb-members-px:' . $num($d['members_padding_x'] ?? 30, 30) . 'px;'
        . '--fb-members-mt:' . $num($d['members_margin_top'] ?? 10, 10) . 'px;'
        . '--fb-members-mb:' . $num($d['members_margin_bottom'] ?? 0, 0) . 'px;'
        . '--fb-members-radius:' . $num($d['members_radius'] ?? 0, 0) . 'px;'
        . '--fb-member-pad:' . $num($d['member_card_padding'] ?? 16, 16) . 'px;'
        . '--fb-members-gap:' . $num($d['members_row_gap'] ?? 18, 18) . 'px;'
        . '--fb-input-bg:' . $clr($d['input_bg'] ?? '', '#ffffff') . ';'
        . '--fb-input-text:' . $clr($d['input_text_color'] ?? '', '#1a1a1a') . ';'
        . '--fb-placeholder:' . $clr($d['placeholder_color'] ?? '', '#9a9a9a') . ';'
        . '--fb-focus:' . $clr($d['focus_color'] ?? '', $clr($d['primary'] ?? '', '#011E5B')) . ';'
        . '--fb-input-bw:' . max(0, min(6, $num($d['input_border_width'] ?? 1, 1))) . 'px;'
        . '--fb-members-input-bg:' . $clr($d['members_input_bg'] ?? '', $clr($d['input_bg'] ?? '', '#ffffff')) . ';'
        . '--fb-textarea-h:' . $num($d['textarea_height'] ?? 120, 120) . 'px;'
        . '--fb-note-fs:' . $num($d['note_size'] ?? 17, 17) . 'px;'
        . '--fb-note-weight:' . $weight($d['note_weight'] ?? '400', '400') . ';'
        . '--fb-note-style:' . (($d['note_style'] ?? 'normal') === 'italic' ? 'italic' : 'normal') . ';'
        . '--fb-note-mt:' . $num($d['note_margin_top'] ?? 14, 14) . 'px;'
        . '--fb-font:' . $font . ';'
        . '}';
    return $css;
}

/** Is a form accepting submissions right now? Returns [bool, message]. */
function form_is_open(array $form, array $fs)
{
    $msg = $fs['closed_message'] ?: 'This form is currently not accepting submissions.';
    if ($form['status'] !== 'active') {
        return [false, $msg];
    }
    $now = date('Y-m-d H:i:s');
    if (!empty($fs['start_at']) && $now < date('Y-m-d H:i:s', strtotime($fs['start_at']))) {
        return [false, 'This form opens on ' . fmt_date($fs['start_at']) . '.'];
    }
    if (!empty($fs['end_at']) && $now > date('Y-m-d H:i:s', strtotime($fs['end_at']))) {
        return [false, $msg];
    }
    if ((int) $fs['max_submissions'] > 0) {
        $count = (int) db_val('SELECT COUNT(*) FROM form_submissions WHERE form_id = ?', [(int) $form['id']]);
        if ($count >= (int) $fs['max_submissions']) {
            return [false, $msg];
        }
    }
    return [true, ''];
}

function payment_icon($action)
{
    $svg = [
        'stripe'   => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>',
        'moneris'  => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>',
        'paypal'   => '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M7.1 21H3.6L6.4 3h7.1c3.4 0 5.4 1.7 4.8 5-.6 3.6-3 5.3-6.6 5.3H9.4L8.3 21z" opacity=".55"/><path d="M9.6 21H6.8l.4-2.6h.1l1-6.2h2.5c3.6 0 6-1.7 6.6-5.3.1-.4.1-.8.1-1.1 1.6.8 2.3 2.4 1.9 4.6-.6 3.6-3 5.3-6.6 5.3h-2.3z"/></svg>',
        'message'  => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9v6M18 9v6"/></svg>',
        'redirect' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>',
    ];
    return $svg[$action] ?? $svg['message'];
}

/** Hints shown under the payment selector for the selected option. */
function render_payment_hints(array $options)
{
    $html = '';
    foreach ($options as $o) {
        // only the admin's own "Hint" text is shown on the form; the description is for the confirmation screen only
        $hint = trim((string) $o['hint']);
        if ($hint !== '') {
            $html .= '<div class="fb-pay-hint" data-for="' . e($o['key']) . '">' . nl2br(e($hint)) . '</div>';
        }
    }
    return $html;
}

/** Payment Method field placed anywhere by the builder (dropdown or cards). */
function render_payment_field(array $f, $key, $value, array $classes, $condAttr, $break)
{
    $fs = $GLOBALS['FB_FS'] ?? null;
    $options = $fs ? payment_enabled_options($fs) : [];
    if (!$options) {
        return '';
    }
    $c = $f['config'];
    $display = ($c['display'] ?? 'select') === 'cards' ? 'cards' : 'select';
    $ph = ($c['placeholder'] ?? '') !== '' ? $c['placeholder'] : 'Select';
    $sel = '';
    foreach ($options as $o) {
        if ($o['label'] === $value || $o['key'] === $value) {
            $sel = $o['key'];
        }
    }
    $classes[] = 'fb-payment-field';
    $html = $break . '<div class="' . e(implode(' ', $classes)) . '" data-field="' . e($f['name']) . '" data-key="payment_method" data-type="' . ($display === 'cards' ? 'radio' : 'select') . '"' . $condAttr . '>';
    if (empty($c['hide_label']) && $f['label'] !== '') {
        $html .= '<label class="fb-label" for="fb_payment_method">' . e($f['label']) . ' <span class="fb-required">*</span></label>';
    }
    $html .= '<div class="fb-control">';
    if ($display === 'cards') {
        $html .= '<div class="fb-pay-methods">';
        foreach ($options as $o) {
            $html .= '<label class="fb-pay-method"><input type="radio" name="payment_method" value="' . e($o['key']) . '" required' . ($sel === $o['key'] || count($options) === 1 ? ' checked' : '') . '>'
                . '<span class="fb-pay-card"><span class="fb-pay-icon">' . payment_icon($o['action']) . '</span><span class="fb-pay-name">' . e($o['label']) . '</span></span></label>';
        }
        $html .= '</div>';
    } else {
        $html .= '<select class="fb-input fb-select js-select2 fb-pay-select" id="fb_payment_method" name="payment_method" required data-search="0" data-placeholder="' . e($ph) . '"><option value="">' . e($ph) . '</option>';
        foreach ($options as $o) {
            $html .= '<option value="' . e($o['key']) . '"' . ($sel === $o['key'] ? ' selected' : '') . '>' . e($o['label']) . '</option>';
        }
        $html .= '</select>';
    }
    $html .= '</div>';
    if (!isset($c['show_total']) || $c['show_total']) {
        $html .= '<div class="fb-pay-inline-total">Total: <strong class="fb-pay-total"></strong> <small class="fb-pay-breakdown"></small></div>';
    }
    $html .= fb_note_html($c);
    $html .= render_payment_hints($options);
    return $html . '<div class="fb-error" role="alert"></div></div>';
}

/** Stand-alone payment section (used when the form has no Payment Method field). */
function render_payment_block(array $fs, array $tree = [])
{
    if ($tree && tree_has_type($tree, 'payment')) {
        return '';
    }
    $options = payment_enabled_options($fs);
    if (!$options) {
        return '';
    }
    $p = $fs['payment'];
    $html = '<div class="fb-col fb-w-100 fb-payment" data-key="payment_method" data-type="radio" data-field="payment_method">';
    $html .= '<h3 class="fb-pay-title">' . e($p['title'] ?: 'Payment') . '</h3>';
    if (trim(strip_tags($p['description'])) !== '') {
        $html .= '<div class="fb-pay-desc">' . sanitize_html($p['description']) . '</div>';
    }
    $html .= '<div class="fb-pay-summary"><span>Total amount</span><strong class="fb-pay-total">' . e(money($p['base_amount'], $p['currency'])) . '</strong><small class="fb-pay-breakdown"></small></div>';
    $html .= '<label class="fb-label">Payment method <span class="fb-required">*</span></label><div class="fb-pay-methods">';
    foreach ($options as $o) {
        $html .= '<label class="fb-pay-method"><input type="radio" name="payment_method" value="' . e($o['key']) . '" required' . (count($options) === 1 ? ' checked' : '') . '>'
            . '<span class="fb-pay-card"><span class="fb-pay-icon">' . payment_icon($o['action']) . '</span><span class="fb-pay-name">' . e($o['label']) . '</span></span></label>';
    }
    $html .= '</div>' . render_payment_hints($options);
    return $html . '<div class="fb-error" role="alert"></div></div>';
}

/**
 * The confirmation shown after submit: success message + chosen payment method's description
 * + closing text + buttons. Used by submit.php and by the admin "Preview confirmation".
 */
function render_confirmation_html(array $fs, array $pay, $uid)
{
    $uidSafe = e($uid);
    $html = str_replace('{submission_id}', $uidSafe, sanitize_html($fs['success_message']));
    if (!empty($pay['payment_description'])) {
        $html .= '<div class="fb-success-desc">' . $pay['payment_description'] . '</div>';
    }
    if (!empty($pay['payment_error'])) {
        $html .= '<div class="fb-form-message fb-show">' . e($pay['payment_error']) . '</div>';
    }
    if (trim(strip_tags($fs['success_footer'])) !== '') {
        $html .= '<div class="fb-success-footer">' . str_replace('{submission_id}', $uidSafe, sanitize_html($fs['success_footer'])) . '</div>';
    }
    if ($fs['show_reference'] === '1') {
        $html .= '<div class="fb-success-id">Reference: <strong>' . $uidSafe . '</strong></div>';
    }
    // buttons, side by side: [payment or "register again"] [return to homepage]
    $buttons = [];
    if (!empty($pay['payment_url'])) {
        $btn = ($pay['button_text'] ?? '') !== '' ? $pay['button_text'] : ($fs['pay_button_text'] ?: 'Proceed to Payment');
        $buttons[] = '<a class="fb-btn-submit fb-success-btn" href="' . e($pay['payment_url']) . '" target="_top" rel="noopener">' . e($btn) . '</a>';
    } else {
        if ($fs['show_again_button'] === '1') {
            $buttons[] = '<a class="fb-btn-submit fb-success-btn" href="#" data-fb-again>' . e($fs['again_button_text'] ?: 'Submit Another Response') . '</a>';
        }
        if ($fs['show_home_button'] === '1') {
            $home = filter_var($fs['home_url'], FILTER_VALIDATE_URL) ? $fs['home_url'] : preg_replace('#^(https?://[^/]+).*$#', '$1/', BASE_URL);
            $btn = ($pay['button_text'] ?? '') !== '' ? $pay['button_text'] : ($fs['home_button_text'] ?: 'Return to Homepage');
            $buttons[] = '<a class="fb-btn-submit fb-success-btn' . ($buttons ? ' fb-btn-outline' : '') . '" href="' . e($home) . '" target="_top"><span>' . e($btn) . '</span></a>';
        }
    }
    if ($buttons) {
        $html .= '<div class="fb-success-actions' . (count($buttons) > 1 ? ' fb-actions-row' : '') . '">' . implode('', $buttons) . '</div>';
    }
    return $html;
}

/** Check-mark icon above the confirmation (same markup as form.js builds after submit). */
function render_confirmation_icon(array $fs)
{
    if ($fs['success_icon'] !== '1') {
        return '';
    }
    $outline = $fs['success_icon_style'] === 'outline';
    $color = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $fs['success_icon_color']) ? ' style="--fb-icon:' . $fs['success_icon_color'] . '"' : '';
    return '<div class="fb-success-icon' . ($outline ? ' fb-icon-outline' : '') . '"' . $color . '>'
        . ($outline ? '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>' : '&#10003;') . '</div>';
}
