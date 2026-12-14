/*
 * The Hashir Signage — core helpers shared by every page of the web app:
 * DOM helpers, icons, session, API client, dialogs and toasts.
 * Talks to the same display_api (same database, same accounts) as the
 * Flutter app.
 */
(function () {
  'use strict';

  var CFG = window.SIGNAGE_CONFIG || {};
  var API = (CFG.apiBase || '/display_api').replace(/\/+$/, '');
  var S = window.SG = {};
  S.cfg = CFG;

  /* ------------------------------------------------------------ DOM */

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
  S.h = h;

  /** SVG icon from the bundled Material Design Icons set. */
  S.icon = function (name, cls) {
    var d = (window.UiIcons || {})[name] || (window.DesignIcons || {})[name] || '';
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('class', 'ic ' + (cls || ''));
    svg.setAttribute('aria-hidden', 'true');
    var p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    p.setAttribute('d', d);
    svg.appendChild(p);
    return svg;
  };
  /** Button: btn('Save', {icon, cls, onclick, title}) */
  S.btn = function (label, o) {
    o = o || {};
    var b = h('button', { type: o.type || 'button', class: 'btn ' + (o.cls || ''), title: o.title || null, onclick: o.onclick, disabled: o.disabled });
    if (o.icon) b.appendChild(S.icon(o.icon));
    if (label) b.appendChild(h('span', null, label));
    if (!label && o.title) b.setAttribute('aria-label', o.title);
    return b;
  };
  S.clear = function (el) { while (el.firstChild) el.removeChild(el.firstChild); return el; };
  S.loading = function () { return h('div', { class: 'loading' }, h('span', { class: 'spinner' })); };

  /* ------------------------------------------------------------ storage */

  function lsGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function lsSet(k, v) { try { if (v === null || v === undefined) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* private mode */ } }
  function jparse(s) { try { return JSON.parse(s); } catch (e) { return null; } }
  S.lsGet = lsGet; S.lsSet = lsSet; S.jparse = jparse;

  /* ------------------------------------------------------------ session */

  // Same keys as the classic Display Manager, so one sign-in works for both.
  var LS = { token: 'dsa_token', role: 'dsa_role', venue: 'dsa_venue', venueId: 'dsa_venue_id', admin: 'dsa_admin' };
  var sess = S.session = {
    token: lsGet(LS.token),
    role: lsGet(LS.role) || 'venue',
    venue: jparse(lsGet(LS.venue)),
    admin: jparse(lsGet(LS.admin)),
    venueId: lsGet(LS.venueId) ? +lsGet(LS.venueId) : null
  };
  S.isAdmin = function () { return sess.role === 'admin'; };
  S.signedIn = function () { return !!sess.token; };
  S.hasVenue = function () { return !!(sess.venue && sess.venue.venue_id) || (S.isAdmin() && !!sess.venueId); };
  S.setSession = function (d) {
    sess.token = d.token; sess.role = d.role || 'venue';
    sess.venue = d.venue || null; sess.admin = d.admin || null;
    sess.venueId = sess.role === 'admin' ? null : (sess.venue && sess.venue.venue_id) || null;
    lsSet(LS.token, sess.token); lsSet(LS.role, sess.role);
    lsSet(LS.venue, sess.venue ? JSON.stringify(sess.venue) : null);
    lsSet(LS.admin, sess.admin ? JSON.stringify(sess.admin) : null);
    lsSet(LS.venueId, sess.role === 'admin' ? null : sess.venueId);
    S.resetCaches();
  };
  S.selectVenue = function (v) {
    sess.venue = v; sess.venueId = v.venue_id;
    lsSet(LS.venue, JSON.stringify(v)); lsSet(LS.venueId, String(v.venue_id));
    S.resetCaches();
  };
  S.clearSession = function () {
    Object.keys(LS).forEach(function (k) { lsSet(LS[k], null); });
    sess.token = null; sess.role = 'venue'; sess.venue = null; sess.admin = null; sess.venueId = null;
    S.resetCaches();
  };

  /* ------------------------------------------------------------ API */

  function ApiError(message, status, errors) { this.message = message; this.status = status; this.errors = errors || {}; }
  ApiError.prototype = Object.create(Error.prototype);

  function headers(json) {
    var hd = {};
    if (json) hd['Content-Type'] = 'application/json';
    if (sess.token) hd.Authorization = 'Bearer ' + sess.token;
    if (S.isAdmin() && sess.venueId) hd['X-Venue-Id'] = String(sess.venueId);
    return hd;
  }
  function handle(status, text) {
    var j = jparse(text);
    if (!j || typeof j !== 'object') throw new ApiError(status >= 500 ? 'The server had a problem (' + status + ').' : 'Unexpected server response.', status);
    if (status === 401 && sess.token) {
      S.clearSession();
      setTimeout(function () { location.hash = '#/login'; }, 0);
    }
    if (!j.success) throw new ApiError(j.message || 'Request failed.', status, j.errors);
    return j;
  }
  /** api('designs.php') / api('update_design.php', {body}) → data */
  S.api = function (path, o) {
    o = o || {};
    var url = API + '/' + path;
    if (o.query) {
      var q = Object.keys(o.query).filter(function (k) { return o.query[k] !== undefined && o.query[k] !== null && o.query[k] !== ''; })
        .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o.query[k]); }).join('&');
      if (q) url += (url.indexOf('?') >= 0 ? '&' : '?') + q;
    }
    return fetch(url, {
      method: o.method || (o.body !== undefined ? 'POST' : 'GET'),
      headers: headers(o.body !== undefined),
      body: o.body !== undefined ? JSON.stringify(o.body) : undefined,
      cache: 'no-store',
      keepalive: !!o.keepalive
    }).then(function (r) {
      return r.text().then(function (t) { return handle(r.status, t); });
    }, function () {
      throw new ApiError('Could not reach the server. Check your internet connection.', 0);
    }).then(function (j) { return o.full ? j : j.data; });
  };
  S.upload = function (file, onProgress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', API + '/upload_media.php');
      var hd = headers(false);
      Object.keys(hd).forEach(function (k) { xhr.setRequestHeader(k, hd[k]); });
      xhr.upload.onprogress = function (e) { if (e.lengthComputable && onProgress) onProgress(e.loaded / e.total); };
      xhr.onload = function () { try { resolve(handle(xhr.status, xhr.responseText).data); } catch (e) { reject(e); } };
      xhr.onerror = function () { reject(new ApiError('Upload failed. Check your connection.', 0)); };
      var fd = new FormData();
      fd.append('file', file);
      xhr.send(fd);
    });
  };
  /** Media paths from the API ("display_api/uploads/...") → URL the browser can load. */
  S.mediaUrl = function (u) {
    if (!u) return '';
    if (/^(https?:|blob:|data:)/i.test(u) || u.charAt(0) === '/') return u;
    return (CFG.siteBase || '/').replace(/\/?$/, '/') + u;
  };

  /* ------------------------------------------------------------ caches */

  var cache = {};
  S.resetCaches = function () { cache = {}; };
  S.cached = function (key, ttl, loader) {
    var c = cache[key];
    if (c && (!ttl || Date.now() - c.t < ttl)) return c.p;
    var p = loader().catch(function (e) { delete cache[key]; throw e; });
    cache[key] = { t: Date.now(), p: p };
    return p;
  };
  S.invalidate = function (key) { delete cache[key]; };
  /** The signed-in mosque's live data (prayer times, Jumu'ah, events...) for previews. */
  S.venueData = function (fresh) {
    if (fresh) S.invalidate('venue');
    return S.cached('venue', 5 * 60000, function () {
      return S.api('venue_data.php', { query: { days: 7 } }).catch(function () { return window.DesignSample ? window.DesignSample() : {}; });
    });
  };
  S.templates = function (fresh) {
    if (fresh) S.invalidate('templates');
    return S.cached('templates', 10 * 60000, function () { return S.api('design_templates.php'); });
  };
  S.mediaList = function (fresh) {
    if (fresh) S.invalidate('media');
    return S.cached('media', 60000, function () { return S.api('media.php').then(function (d) { return d.media || []; }); });
  };

  /* ------------------------------------------------------------ feedback */

  var toastBox;
  S.toast = function (msg, kind, ms) {
    if (!toastBox) { toastBox = h('div', { class: 'toasts', role: 'status', 'aria-live': 'polite' }); document.body.appendChild(toastBox); }
    var t = h('div', { class: 'toast ' + (kind || '') }, S.icon(kind === 'err' ? 'alert-circle-outline' : 'check'), h('span', null, msg));
    toastBox.appendChild(t);
    setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 300); }, ms || 3000);
  };
  S.fail = function (e) { S.toast((e && e.message) || 'Something went wrong.', 'err', 5000); if (window.console) console.warn(e); };

  /** modal({title, body, foot, size, onClose, sticky}) → {el, body, close} */
  S.modal = function (o) {
    var prev = document.activeElement;
    var back = h('div', { class: 'backdrop' });
    var body = h('div', { class: 'modal-body' }, o.body);
    var m = h('div', { class: 'modal ' + (o.size || ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': o.title || 'Dialog' },
      o.title !== false ? h('div', { class: 'modal-head' }, h('h2', null, o.title), S.btn('', { cls: 'ghost icon', icon: 'close', title: 'Close', onclick: function () { close(); } })) : null,
      body, o.foot ? h('div', { class: 'modal-foot' }, o.foot) : null);
    back.appendChild(m);
    var closed = false;
    function close(v) {
      if (closed) return; closed = true;
      back.classList.add('out');
      setTimeout(function () { back.remove(); }, 160);
      document.removeEventListener('keydown', onKey, true);
      if (o.onClose) o.onClose(v);
      if (prev && prev.focus) try { prev.focus(); } catch (e) { /* ignore */ }
    }
    function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } }
    back.addEventListener('mousedown', function (e) { if (e.target === back && !o.sticky) close(); });
    document.addEventListener('keydown', onKey, true);
    document.body.appendChild(back);
    var f = m.querySelector('input:not([type=hidden]),select,textarea,.btn.primary');
    if (f) setTimeout(function () { f.focus(); }, 40);
    return { el: m, body: body, close: close };
  };
  S.confirm = function (title, text, o) {
    o = o || {};
    return new Promise(function (resolve) {
      var md = S.modal({
        title: title, size: 'sm', body: h('p', { class: 'muted' }, text),
        foot: [S.btn('Cancel', { onclick: function () { md.close(false); } }),
          S.btn(o.ok || 'OK', { cls: o.danger ? 'danger' : 'primary', onclick: function () { md.close(true); } })],
        onClose: function (v) { resolve(!!v); }
      });
    });
  };
  S.prompt = function (title, label, value, o) {
    o = o || {};
    return new Promise(function (resolve) {
      var inp = h('input', { class: 'input', value: value || '', maxlength: o.max || 150, placeholder: o.placeholder || '' });
      var md = S.modal({
        title: title, size: 'sm',
        body: h('label', { class: 'field' }, h('span', null, label), inp),
        foot: [S.btn('Cancel', { onclick: function () { md.close(null); } }), S.btn(o.ok || 'Save', { cls: 'primary', onclick: done })],
        onClose: function (v) { resolve(v === undefined ? null : v); }
      });
      function done() { var v = inp.value.trim(); if (v) md.close(v); else inp.focus(); }
      inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') done(); });
      setTimeout(function () { inp.select(); }, 50);
    });
  };
  /** Dropdown menu next to an anchor. items: [{label, icon, onclick, danger, disabled}|'-'] */
  S.menu = function (anchor, items, o) {
    o = o || {};
    var old = document.querySelector('.menu'); if (old) old.remove();
    var m = h('div', { class: 'menu', role: 'menu' });
    items.forEach(function (it) {
      if (!it) return;
      if (it === '-') { m.appendChild(h('hr')); return; }
      if (it.header) { m.appendChild(h('div', { class: 'menu-h' }, it.header)); return; }
      m.appendChild(h('button', {
        type: 'button', role: 'menuitem', class: it.danger ? 'danger' : '', disabled: it.disabled,
        onclick: function () { m.remove(); it.onclick(); }
      }, it.icon ? S.icon(it.icon) : null, h('span', null, it.label), it.hint ? h('kbd', null, it.hint) : null));
    });
    document.body.appendChild(m);
    var a = anchor.getBoundingClientRect(), r = m.getBoundingClientRect();
    var top = a.bottom + 6;
    if (top + r.height > innerHeight - 8) top = Math.max(8, a.top - r.height - 6);
    var left = o.alignLeft ? a.left : a.right - r.width;
    left = Math.max(8, Math.min(left, innerWidth - r.width - 8));
    m.style.top = top + 'px'; m.style.left = left + 'px';
    function off(e) { if (!m.contains(e.target)) { m.remove(); cleanup(); } }
    function esc(e) { if (e.key === 'Escape') { m.remove(); cleanup(); } }
    function cleanup() { document.removeEventListener('mousedown', off, true); document.removeEventListener('keydown', esc, true); window.removeEventListener('scroll', scr, true); }
    function scr(e) { if (!m.contains(e.target)) { m.remove(); cleanup(); } }
    setTimeout(function () {
      document.addEventListener('mousedown', off, true);
      document.addEventListener('keydown', esc, true);
      window.addEventListener('scroll', scr, true);
    }, 0);
    return m;
  };
  S.copy = function (text) {
    function ok() { S.toast('Copied', 'ok', 1600); }
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text).then(ok, fallback);
    fallback();
    function fallback() {
      var t = h('textarea', { style: { position: 'fixed', opacity: '0' } });
      t.value = text; document.body.appendChild(t); t.select();
      try { document.execCommand('copy'); ok(); } catch (e) { S.toast('Copy failed. Select the text and copy it yourself.', 'err'); }
      t.remove();
    }
  };
  S.qrSvg = function (text, cls) {
    var q = window.qrcode(0, 'M');
    q.addData(text); q.make();
    var wrap = h('div', { class: 'qr ' + (cls || '') });
    wrap.innerHTML = q.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
    return wrap;
  };
  S.ago = function (s) {
    if (!s) return 'never';
    var d = new Date(String(s).replace(' ', 'T'));
    var sec = Math.round((Date.now() - d.getTime()) / 1000);
    if (isNaN(sec)) return s;
    if (sec < 60) return 'just now';
    if (sec < 3600) return Math.floor(sec / 60) + ' min ago';
    if (sec < 86400) return Math.floor(sec / 3600) + ' h ago';
    if (sec < 30 * 86400) return Math.floor(sec / 86400) + ' d ago';
    return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
  };
  S.fmtBytes = function (n) {
    n = +n || 0;
    if (n < 1024) return n + ' B';
    if (n < 1048576) return Math.round(n / 1024) + ' KB';
    return (n / 1048576).toFixed(1) + ' MB';
  };
  S.debounce = function (fn, ms) {
    var t;
    var d = function () { var a = arguments, self = this; clearTimeout(t); t = setTimeout(function () { fn.apply(self, a); }, ms); };
    d.flush = function () { clearTimeout(t); fn(); };
    d.cancel = function () { clearTimeout(t); };
    return d;
  };

  /* ------------------------------------------------------------ design previews */

  var stages = [];
  /**
   * Renders a design document into host with the shared renderer
   * (exactly what the TV shows). mode: static (thumbnail) | preview (live).
   */
  S.renderDesign = function (host, doc, o) {
    o = o || {};
    var isPl = doc && doc.kind === 'playlist' && window.PlaylistStage;
    // Thumbnails of a playlist show its first design.
    if (isPl && (o.mode || 'static') === 'static') { doc = doc.items[0] && doc.items[0].document; isPl = false; if (!doc) return null; }
    var R = isPl ? window.PlaylistStage : window.DesignRenderer;
    var st = new R.Stage(host, { mode: o.mode || 'static', fit: o.fit || 'contain', resolveMedia: S.mediaUrl, now: o.now });
    stages.push(st);
    var venue = o.venue ? Promise.resolve(o.venue) : S.venueData();
    venue.then(function (v) {
      var copy = JSON.parse(JSON.stringify(doc));
      st.setData(isPl ? { configuration: copy, venue: v } : { document: copy, venue: v });
    });
    return st;
  };
  S.releaseStage = function (st) {
    var i = stages.indexOf(st); if (i >= 0) stages.splice(i, 1);
    try { st.destroy(); } catch (e) { /* ignore */ }
  };
  S.destroyStages = function () {
    stages.forEach(function (s) { try { s.destroy(); } catch (e) { /* ignore */ } });
    stages = [];
  };
  /** Lazy thumbnail: renders when it scrolls into view. */
  S.lazyDesign = function (host, getDoc) {
    var done = false;
    function go() {
      if (done) return; done = true;
      Promise.resolve(getDoc()).then(function (doc) { if (doc) S.renderDesign(host, doc); });
    }
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (es) { if (es.some(function (e) { return e.isIntersecting; })) { io.disconnect(); go(); } }, { rootMargin: '200px' });
      io.observe(host);
    } else go();
  };
  /** Full-screen live preview (Esc closes). */
  S.preview = function (doc, title) {
    var host = h('div', { class: 'pv-stage' });
    var wrap = h('div', { class: 'preview-full', role: 'dialog', 'aria-label': 'Preview' }, host,
      h('div', { class: 'pv-bar' },
        h('span', { class: 'pv-title' }, title || 'Preview'),
        S.btn('Full screen', { icon: 'fullscreen', cls: 'sm dark', onclick: function () { if (wrap.requestFullscreen) wrap.requestFullscreen(); } }),
        S.btn('Close', { icon: 'close', cls: 'sm dark', onclick: close })));
    document.body.appendChild(wrap);
    var st = S.renderDesign(host, doc, { mode: 'preview' });
    function close() {
      if (document.fullscreenElement) document.exitFullscreen();
      S.releaseStage(st); wrap.remove(); document.removeEventListener('keydown', onKey, true);
    }
    function onKey(e) { if (e.key === 'Escape' && !document.fullscreenElement) { e.stopPropagation(); close(); } }
    document.addEventListener('keydown', onKey, true);
  };

  S.playerUrl = function (code) {
    var base = CFG.playerBase || '/display/';
    if (!/^https?:/.test(base)) base = location.origin + base;
    return base.replace(/\/?$/, '/') + code;
  };
})();
