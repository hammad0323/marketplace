/* Admin UI helpers */
(function ($) {
    'use strict';
    var A = window.FB_ADMIN || {};
    var FB = window.FB = window.FB || {};

    FB.toast = function (icon, title) {
        Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2600, timerProgressBar: true });
    };

    FB.post = function (data) {
        data.csrf = A.csrf;
        return $.ajax({ url: A.ajax, method: 'POST', data: data, dataType: 'json' }).fail(function (x) {
            Swal.fire({ icon: 'error', title: 'Error', text: (x.responseJSON && x.responseJSON.message) || 'Request failed.' });
        });
    };

    FB.download = function (blob, name) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = name;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    };

    FB.copy = function (text) {
        var done = function () { FB.toast('success', 'Copied to clipboard'); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
        var t = $('<textarea>').val(text).css({ position: 'fixed', left: '-9999px' }).appendTo('body');
        t[0].select(); document.execCommand('copy'); t.remove(); done();
    };

    /* ---------- QR codes (qrcode-generator) ---------- */
    function qrObj(text) { var q = window.qrcode(0, 'M'); q.addData(text); q.make(); return q; }
    FB.qrSvg = function (text) {
        if (!window.qrcode) { return '<div class="text-muted small">QR library not loaded</div>'; }
        return qrObj(text).createSvgTag({ cellSize: 8, margin: 4, scalable: true });
    };
    FB.qrCanvas = function (text, size) {
        var q = qrObj(text), n = q.getModuleCount(), margin = 4;
        var cell = Math.floor(size / (n + margin * 2)) || 1, real = cell * (n + margin * 2);
        var c = document.createElement('canvas'); c.width = c.height = real;
        var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, real, real); ctx.fillStyle = '#000';
        for (var r = 0; r < n; r++) { for (var k = 0; k < n; k++) { if (q.isDark(r, k)) { ctx.fillRect((k + margin) * cell, (r + margin) * cell, cell, cell); } } }
        return c;
    };
    FB.qrDownloadPng = function (text, size, name) { FB.qrCanvas(text, size || 1024).toBlob(function (b) { FB.download(b, name || 'qr.png'); }, 'image/png'); };
    FB.qrPrint = function (text, title) {
        var w = window.open('', '_blank', 'width=700,height=800');
        var img = FB.qrCanvas(text, 1024).toDataURL('image/png');
        var safe = $('<div>').text(title || '').html(), safeUrl = $('<div>').text(text).html();
        w.document.write('<html><head><title>' + safe + '</title><style>body{font-family:Arial,sans-serif;text-align:center;padding:40px}img{width:420px;max-width:90%}h1{font-size:26px}p{color:#444;word-break:break-all}</style></head><body><h1>' + safe + '</h1><img src="' + img + '" onload="window.print()"><p>' + safeUrl + '</p></body></html>');
        w.document.close();
    };

    $(function () {
        (A.flash || []).forEach(function (f) { FB.toast(f.type === 'error' ? 'error' : (f.type === 'warning' ? 'warning' : 'success'), f.msg); });

        $('#sidebarToggle').on('click', function () { $('body').toggleClass('sidebar-open'); });
        $('#sidebarBackdrop').on('click', function () { $('body').removeClass('sidebar-open'); });

        $(document).on('click', '[data-copy]', function (e) { e.preventDefault(); FB.copy($(this).data('copy')); });
        $(document).on('click', '[data-copy-target]', function (e) { e.preventDefault(); FB.copy($($(this).data('copy-target')).val()); });

        $(document).on('submit', 'form.js-confirm', function (e) {
            var form = this;
            if ($(form).data('confirmed')) { return; }
            e.preventDefault();
            var btn = e.originalEvent && e.originalEvent.submitter;
            Swal.fire({ icon: 'warning', title: 'Are you sure?', text: $(form).data('confirm'), showCancelButton: true, confirmButtonText: 'Yes, continue', confirmButtonColor: '#dc3545' })
                .then(function (r) {
                    if (!r.isConfirmed) { return; }
                    $(form).data('confirmed', true);
                    if (btn && btn.name) { $('<input type="hidden">').attr('name', btn.name).val(btn.value).appendTo(form); }
                    form.submit();
                });
        });

        $(document).on('click', '[data-delete-submission]', function (e) {
            e.preventDefault();
            var id = $(this).data('delete-submission'), back = $(this).data('back');
            Swal.fire({ icon: 'warning', title: 'Delete this submission?', text: 'The parent record, all child records and their ticket assignments will be removed. Tickets become available again.', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' })
                .then(function (r) {
                    if (!r.isConfirmed) { return; }
                    FB.post({ action: 'delete_submission', id: id }).done(function (res) {
                        if (res.ok) { if (back) { window.location.href = back; } else { window.location.reload(); } } else { Swal.fire('Error', res.message, 'error'); }
                    });
                });
        });

        $(document).on('click', '[data-delete-child]', function (e) {
            e.preventDefault();
            var id = $(this).data('delete-child');
            Swal.fire({ icon: 'warning', title: 'Delete this child record?', text: 'Its ticket (if any) will be released.', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' })
                .then(function (r) {
                    if (!r.isConfirmed) { return; }
                    FB.post({ action: 'delete_child', id: id }).done(function (res) { if (res.ok) { window.location.reload(); } else { Swal.fire('Error', res.message, 'error'); } });
                });
        });

        $('select.js-select2-admin').each(function () {
            $(this).select2({ width: '100%', allowClear: !!$(this).data('allow-clear'), placeholder: $(this).data('placeholder') || '' });
        });
    });
})(jQuery);
