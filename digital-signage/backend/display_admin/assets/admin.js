/*
 * The Hashir — web Display Manager: core helpers and pages.
 * Talks to the same display_api the Flutter app uses (same database, same
 * rules). The screen editor lives in editor.js; routing/boot in app.js.
 */
(function () {
  'use strict';

  var CFG = window.DS_ADMIN_CONFIG || {};
  var API = (CFG.apiBase || '/display_api').replace(/\/+$/, '');
  var SITE = CFG.siteBase || '/';
  var DS = window.DS = {};

  /* ------------------------------------------------------------ DOM utils */

  function h(tag, attrs) {
    var el = document.createElement(tag);
    if (attrs) {
      for (var k in attrs) {
        var v = attrs[k];
        if (v === null || v === undefined || v === false) continue;
        if (k === 'class') el.className = v;
        else if (k === 'style' && typeof v === 'object') Object.assign(el.style, v);
        else if (k === 'html') el.innerHTML = v;
        else if (k === 'text') el.textContent = v;
        else if (k.slice(0, 2) === 'on' && typeof v === 'function') el.addEventListener(k.slice(2), v);
        else if (k === 'dataset') Object.assign(el.dataset, v);
        else if (k in el && typeof v !== 'string') el[k] = v;
        else el.setAttribute(k, v === true ? '' : v);
      }
    }
    for (var i = 2; i < arguments.length; i++) append(el, arguments[i]);
    return el;
  }
  function append(el, c) {
    if (c === null || c === undefined || c === false) return;
    if (Array.isArray(c)) { c.forEach(function (x) { append(el, x); }); return; }
    el.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
  }
  function icon(name, cls) { return h('span', { class: 'ms ' + (cls || ''), 'aria-hidden': 'true', text: name }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function btn(label, opts) {
    opts = opts || {};
    var b = h('button', { type: 'button', class: 'btn ' + (opts.cls || ''), title: opts.title, onclick: opts.onclick, disabled: opts.disabled });
    if (opts.icon) b.appendChild(icon(opts.icon, 'ic'));
    if (label) b.appendChild(h('span', { class: 'lbl' }, label));
    return b;
  }
  DS.h = h; DS.icon = icon; DS.btn = btn; DS.esc = esc;

  /* ------------------------------------------------------------ session */

  var LS = { token: 'dsa_token', role: 'dsa_role', venue: 'dsa_venue', venueId: 'dsa_venue_id', admin: 'dsa_admin' };
  function lsGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function lsSet(k, v) { try { if (v === null || v === undefined) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) {} }
  function jparse(s) { try { return JSON.parse(s); } catch (e) { return null; } }

  var S = DS.session = {
    token: lsGet(LS.token),
    role: lsGet(LS.role) || 'venue',
    venue: jparse(lsGet(LS.venue)),
    admin: jparse(lsGet(LS.admin)),
    venueId: lsGet(LS.venueId) ? +lsGet(LS.venueId) : null
  };
  DS.isAdmin = function () { return S.role === 'admin'; };
  DS.signedIn = function () { return !!S.token; };
  DS.hasVenue = function () { return !!(S.venue && S.venue.venue_id) || (DS.isAdmin() && S.venueId); };
  DS.setSession = function (data) {
    S.token = data.token; S.role = data.role || 'venue';
    S.venue = data.venue || null; S.admin = data.admin || null;
    S.venueId = S.role === 'admin' ? null : (S.venue && S.venue.venue_id) || null;
    lsSet(LS.token, S.token); lsSet(LS.role, S.role);
    lsSet(LS.venue, S.venue ? JSON.stringify(S.venue) : null);
    lsSet(LS.admin, S.admin ? JSON.stringify(S.admin) : null);
    lsSet(LS.venueId, S.role === 'admin' ? null : S.venueId);
    DS.resetCaches();
  };
  DS.selectVenue = function (venue) {
    S.venue = venue; S.venueId = venue.venue_id;
    lsSet(LS.venue, JSON.stringify(venue)); lsSet(LS.venueId, String(venue.venue_id));
    DS.resetCaches();
  };
  DS.clearSession = function () {
    Object.keys(LS).forEach(function (k) { lsSet(LS[k], null); });
    S.token = null; S.role = 'venue'; S.venue = null; S.admin = null; S.venueId = null;
    DS.resetCaches();
  };

  /* ------------------------------------------------------------ API */

  function ApiError(message, status, errors) { this.message = message; this.status = status; this.errors = errors || {}; }
  ApiError.prototype = Object.create(Error.prototype);

  function headers(json) {
    var hd = {};
    if (json) hd['Content-Type'] = 'application/json';
    if (S.token) hd.Authorization = 'Bearer ' + S.token;
    if (DS.isAdmin() && S.venueId) hd['X-Venue-Id'] = String(S.venueId);
    return hd;
  }
  function handle(status, text) {
    var j = jparse(text);
    if (!j || typeof j !== 'object') throw new ApiError(status >= 500 ? 'The server had a problem (' + status + ').' : 'Unexpected server response.', status);
    if (status === 401 && S.token) {
      DS.clearSession();
      setTimeout(function () { location.hash = '#/login'; }, 0);
    }
    if (!j.success) throw new ApiError(j.message || 'Request failed.', status, j.errors);
    return j;
  }

  /** api('screens.php') / api('update_screen.php', {body: {...}}) → data */
  DS.api = function (path, opts) {
    opts = opts || {};
    var url = API + '/' + path;
    if (opts.query) {
      var q = Object.keys(opts.query).filter(function (k) { return opts.query[k] !== undefined && opts.query[k] !== null; })
        .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(opts.query[k]); }).join('&');
      if (q) url += (url.indexOf('?') >= 0 ? '&' : '?') + q;
    }
    var method = opts.method || (opts.body !== undefined ? 'POST' : 'GET');
    return fetch(url, {
      method: method,
      headers: headers(opts.body !== undefined),
      body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
      cache: 'no-store'
    }).then(function (r) {
      return r.text().then(function (t) { return handle(r.status, t); });
    }, function () {
      throw new ApiError('Could not reach the server. Check your internet connection.', 0);
    }).then(function (j) {
      if (opts.full) return j;
      return j.data;
    });
  };

  /** Multipart upload with progress. */
  DS.upload = function (file, onProgress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', API + '/upload_media.php');
      var hd = headers(false);
      Object.keys(hd).forEach(function (k) { xhr.setRequestHeader(k, hd[k]); });
      xhr.upload.onprogress = function (e) { if (e.lengthComputable && onProgress) onProgress(e.loaded / e.total); };
      xhr.onload = function () { try { resolve(handle(xhr.status, xhr.responseText)); } catch (e) { reject(e); } };
      xhr.onerror = function () { reject(new ApiError('Upload failed — check your connection.', 0)); };
      var fd = new FormData();
      fd.append('file', file);
      xhr.send(fd);
    });
  };

  DS.mediaUrl = function (u) {
    if (!u) return '';
    if (/^(https?:|blob:|data:)/i.test(u) || u.charAt(0) === '/') return u;
    return SITE.replace(/\/?$/, '/') + u;
  };

  /* ------------------------------------------------------------ caches */

  var cache = {};
  DS.resetCaches = function () { cache = {}; };
  function cached(key, ttlMs, loader) {
    var c = cache[key];
    if (c && (!ttlMs || Date.now() - c.t < ttlMs)) return c.p;
    var p = loader().catch(function (e) { delete cache[key]; throw e; });
    cache[key] = { t: Date.now(), p: p };
    return p;
  }
  DS.invalidate = function (key) { delete cache[key]; };

  /** Widgets, designs (with the design-defaults map the renderer needs), templates and layouts. */
  DS.catalog = function () {
    return cached('catalog', 0, function () {
      return Promise.all([
        DS.api('widgets.php'), DS.api('widget_designs.php'), DS.api('templates.php'), DS.api('grids.php')
      ]).then(function (r) {
        var widgets = r[0].widgets || [], designs = r[1].designs || [];
        var byKey = {}, designsByType = {}, defaults = {};
        widgets.forEach(function (w) { byKey[w.widget_key] = w; });
        designs.forEach(function (d) {
          (designsByType[d.widget_key] = designsByType[d.widget_key] || []).push(d);
          (defaults[d.widget_key] = defaults[d.widget_key] || {})[d.design_key] = d.default_properties || {};
        });
        return { widgets: widgets, widgetByKey: byKey, designs: designs, designsByType: designsByType, designDefaults: defaults, templates: r[2].templates || [], grids: r[3].grids || [] };
      });
    });
  };
  DS.venueData = function (fresh) {
    if (fresh) DS.invalidate('venue');
    return cached('venue', 5 * 60 * 1000, function () { return DS.api('venue_data.php', { query: { days: 3 } }); });
  };
  DS.mediaList = function (fresh) {
    if (fresh) DS.invalidate('media');
    return cached('media', 60 * 1000, function () { return DS.api('media.php').then(function (d) { return d.media || []; }); });
  };

  /* ------------------------------------------------------------ feedback */

  var toastBox;
  DS.toast = function (msg, kind, ms) {
    if (!toastBox) { toastBox = h('div', { class: 'toasts', role: 'status', 'aria-live': 'polite' }); document.body.appendChild(toastBox); }
    var t = h('div', { class: 'toast ' + (kind || '') }, msg);
    toastBox.appendChild(t);
    setTimeout(function () { t.style.transition = 'opacity .3s'; t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 320); }, ms || 3200);
  };
  DS.fail = function (e) { DS.toast((e && e.message) || 'Something went wrong.', 'err', 5000); if (window.console) console.warn(e); };

  /** modal({title, body, foot:[buttons], wide}) → {el, close, body} */
  DS.modal = function (o) {
    var prevFocus = document.activeElement;
    var back = h('div', { class: 'backdrop' });
    var body = h('div', { class: 'modal-body' }, o.body);
    var m = h('div', { class: 'modal ' + (o.size || ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': o.title },
      h('div', { class: 'modal-head' }, h('h2', null, o.title), btn('', { cls: 'ghost icon', icon: 'close', title: 'Close', onclick: function () { close(); } })),
      body,
      o.foot ? h('div', { class: 'modal-foot' }, o.foot) : null);
    back.appendChild(m);
    var closed = false;
    function close(v) {
      if (closed) return; closed = true;
      back.remove(); document.removeEventListener('keydown', onKey, true);
      if (o.onClose) o.onClose(v);
      if (prevFocus && prevFocus.focus) try { prevFocus.focus(); } catch (e) {}
    }
    function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } }
    back.addEventListener('mousedown', function (e) { if (e.target === back && !o.sticky) close(); });
    document.addEventListener('keydown', onKey, true);
    document.body.appendChild(back);
    var f = m.querySelector('input,select,textarea,button.primary');
    if (f) setTimeout(function () { f.focus(); }, 30);
    return { el: m, body: body, close: close };
  };
  DS.confirm = function (title, text, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var md = DS.modal({
        title: title,
        body: h('p', null, text),
        foot: [btn('Cancel', { onclick: function () { md.close(false); } }),
          btn(opts.ok || 'OK', { cls: opts.danger ? 'primary' + ' ' : 'primary', onclick: function () { md.close(true); } })],
        onClose: function (v) { resolve(!!v); }
      });
      if (opts.danger) md.el.querySelector('.modal-foot .primary').style.background = 'var(--danger)';
    });
  };
  DS.prompt = function (title, label, value, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var inp = h('input', { class: 'input', value: value || '', maxlength: opts.max || 150 });
      var md = DS.modal({
        title: title,
        body: h('label', { class: 'field' }, h('span', null, label), inp),
        foot: [btn('Cancel', { onclick: function () { md.close(null); } }), btn(opts.ok || 'Save', { cls: 'primary', onclick: done })],
        onClose: function (v) { resolve(v === undefined ? null : v); }
      });
      function done() { var v = inp.value.trim(); if (v) md.close(v); else inp.focus(); }
      inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') done(); });
      setTimeout(function () { inp.select(); }, 40);
    });
  };
  /** Small dropdown anchored to a button. items: [{label, icon, onclick, danger}|'-'] */
  DS.menu = function (anchor, items) {
    var old = document.querySelector('.menu'); if (old) old.remove();
    var m = h('div', { class: 'menu', role: 'menu' });
    items.forEach(function (it) {
      if (!it) return;
      if (it === '-') { m.appendChild(h('hr')); return; }
      m.appendChild(h('button', { type: 'button', role: 'menuitem', class: it.danger ? 'danger' : '', onclick: function () { m.remove(); it.onclick(); } }, icon(it.icon || 'chevron_right', 'ic'), it.label));
    });
    // Fixed to the viewport so it is never clipped by a card or the window edge.
    document.body.appendChild(m);
    var a = anchor.getBoundingClientRect(), mr = m.getBoundingClientRect();
    var top = a.bottom + 4;
    if (top + mr.height > window.innerHeight - 8) top = Math.max(8, a.top - mr.height - 4);
    var left = Math.max(8, Math.min(a.right - mr.width, window.innerWidth - mr.width - 8));
    m.style.position = 'fixed'; m.style.top = top + 'px'; m.style.left = left + 'px'; m.style.right = 'auto'; m.style.marginTop = '0';
    var closeOnScroll = function () { m.remove(); window.removeEventListener('scroll', closeOnScroll, true); };
    window.addEventListener('scroll', closeOnScroll, true);
    setTimeout(function () {
      document.addEventListener('mousedown', function off(e) { if (!m.contains(e.target)) { m.remove(); document.removeEventListener('mousedown', off); } });
    }, 0);
  };
  DS.copy = function (text) {
    var done = function () { DS.toast('Copied to clipboard', 'ok', 1800); };
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text).then(done, fallback);
    fallback();
    function fallback() {
      var t = h('textarea', { style: { position: 'fixed', opacity: '0' } }); t.value = text; document.body.appendChild(t); t.select();
      try { document.execCommand('copy'); done(); } catch (e) { DS.toast('Copy failed — select the text manually.', 'err'); }
      t.remove();
    }
  };
  DS.qrDataUrl = function (text, cell) {
    var q = window.qrcode(0, 'M');
    q.addData(text); q.make();
    return q.createDataURL(cell || 6, 2);
  };
  DS.fmtDate = function (s) {
    if (!s) return '—';
    var d = new Date(String(s).replace(' ', 'T'));
    if (isNaN(d)) return s;
    return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
  };
  DS.ago = function (s) {
    if (!s) return 'never';
    var d = new Date(String(s).replace(' ', 'T'));
    var sec = Math.round((Date.now() - d.getTime()) / 1000);
    if (isNaN(sec)) return s;
    if (sec < 60) return 'just now';
    if (sec < 3600) return Math.floor(sec / 60) + ' min ago';
    if (sec < 86400) return Math.floor(sec / 3600) + ' h ago';
    return Math.floor(sec / 86400) + ' d ago';
  };
  DS.fmtBytes = function (n) {
    n = +n || 0;
    if (n < 1024) return n + ' B';
    if (n < 1048576) return (n / 1024).toFixed(0) + ' KB';
    return (n / 1048576).toFixed(1) + ' MB';
  };

  /* ------------------------------------------------------------ live stages */

  var stages = [];
  /** A read-only rendering of a configuration, using the TV player's renderer. */
  DS.renderStage = function (host, configuration, opts) {
    opts = opts || {};
    var st = new window.SignageRenderer.Stage(host, { mode: opts.mode || 'preview', resolveMedia: DS.mediaUrl });
    stages.push(st);
    Promise.all([DS.catalog(), DS.venueData().catch(function () { return null; })]).then(function (r) {
      st.setData({ configuration: JSON.parse(JSON.stringify(configuration)), designDefaults: r[0].designDefaults, venue: r[1], settings: opts.settings || {} });
    }).catch(function () {});
    return st;
  };
  DS.destroyStages = function () {
    stages.forEach(function (s) { try { s.destroy(); } catch (e) {} });
    stages = [];
  };
  DS.releaseStage = function (st) {
    var i = stages.indexOf(st); if (i >= 0) stages.splice(i, 1);
    try { st.destroy(); } catch (e) {}
  };

  /** Full-screen preview of a configuration (Escape closes). */
  DS.preview = function (configuration, settings, title) {
    var host = h('div', { class: 'pv-stage' });
    var wrap = h('div', { class: 'preview-full' }, host,
      h('div', { class: 'pv-bar' },
        btn('Full screen', { icon: 'fullscreen', cls: 'sm', onclick: function () { if (wrap.requestFullscreen) wrap.requestFullscreen(); } }),
        btn('Close', { icon: 'close', cls: 'sm', onclick: close })));
    document.body.appendChild(wrap);
    var st = DS.renderStage(host, configuration, { settings: settings, mode: 'preview' });
    function close() {
      if (document.fullscreenElement) document.exitFullscreen();
      DS.releaseStage(st); wrap.remove(); document.removeEventListener('keydown', onKey, true);
    }
    function onKey(e) { if (e.key === 'Escape' && !document.fullscreenElement) { e.stopPropagation(); close(); } }
    document.addEventListener('keydown', onKey, true);
  };

  /* ============================================================ pages */

  var P = DS.pages = {};

  function pageHead(title, sub, actions) {
    return h('div', { class: 'page-head' },
      h('div', { class: 'titles' }, h('h1', null, title), sub ? h('p', null, sub) : null),
      h('div', { class: 'actions' }, actions || []));
  }
  function loading() { return h('div', { class: 'loading' }, h('span', { class: 'spinner' })); }
  DS.loading = loading;

  /* ---------------- login ---------------- */
  P.login = function (root) {
    var admin = false;
    var err = h('div', { class: 'err', role: 'alert' });
    var user = h('input', { class: 'input', autocomplete: 'username', required: true });
    var pass = h('input', { class: 'input', type: 'password', autocomplete: 'current-password', required: true });
    var submit = btn('Sign in', { cls: 'primary', onclick: null });
    submit.type = 'submit'; submit.style.width = '100%';
    var userLabel = h('span', null, 'Mosque username');
    var sw = h('a', { href: '#', onclick: function (e) { e.preventDefault(); admin = !admin; render(); } });
    var title = h('h2', { style: { marginBottom: '4px' } });
    var sub = h('p', { class: 'muted small', style: { marginBottom: '16px' } });
    function render() {
      title.textContent = admin ? 'Administrator sign in' : 'Sign in to your mosque';
      sub.textContent = admin ? 'Manage displays for any mosque on The Hashir.' : 'Use the same login as The Hashir mosque dashboard and mobile app.';
      userLabel.textContent = admin ? 'Admin username' : 'Mosque username';
      sw.textContent = admin ? 'Mosque sign in' : 'Administrator sign in';
      err.textContent = '';
    }
    var form = h('form', {
      onsubmit: function (e) {
        e.preventDefault();
        err.textContent = ''; submit.disabled = true;
        DS.api(admin ? 'admin_login.php' : 'login.php', { body: { username: user.value.trim(), password: pass.value, device_label: 'Web Display Manager' } })
          .then(function (d) {
            DS.setSession(d);
            location.hash = admin ? '#/venues' : '#/dashboard';
          }, function (e2) { err.textContent = e2.message; submit.disabled = false; pass.select(); });
      }
    },
      h('label', { class: 'field' }, userLabel, user),
      h('label', { class: 'field' }, h('span', null, 'Password'), pass),
      err, submit);
    render();
    root.appendChild(h('div', { class: 'login' },
      h('div', { class: 'login-card' },
        h('div', { class: 'brand' }, h('img', { src: '../display/assets/icon.svg', alt: '' }), h('div', null, 'The Hashir', h('small', null, 'Display Manager'))),
        title, sub, form,
        h('div', { class: 'switch' }, sw))));
    setTimeout(function () { user.focus(); }, 30);
  };

  /* ---------------- venues (admin) ---------------- */
  P.venues = function (root) {
    var list = h('div', null, loading());
    var q = h('input', { class: 'input', placeholder: 'Search mosques by name or city…', style: { maxWidth: '420px' } });
    var timer;
    q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 250); });
    root.appendChild(h('div', { class: 'page' },
      pageHead('Choose a mosque', 'As an administrator you manage displays on behalf of a mosque. Pick one to continue.'),
      h('div', { style: { marginBottom: '14px' } }, q), list));
    function load() {
      DS.api('admin_venues.php', { query: { q: q.value.trim() } }).then(function (d) {
        list.innerHTML = '';
        if (!d.venues.length) { list.appendChild(h('div', { class: 'card empty' }, 'No mosques match.')); return; }
        var tb = h('tbody');
        d.venues.forEach(function (v) {
          tb.appendChild(h('tr', null,
            h('td', null, h('div', { class: 'row' },
              v.profile_image_url ? h('img', { src: v.profile_image_url, alt: '', style: { width: '32px', height: '32px', objectFit: 'contain', borderRadius: '6px', background: '#F1F4F8' }, onerror: function () { this.style.visibility = 'hidden'; } }) : null,
              h('div', null, h('b', null, v.venue_title), h('div', { class: 'small muted' }, v.city || '')))),
            h('td', null, v.screens + ' / ' + v.screen_limit + ' screens'),
            h('td', null, v.enabled ? h('span', { class: 'badge online' }, 'Enabled') : h('span', { class: 'badge inactive' }, 'Disabled')),
            h('td', { style: { textAlign: 'right' } }, btn('Manage', { cls: 'primary sm', onclick: function () {
              DS.selectVenue({ venue_id: v.venue_id, venue_title: v.venue_title, profile_image_url: v.profile_image_url });
              location.hash = '#/dashboard';
            } }))));
        });
        list.appendChild(h('div', { class: 'card table-wrap' }, h('table', { class: 'tbl' },
          h('thead', null, h('tr', null, h('th', null, 'Mosque'), h('th', null, 'Screens'), h('th', null, 'Display access'), h('th'))), tb)));
      }, function (e) { list.innerHTML = ''; list.appendChild(h('div', { class: 'card empty' }, e.message)); });
    }
    load();
  };

  /* ---------------- dashboard ---------------- */
  P.dashboard = function (root) {
    var page = h('div', { class: 'page' }, loading());
    root.appendChild(page);
    Promise.all([DS.api('dashboard.php'), DS.api('screens.php')]).then(function (r) {
      var d = r[0], screens = r[1].screens || [];
      page.innerHTML = '';
      var limit = d.screens.unlimited ? 'Unlimited' : d.screens.total + ' of ' + d.screens.limit + ' used';
      page.appendChild(pageHead('Assalamu alaikum' + (d.venue_title ? ', ' + d.venue_title : ''), 'Here is what is showing on your displays.', [
        btn('Connect a TV', { icon: 'cast', onclick: function () { location.hash = '#/devices'; } }),
        btn('New screen', { icon: 'add', cls: 'primary', onclick: function () { DS.createScreenDialog(); } })
      ]));
      function stat(n, l, sub) { return h('div', { class: 'card stat' }, h('div', { class: 'n' }, n), h('div', { class: 'l' }, l), sub ? h('div', { class: 'small muted' }, sub) : null); }
      page.appendChild(h('div', { class: 'stats' },
        stat(d.screens.total, 'Screens', limit),
        stat(d.screens.active, 'Published', d.screens.draft + ' draft · ' + d.screens.inactive + ' inactive'),
        stat(d.devices.online + ' / ' + d.devices.total, 'Displays online', 'TVs and browsers paired'),
        stat(screens.filter(function (s) { return s.has_unpublished_changes; }).length, 'Unpublished changes', 'Waiting to be published')));
      page.appendChild(h('div', { class: 'row', style: { marginBottom: '12px' } }, h('h2', null, 'Your screens'), h('span', { class: 'spacer' }), h('a', { href: '#/screens' }, 'Manage all →')));
      page.appendChild(screenGrid(screens.slice(0, 6), function () { P.dashboard(clear(root)); }));
    }, function (e) { page.innerHTML = ''; page.appendChild(h('div', { class: 'card empty' }, e.message)); });
  };
  function clear(el) { DS.destroyStages(); el.innerHTML = ''; return el; }

  /* ---------------- screens ---------------- */
  P.screens = function (root) {
    var page = h('div', { class: 'page' }, pageHead('Screens', 'Each screen has its own address and pairing code. Build it once, show it on any number of TVs.', [
      btn('New screen', { icon: 'add', cls: 'primary', onclick: function () { DS.createScreenDialog(); } })
    ]), loading());
    root.appendChild(page);
    DS.api('screens.php').then(function (d) {
      page.lastChild.remove();
      page.appendChild(screenGrid(d.screens || [], function () { P.screens(clear(root)); }));
    }, function (e) { page.lastChild.remove(); page.appendChild(h('div', { class: 'card empty' }, e.message)); });
  };

  function statusBadges(s) {
    var out = [h('span', { class: 'badge ' + s.status }, s.status)];
    if (s.has_unpublished_changes && s.status !== 'inactive') out.push(h('span', { class: 'badge changes' }, 'Unpublished changes'));
    return out;
  }

  function screenGrid(screens, reload) {
    if (!screens.length) {
      return h('div', { class: 'card empty' },
        h('div', { class: 'big' }, icon('tv')),
        h('h2', null, 'No screens yet'),
        h('p', null, 'Create your first screen from a ready-made template — prayer times and mosque details fill in automatically.'),
        btn('Create a screen', { icon: 'add', cls: 'primary', onclick: function () { DS.createScreenDialog(); } }));
    }
    var grid = h('div', { class: 'screens' });
    var io = window.IntersectionObserver ? new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { io.unobserve(en.target); en.target._load(); } });
    }, { rootMargin: '200px' }) : null;
    screens.forEach(function (s) {
      var stageHost = h('div', { class: 'thumb-stage' });
      var thumb = h('div', { class: 'thumb', title: 'Open the editor', onclick: function () { location.hash = '#/screens/' + s.id + '/edit'; } },
        h('div', { class: 'thumb-badges' }, statusBadges(s)), stageHost);
      thumb._load = function () {
        DS.api('screen.php', { query: { id: s.id } }).then(function (full) { DS.renderStage(stageHost, full.configuration, { settings: full.settings }); }).catch(function () {});
      };
      if (io) io.observe(thumb); else thumb._load();
      var more = btn('', { cls: 'ghost icon', icon: 'more_vert', title: 'More actions' });
      more.onclick = function () { DS.menu(more, screenMenu(s, reload)); };
      grid.appendChild(h('div', { class: 'card screen-card' }, thumb,
        h('div', { class: 'body' },
          h('div', { class: 'name', title: s.name }, s.name),
          h('div', { class: 'meta' }, (s.canvas ? s.canvas.width + '×' + s.canvas.height : '') + ' · ' + s.widgets_count + ' widgets · updated ' + DS.ago(s.updated_at)),
          h('div', { class: 'codes' },
            h('span', { class: 'dot ' + (s.online_devices ? 'on' : '') }),
            h('span', { class: 'muted' }, s.devices_count ? s.online_devices + ' of ' + s.devices_count + ' TV' + (s.devices_count > 1 ? 's' : '') + ' online' : 'No TV connected'),
            h('span', { class: 'spacer' }),
            h('span', { class: 'muted' }, 'Code'), h('span', { class: 'mono' }, s.screen_code || '—'))),
        h('div', { class: 'foot' },
          btn('Edit', { icon: 'edit', cls: 'sm', onclick: function () { location.hash = '#/screens/' + s.id + '/edit'; } }),
          btn('Connect TV', { icon: 'qr_code_2', cls: 'sm', onclick: function () { DS.connectDialog(s, reload); } }),
          h('span', { class: 'spacer' }),
          h('div', { class: 'menu-wrap' }, more))));
    });
    return grid;
  }

  function screenMenu(s, reload) {
    function act(p, body, msg) { return DS.api(p, { body: body }).then(function (d) { if (msg) DS.toast(msg, 'ok'); reload(); return d; }, DS.fail); }
    return [
      { label: 'Preview', icon: 'visibility', onclick: function () { DS.api('screen.php', { query: { id: s.id } }).then(function (f) { DS.preview(f.configuration, f.settings, s.name); }, DS.fail); } },
      { label: 'Open display URL', icon: 'open_in_new', onclick: function () { window.open(s.public_url, '_blank', 'noopener'); } },
      { label: 'Copy display URL', icon: 'link', onclick: function () { DS.copy(s.public_url); } },
      '-',
      s.status !== 'published' || s.has_unpublished_changes
        ? { label: 'Publish now', icon: 'publish', onclick: function () { act('publish_screen.php', { id: s.id, status: 'published' }, 'Published to all displays.'); } } : null,
      s.status === 'published' ? { label: 'Take offline (inactive)', icon: 'pause_circle', onclick: function () { act('publish_screen.php', { id: s.id, status: 'inactive' }, 'Screen is now inactive.'); } } : null,
      s.status === 'inactive' && s.published_version ? { label: 'Re-activate', icon: 'play_circle', onclick: function () { act('publish_screen.php', { id: s.id, status: 'published' }, 'Screen re-activated.'); } } : null,
      { label: 'Rename', icon: 'drive_file_rename_outline', onclick: function () { DS.prompt('Rename screen', 'Screen name', s.name).then(function (n) { if (n) act('update_screen.php', { id: s.id, name: n, save_as_draft: true }, 'Renamed.'); }); } },
      { label: 'Duplicate', icon: 'content_copy', onclick: function () { DS.prompt('Duplicate screen', 'Name for the copy', s.name + ' (copy)').then(function (n) { if (n) act('duplicate_screen.php', { id: s.id, name: n }, 'Copy created — it has its own URL and pairing code.'); }); } },
      { label: 'Version history', icon: 'history', onclick: function () { DS.versionsDialog(s.id, reload); } },
      DS.isAdmin() ? { label: 'Assign to another mosque', icon: 'swap_horiz', onclick: function () { DS.assignScreenDialog(s, reload); } } : null,
      '-',
      { label: 'Delete', icon: 'delete', danger: true, onclick: function () {
        DS.confirm('Delete “' + s.name + '”?', 'TVs showing this screen will stop showing it and return to the pairing screen. This cannot be undone from the app.', { ok: 'Delete', danger: true })
          .then(function (ok) { if (ok) act('delete_screen.php', { id: s.id }, 'Screen deleted.'); });
      } }
    ];
  }
  DS.screenMenu = screenMenu;

  /* ---------------- connect a TV (QR + code) ---------------- */
  DS.connectDialog = function (s, reload) {
    var body = h('div', null, loading());
    var md = DS.modal({ title: 'Connect a TV to “' + s.name + '”', body: body, size: 'wide',
      foot: [btn('Done', { cls: 'primary', onclick: function () { md.close(); } })], onClose: function () { if (changed && reload) reload(); } });
    var changed = false;
    function render(info) {
      body.innerHTML = '';
      var notLive = s.status !== 'published';
      body.appendChild(h('div', { class: 'connect' },
        h('div', { class: 'qr' },
          h('div', { class: 'qr-box' }, info.pairing_url ? h('img', { src: DS.qrDataUrl(info.pairing_url, 8), alt: 'Pairing QR code for ' + s.name }) : h('div', { class: 'muted', style: { padding: '40px 0' } }, 'No pairing code')),
          h('div', { class: 'small muted', style: { marginTop: '6px' } }, 'This QR code only ever opens this screen.')),
        h('div', { class: 'info' },
          h('div', { class: 'small muted' }, 'Pairing code'),
          h('div', { class: 'code-big' }, info.pairing_code ? info.pairing_code.replace(/(\d{3})(\d{3})/, '$1 $2') : '—'),
          h('div', { class: 'small muted', style: { marginBottom: '4px' } }, 'Display address'),
          h('div', { class: 'copy-line' }, h('span', { class: 'mono' }, info.public_url), btn('', { cls: 'ghost icon sm', icon: 'content_copy', title: 'Copy', onclick: function () { DS.copy(info.public_url); } }),
            btn('', { cls: 'ghost icon sm', icon: 'open_in_new', title: 'Open', onclick: function () { window.open(info.public_url, '_blank', 'noopener'); } })),
          notLive ? h('div', { class: 'badge draft', style: { marginBottom: '8px' } }, 'Publish this screen so TVs can show it') : null,
          h('h3', null, 'On the TV or computer'),
          h('ol', { class: 'steps' },
            h('li', null, 'Open the browser and go to ', h('b', null, location.origin + (CFG.playerBase || '/display/'))),
            h('li', null, 'Enter the pairing code above, or scan this QR code with the TV\'s camera — or open the display address directly.'),
            h('li', null, 'The screen starts playing and keeps working offline.')),
          h('div', { class: 'row wrap', style: { marginTop: '12px' } },
            btn('New pairing code', { icon: 'autorenew', cls: 'sm', onclick: rotate }),
            btn('Copy QR link', { icon: 'link', cls: 'sm', onclick: function () { DS.copy(info.pairing_url); } }),
            btn('Download QR', { icon: 'download', cls: 'sm', onclick: function () {
              var a = h('a', { href: DS.qrDataUrl(info.pairing_url, 12), download: 'screen-' + info.screen_code + '-qr.gif' }); document.body.appendChild(a); a.click(); a.remove();
            } })),
          h('p', { class: 'small muted', style: { marginTop: '8px' } }, 'A new pairing code makes the old one stop working. TVs already connected keep playing.'))));
      var devWrap = h('div', { style: { marginTop: '18px' } }, h('h3', { style: { marginBottom: '8px' } }, 'TVs showing this screen'), loading());
      body.appendChild(devWrap);
      DS.api('devices.php').then(function (d) {
        devWrap.lastChild.remove();
        var mine = (d.devices || []).filter(function (x) { return x.screen_id === s.id; });
        if (!mine.length) { devWrap.appendChild(h('p', { class: 'muted small' }, 'None yet. Once a TV pairs it appears here.')); return; }
        mine.forEach(function (dv) {
          devWrap.appendChild(h('div', { class: 'row', style: { padding: '6px 0' } }, h('span', { class: 'dot ' + (dv.online ? 'on' : '') }), h('b', null, dv.name), h('span', { class: 'muted small' }, (dv.platform || '') + ' · seen ' + DS.ago(dv.last_seen_at))));
        });
      }).catch(function () { devWrap.lastChild.remove(); });
    }
    function rotate() {
      DS.confirm('Issue a new pairing code?', 'The current code and QR code will stop working for new TVs.', { ok: 'New code' }).then(function (ok) {
        if (!ok) return;
        DS.api('screen_pairing.php', { body: { id: s.id } }).then(function (info) { changed = true; s.pairing_code = info.pairing_code; s.pairing_url = info.pairing_url; render(info); DS.toast('New pairing code issued.', 'ok'); }, DS.fail);
      });
    }
    if (s.pairing_code && s.pairing_url) render(s);
    else DS.api('screen.php', { query: { id: s.id } }).then(function (f) { render(f); }, DS.fail);
  };

  /* ---------------- create a screen ---------------- */
  DS.createScreenDialog = function () {
    var body = h('div', null, loading());
    var state = { tab: 'template', template_id: null, grid_id: null, orientation: 'landscape' };
    var create = btn('Create screen', { cls: 'primary', onclick: submit });
    var md = DS.modal({ title: 'New screen', body: body, size: 'wide', foot: [btn('Cancel', { onclick: function () { md.close(); } }), create] });
    var name = h('input', { class: 'input', placeholder: 'e.g. Main hall TV', maxlength: 150 });
    var cat;
    DS.catalog().then(function (c) {
      cat = c;
      var def = c.templates.filter(function (t) { return t.is_default; })[0] || c.templates[0];
      if (def) state.template_id = def.id;
      render();
    }, function (e) { body.innerHTML = ''; body.appendChild(h('p', null, e.message)); });

    function gridOf(id) { return cat.grids.filter(function (g) { return g.id === id; })[0]; }
    function mini(gridCfg) {
      var m = h('div', { class: 'mini' });
      if (state.orientation === 'portrait') { m.style.aspectRatio = '9 / 16'; m.style.maxHeight = '120px'; m.style.margin = '0 auto 6px'; }
      if (gridCfg && gridCfg.areas) gridCfg.areas.forEach(function (a) {
        m.appendChild(h('i', { style: { left: a.x / gridCfg.cols * 100 + '%', top: a.y / gridCfg.rows * 100 + '%', width: a.w / gridCfg.cols * 100 + '%', height: a.h / gridCfg.rows * 100 + '%' } }));
      });
      return m;
    }
    function render() {
      body.innerHTML = '';
      var tabs = h('div', { class: 'tabs' });
      [['template', 'Start from a template'], ['grid', 'Start from a layout'], ['blank', 'Blank screen']].forEach(function (t) {
        tabs.appendChild(h('button', { type: 'button', class: state.tab === t[0] ? 'on' : '', onclick: function () { state.tab = t[0]; render(); } }, t[1]));
      });
      var orient = h('div', { class: 'chips' });
      [['landscape', 'Landscape 1920×1080'], ['portrait', 'Portrait 1080×1920']].forEach(function (o) {
        orient.appendChild(h('span', { class: 'chip' + (state.orientation === o[0] ? ' on' : ''), onclick: function () { state.orientation = o[0]; render(); } }, o[1]));
      });
      body.appendChild(h('div', { class: 'grid2' },
        h('label', { class: 'field' }, h('span', null, 'Screen name'), name),
        h('div', { class: 'field' }, h('span', null, 'Orientation'), orient)));
      body.appendChild(tabs);
      var picks = h('div', { class: 'pick-grid' });
      if (state.tab === 'template') {
        cat.templates.forEach(function (t) {
          var g = gridOf(t.grid_id);
          picks.appendChild(h('button', { type: 'button', class: 'pick' + (state.template_id === t.id ? ' on' : ''), onclick: function () { state.template_id = t.id; render(); } },
            mini(g && g.grid_config), h('b', null, t.name), h('small', { title: t.description || '' }, t.description || t.category || '')));
        });
      } else if (state.tab === 'grid') {
        if (!state.grid_id && cat.grids[0]) state.grid_id = cat.grids[0].id;
        cat.grids.forEach(function (g) {
          picks.appendChild(h('button', { type: 'button', class: 'pick' + (state.grid_id === g.id ? ' on' : ''), onclick: function () { state.grid_id = g.id; render(); } },
            mini(g.grid_config), h('b', null, g.name), h('small', null, g.is_custom ? 'Your layout' : (g.description || g.category || ''))));
        });
      } else {
        picks.appendChild(h('p', { class: 'muted' }, 'An empty full-screen area. Add widgets and split it into zones in the editor.'));
      }
      body.appendChild(picks);
      if (!name.value) setTimeout(function () { name.focus(); }, 30);
    }
    function submit() {
      var n = name.value.trim();
      if (!n) { name.focus(); DS.toast('Give the screen a name.', 'err'); return; }
      var b = { name: n, canvas: state.orientation === 'portrait' ? { width: 1080, height: 1920 } : { width: 1920, height: 1080 } };
      if (state.tab === 'template' && state.template_id) b.template_id = state.template_id;
      if (state.tab === 'grid' && state.grid_id) b.grid_id = state.grid_id;
      create.disabled = true;
      DS.api('create_screen.php', { body: b }).then(function (d) {
        md.close();
        DS.toast('Screen created. Its display code is ' + d.screen_code + '.', 'ok', 4500);
        location.hash = '#/screens/' + d.id + '/edit';
      }, function (e) { create.disabled = false; DS.fail(e); });
    }
  };

  /* ---------------- versions ---------------- */
  DS.versionsDialog = function (id, onRestored) {
    var body = h('div', null, loading());
    var md = DS.modal({ title: 'Version history', body: body, foot: [btn('Close', { onclick: function () { md.close(); } })] });
    DS.api('screen_versions.php', { query: { id: id } }).then(function (d) {
      body.innerHTML = '';
      body.appendChild(h('p', { class: 'muted small' }, 'Every save keeps a version. Restoring one makes it the current draft — publish it to send it to the TVs.'));
      (d.versions || []).forEach(function (v) {
        body.appendChild(h('div', { class: 'row', style: { padding: '8px 0', borderBottom: '1px solid var(--border)' } },
          h('b', null, 'v' + v.version_number),
          v.is_published ? h('span', { class: 'badge published' }, 'Live') : null,
          h('span', { class: 'muted small' }, DS.fmtDate(v.created_at) + ' · ' + v.widgets_count + ' widgets'),
          h('span', { class: 'spacer' }),
          btn('Restore', { cls: 'sm', onclick: function () {
            DS.api('screen_versions.php', { body: { id: id, version: v.version_number } }).then(function (s) {
              DS.toast('Version ' + v.version_number + ' restored as a draft.', 'ok'); md.close(); if (onRestored) onRestored(s);
            }, DS.fail);
          } })));
      });
    }, function (e) { body.innerHTML = ''; body.appendChild(h('p', null, e.message)); });
  };

  /* ---------------- assign to mosque (admin) ---------------- */
  DS.assignScreenDialog = function (s, reload) {
    var q = h('input', { class: 'input', placeholder: 'Search mosques…' });
    var list = h('div', { style: { marginTop: '10px', maxHeight: '320px', overflow: 'auto' } });
    var md = DS.modal({ title: 'Assign “' + s.name + '” to a mosque', body: h('div', null,
      h('p', { class: 'small muted' }, 'The screen, its design and its connected TVs move to the chosen mosque. Its mosque widgets then show that mosque\'s prayer times and details.'), q, list),
    foot: [btn('Cancel', { onclick: function () { md.close(); } })] });
    var t;
    function load() {
      DS.api('admin_venues.php', { query: { q: q.value.trim() } }).then(function (d) {
        list.innerHTML = '';
        d.venues.filter(function (v) { return v.venue_id !== S.venueId; }).forEach(function (v) {
          list.appendChild(h('div', { class: 'row', style: { padding: '7px 0', borderBottom: '1px solid var(--border)' } },
            h('div', { style: { flex: 1 } }, h('b', null, v.venue_title), h('div', { class: 'small muted' }, (v.city || '') + ' · ' + v.screens + ' screens')),
            btn('Assign', { cls: 'sm primary', onclick: function () {
              DS.api('assign_screen.php', { body: { id: s.id, venue_id: v.venue_id } }).then(function () { DS.toast('Moved to ' + v.venue_title + '.', 'ok'); md.close(); reload(); }, DS.fail);
            } })));
        });
      }, DS.fail);
    }
    q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(load, 250); });
    load();
  };

  /* ---------------- media library ---------------- */
  /** Media grid. opts.pick(type) → returns a promise resolving to the chosen item (modal mode). */
  function mediaLibrary(container, opts) {
    opts = opts || {};
    var filter = opts.type || '';
    var grid = h('div', { class: 'media-grid' });
    var prog = h('div', { class: 'progress hidden' }, h('i'));
    var file = h('input', { type: 'file', accept: filter === 'video' ? 'video/mp4,video/webm' : filter === 'image' ? 'image/*' : 'image/*,video/mp4,video/webm', multiple: true, class: 'hidden' });
    var drop = h('div', { class: 'drop' },
      h('div', null, icon('cloud_upload'), ' Drag files here or ', h('a', { href: '#', onclick: function (e) { e.preventDefault(); file.click(); } }, 'choose files')),
      h('div', { class: 'small' }, 'Images (JPG, PNG, WebP, GIF) and videos (MP4, WebM). Large videos: use H.264 MP4 at 1080p for the smoothest playback on TVs.'),
      prog, file);
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
    drop.addEventListener('drop', function (e) { uploadAll(e.dataTransfer.files); });
    file.addEventListener('change', function () { uploadAll(file.files); file.value = ''; });
    container.appendChild(drop);
    container.appendChild(grid);

    function uploadAll(files) {
      files = Array.prototype.slice.call(files || []);
      if (!files.length) return;
      prog.classList.remove('hidden');
      var i = 0, last = null;
      (function next() {
        if (i >= files.length) { prog.classList.add('hidden'); DS.invalidate('media'); load(last); return; }
        var f = files[i++];
        DS.upload(f, function (p) { prog.firstChild.style.width = Math.round(((i - 1) + p) / files.length * 100) + '%'; })
          .then(function (j) { last = j.data; DS.toast(j.message || 'Uploaded.', 'ok'); }, DS.fail).then(next);
      })();
    }
    function load(select) {
      grid.innerHTML = '';
      grid.appendChild(loading());
      DS.mediaList(true).then(function (items) {
        grid.innerHTML = '';
        items = items.filter(function (m) { return !filter || m.file_type === filter; });
        if (!items.length) { grid.appendChild(h('p', { class: 'muted' }, 'Nothing here yet — upload a file above.')); return; }
        items.forEach(function (m) {
          var th = h('div', { class: 'mthumb' });
          if (m.file_type === 'image') th.style.backgroundImage = 'url("' + DS.mediaUrl(m.url).replace(/"/g, '%22') + '")';
          else th.appendChild(h('video', { src: DS.mediaUrl(m.url) + '#t=0.5', muted: true, preload: 'metadata', playsinline: true }));
          var del = btn('', { cls: 'icon sm danger mdel', icon: 'delete', title: 'Delete', onclick: function (e) {
            e.stopPropagation();
            DS.confirm('Delete this file?', 'Screens that use it will show an empty space until you choose another file.', { ok: 'Delete', danger: true }).then(function (ok) {
              if (ok) DS.api('delete_media.php', { body: { id: m.id } }).then(function () { DS.toast('Deleted.', 'ok'); load(); }, DS.fail);
            });
          } });
          var item = h('div', { class: 'media-item' + (opts.onPick ? ' pickable' : '') + (select && select.id === m.id ? ' on' : ''), title: m.file_name },
            th, h('div', { class: 'mcap' }, (m.file_type === 'video' ? '🎬 ' : '') + m.file_name + ' · ' + DS.fmtBytes(m.file_size)), opts.onPick ? null : del);
          if (opts.onPick) item.addEventListener('click', function () { opts.onPick(m); });
          grid.appendChild(item);
        });
      }, function (e) { grid.innerHTML = ''; grid.appendChild(h('p', null, e.message)); });
    }
    load();
    return { reload: load };
  }
  DS.pickMedia = function (type) {
    return new Promise(function (resolve) {
      var body = h('div');
      var md = DS.modal({ title: type === 'video' ? 'Choose a video' : 'Choose an image', body: body, size: 'xwide', onClose: function (v) { resolve(v || null); } });
      mediaLibrary(body, { type: type, onPick: function (m) { md.close(m); } });
    });
  };
  P.media = function (root) {
    var page = h('div', { class: 'page' }, pageHead('Media library', 'Images and videos for your screens. Files are cached on each TV so they keep playing offline.'));
    root.appendChild(page);
    mediaLibrary(page, {});
  };

  /* ---------------- devices ---------------- */
  P.devices = function (root, claimCode) {
    var page = h('div', { class: 'page' });
    root.appendChild(page);
    var list = h('div', null, loading());
    page.appendChild(pageHead('Displays', 'TVs, players and browsers connected to your screens.', [
      btn('Add display by code', { icon: 'add_to_queue', cls: 'primary', onclick: function () { claimDialog(''); } })
    ]));
    page.appendChild(h('div', { class: 'card card-pad', style: { marginBottom: '16px' } },
      h('div', { class: 'row wrap' }, icon('tv'), h('div', { style: { flex: 1, minWidth: '220px' } },
        h('b', null, 'Two ways to connect a TV'),
        h('div', { class: 'small muted' }, '1) On the TV open ', h('b', null, location.origin + (CFG.playerBase || '/display/')), ' and enter the screen\'s 6-digit pairing code (Screens → Connect TV).  2) Or type the code the TV shows here with “Add display by code”.')))));
    page.appendChild(list);
    var screens = [];
    function load() {
      Promise.all([DS.api('devices.php'), DS.api('screens.php')]).then(function (r) {
        screens = r[1].screens || [];
        list.innerHTML = '';
        var devs = r[0].devices || [];
        if (!devs.length) { list.appendChild(h('div', { class: 'card empty' }, h('div', { class: 'big' }, icon('connected_tv')), h('h2', null, 'No displays yet'), h('p', null, 'Connect a TV with a pairing code or by scanning a screen\'s QR code.'))); return; }
        var tb = h('tbody');
        devs.forEach(function (d) {
          var sel = h('select', { class: 'input sm', style: { maxWidth: '220px' } }, h('option', { value: '' }, '— Not assigned —'),
            screens.map(function (s) { return h('option', { value: s.id, selected: s.id === d.screen_id }, s.name + (s.status !== 'published' ? ' (' + s.status + ')' : '')); }));
          sel.addEventListener('change', function () {
            if (!sel.value) return;
            DS.api('devices.php', { body: { action: 'assign', id: d.id, screen_id: +sel.value } }).then(function (x, m) { DS.toast('The display will switch on its next sync.', 'ok'); }, function (e) { DS.fail(e); load(); });
          });
          var more = btn('', { cls: 'ghost icon sm', icon: 'more_vert' });
          more.onclick = function () {
            DS.menu(more, [
              { label: 'Rename', icon: 'edit', onclick: function () { DS.prompt('Rename display', 'Name', d.name, { max: 100 }).then(function (n) { if (n) DS.api('devices.php', { body: { action: 'rename', id: d.id, name: n } }).then(load, DS.fail); }); } },
              { label: 'Disconnect', icon: 'link_off', danger: true, onclick: function () {
                DS.confirm('Disconnect “' + d.name + '”?', 'It stops playing and goes back to the pairing screen.', { ok: 'Disconnect', danger: true }).then(function (ok) {
                  if (ok) DS.api('devices.php', { body: { action: 'unpair', id: d.id } }).then(function () { DS.toast('Display disconnected.', 'ok'); load(); }, DS.fail);
                });
              } }
            ]);
          };
          var c = d.cache || {};
          tb.appendChild(h('tr', null,
            h('td', null, h('div', { class: 'row' }, h('span', { class: 'dot ' + (d.online ? 'on' : '') }), h('div', null, h('b', null, d.name), h('div', { class: 'small muted' }, [d.platform, d.resolution, d.app_version ? 'v' + d.app_version : ''].filter(Boolean).join(' · '))))),
            h('td', null, d.online ? h('span', { class: 'badge online' }, 'Online') : h('span', { class: 'badge offline' }, 'Offline'), h('div', { class: 'small muted' }, 'seen ' + DS.ago(d.last_seen_at))),
            h('td', null, sel),
            h('td', { class: 'small' }, c.total ? (c.cached + '/' + c.total + ' files · ' + DS.fmtBytes(c.bytes)) : '—', h('div', { class: 'small muted' }, c.offline_ready ? 'Ready for offline' : (c.sw === false ? 'Online-only browser' : ''))),
            h('td', { style: { textAlign: 'right' } }, h('div', { class: 'menu-wrap', style: { display: 'inline-block' } }, more))));
        });
        list.appendChild(h('div', { class: 'card table-wrap' }, h('table', { class: 'tbl' },
          h('thead', null, h('tr', null, h('th', null, 'Display'), h('th', null, 'Status'), h('th', null, 'Showing'), h('th', null, 'Offline cache'), h('th'))), tb)));
      }, function (e) { list.innerHTML = ''; list.appendChild(h('div', { class: 'card empty' }, e.message)); });
    }
    function claimDialog(code) {
      var inp = h('input', { class: 'input mono', value: code || '', placeholder: 'e.g. 5RNSKN', maxlength: 12, style: { fontSize: '20px', letterSpacing: '4px', textTransform: 'uppercase', height: '46px' } });
      var name = h('input', { class: 'input', placeholder: 'e.g. Prayer hall TV', maxlength: 100 });
      var scr = h('select', { class: 'input' });
      function fill() { scr.innerHTML = ''; screens.forEach(function (s) { scr.appendChild(h('option', { value: s.id }, s.name)); }); }
      var go = btn('Connect display', { cls: 'primary', onclick: function () {
        var c = inp.value.replace(/\s+/g, '').toUpperCase();
        if (!c) { inp.focus(); return; }
        if (!scr.value) { DS.toast('Create a screen first.', 'err'); return; }
        go.disabled = true;
        DS.api('devices.php', { body: { action: 'claim', code: c, screen_id: +scr.value, name: name.value.trim() || undefined } }).then(function () {
          DS.toast('Display connected. It will start playing within a few seconds.', 'ok', 4500); md.close(); if (location.hash.indexOf('/claim/') >= 0) location.hash = '#/devices'; else load();
        }, function (e) { go.disabled = false; DS.fail(e); });
      } });
      var md = DS.modal({ title: 'Add a display', body: h('div', null,
        h('p', { class: 'small muted' }, 'Open ', h('b', null, location.origin + (CFG.playerBase || '/display/')), ' on the TV. It shows a short code — type it here.'),
        h('label', { class: 'field' }, h('span', null, 'Code shown on the TV'), inp),
        h('label', { class: 'field' }, h('span', null, 'Show this screen'), scr),
        h('label', { class: 'field' }, h('span', null, 'Display name (optional)'), name)),
      foot: [btn('Cancel', { onclick: function () { md.close(); } }), go] });
      if (screens.length) fill(); else DS.api('screens.php').then(function (d) { screens = d.screens || []; fill(); });
    }
    load();
    if (claimCode) claimDialog(claimCode);
  };

  /* ---------------- settings/about ---------------- */
  P.help = function (root) {
    root.appendChild(h('div', { class: 'page' }, pageHead('Help', 'How the display system works.'),
      h('div', { class: 'card card-pad stack' },
        h('h3', null, 'Screens, drafts and publishing'),
        h('p', null, 'Changes you make in the editor are saved as a draft. TVs keep showing the last published version until you press Publish — then every TV showing the screen updates within about a minute, without a black flash.'),
        h('h3', null, 'Offline playback'),
        h('p', null, 'Each TV downloads the screen\'s images and videos and keeps them. If the internet drops, it keeps playing the last version it received, and prayer times for the next 7 days are stored on the TV. Smart-TV browsers vary: on very old TVs offline storage can be limited — for mission-critical screens use an Android TV box or a computer in kiosk mode.'),
        h('h3', null, 'Mosque information'),
        h('p', null, 'Prayer times, Jummah, events, programs, services, announcements and your logo come from your mosque profile on The Hashir. Update them there; screens pick up the changes automatically.'))));
  };
})();
