/* ==========================================================
   Drag & drop form builder
   State = tree of fields; repeater fields hold "children".
   ========================================================== */
(function ($) {
    'use strict';
    var B = window.FB_BUILDER;
    var TYPES = B.types;
    var LAYOUT = ['heading', 'paragraph', 'divider'];
    var OPTION_TYPES = ['select', 'multiselect', 'radio', 'checkbox'];
    var TEXT_TYPES = ['text', 'first_name', 'last_name', 'full_name', 'email', 'phone', 'textarea', 'richtext', 'hidden'];
    var uidSeq = 0;
    var byUid = {};
    var state = { fields: [], selected: null, dirty: false };
    var sortables = [];
    var renderTimer;

    function uid() { uidSeq += 1; return 'u' + Date.now().toString(36) + uidSeq; }
    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function keyify(s) {
        s = String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        if (!s || /^[0-9]/.test(s)) { s = 'field_' + s; }
        return s.substring(0, 60);
    }

    /* ---------------- state helpers ---------------- */
    function prepare(list) {
        return (list || []).map(function (f) {
            f.uid = uid();
            f.config = (f.config && !Array.isArray(f.config)) ? f.config : {};
            f.options = f.options || [];
            f.children = prepare(f.children || []);
            return f;
        });
    }
    function indexAll() {
        byUid = {};
        (function walk(list, parent) {
            list.forEach(function (f) { byUid[f.uid] = f; f._parent = parent ? parent.uid : null; walk(f.children || [], f); });
        })(state.fields, null);
    }
    function allNames() {
        var n = {};
        Object.keys(byUid).forEach(function (k) { n[byUid[k].name] = true; });
        return n;
    }
    function uniqueName(base, except) {
        var names = allNames(), name = base, i = 2;
        if (except) { delete names[except.name]; }
        while (names[name]) { name = base + '_' + i++; }
        return name;
    }
    function markDirty() { state.dirty = true; $('#btnSave').addClass('btn-warning').removeClass('btn-primary').html('<i class="bi bi-exclamation-circle me-1"></i>Save changes'); }
    function markClean() { state.dirty = false; $('#btnSave').addClass('btn-primary').removeClass('btn-warning').html('<i class="bi bi-check2-circle me-1"></i>Save form'); }

    function newField(type) {
        var t = TYPES[type];
        var f = { uid: uid(), id: null, type: type, label: t.label, name: '', width: 100, config: { required: false }, options: [], children: [], _autoName: true };
        if (OPTION_TYPES.indexOf(type) !== -1) { f.options = [{ label: 'Option 1', value: 'Option 1' }, { label: 'Option 2', value: 'Option 2' }]; f.config.placeholder = type === 'select' ? 'Select an option' : ''; }
        if (['first_name', 'last_name', 'email', 'phone'].indexOf(type) !== -1) { f.width = 50; }
        if (type === 'ticket') { f.label = 'Ticket Number'; f.config.placeholder = 'Ticket Number'; f.config.required = true; f.config.pool_id = String((B.pools[0] || { id: 1 }).id); }
        if (type === 'payment') { f.label = 'Payment Method'; f.name = 'payment_method'; f.config = { required: true, display: 'select', placeholder: 'Select', show_total: true }; f.width = 50; }
        if (type === 'heading') { f.label = 'Section Heading'; f.config.heading_level = 'h3'; }
        if (type === 'paragraph') { f.label = 'Paragraph'; f.config.content = '<p>Write your description here.</p>'; }
        if (type === 'divider') { f.label = 'Divider'; }
        if (type === 'file') { f.config.file_types = 'jpg,jpeg,png,pdf'; f.config.max_size_mb = '5'; }
        if (type === 'repeater') {
            f.label = 'Repeater Group';
            f.config = { required: true, number_label: 'How many people?', rep_mode: 'number', layout: 'table', min_groups: '1', max_groups: '10', default_groups: '1', group_heading: 'Person {n}', allow_add_remove: true, add_button_text: 'Add Another', remove_button_text: 'Remove', position: 'inline', confirm_remove: true };
        }
        f.name = uniqueName(f.name || keyify(f.label));
        return f;
    }

    /* ---------------- canvas rendering ---------------- */
    function preview(f) {
        var c = f.config, ph = esc(c.placeholder || '');
        switch (f.type) {
            case 'heading': return '<div class="bf-prev-heading">' + esc(f.label) + '</div>';
            case 'paragraph': return '<div class="bf-prev-paragraph">' + (c.content || '') + '</div>';
            case 'divider': return '<hr class="my-1">';
            case 'textarea': case 'richtext': return '<div class="bf-prev-input bf-prev-area">' + ph + '</div>';
            case 'payment': return '<div class="bf-prev-input d-flex justify-content-between"><span><i class="bi bi-credit-card me-1"></i>' + (c.display === 'cards' ? 'Payment cards' : esc(c.placeholder || 'Select')) + '</span><i class="bi bi-chevron-down"></i></div>';
            case 'select': case 'multiselect': case 'ticket':
                return '<div class="bf-prev-input d-flex justify-content-between"><span>' + (ph || (f.type === 'ticket' ? 'Ticket Number' : esc((f.options[0] || {}).label || (c.options_source === 'range' ? (c.range_start || '') : '')))) + '</span><i class="bi bi-chevron-down"></i></div>';
            case 'radio': case 'checkbox':
                return '<div class="bf-prev-choices">' + (f.options.slice(0, 4).map(function (o) { return '<span><i class="bi ' + (f.type === 'radio' ? 'bi-circle' : 'bi-square') + '"></i> ' + esc(o.label) + '</span>'; }).join('')) + '</div>';
            case 'hidden': return '<div class="small text-muted"><i class="bi bi-eye-slash"></i> Hidden value: ' + esc(c.default || '') + '</div>';
            case 'file': return '<div class="bf-prev-input"><i class="bi bi-upload me-1"></i>Choose file</div>';
            case 'repeater': return '<div class="bf-prev-input">' + esc(c.number_label || 'Number') + ' <span class="text-muted">(' + esc(c.min_groups || 0) + '–' + esc(c.max_groups || 10) + ')</span></div>';
            default: return '<div class="bf-prev-input">' + ph + '</div>';
        }
    }

    function cardHtml(f) {
        var t = TYPES[f.type] || { label: f.type, icon: 'bi-question' };
        var c = f.config;
        var badges = '<span class="bf-badge">' + (f.width || 100) + '%</span>';
        if (c.conditional && c.conditional.enabled) { badges += '<span class="bf-badge bf-badge-cond" title="Conditional"><i class="bi bi-signpost-split"></i></span>'; }
        if (c.note) { badges += '<span class="bf-badge" title="Has note"><i class="bi bi-chat-left-text"></i></span>'; }
        var html = '<div class="bf-item bf-w-' + (f.width || 100) + (c.new_row ? ' bf-new-row' : '') + '" data-uid="' + f.uid + '">'
            + '<div class="bf-card' + (state.selected === f.uid ? ' selected' : '') + (f.type === 'repeater' ? ' bf-card-repeater' : '') + '">'
            + '<div class="bf-card-head"><i class="bi bi-grip-vertical bf-handle"></i><i class="bi ' + t.icon + ' text-primary"></i>'
            + '<span class="bf-label">' + esc(f.type === 'paragraph' ? 'Paragraph' : (f.label || '(no label)')) + (c.required && LAYOUT.indexOf(f.type) === -1 ? ' <span class="text-danger">*</span>' : '') + '</span>'
            + '<span class="bf-meta">' + badges + '</span>'
            + '<span class="bf-actions"><button type="button" class="bf-act" data-act="dup" title="Duplicate"><i class="bi bi-copy"></i></button><button type="button" class="bf-act text-danger" data-act="del" title="Delete"><i class="bi bi-trash"></i></button></span></div>'
            + '<div class="bf-preview">' + preview(f) + '</div>'
            + '<div class="bf-type-name">' + esc(t.label) + (LAYOUT.indexOf(f.type) === -1 ? ' &middot; <code>' + esc(f.name) + '</code>' : '') + '</div>';
        if (f.type === 'repeater') {
            html += '<div class="bf-children-wrap"><div class="bf-children-title"><i class="bi bi-collection me-1"></i>Fields inside each group &mdash; ' + esc((c.group_heading || 'Group {n}').replace('{n}', '1')) + '</div>'
                + '<div class="bf-list bf-children" data-parent="' + f.uid + '">' + f.children.map(cardHtml).join('') + '</div>'
                + '<div class="bf-children-empty">Drag fields here to add them to every group</div></div>';
        }
        return html + '</div></div>';
    }

    function render() {
        indexAll();
        sortables.forEach(function (s) { s.destroy(); });
        sortables = [];
        $('#bCanvas').html(state.fields.map(cardHtml).join(''));
        $('#bEmpty').toggle(state.fields.length === 0);
        initSortables();
    }
    function renderSoon() { clearTimeout(renderTimer); renderTimer = setTimeout(render, 120); }

    function readList($list) {
        return $list.children('.bf-item').map(function () {
            var f = byUid[$(this).data('uid')];
            if (!f) { return null; }
            if (f.type === 'repeater') { f.children = readList($(this).find('> .bf-card > .bf-children-wrap > .bf-children')); }
            return f;
        }).get().filter(Boolean);
    }
    function syncFromDom() {
        state.fields = readList($('#bCanvas'));
        markDirty();
        render();
    }

    function initSortables() {
        var opts = {
            group: { name: 'fields', pull: true, put: true },
            animation: 150, handle: '.bf-card-head', draggable: '.bf-item', fallbackOnBody: true, swapThreshold: 0.6, ghostClass: 'bf-ghost',
            onAdd: function (evt) {
                var $item = $(evt.item);
                var type = $item.data('type');
                var inRepeater = $(evt.to).hasClass('bf-children');
                if (type) { // from palette
                    if (inRepeater && (type === 'repeater' || type === 'payment')) { $item.remove(); toast('warning', type === 'payment' ? 'The Payment Method field belongs in the main form, not inside a repeater.' : 'A repeater cannot be placed inside another repeater.'); return; }
                    var f = newField(type);
                    byUid[f.uid] = f;
                    $item.replaceWith('<div class="bf-item" data-uid="' + f.uid + '"></div>');
                    state.selected = f.uid;
                    syncFromDom();
                    openSettings(f.uid);
                    return;
                }
                if (inRepeater && byUid[$item.data('uid')] && byUid[$item.data('uid')].type === 'repeater') {
                    toast('warning', 'A repeater cannot be placed inside another repeater.');
                    render();
                    return;
                }
                syncFromDom();
            },
            onUpdate: function () { syncFromDom(); }
        };
        sortables.push(new Sortable(document.getElementById('bCanvas'), opts));
        $('#bCanvas .bf-children').each(function () { sortables.push(new Sortable(this, opts)); });
    }

    // palette
    document.querySelectorAll('#bPalette .palette-list').forEach(function (el) {
        new Sortable(el, { group: { name: 'fields', pull: 'clone', put: false }, sort: false, draggable: '.palette-item', animation: 150 });
    });
    $('#bPalette').on('click', '.palette-item', function () {
        var type = $(this).data('type');
        var f = newField(type);
        var sel = state.selected && byUid[state.selected];
        if (sel && type !== 'repeater' && type !== 'payment' && (sel.type === 'repeater' || sel._parent)) {
            var rep = sel.type === 'repeater' ? sel : byUid[sel._parent];
            rep.children.push(f);
        } else {
            state.fields.push(f);
        }
        state.selected = f.uid;
        markDirty();
        render();
        openSettings(f.uid);
        var $el = $('[data-uid="' + f.uid + '"]');
        if ($el.length) { $el[0].scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    });
    $('#paletteSearch').on('input', function () {
        var q = this.value.toLowerCase();
        $('.palette-item').each(function () { $(this).toggle($(this).text().toLowerCase().indexOf(q) !== -1); });
    });

    // canvas actions
    $('#bCanvas').on('click', '.bf-card', function (e) {
        e.stopPropagation();
        var u = $(this).closest('.bf-item').data('uid');
        if ($(e.target).closest('.bf-act').length) {
            var act = $(e.target).closest('.bf-act').data('act');
            if (act === 'del') { removeField(u); }
            if (act === 'dup') { duplicateField(u); }
            return;
        }
        openSettings(u);
    });

    function listOf(f) { return f._parent ? byUid[f._parent].children : state.fields; }
    function removeField(u) {
        var f = byUid[u];
        Swal.fire({ icon: 'warning', title: 'Delete "' + (f.label || f.type) + '"?', text: f.type === 'repeater' ? 'All fields inside this repeater will be deleted too.' : 'Existing submissions keep their stored values.', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' })
            .then(function (r) {
                if (!r.isConfirmed) { return; }
                var list = listOf(f);
                list.splice(list.indexOf(f), 1);
                if (state.selected === u) { state.selected = null; $('#bSettings').html('<div class="text-muted small text-center py-5">Select a field to configure it.</div>'); }
                markDirty();
                render();
            });
    }
    function duplicateField(u) {
        var f = byUid[u];
        var copy = JSON.parse(JSON.stringify(f, function (k, v) { return k === '_parent' ? undefined : v; }));
        (function reset(x) { x.uid = uid(); x.id = null; x._autoName = false; (x.children || []).forEach(reset); })(copy);
        indexAll();
        copy.name = uniqueName(f.name + '_copy');
        (copy.children || []).forEach(function (ch) { ch.name = ch.name; });
        var list = listOf(f);
        list.splice(list.indexOf(f) + 1, 0, copy);
        state.selected = copy.uid;
        markDirty();
        render();
        openSettings(copy.uid);
    }

    /* ---------------- settings panel ---------------- */
    function inp(label, path, val, opts) {
        opts = opts || {};
        var id = 'set_' + path.replace(/\./g, '_');
        var type = opts.type || 'text';
        var help = opts.help ? '<div class="form-text">' + opts.help + '</div>' : '';
        if (type === 'check') {
            return '<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="' + id + '" data-k="' + path + '"' + (val ? ' checked' : '') + '><label class="form-check-label small" for="' + id + '">' + label + '</label>' + help + '</div>';
        }
        if (type === 'select') {
            return '<div class="mb-2"><label class="form-label small mb-1" for="' + id + '">' + label + '</label><select class="form-select form-select-sm" id="' + id + '" data-k="' + path + '">'
                + opts.options.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(val) === String(o[0]) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>' + help + '</div>';
        }
        if (type === 'textarea') {
            return '<div class="mb-2"><label class="form-label small mb-1" for="' + id + '">' + label + '</label><textarea class="form-control form-control-sm" rows="' + (opts.rows || 2) + '" id="' + id + '" data-k="' + path + '">' + esc(val) + '</textarea>' + help + '</div>';
        }
        return '<div class="mb-2' + (opts.col ? ' col-6' : '') + '"><label class="form-label small mb-1" for="' + id + '">' + label + '</label><input class="form-control form-control-sm" type="' + type + '" id="' + id + '" data-k="' + path + '" value="' + esc(val) + '"' + (opts.ph ? ' placeholder="' + esc(opts.ph) + '"' : '') + '>' + help + '</div>';
    }
    function section(title, body, open) {
        var id = 'sec_' + title.replace(/[^a-z]/gi, '');
        return '<div class="set-section"><button class="set-section-head' + (open ? '' : ' collapsed') + '" type="button" data-bs-toggle="collapse" data-bs-target="#' + id + '">' + title + '<i class="bi bi-chevron-down"></i></button>'
            + '<div class="collapse' + (open ? ' show' : '') + '" id="' + id + '"><div class="set-section-body">' + body + '</div></div></div>';
    }
    var WIDTHS = [['100', 'Full width (100%)'], ['75', '3/4 (75%)'], ['66', '2/3 (66%)'], ['50', 'Half (50%) - 2 per row'], ['33', 'Third (33%) - 3 per row'], ['25', 'Quarter (25%) - 4 per row']];

    function conditionFields(f) {
        var list = [];
        var scope = f._parent ? byUid[f._parent].children.concat(state.fields) : state.fields;
        scope.forEach(function (x) { if (x.uid !== f.uid && LAYOUT.indexOf(x.type) === -1 && x.type !== 'repeater') { list.push([x.name, (x.label || x.name) + ' (' + x.name + ')']); } });
        return [['', '— choose field —']].concat(list);
    }

    function openSettings(u) {
        var f = byUid[u];
        if (!f) { return; }
        destroyEditors();
        state.selected = u;
        $('.bf-card.selected').removeClass('selected');
        $('[data-uid="' + u + '"] > .bf-card').addClass('selected');
        var c = f.config, t = f.type, html = '';
        $('#settingsTitle').html('<i class="bi ' + TYPES[t].icon + ' me-1 text-primary"></i>' + esc(TYPES[t].label));
        var isLayout = LAYOUT.indexOf(t) !== -1;

        // General
        var g = '';
        if (t === 'paragraph') {
            g += '<label class="form-label small mb-1">Content</label><textarea id="paraEditor">' + esc(c.content || '') + '</textarea>';
        } else {
            g += inp(t === 'heading' ? 'Heading text' : (t === 'repeater' ? 'Repeater name (admin label)' : 'Field label'), 'label', f.label);
        }
        if (t === 'heading') { g += inp('Heading size', 'config.heading_level', c.heading_level || 'h3', { type: 'select', options: [['h2', 'Large (H2)'], ['h3', 'Medium (H3)'], ['h4', 'Small (H4)'], ['h5', 'Extra small (H5)']] }); }
        if (t === 'heading') {
            g += '<div class="small fw-semibold mt-2 mb-1">Style for this heading only <span class="text-muted fw-normal">(empty = form design)</span></div>'
                + '<div class="row g-2">' + inp('Font size (px)', 'config.font_size', c.font_size || '', { type: 'number', col: true, ph: 'auto' })
                + inp('Colour', 'config.text_color', c.text_color || '', { col: true, ph: '#011E5B' }) + '</div>'
                + '<div class="row g-2">' + '<div class="col-6">' + inp('Weight', 'config.font_weight', c.font_weight || '', { type: 'select', options: [['', 'Form default'], ['400', 'Normal (not bold)'], ['500', 'Medium'], ['600', 'Semi-bold'], ['700', 'Bold'], ['800', 'Extra bold'], ['900', 'Black']] }) + '</div>'
                + '<div class="col-6">' + inp('Alignment', 'config.text_align', c.text_align || '', { type: 'select', options: [['', 'Form default'], ['left', 'Left'], ['center', 'Center'], ['right', 'Right']] }) + '</div></div>'
                + '<div class="d-flex gap-3">' + inp('Italic', 'config.italic', !!c.italic, { type: 'check' }) + inp('UPPERCASE', 'config.uppercase', !!c.uppercase, { type: 'check' }) + '</div>';
        }
        if (!isLayout) {
            g += inp('Field name / database key', 'name', f.name, { help: 'Lowercase letters, numbers and _. Used in exports.' });
        }
        if (!isLayout && ['hidden', 'repeater', 'radio', 'checkbox', 'file'].indexOf(t) === -1 && !(t === 'payment' && c.display === 'cards')) { g += inp('Placeholder', 'config.placeholder', c.placeholder || ''); }
        if (!isLayout && ['repeater', 'file', 'ticket', 'payment'].indexOf(t) === -1) { g += inp(t === 'hidden' ? 'Value' : 'Default value', 'config.default', c.default || '', { help: OPTION_TYPES.indexOf(t) !== -1 && t !== 'select' && t !== 'radio' ? 'Comma separated values' : '' }); }
        if (!isLayout && t !== 'hidden' && t !== 'payment') { g += inp('Required', 'config.required', !!c.required, { type: 'check' }); }
        if (t !== 'hidden') {
            g += inp('Field width', 'width', String(f.width || 100), { type: 'select', options: WIDTHS });
            if (t === 'textarea' || t === 'richtext') {
                g += inp('Height (px)', 'config.height', c.height || '', { type: 'number', ph: t === 'textarea' ? 'default from Design (120)' : '220', help: 'Height of the text box. Visitors can still drag the corner to make it bigger.' });
            }
            g += inp('Always start on a new row', 'config.new_row', !!c.new_row, { type: 'check' });
        }
        if (!isLayout && t !== 'hidden' && t !== 'repeater') { g += inp('Hide label', 'config.hide_label', !!c.hide_label, { type: 'check' }); }
        html += section('General', g, true);

        // Repeater
        if (t === 'repeater') {
            var r = '';
            r += inp('Repeater title (shown above groups)', 'config.repeater_title', c.repeater_title || '');
            r += inp('Control type', 'config.rep_mode', c.rep_mode || 'number', { type: 'select', options: [['number', 'Number input controls groups'], ['button', '"Add" button only'], ['both', 'Number input + Add/Remove buttons']] });
            r += inp('Group layout', 'config.layout', c.layout || 'cards', { type: 'select', options: [['table', 'Compact rows - column labels shown once'], ['cards', 'Cards - heading for every group']], help: 'Compact rows: field widths act as relative column sizes (e.g. 33 / 50 / 50 / 33 / 25).' });
            r += inp('Number input label', 'config.number_label', c.number_label || '', { ph: 'How Much Tickets You Have' });
            r += '<div class="row g-2">' + inp('Minimum groups', 'config.min_groups', c.min_groups || '0', { type: 'number', col: true }) + inp('Maximum groups', 'config.max_groups', c.max_groups || '10', { type: 'number', col: true }) + '</div>';
            r += inp('Default number of groups', 'config.default_groups', c.default_groups || '', { type: 'number' });
            r += inp('Group heading', 'config.group_heading', c.group_heading || '', { help: '{n} = group number, e.g. "Ticket Detail {n}"' });
            r += inp('Group description', 'config.group_description', c.group_description || '', { type: 'textarea' });
            r += inp('Allow users to add / remove groups', 'config.allow_add_remove', !!c.allow_add_remove, { type: 'check' });
            r += inp('Confirm before removing groups that contain data', 'config.confirm_remove', c.confirm_remove !== false, { type: 'check' });
            r += '<div class="row g-2">' + inp('Add button text', 'config.add_button_text', c.add_button_text || '', { col: true }) + inp('Remove button text', 'config.remove_button_text', c.remove_button_text || '', { col: true }) + '</div>';
            r += inp('Where should the groups appear?', 'config.position', c.position || 'inline', { type: 'select', options: [['inline', 'Directly below the number input'], ['end', 'At the end of the form (before Submit)']] });
            r += '<div class="alert alert-light small border mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>Drag fields into the repeater box on the canvas. Each group gets its own copy of those fields with independent validation.</div>';
            html += section('Repeater groups', r, true);
        }

        // Options
        if (OPTION_TYPES.indexOf(t) !== -1) {
            var o = inp('Options source', 'config.options_source', c.options_source || 'manual', { type: 'select', options: [['manual', 'Manual list'], ['range', 'Number range (e.g. 6 - 99)']] });
            o += '<div id="optManual"' + (c.options_source === 'range' ? ' style="display:none"' : '') + '><div id="optList"></div>'
                + '<div class="d-flex gap-1 mt-2"><button type="button" class="btn btn-sm btn-light" id="optAdd"><i class="bi bi-plus"></i> Add option</button><button type="button" class="btn btn-sm btn-light" id="optBulk"><i class="bi bi-list-ul"></i> Bulk add</button></div></div>';
            o += '<div id="optRange"' + (c.options_source === 'range' ? '' : ' style="display:none"') + '><div class="row g-2">' + inp('From', 'config.range_start', c.range_start || '1', { type: 'number', col: true }) + inp('To', 'config.range_end', c.range_end || '10', { type: 'number', col: true })
                + inp('Step', 'config.range_step', c.range_step || '1', { type: 'number', col: true }) + inp('Pad with zeros to', 'config.range_pad', c.range_pad || '0', { type: 'number', col: true }) + '</div></div>';
            if (t === 'select' || t === 'multiselect') { o += inp('Searchable dropdown', 'config.searchable', !!c.searchable, { type: 'check' }); }
            if (t === 'radio' || t === 'checkbox') { o += inp('Show options inline', 'config.inline', !!c.inline, { type: 'check' }); }
            html += section('Options', o, true);
        }
        if (t === 'ticket') {
            html += section('Ticket numbers',
                inp('Ticket pool (number range)', 'config.pool_id', String(c.pool_id || (B.pools[0] || { id: 1 }).id), { type: 'select', options: B.pools.map(function (p) { return [String(p.id), p.name + ' (' + p.range + ')']; }) })
                + '<p class="small text-muted mb-0">Each pool has its own range; a ticket can only be registered once per pool. Create pools in <a href="' + B.ticketsUrl + '" target="_blank">Ticket Management</a>. Hide or disable registered tickets in <b>Form Settings &rarr; Tickets</b>.</p>', true);
        }
        if (t === 'payment') {
            html += section('Payment options',
                inp('Show as', 'config.display', c.display || 'select', { type: 'select', options: [['select', 'Dropdown (select box)'], ['cards', 'Cards / buttons']] })
                + inp('Show total amount under the field', 'config.show_total', c.show_total !== false, { type: 'check' })
                + '<p class="small text-muted mb-0">The options (Credit Card, PayPal, Cash, Cheque...), what happens after submit for each one, and the amount are set in <a href="' + B.paymentUrl + '" target="_blank">Form Settings &rarr; Payment</a>. Turn on "Collect payment" there.</p>', true);
        }

        // Validation
        if (!isLayout && t !== 'repeater' && t !== 'payment') {
            var v = '';
            if (TEXT_TYPES.indexOf(t) !== -1 || t === 'ticket') {
                v += '<div class="row g-2">' + inp('Min length', 'config.min_length', c.min_length || '', { type: 'number', col: true }) + inp('Max length', 'config.max_length', c.max_length || '', { type: 'number', col: true }) + '</div>';
            }
            if (t === 'number') {
                v += '<div class="row g-2">' + inp('Min number', 'config.min', c.min || '', { type: 'number', col: true }) + inp('Max number', 'config.max', c.max || '', { type: 'number', col: true }) + '</div>' + inp('Step', 'config.step', c.step || '', { type: 'number' });
            }
            if (t === 'date') { v += '<div class="row g-2">' + inp('Earliest date', 'config.min_date', c.min_date || '', { type: 'date', col: true }) + inp('Latest date', 'config.max_date', c.max_date || '', { type: 'date', col: true }) + '</div>'; }
            if (t === 'file') {
                v += inp('Allowed file types', 'config.file_types', c.file_types || '', { help: 'Comma separated, e.g. jpg,png,pdf' });
                v += inp('Max file size (MB)', 'config.max_size_mb', c.max_size_mb || '5', { type: 'number' });
            }
            if (t === 'phone') {
                v += inp('Show country code picker', 'config.intl_phone', !!c.intl_phone, { type: 'check' });
                v += inp('Default country (2-letter code)', 'config.default_country', c.default_country || '', { ph: 'us' });
            }
            if (['text', 'first_name', 'last_name', 'full_name', 'textarea', 'hidden'].indexOf(t) !== -1) {
                v += inp('Validation rule', 'config.validation', c.validation || 'none', { type: 'select', options: [['none', 'None'], ['alpha', 'Letters only'], ['alphanumeric', 'Letters & numbers'], ['numeric', 'Digits only'], ['url', 'Website URL'], ['regex', 'Custom pattern (regex)']] });
                v += '<div id="regexBox"' + (c.validation === 'regex' ? '' : ' style="display:none"') + '>' + inp('Pattern', 'config.regex', c.regex || '', { ph: '^[A-Z]{3}[0-9]+$' }) + inp('Pattern error message', 'config.regex_message', c.regex_message || '') + '</div>';
            }
            if (t !== 'hidden') { v += inp('Custom "required" error message', 'config.error_message', c.error_message || ''); }
            if (v) { html += section('Validation', v, false); }
        }

        // Note & help
        if (!isLayout && t !== 'hidden') {
            html += section('Note & help text',
                inp('Field note (shown below the field)', 'config.note', c.note || '', { type: 'textarea', help: 'e.g. "Please enter your active phone number."' })
                + '<div class="d-flex gap-3">' + inp('Bold note', 'config.note_bold', !!c.note_bold, { type: 'check' }) + inp('Italic note', 'config.note_italic', !!c.note_italic, { type: 'check' }) + '</div>'
                + inp('Note colour (leave empty to use the form design colour)', 'config.note_color', c.note_color || '', { ph: '#e53935' })
                + inp('Help text (small grey text)', 'config.help', c.help || '', { type: 'textarea' }), !!c.note);
        }

        // Conditional
        var cond = c.conditional || {};
        html += section('Conditional visibility',
            inp('Enable conditional logic', 'config.conditional.enabled', !!cond.enabled, { type: 'check' })
            + inp('Action', 'config.conditional.action', cond.action || 'show', { type: 'select', options: [['show', 'Show this field if'], ['hide', 'Hide this field if']] })
            + inp('Field', 'config.conditional.field', cond.field || '', { type: 'select', options: conditionFields(f) })
            + inp('Operator', 'config.conditional.operator', cond.operator || 'is', { type: 'select', options: [['is', 'is'], ['is_not', 'is not'], ['contains', 'contains'], ['not_contains', 'does not contain'], ['empty', 'is empty'], ['not_empty', 'is not empty'], ['gt', 'greater than'], ['lt', 'less than']] })
            + inp('Value', 'config.conditional.value', cond.value || ''), !!cond.enabled);

        // Advanced
        html += section('Spacing',
            '<div class="row g-2">' + inp('Space above (px)', 'config.space_above', c.space_above || '', { type: 'number', col: true, ph: 'auto' })
            + inp('Space below (px)', 'config.space_below', c.space_below || '', { type: 'number', col: true, ph: 'auto' }) + '</div>'
            + '<div class="form-text mt-0">Extra space for this field only' + (t === 'repeater' ? ' (applies to the members box)' : '') + '. Leave empty to use the form\'s spacing from Settings &rarr; Design.</div>',
            !!(c.space_above || c.space_below));
        html += section('Advanced', inp('Custom CSS class', 'config.css_class', c.css_class || ''), false);

        $('#bSettings').html(html).data('uid', u);
        if (OPTION_TYPES.indexOf(t) !== -1) { renderOptions(f); }
        if (t === 'paragraph') { initParagraphEditor(f); }
    }

    function setPath(obj, path, val) {
        var parts = path.split('.'), o = obj;
        for (var i = 0; i < parts.length - 1; i++) {
            if (typeof o[parts[i]] !== 'object' || o[parts[i]] === null || Array.isArray(o[parts[i]])) { o[parts[i]] = {}; }
            o = o[parts[i]];
        }
        o[parts[parts.length - 1]] = val;
    }

    $('#bSettings').on('input change', '[data-k]', function (e) {
        var f = byUid[$('#bSettings').data('uid')];
        if (!f) { return; }
        var path = $(this).data('k');
        var val = this.type === 'checkbox' ? this.checked : this.value;
        if (path === 'width') { val = parseInt(val, 10); }
        if (path === 'name') {
            if (e.type === 'input') { f._autoName = false; return; }
            val = uniqueName(keyify(val), f);
            this.value = val;
            f._autoName = false;
        }
        setPath(f, path, val);
        if (path === 'label' && f._autoName && LAYOUT.indexOf(f.type) === -1) {
            f.name = uniqueName(keyify(val), f);
            $('#bSettings [data-k="name"]').val(f.name);
        }
        if (path === 'config.options_source') { $('#optManual').toggle(val !== 'range'); $('#optRange').toggle(val === 'range'); }
        if (path === 'config.validation') { $('#regexBox').toggle(val === 'regex'); }
        markDirty();
        renderSoon();
    });

    /* ---------------- options editor ---------------- */
    function renderOptions(f) {
        var html = '<div class="opt-head small text-muted d-flex gap-1 mb-1"><span class="flex-fill">Label</span><span class="flex-fill">Value</span><span style="width:64px"></span></div>';
        f.options.forEach(function (o, i) {
            html += '<div class="opt-row d-flex gap-1 mb-1" data-i="' + i + '"><input class="form-control form-control-sm" data-o="label" value="' + esc(o.label) + '"><input class="form-control form-control-sm" data-o="value" value="' + esc(o.value) + '">'
                + '<button type="button" class="btn btn-sm btn-light px-1" data-oa="up" title="Move up"><i class="bi bi-arrow-up"></i></button><button type="button" class="btn btn-sm btn-light px-1 text-danger" data-oa="del" title="Remove"><i class="bi bi-x-lg"></i></button></div>';
        });
        $('#optList').html(html);
    }
    $('#bSettings').on('input', '#optList [data-o]', function () {
        var f = byUid[$('#bSettings').data('uid')];
        var i = $(this).closest('.opt-row').data('i');
        var k = $(this).data('o');
        var old = f.options[i][k];
        f.options[i][k] = this.value;
        if (k === 'label' && (f.options[i].value === '' || f.options[i].value === old)) {
            f.options[i].value = this.value;
            $(this).siblings('[data-o="value"]').val(this.value);
        }
        markDirty();
        renderSoon();
    });
    $('#bSettings').on('click', '[data-oa]', function () {
        var f = byUid[$('#bSettings').data('uid')];
        var i = $(this).closest('.opt-row').data('i');
        if ($(this).data('oa') === 'del') { f.options.splice(i, 1); }
        if ($(this).data('oa') === 'up' && i > 0) { var tmp = f.options[i - 1]; f.options[i - 1] = f.options[i]; f.options[i] = tmp; }
        renderOptions(f); markDirty(); renderSoon();
    });
    $('#bSettings').on('click', '#optAdd', function () {
        var f = byUid[$('#bSettings').data('uid')];
        var n = f.options.length + 1;
        f.options.push({ label: 'Option ' + n, value: 'Option ' + n });
        renderOptions(f); markDirty(); renderSoon();
        $('#optList .opt-row:last input:first').trigger('focus').select();
    });
    $('#bSettings').on('click', '#optBulk', function () {
        var f = byUid[$('#bSettings').data('uid')];
        Swal.fire({ title: 'Bulk add options', input: 'textarea', inputLabel: 'One option per line. Use "Label|value" to set a different value.', inputAttributes: { rows: 8 }, showCancelButton: true, confirmButtonText: 'Add options',
            inputValue: f.options.map(function (o) { return o.label === o.value ? o.label : o.label + '|' + o.value; }).join('\n') })
            .then(function (r) {
                if (!r.isConfirmed) { return; }
                f.options = r.value.split('\n').map(function (l) { return l.trim(); }).filter(Boolean).map(function (l) {
                    var p = l.split('|'); return { label: p[0].trim(), value: (p[1] !== undefined ? p[1] : p[0]).trim() };
                });
                renderOptions(f); markDirty(); render();
            });
    });

    /* ---------------- paragraph editor ---------------- */
    function initParagraphEditor(f) {
        if (!window.tinymce) { $('#paraEditor').attr('data-k', 'config.content').addClass('form-control').attr('rows', 6); return; }
        window.tinymce.init({
            selector: '#paraEditor', menubar: false, branding: false, promotion: false, height: 260,
            plugins: 'lists link autolink code', toolbar: 'bold italic underline | forecolor | bullist numlist | link | alignleft aligncenter | code removeformat',
            setup: function (ed) {
                ed.on('input change keyup undo redo', function () { f.config.content = ed.getContent(); markDirty(); renderSoon(); });
            }
        });
    }
    function destroyEditors() { if (window.tinymce) { window.tinymce.remove('#paraEditor'); } }

    /* ---------------- save ---------------- */
    function serialize(list) {
        return list.map(function (f) {
            return { uid: f.uid, id: f.id, type: f.type, label: f.label, name: f.name, width: f.width, config: f.config, options: f.options, children: f.type === 'repeater' ? serialize(f.children) : [] };
        });
    }
    function applyIds(map) { Object.keys(map).forEach(function (u) { if (byUid[u]) { byUid[u].id = map[u]; } }); }

    function save() {
        var $b = $('#btnSave').prop('disabled', true);
        return $.post(B.saveUrl, { action: 'save_fields', form_id: B.formId, fields: JSON.stringify(serialize(state.fields)), csrf: window.FB_ADMIN.csrf }, null, 'json')
            .done(function (res) {
                if (res.ok) { applyIds(res.map || {}); markClean(); toast('success', 'Form saved'); }
                else { Swal.fire({ icon: 'error', title: 'Could not save', html: (res.errors || [res.message]).map(esc).join('<br>') }); }
            })
            .fail(function (x) { Swal.fire({ icon: 'error', title: 'Could not save', text: (x.responseJSON && x.responseJSON.message) || 'Server error' }); })
            .always(function () { $b.prop('disabled', false); });
    }
    $('#btnSave').on('click', save);
    $(document).on('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); save(); } });
    $('#btnPreview').on('click', function (e) {
        if (!state.dirty) { return; }
        e.preventDefault();
        var href = this.href;
        save().done(function (res) { if (res.ok) { window.open(href, '_blank'); } });
    });
    window.addEventListener('beforeunload', function (e) { if (state.dirty) { e.preventDefault(); e.returnValue = ''; } });

    function toast(icon, title) {
        Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2200, timerProgressBar: true });
    }

    /* ---------------- boot ---------------- */
    state.fields = prepare(B.fields);
    render();
})(jQuery);
