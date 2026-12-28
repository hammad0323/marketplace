/* ==========================================================
   Public form runtime
   - Select2 dropdowns
   - Number-based repeater groups (add / remove / confirm)
   - Ticket availability (hide / disable, no duplicates in one form)
   - Conditional visibility
   - Client validation + AJAX submit (server re-validates everything)
   - Auto-height when embedded in an iframe
   ========================================================== */
(function ($) {
    'use strict';
    var CFG = window.FB_FORM || {};
    var $form = $('.fb-form-el');
    if (!$form.length) { return; }
    var $root = $form.closest('.fb-form');
    var tickets = CFG.tickets || null;
    var takenSet = {};
    var lastTicketRefresh = Date.now();
    var intlInstances = {};

    if (tickets) { $.each(tickets.pools || {}, function (pid, d) { takenSet[pid] = {}; (d.taken || []).forEach(function (t) { takenSet[pid][t] = true; }); }); }

    /* ---------------- helpers ---------------- */
    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }

    // Report the height of the CONTENT (not the iframe viewport) to the parent page.
    // Using document scrollHeight here caused an endless grow loop, because it is
    // never smaller than the iframe itself.
    var lastHeight = 0;
    function contentHeight() {
        var wrap = document.querySelector('.fb-wrap') || document.body;
        var bottom = wrap.getBoundingClientRect().bottom + (window.pageYOffset || 0);
        // keep an open dropdown visible
        $('.select2-container--open .select2-dropdown').each(function () {
            bottom = Math.max(bottom, this.getBoundingClientRect().bottom + (window.pageYOffset || 0));
        });
        return Math.ceil(bottom);
    }
    function postHeight() {
        if (window.parent === window) { return; }
        var h = contentHeight();
        if (Math.abs(h - lastHeight) < 2) { return; }
        lastHeight = h;
        try { window.parent.postMessage({ fbFormHeight: h, slug: CFG.slug }, '*'); } catch (e) { }
    }
    var heightTimer;
    function queueHeight() { clearTimeout(heightTimer); heightTimer = setTimeout(postHeight, 60); }

    /* ---------------- select2 ---------------- */
    function initSelects($scope) {
        $scope.find('select.js-select2').each(function () {
            var $s = $(this);
            if ($s.hasClass('select2-hidden-accessible')) { return; }
            if ($s.hasClass('fb-ticket')) { buildTicketOptions($s); }
            $s.select2({
                width: '100%',
                dropdownParent: $root,
                placeholder: $s.data('placeholder') || '',
                allowClear: false,
                minimumResultsForSearch: String($s.data('search')) === '1' ? 0 : Infinity
            });
        });
    }

    /* ---------------- tickets (per pool) ---------------- */
    function poolOf($s) { return String($s.data('pool') || 1); }
    function poolData(pid) { return (tickets && tickets.pools && tickets.pools[pid]) || { pool: [], taken: [] }; }

    function chosenTickets($except, pid) {
        var used = {};
        $form.find('select.fb-ticket').each(function () {
            if ($except && this === $except[0]) { return; }
            if (poolOf($(this)) !== pid) { return; }
            if ($(this).closest('.fb-hidden').length) { return; }
            var v = $(this).val();
            if (v) { used[v] = true; }
        });
        return used;
    }

    function buildTicketOptions($s) {
        if (!tickets) { return; }
        var pid = poolOf($s), data = poolData(pid), taken = takenSet[pid] || {};
        var current = $s.val() || $s.find('option[selected]').val() || '';
        var used = chosenTickets($s, pid);
        var ph = $s.data('placeholder') || 'Ticket Number';
        var html = '<option value="">' + esc(ph) + '</option>';
        data.pool.forEach(function (t) {
            var isTaken = !!taken[t] && t !== current;
            if (isTaken && tickets.mode === 'hide') { return; }
            var disabled = isTaken || (used[t] && t !== current);
            html += '<option value="' + esc(t) + '"' + (t === current ? ' selected' : '') + (disabled ? ' disabled' : '') + '>' + esc(t) + (isTaken ? ' (registered)' : (used[t] && t !== current ? ' (selected above)' : '')) + '</option>';
        });
        $s.html(html);
    }

    function refreshTicketSelects() {
        $form.find('select.fb-ticket').each(function () {
            var $s = $(this);
            buildTicketOptions($s);
            if ($s.hasClass('select2-hidden-accessible')) { $s.trigger('change.select2'); }
        });
    }

    function updateUsedTickets() {
        $form.find('select.fb-ticket').each(function () {
            var $s = $(this), cur = $s.val(), pid = poolOf($s), used = chosenTickets($s, pid), taken = takenSet[pid] || {};
            $s.find('option').each(function () {
                var v = this.value;
                if (!v) { return; }
                this.disabled = (!!taken[v] && v !== cur) || (!!used[v] && v !== cur);
            });
        });
    }

    function fetchTaken(force) {
        if (!tickets) { return $.Deferred().resolve().promise(); }
        if (!force && Date.now() - lastTicketRefresh < 20000) { return $.Deferred().resolve().promise(); }
        lastTicketRefresh = Date.now();
        return $.getJSON(CFG.apiUrl, { action: 'tickets', pools: Object.keys(tickets.pools || {}).join(','), _: Date.now() }).done(function (res) {
            if (res && res.ok) { applyTaken(res.taken); }
        });
    }

    function applyTaken(map) {
        takenSet = {};
        $.each(map || {}, function (pid, list) {
            takenSet[pid] = {};
            (list || []).forEach(function (t) { takenSet[pid][t] = true; });
        });
        refreshTicketSelects();
    }

    $form.on('select2:opening', 'select.fb-ticket', function () { fetchTaken(false); });
    $form.on('change', 'select.fb-ticket', updateUsedTickets);

    /* ---------------- repeater ---------------- */
    function groupHasData($g) {
        var has = false;
        $g.find('input, select, textarea').each(function () {
            if (this.type === 'hidden' || this.type === 'button') { return; }
            if ((this.type === 'checkbox' || this.type === 'radio')) { if (this.checked) { has = true; } return; }
            var v = $(this).val();
            if (Array.isArray(v) ? v.length : (v && String(v).trim() !== '')) {
                // ignore untouched default values in selects
                if (this.tagName === 'SELECT' && !$(this).data('touched')) { return; }
                has = true;
            }
        });
        return has;
    }

    function renumber(rep) {
        var $box = $('[data-rep-groups="' + rep + '"]');
        $box.find('.fb-rep-groups > .fb-group').each(function (i) {
            var $g = $(this), old = $g.attr('data-index');
            $g.attr('data-index', i);
            var $t = $g.find('.fb-group-title');
            $t.text(String($t.data('heading') || 'Group {n}').replace(/\{n\}/g, i + 1));
            if (String(old) === String(i)) { return; }
            var re = new RegExp('^c__' + rep + '__\\d+__');
            var reId = new RegExp('^fb_c__' + rep + '__\\d+__');
            $g.find('[name]').each(function () { this.name = this.name.replace(re, 'c__' + rep + '__' + i + '__'); });
            $g.find('[id]').each(function () { if (reId.test(this.id)) { this.id = this.id.replace(reId, 'fb_c__' + rep + '__' + i + '__'); } });
            $g.find('label[for]').each(function () { var f = $(this).attr('for'); if (reId.test(f)) { $(this).attr('for', f.replace(reId, 'fb_c__' + rep + '__' + i + '__')); } });
            $g.find('[data-key]').each(function () { var k = $(this).attr('data-key'); $(this).attr('data-key', k.replace(re, 'c__' + rep + '__' + i + '__')); });
        });
    }

    function syncCount(rep) {
        var $box = $('[data-rep-groups="' + rep + '"]');
        var n = $box.find('.fb-rep-groups > .fb-group').length;
        var $count = $form.find('.fb-rep-count[data-rep="' + rep + '"]');
        $count.val(n);
        var max = parseInt($count.data('max'), 10);
        var min = parseInt($count.data('min'), 10) || 0;
        $box.find('.fb-btn-add').prop('disabled', !isNaN(max) && n >= max);
        $box.toggleClass('fb-rep-empty', n === 0);
        $box.find('.fb-btn-remove').toggle(n > min);
        clearError($count.closest('.fb-col'));
        updatePayment();
        queueHeight();
    }

    function addGroup(rep, silent) {
        var $box = $('[data-rep-groups="' + rep + '"]');
        var $list = $box.find('.fb-rep-groups');
        var i = $list.children('.fb-group').length;
        var tpl = $box.find('template.fb-rep-template').html();
        tpl = tpl.replace(/__IDX__/g, i).replace(/__NUM__/g, i + 1);
        var $g = $(tpl).addClass('fb-group-enter');
        $list.append($g);
        initSelects($g);
        initIntl($g);
        initRich($g);
        evaluateConditions();
        if (!silent) { syncCount(rep); }
        return $g;
    }

    function removeGroup($g, rep) {
        $g.find('select.js-select2').each(function () { if ($(this).hasClass('select2-hidden-accessible')) { $(this).select2('destroy'); } });
        destroyRich($g);
        $g.remove();
        renumber(rep);
        syncCount(rep);
        updateUsedTickets();
    }

    function setGroupCount(rep, target) {
        var $box = $('[data-rep-groups="' + rep + '"]');
        var $count = $form.find('.fb-rep-count[data-rep="' + rep + '"]');
        var min = parseInt($count.data('min'), 10) || 0;
        var max = parseInt($count.data('max'), 10) || 100;
        var $groups = $box.find('.fb-rep-groups > .fb-group');
        var cur = $groups.length;
        if (isNaN(target)) { return; }
        if (target > max) {
            showError($count.closest('.fb-col'), 'Maximum allowed is ' + max + '.');
            target = max; $count.val(max);
        }
        if (target < min) { target = min; }
        if (target > cur) {
            for (var k = cur; k < target; k++) { addGroup(rep, true); }
            syncCount(rep);
            updateUsedTickets();
        } else if (target < cur) {
            var extra = $groups.slice(target);
            var filled = extra.filter(function () { return groupHasData($(this)); }).length;
            var doRemove = function () { extra.each(function () { var $g = $(this); $g.find('select.js-select2').each(function () { if ($(this).hasClass('select2-hidden-accessible')) { $(this).select2('destroy'); } }); destroyRich($g); $g.remove(); }); syncCount(rep); updateUsedTickets(); };
            if (filled && $box.data('confirm') !== 0) {
                Swal.fire({
                    icon: 'warning', title: 'Remove ' + (cur - target) + ' group' + (cur - target > 1 ? 's' : '') + '?',
                    text: filled + ' of the groups being removed already contain data. This cannot be undone.',
                    showCancelButton: true, confirmButtonText: 'Yes, remove', cancelButtonText: 'Keep them',
                    confirmButtonColor: '#e53935'
                }).then(function (r) {
                    if (r.isConfirmed) { doRemove(); } else { $count.val(cur); }
                });
            } else { doRemove(); }
        }
    }

    $form.on('change', 'input.fb-rep-count[type=number]', function () {
        var v = parseInt(this.value, 10);
        if (isNaN(v)) { return; }
        setGroupCount($(this).data('rep'), v);
    });
    $form.on('input', 'input.fb-rep-count[type=number]', function () {
        var $el = $(this);
        clearTimeout($el.data('t'));
        $el.data('t', setTimeout(function () { $el.trigger('change'); }, 450));
    });
    $form.on('click', '.fb-btn-add', function () {
        var rep = $(this).closest('[data-rep-groups]').data('rep-groups');
        var $count = $form.find('.fb-rep-count[data-rep="' + rep + '"]');
        var max = parseInt($count.data('max'), 10) || 100;
        var n = $(this).closest('[data-rep-groups]').find('.fb-rep-groups > .fb-group').length;
        if (n >= max) {
            Swal.fire({ icon: 'info', title: 'Limit reached', text: 'You can add up to ' + max + '.' });
            return;
        }
        var $g = addGroup(rep);
        updateUsedTickets();
        $g.find('.fb-input').first().trigger('focus');
    });
    $form.on('click', '.fb-btn-remove', function () {
        var $g = $(this).closest('.fb-group');
        var rep = $g.closest('[data-rep-groups]').data('rep-groups');
        var $count = $form.find('.fb-rep-count[data-rep="' + rep + '"]');
        var min = parseInt($count.data('min'), 10) || 0;
        if ($g.siblings('.fb-group').length + 1 <= min) { return; }
        if (groupHasData($g)) {
            Swal.fire({ icon: 'warning', title: 'Remove this group?', text: 'The information entered in this group will be lost.', showCancelButton: true, confirmButtonText: 'Remove', confirmButtonColor: '#e53935' })
                .then(function (r) { if (r.isConfirmed) { removeGroup($g, rep); } });
        } else { removeGroup($g, rep); }
    });
    $form.on('change', 'select', function () { $(this).data('touched', true); });

    /* ---------------- conditional logic ---------------- */
    function fieldValue(name, $scope) {
        var $w = $scope ? $scope.find('[data-field="' + name + '"]').first() : $();
        if (!$w.length) { $w = $form.find('.fb-main-row > [data-field="' + name + '"]').first(); }
        if (!$w.length) { $w = $form.find('[data-field="' + name + '"]').first(); }
        if (!$w.length) { return ''; }
        if ($w.is('input[type=hidden]')) { return $w.val(); }
        var $checked = $w.find('input[type=checkbox]:checked, input[type=radio]:checked');
        if ($w.find('input[type=checkbox], input[type=radio]').length) { return $checked.map(function () { return this.value; }).get(); }
        var $i = $w.find('input, select, textarea').not('[type=hidden]').first();
        if (!$i.length) { $i = $w.find('input, select, textarea').first(); }
        return $i.val() || '';
    }

    function condPasses(cond, $scope) {
        var v = fieldValue(cond.field, $scope);
        var arr = Array.isArray(v) ? v : (v === '' ? [] : [String(v)]);
        var s = arr.join(','), t = String(cond.value || '');
        var low = arr.map(function (x) { return String(x).toLowerCase(); });
        var inArr = low.indexOf(t.toLowerCase()) !== -1, m;
        switch (cond.operator) {
            case 'is_not': m = !inArr; break;
            case 'contains': m = t !== '' && s.toLowerCase().indexOf(t.toLowerCase()) !== -1; break;
            case 'not_contains': m = t === '' || s.toLowerCase().indexOf(t.toLowerCase()) === -1; break;
            case 'empty': m = arr.length === 0; break;
            case 'not_empty': m = arr.length > 0; break;
            case 'gt': m = s !== '' && !isNaN(s) && !isNaN(t) && parseFloat(s) > parseFloat(t); break;
            case 'lt': m = s !== '' && !isNaN(s) && !isNaN(t) && parseFloat(s) < parseFloat(t); break;
            default: m = inArr;
        }
        return cond.action === 'hide' ? !m : m;
    }

    function evaluateConditions() {
        var changed = false;
        $form.find('[data-cond]').each(function () {
            var $w = $(this), cond;
            try { cond = JSON.parse($w.attr('data-cond')); } catch (e) { return; }
            var $scope = $w.closest('.fb-group');
            var show = condPasses(cond, $scope.length ? $scope : null);
            if (show === $w.hasClass('fb-hidden')) {
                $w.toggleClass('fb-hidden', !show);
                $w.find('input, select, textarea').prop('disabled', !show);
                // the matching groups container of a repeater follows its control
                var f = $w.data('field');
                if ($w.data('type') === 'repeater') {
                    var $g = $form.find('[data-rep-groups="' + f + '"]');
                    $g.toggleClass('fb-hidden', !show).find('input, select, textarea').prop('disabled', !show);
                }
                changed = true;
            }
        });
        if (changed) { queueHeight(); }
    }
    $form.on('change input', 'input, select, textarea', function () { evaluateConditions(); });

    /* ---------------- intl phone (optional) ---------------- */
    function initIntl($scope) {
        if (!window.intlTelInput) { return; }
        $scope.find('input.fb-intl-phone').each(function () {
            if (intlInstances[this.name]) { return; }
            intlInstances[this.name] = window.intlTelInput(this, {
                separateDialCode: true,
                initialCountry: $(this).data('country') || 'us',
                utilsScript: CFG.intlUtils,
                preferredCountries: []
            });
        });
    }

    /* ---------------- rich text (optional) ---------------- */
    function initRich($scope) {
        if (!window.tinymce) { return; }
        $scope.find('textarea.fb-richtext').each(function () {
            if (!this.id || window.tinymce.get(this.id)) { return; }
            window.tinymce.init({
                target: this, menubar: false, branding: false, promotion: false, height: parseInt($(this).data('height'), 10) || 220,
                plugins: 'lists link autolink', toolbar: 'bold italic underline | bullist numlist | link | removeformat',
                setup: function (ed) { ed.on('change keyup', function () { ed.save(); }); ed.on('init', queueHeight); }
            });
        });
    }
    function destroyRich($scope) {
        if (!window.tinymce) { return; }
        $scope.find('textarea.fb-richtext').each(function () { var ed = window.tinymce.get(this.id); if (ed) { ed.remove(); } });
    }

    /* ---------------- validation ---------------- */
    function showError($col, msg) {
        $col.addClass('fb-invalid').find('> .fb-error').first().text(msg);
        queueHeight();
    }
    function clearError($col) { $col.removeClass('fb-invalid').find('> .fb-error').first().text(''); }

    $form.on('input change', 'input, select, textarea', function () {
        var $col = $(this).closest('.fb-col');
        if ($col.hasClass('fb-invalid')) { clearError($col); }
        $('.fb-form-message').removeClass('fb-show');
    });

    function validate() {
        var firstBad = null;
        $form.find('.fb-col[data-key]').each(function () {
            var $col = $(this);
            clearError($col);
            if ($col.closest('.fb-hidden').length) { return; }
            var $label = $col.find('> .fb-label').first().clone(); $label.find('.fb-required').remove();
            var label = $.trim($label.text()) || 'This field';
            var type = $col.data('type');
            var $inputs = $col.find('input, select, textarea').not('.select2-search__field');
            var $i = $inputs.first();
            var required = $inputs.filter('[required]').length > 0;
            var msg = '';
            var val;
            if (type === 'checkbox' || type === 'radio') {
                val = $inputs.filter(':checked').length;
                if (required && !val) { msg = 'Please select ' + (type === 'checkbox' ? 'at least one option' : 'an option') + '.'; }
            } else if (type === 'file') {
                if (required && !$i[0].files.length) { msg = label + ' is required.'; }
            } else {
                val = $i.val();
                var empty = Array.isArray(val) ? !val.length : (!val || String(val).trim() === '');
                if (type === 'richtext' && window.tinymce && window.tinymce.get($i.attr('id'))) {
                    empty = $.trim(window.tinymce.get($i.attr('id')).getContent({ format: 'text' })) === '';
                }
                if (required && empty) { msg = label + ' is required.'; }
                else if (!empty && !Array.isArray(val)) {
                    val = String(val).trim();
                    var ml = parseInt($i.attr('minlength'), 10), xl = parseInt($i.attr('maxlength'), 10);
                    if (type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val)) { msg = 'Please enter a valid email address.'; }
                    else if (type === 'phone' && (!/^[0-9+\-\s().]{6,25}$/.test(val) || (val.match(/\d/g) || []).length < 6)) { msg = 'Please enter a valid phone number.'; }
                    else if ((type === 'number' || type === 'repeater') && isNaN(val)) { msg = label + ' must be a number.'; }
                    else if (!isNaN(ml) && val.length < ml) { msg = label + ' must be at least ' + ml + ' characters.'; }
                    else if (!isNaN(xl) && val.length > xl) { msg = label + ' must not exceed ' + xl + ' characters.'; }
                    if (!msg && (type === 'number' || type === 'repeater')) {
                        var n = parseFloat(val), mn = parseFloat($i.attr('min')), mx = parseFloat($i.attr('max'));
                        if (!isNaN(mn) && n < mn) { msg = label + ' must be at least ' + mn + '.'; }
                        if (!isNaN(mx) && n > mx) { msg = label + ' must not be more than ' + mx + '.'; }
                    }
                }
            }
            if (msg) { showError($col, msg); if (!firstBad) { firstBad = $col; } }
        });
        if (firstBad) { scrollTo(firstBad); }
        return !firstBad;
    }

    function scrollTo($el) {
        var top = $el.offset().top - 20;
        if (window.parent !== window) {
            try { window.parent.postMessage({ fbFormScroll: top, slug: CFG.slug }, '*'); } catch (e) { }
        }
        $('html, body').animate({ scrollTop: top }, 250);
    }

    function applyServerErrors(errors) {
        var first = null;
        $.each(errors || {}, function (key, msg) {
            var $col = $form.find('[data-key="' + key + '"]').first();
            if ($col.hasClass('fb-rep-error')) { $col.text(msg).addClass('fb-show'); if (!first) { first = $col; } return; }
            if (!$col.length) { return; }
            showError($col, msg);
            if (!first) { first = $col; }
        });
        if (first) { scrollTo(first); }
    }

    /* ---------------- submit ---------------- */
    $form.on('submit', function (ev) {
        ev.preventDefault();
        $form.find('.fb-rep-error').removeClass('fb-show').text('');
        if (window.tinymce) { window.tinymce.triggerSave(); }
        if (!validate()) {
            $('.fb-form-message').text('Please correct the highlighted fields.').addClass('fb-show');
            return;
        }
        if (!CFG.submitUrl) { // admin edit page: normal POST after client validation
            $.each(intlInstances, function (name, iti) { try { if (iti.getNumber()) { $form.find('[name="' + name + '"]').val(iti.getNumber()); } } catch (e) { } });
            this.submit();
            return;
        }
        var fd = new FormData(this);
        $.each(intlInstances, function (name, iti) {
            try { if (iti.getNumber()) { fd.set(name, iti.getNumber()); } } catch (e) { }
        });
        if ($form.data('preview') === 1 || $form.data('preview') === '1') { fd.set('preview', '1'); }
        var $btn = $form.find('.fb-btn-submit').prop('disabled', true).addClass('fb-loading');
        $.ajax({ url: CFG.submitUrl, method: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
            .done(function (res) {
                if (res && res.ok) {
                    if (res.redirect) {
                        try { (window.top || window).location.href = res.redirect; } catch (e) { window.location.href = res.redirect; }
                        return;
                    }
                    var $ok = $root.find('.fb-success');
                    // the server builds the whole confirmation (message, method description, closing text, button)
                    $root.addClass('fb-submitted');
                    // tell a parent page (e.g. tabbed forms) that this form was submitted
                    if (window.parent !== window) {
                        try { window.parent.postMessage({ fbFormSubmitted: true, slug: CFG.slug }, '*'); } catch (e) { }
                    }
                    var icon = '';
                    if (res.show_icon) {
                        icon = '<div class="fb-success-icon' + (res.icon_style === 'outline' ? ' fb-icon-outline' : '') + '"' + (res.icon_color ? ' style="--fb-icon:' + esc(res.icon_color) + '"' : '') + '>'
                            + (res.icon_style === 'outline' ? '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>' : '&#10003;') + '</div>';
                    }
                    $ok.html(icon + (res.html || '<p>Thank you!</p>')).prop('hidden', false);
                    if (res.payment_url && res.auto_redirect) {
                        $ok.append('<p class="fb-help">Redirecting you to the secure payment page...</p>');
                        setTimeout(function () {
                            try { (window.top || window).location.href = res.payment_url; } catch (e) { window.location.href = res.payment_url; }
                        }, 1500);
                    }
                    $form.remove();
                    scrollTo($ok);
                    queueHeight();
                } else { fail(res); }
            })
            .fail(function (xhr) { fail(xhr.responseJSON || { message: 'Network error. Please check your connection and try again.' }); })
            .always(function () { $btn.prop('disabled', false).removeClass('fb-loading'); });
    });

    function fail(res) {
        res = res || {};
        if (res.tickets && res.tickets.taken) { applyTaken(res.tickets.taken); }
        applyServerErrors(res.errors);
        $('.fb-form-message').text(res.message || 'Something went wrong.').addClass('fb-show');
        Swal.fire({ icon: 'error', title: 'Submission not completed', text: res.message || 'Please review the form and try again.', confirmButtonColor: getComputedStyle($root[0]).getPropertyValue('--fb-primary') || '#011E5B' })
            .then(function () { if (res.reload) { window.location.reload(); } });
    }

    /* ---------------- payment ---------------- */
    function groupTotal() {
        var n = 0;
        $form.find('.fb-rep-count').each(function () {
            if ($(this).closest('.fb-hidden').length || this.disabled) { return; }
            n += parseInt($(this).val(), 10) || 0;
        });
        return n;
    }
    function fmtMoney(v) {
        var P = CFG.payment;
        return P.symbol + Number(v).toLocaleString(undefined, { minimumFractionDigits: P.decimals, maximumFractionDigits: P.decimals });
    }
    function updatePayment() {
        var P = CFG.payment;
        if (!P) { return; }
        var total, parts = [];
        if (P.source === 'field') {
            var raw = $form.find('[name="f__' + P.field + '"]').val();
            var v = parseFloat(String(raw || '').replace(/[^0-9.\-]/g, '')) || 0;
            total = Math.max(0, v + P.base);
            if (P.base > 0 && v > 0) { parts.push(fmtMoney(v) + ' + ' + fmtMoney(P.base)); }
        } else {
            var n = groupTotal();
            total = Math.max(0, P.base + P.per * n);
            if (P.per > 0) { parts.push(n + ' × ' + fmtMoney(P.per)); }
            if (P.base > 0) { parts.push((P.per > 0 ? '+ ' : '') + fmtMoney(P.base)); }
        }
        var free = total <= 0;
        // stand-alone block: hide when nothing is due
        var $block = $form.find('.fb-payment');
        $block.toggleClass('fb-hidden', free).find('input').prop('disabled', free);
        // payment field: stays in the layout, only required when something is due
        var $field = $form.find('.fb-payment-field');
        $field.find('[name=payment_method]').prop('required', !free);
        $field.find('.fb-pay-inline-total').toggle(!free);
        $form.find('.fb-pay-total').text(fmtMoney(total));
        $form.find('.fb-pay-breakdown').text(parts.length ? '(' + parts.join(' ') + ')' : '');
        var $all = $block.add($field);
        var m = $all.find('input[name=payment_method]:checked').val() || $all.find('select[name=payment_method]').val();
        $all.find('.fb-pay-hint').each(function () { $(this).toggle(String($(this).data('for')) === String(m)); });
        queueHeight();
    }
    $form.on('change input', '.fb-rep-count, [name=payment_method]', function () { setTimeout(updatePayment, 0); });
    if (CFG.payment && CFG.payment.source === 'field') {
        $form.on('change input', '[name="f__' + CFG.payment.field + '"]', function () { setTimeout(updatePayment, 0); });
    }
    $form.on('click', '.fb-btn-add, .fb-btn-remove', function () { setTimeout(updatePayment, 50); });

    // "Register more tickets" / "submit another response": reload a fresh form
    $(document).on('click', '[data-fb-again]', function (e) { e.preventDefault(); window.location.reload(); });

    /* ---------------- boot ---------------- */
    initSelects($form);
    initIntl($form);
    initRich($form);
    $form.find('.fb-rep-count').each(function () { syncCount($(this).data('rep')); });
    updateUsedTickets();
    evaluateConditions();
    updatePayment();
    if (window.FB_EDIT_ERRORS) { applyServerErrors(window.FB_EDIT_ERRORS); }
    postHeight();
    $(window).on('load', queueHeight);
    $form.on('select2:open select2:close', 'select', function () { setTimeout(postHeight, 30); });
    if (window.ResizeObserver) { new ResizeObserver(queueHeight).observe(document.querySelector('.fb-wrap') || document.body); }
    setInterval(function () { fetchTaken(false); }, 60000);
})(jQuery);
