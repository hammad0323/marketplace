/* Beglet admin behaviour */
(function ($) {
  'use strict';
  var A = window.ADMIN || {};
  $.ajaxSetup({ headers: { 'X-CSRF-Token': A.csrf, 'X-Requested-With': 'XMLHttpRequest' } });

  // Confirm destructive actions
  $(document).on('submit', 'form[data-confirm]', function (e) {
    var form = this;
    if (form.dataset.confirmed) return;
    e.preventDefault();
    Swal.fire({ title: form.dataset.confirm, text: form.dataset.confirmText || '', icon: 'warning', showCancelButton: true, confirmButtonColor: '#214E9B', confirmButtonText: 'Yes, continue' })
      .then(function (r) { if (r.isConfirmed) { form.dataset.confirmed = '1'; form.submit(); } });
  });

  // Colour inputs
  $(document).on('input', '[data-color-for]', function () { $('#' + $(this).data('color-for')).val(this.value.toUpperCase()); });
  $(document).on('input', '.color-input input[type=text]', function () { if (/^#[0-9a-f]{6}$/i.test(this.value)) $(this).siblings('[data-color-for]').val(this.value); });

  // Image preview
  $(document).on('change', 'input[type=file][data-preview]', function () {
    var f = this.files && this.files[0], $p = $(this).siblings('.img-preview');
    if (!f) return;
    if (!$p.length) $p = $('<img class="img-preview mt-2" style="max-width:160px;max-height:110px;border-radius:6px;object-fit:cover">').insertAfter(this);
    $p.attr('src', URL.createObjectURL(f));
  });

  // Slug auto-fill
  $(document).on('input', '[data-slug-source]', function () {
    var $t = $($(this).data('slug-source'));
    if ($t.data('touched')) return;
    $t.val(this.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120));
  });
  $(document).on('input', '[data-slug-target]', function () { $(this).data('touched', true); });

  // Character counters for SEO fields
  $('[data-count]').each(function () {
    var $i = $(this), max = parseInt($i.data('count'), 10), $c = $('<div class="form-text text-end"></div>').insertAfter($i);
    function u() { var n = $i.val().length; $c.text(n + ' / ' + max).toggleClass('text-danger', n > max); }
    $i.on('input', u); u();
  });

  // Sortable lists → POST order
  $('[data-sortable]').each(function () {
    var el = this;
    Sortable.create(el, { handle: '.drag-handle', animation: 180, ghostClass: 'sortable-ghost', onEnd: function () {
      var ids = $(el).children('[data-id]').map(function () { return $(this).data('id'); }).get();
      $.post(A.base + '/admin/ajax', { action: 'reorder', entity: $(el).data('sortable'), ids: ids, csrf_token: A.csrf })
        .done(function (r) { Swal.fire({ toast: true, position: 'bottom-end', timer: 1800, showConfirmButton: false, icon: 'success', title: r.message || 'Order saved' }); })
        .fail(function (x) { Swal.fire('Error', (x.responseJSON && x.responseJSON.message) || 'Could not save order', 'error'); });
    } });
  });

  // Repeater rows (homepage benefits etc.)
  $(document).on('click', '[data-repeater-add]', function () {
    var $wrap = $($(this).data('repeater-add')), $tpl = $wrap.find('template'), max = parseInt($wrap.data('max'), 10) || 10;
    var count = $wrap.find('.repeater-row').length;
    if (count >= max) { Swal.fire('Limit reached', 'You can add up to ' + max + ' items.', 'info'); return; }
    $wrap.find('.repeater-rows').append($tpl.html().replace(/__i__/g, Date.now()));
  });
  $(document).on('click', '[data-repeater-remove]', function () { $(this).closest('.repeater-row').remove(); });

  // Variant rows
  $(document).on('click', '[data-variant-add]', function () {
    var tpl = $('#variantTpl').html().replace(/__i__/g, 'n' + Date.now());
    $('#variantRows').append(tpl);
  });
  $(document).on('click', '[data-variant-remove]', function () { $(this).closest('tr').remove(); });

  // Bulk select
  $(document).on('change', '[data-check-all]', function () { $($(this).data('check-all')).prop('checked', this.checked); });

  // Generic AJAX toggles (status switches)
  $(document).on('change', '[data-toggle-url]', function () {
    var $c = $(this);
    $.post(A.base + '/admin/ajax', { action: 'toggle', entity: $c.data('entity'), id: $c.data('id'), field: $c.data('field'), value: this.checked ? 1 : 0, csrf_token: A.csrf })
      .done(function (r) { Swal.fire({ toast: true, position: 'bottom-end', timer: 1500, showConfirmButton: false, icon: 'success', title: r.message || 'Saved' }); })
      .fail(function (x) { $c.prop('checked', !$c.prop('checked')); Swal.fire('Error', (x.responseJSON && x.responseJSON.message) || 'Could not save', 'error'); });
  });

  // Simple client-side filter for long checkbox/option lists
  $(document).on('input', '[data-filter-list]', function () {
    var q = this.value.toLowerCase();
    $($(this).data('filter-list')).find('[data-filter-item]').each(function () { $(this).toggle($(this).text().toLowerCase().indexOf(q) > -1); });
  });
})(jQuery);

/* Product videos: size check + automatic poster frame (captured in the browser). */
(function () {
  var input = document.querySelector('[data-video-input]');
  if (!input) return;
  var posters = document.querySelector('[data-video-posters]');
  var preview = document.querySelector('[data-video-preview]');
  var max = parseInt(input.getAttribute('data-max-bytes'), 10) || 0;

  function frameOf(file) {
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(file), v = document.createElement('video'), done = false;
      function finish(blob) { if (done) return; done = true; URL.revokeObjectURL(url); resolve(blob); }
      v.muted = true; v.playsInline = true; v.preload = 'auto'; v.src = url;
      v.addEventListener('loadeddata', function () { v.currentTime = Math.min(1, (v.duration || 2) / 3); });
      v.addEventListener('seeked', function () {
        try {
          var w = v.videoWidth, h = v.videoHeight, s = Math.min(1, 1600 / Math.max(w, h));
          var c = document.createElement('canvas'); c.width = Math.round(w * s); c.height = Math.round(h * s);
          c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
          c.toBlob(function (b) { finish(b); }, 'image/jpeg', 0.86);
        } catch (e) { finish(null); }
      });
      v.addEventListener('error', function () { finish(null); });
      setTimeout(function () { finish(null); }, 15000);
    });
  }

  input.addEventListener('change', function () {
    var files = Array.prototype.slice.call(input.files || []);
    posters.value = '';
    preview.textContent = '';
    var tooBig = files.filter(function (f) { return max && f.size > max; });
    if (tooBig.length) {
      var msg = tooBig.map(function (f) { return f.name; }).join(', ') + ' is larger than ' + Math.round(max / 1048576) + ' MB. Please compress it (e.g. with HandBrake or your phone\'s "share as smaller video") and try again.';
      if (window.Swal) Swal.fire({ icon: 'error', title: 'Video too large', text: msg }); else alert(msg);
      input.value = '';
      return;
    }
    if (!files.length) return;
    preview.textContent = 'Preparing ' + files.length + ' video' + (files.length > 1 ? 's' : '') + '…';
    Promise.all(files.map(frameOf)).then(function (blobs) {
      // Posters are matched to videos by position, so attach them only if every frame was captured.
      if (window.DataTransfer && blobs.every(Boolean)) {
        var dt = new DataTransfer();
        blobs.forEach(function (b, i) { dt.items.add(new File([b], 'poster-' + i + '.jpg', { type: 'image/jpeg' })); });
        posters.files = dt.files;
      }
      preview.innerHTML = '';
      files.forEach(function (f, i) {
        var row = document.createElement('div'); row.className = 'd-flex align-items-center gap-2 mb-1';
        if (blobs[i]) { var im = document.createElement('img'); im.src = URL.createObjectURL(blobs[i]); im.style.cssText = 'width:44px;height:55px;object-fit:cover;border-radius:4px'; row.appendChild(im); }
        var t = document.createElement('span'); t.textContent = f.name + ' · ' + (f.size / 1048576).toFixed(1) + ' MB — will upload when you save'; row.appendChild(t);
        preview.appendChild(row);
      });
    });
  });
})();


// ---------- Rich text editor for textareas marked data-editor ----------
(function () {
  var TOOLS = {
    short: ['bold', 'italic', 'underline', '|', 'ul', 'ol', '|', 'link', 'clear'],
    full: ['h2', 'h3', 'p', '|', 'bold', 'italic', 'underline', '|', 'ul', 'ol', 'quote', '|', 'link', 'clear', '|', 'html']
  };
  var DEF = {
    bold: ['bi-type-bold', 'Bold', function () { document.execCommand('bold'); }],
    italic: ['bi-type-italic', 'Italic', function () { document.execCommand('italic'); }],
    underline: ['bi-type-underline', 'Underline', function () { document.execCommand('underline'); }],
    ul: ['bi-list-ul', 'Bullet list', function () { document.execCommand('insertUnorderedList'); }],
    ol: ['bi-list-ol', 'Numbered list', function () { document.execCommand('insertOrderedList'); }],
    h2: ['bi-type-h2', 'Heading', function () { document.execCommand('formatBlock', false, 'h2'); }],
    h3: ['bi-type-h3', 'Sub-heading', function () { document.execCommand('formatBlock', false, 'h3'); }],
    p: ['bi-paragraph', 'Normal text', function () { document.execCommand('formatBlock', false, 'p'); }],
    quote: ['bi-quote', 'Quote', function () { document.execCommand('formatBlock', false, 'blockquote'); }],
    link: ['bi-link-45deg', 'Link', function () {
      var url = window.prompt('Link address (e.g. /shop or https://...)');
      if (!url) return;
      if (!/^(https?:\/\/|\/|mailto:|tel:)/i.test(url)) url = 'https://' + url;
      document.execCommand('createLink', false, url);
    }],
    clear: ['bi-eraser', 'Clear formatting', function () { document.execCommand('removeFormat'); document.execCommand('unlink'); }]
  };
  function toHtml(text) {
    if (!text.trim()) return '';
    if (/<[a-z][\s\S]*>/i.test(text)) return text;
    return text.trim().split(/\n\s*\n/).map(function (p) {
      return '<p>' + p.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/\n/g, '<br>') + '</p>';
    }).join('');
  }
  document.querySelectorAll('textarea[data-editor]').forEach(function (ta) {
    var kind = TOOLS[ta.dataset.editor] ? ta.dataset.editor : 'short';
    var wrap = document.createElement('div'); wrap.className = 'rte';
    var bar = document.createElement('div'); bar.className = 'rte__bar'; bar.setAttribute('role', 'toolbar');
    var area = document.createElement('div'); area.className = 'rte__area form-control'; area.contentEditable = 'true';
    area.style.minHeight = (parseInt(ta.getAttribute('rows'), 10) || 4) * 1.7 + 'em';
    area.innerHTML = toHtml(ta.value);
    var source = false;
    TOOLS[kind].forEach(function (k) {
      if (k === '|') { var s = document.createElement('span'); s.className = 'rte__sep'; bar.appendChild(s); return; }
      var b = document.createElement('button'); b.type = 'button'; b.className = 'rte__btn';
      if (k === 'html') {
        b.innerHTML = '<i class="bi bi-code-slash"></i>'; b.title = 'Edit HTML';
        b.addEventListener('click', function () {
          source = !source; b.classList.toggle('is-on', source);
          if (source) { ta.value = area.innerHTML; ta.hidden = false; area.hidden = true; ta.focus(); }
          else { area.innerHTML = toHtml(ta.value); ta.hidden = true; area.hidden = false; area.focus(); }
          bar.querySelectorAll('.rte__btn').forEach(function (x) { if (x !== b) x.disabled = source; });
        });
      } else {
        b.innerHTML = '<i class="bi ' + DEF[k][0] + '"></i>'; b.title = DEF[k][1];
        b.addEventListener('mousedown', function (e) { e.preventDefault(); });
        b.addEventListener('click', function () { area.focus(); DEF[k][2](); sync(); });
      }
      b.setAttribute('aria-label', b.title); bar.appendChild(b);
    });
    function sync() { if (!source) ta.value = area.innerHTML.replace(/<(p|div)>(\s|&nbsp;|<br\s*\/?>)*<\/\1>/gi, '').replace(/^(<br\s*\/?>|\s)+$/i, ''); }
    area.addEventListener('input', sync);
    area.addEventListener('paste', function (e) {   // paste as plain text so outside styles don't come along
      e.preventDefault();
      var t = (e.clipboardData || window.clipboardData).getData('text/plain');
      document.execCommand('insertText', false, t); sync();
    });
    ta.parentNode.insertBefore(wrap, ta); wrap.appendChild(bar); wrap.appendChild(area); wrap.appendChild(ta);
    ta.hidden = true;
    var lbl = document.querySelector('label[for="' + ta.id + '"]');
    if (lbl) lbl.addEventListener('click', function (e) { e.preventDefault(); area.focus(); });
    if (ta.form) ta.form.addEventListener('submit', sync);
  });
})();
