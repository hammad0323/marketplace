/*!
 * The Hashir Display Player
 *
 *   /display/                 pairing screen (or resumes the last paired screen)
 *   /display/{CODE}           plays a screen
 *   /display/{CODE}?pair=123456  plays and pairs this device (what the dashboard QR opens)
 *
 * Offline design:
 *   - The last manifest (design + 7 days of prayer times + mosque data) is kept
 *     in localStorage, so the screen starts instantly and keeps working offline.
 *   - Media files are stored in the Cache Storage API and played from blob:
 *     URLs, so a cached video loops from local storage with no network.
 *   - A service worker (sw.js) caches the player itself so a TV can boot the
 *     page with no internet.
 *   - New versions are downloaded completely in the background first, then
 *     cross-faded in. A screen never switches to content that is not ready.
 *
 * Written for older TV browsers: no optional chaining / nullish coalescing.
 */
(function () {
  'use strict';

  var CFG = window.SIGNAGE_CONFIG || {};
  var API = (CFG.apiBase || '/display_api').replace(/\/$/, '');
  // "/thehashirapi/display/" when the player lives inside thehashirapi/.
  var PLAYER_PATH = location.pathname.replace(/\/display(\/.*)?$/, '') + '/display/';
  var MEDIA_CACHE = 'ds-media-v1';
  var LS = {
    uid: 'ds_device_uid',
    token: 'ds_device_token',
    screen: 'ds_screen_code',
    manifest: function (code) { return 'ds_manifest_' + code; }
  };
  var app = document.getElementById('app');
  var APP_VERSION = 'web-1.0.0';

  /* ------------------------------------------------------------ helpers */

  function $(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }
  function store(key, val) {
    try {
      if (val === null || val === undefined) localStorage.removeItem(key);
      else localStorage.setItem(key, typeof val === 'string' ? val : JSON.stringify(val));
    } catch (e) {
      // Storage full: drop other screens' cached manifests and retry once.
      try {
        Object.keys(localStorage).forEach(function (k) { if (k.indexOf('ds_manifest_') === 0 && k !== key) localStorage.removeItem(k); });
        localStorage.setItem(key, typeof val === 'string' ? val : JSON.stringify(val));
      } catch (e2) { /* give up silently; we still play from memory */ }
    }
  }
  function load(key, json) {
    try {
      var v = localStorage.getItem(key);
      return json ? (v ? JSON.parse(v) : null) : v;
    } catch (e) { return null; }
  }
  function deviceUid() {
    var uid = load(LS.uid);
    if (!uid || !/^[a-f0-9]{32}$/.test(uid)) {
      var bytes = new Uint8Array(16);
      (window.crypto || window.msCrypto).getRandomValues(bytes);
      uid = Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
      store(LS.uid, uid);
    }
    return uid;
  }
  function deviceMeta() {
    return {
      device_uid: deviceUid(),
      user_agent: navigator.userAgent,
      app_version: APP_VERSION,
      screen_width: Math.round(window.screen.width * (window.devicePixelRatio || 1)),
      screen_height: Math.round(window.screen.height * (window.devicePixelRatio || 1))
    };
  }
  function api(path, opts) {
    opts = opts || {};
    var ctrl = window.AbortController ? new AbortController() : null;
    var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, opts.timeout || 20000);
    return fetch(API + '/' + path, {
      method: opts.body ? 'POST' : 'GET',
      headers: opts.body ? { 'Content-Type': 'application/json' } : {},
      body: opts.body ? JSON.stringify(opts.body) : undefined,
      cache: 'no-store',
      credentials: 'omit',
      signal: ctrl ? ctrl.signal : undefined
    }).then(function (r) {
      clearTimeout(timer);
      return r.json().catch(function () { throw { network: false, status: r.status, message: 'Unexpected server response (' + r.status + ')' }; })
        .then(function (j) {
          if (!j.success) throw { network: false, status: r.status, message: j.message || 'Error' };
          return j.data;
        });
    }, function (e) {
      clearTimeout(timer);
      throw { network: true, message: 'No connection' };
    });
  }
  function toast(text, ms) {
    var t = $('div', 'pl-toast', text);
    document.body.appendChild(t);
    setTimeout(function () { t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 500); }, ms || 3500);
  }
  function message(title, lines, opts) {
    opts = opts || {};
    var m = $('div', 'pl-msg');
    var logo = $('img', 'pl-logo');
    logo.src = 'assets/icon.svg';
    logo.alt = '';
    m.appendChild(logo);
    m.appendChild($('h1', '', title));
    (lines || []).forEach(function (l) { m.appendChild($('p', '', l)); });
    if (opts.code) m.appendChild($('div', 'pl-code', opts.code));
    if (opts.spinner) m.appendChild($('div', 'pl-spinner'));
    if (opts.progress) { var p = $('div', 'pl-progress'); p.appendChild($('div')); m.appendChild(p); }
    return m;
  }
  function qrImage(text, size) {
    if (!window.qrcode) return $('div');
    var q = window.qrcode(0, 'M');
    q.addData(text);
    q.make();
    var img = $('img');
    img.alt = 'QR code';
    img.src = q.createDataURL(Math.max(2, Math.floor((size || 300) / (q.getModuleCount() + 8))), 4);
    return img;
  }
  function screenCodeFromPath() {
    var m = /\/display\/([A-Za-z0-9]{4,16})\/?$/.exec(location.pathname);
    return m ? m[1].toUpperCase() : null;
  }
  function go(code) {
    location.replace(document.baseURI.replace(/\/?$/, '/') + code);
  }

  /* ----------------------------------------------------- service worker */

  if ('serviceWorker' in navigator && window.isSecureContext !== false) {
    navigator.serviceWorker.register('sw.js', { scope: './' }).catch(function () { /* unsupported: still works online */ });
  }
  if (navigator.storage && navigator.storage.persist) {
    navigator.storage.persist().catch(function () {});
  }

  /* ------------------------------------------------------- media store */

  /**
   * Downloads each media file once into Cache Storage and hands out blob: URLs.
   * Files are content-hashed on the server, so a URL never changes meaning and
   * is never downloaded twice.
   */
  var MediaStore = {
    supported: !!window.caches,
    urls: {},       // absolute url -> blob url
    stats: { cached: 0, total: 0, bytes: 0 },
    resolve: function (abs) { return this.urls[abs] || abs; },
    open: function () { return window.caches.open(MEDIA_CACHE); },
    /** Ensures every url is cached; resolves with true when all are available offline. */
    prepare: function (list, onProgress) {
      var self = this;
      if (!this.supported || !list.length) { self.stats = { cached: 0, total: list.length, bytes: 0 }; return Promise.resolve(!list.length); }
      return this.open().then(function (cache) {
        var done = 0, ok = 0, bytes = 0;
        // Sequential: smooth for playback and kind to slow mosque Wi-Fi.
        return list.reduce(function (chain, url) {
          return chain.then(function () {
            return cache.match(url).then(function (hit) {
              if (hit) return hit;
              return fetch(url, { credentials: 'omit', cache: 'no-store' }).then(function (r) {
                if (!r.ok || r.status === 206) return null;
                return cache.put(url, r.clone()).then(function () { return r; }, function () { return r; });
              }, function () { return null; });
            }).then(function (res) {
              if (!res) return;
              ok++;
              if (self.urls[url]) return;
              return res.blob().then(function (b) { bytes += b.size; self.urls[url] = URL.createObjectURL(b); });
            }).then(function () {
              done++;
              if (onProgress) onProgress(done, list.length);
            });
          });
        }, Promise.resolve()).then(function () {
          self.stats = { cached: ok, total: list.length, bytes: bytes };
          return ok === list.length;
        });
      }).catch(function () { return false; });
    },
    /** True if every url is already in the cache (no download needed). */
    hasAll: function (list) {
      if (!this.supported) return Promise.resolve(false);
      return this.open().then(function (cache) {
        return Promise.all(list.map(function (u) { return cache.match(u); }));
      }).then(function (res) { return res.every(Boolean); }).catch(function () { return false; });
    },
    /** Deletes cached files no longer used by this or the previous version. */
    prune: function (keep) {
      var self = this;
      if (!this.supported) return;
      var keepSet = {};
      keep.forEach(function (u) { keepSet[u] = true; });
      Object.keys(this.urls).forEach(function (u) {
        if (!keepSet[u]) { URL.revokeObjectURL(self.urls[u]); delete self.urls[u]; }
      });
      this.open().then(function (cache) {
        return cache.keys().then(function (reqs) {
          reqs.forEach(function (r) { if (!keepSet[r.url]) cache.delete(r); });
        });
      }).catch(function () {});
    }
  };

  /* -------------------------------------------------------------- player */

  function Player(code) {
    this.code = code;
    this.token = load(LS.token);
    this.manifest = null;
    this.stage = null;
    this.layer = null;
    this.offlineSince = null;
    this.version = null;
    this.syncing = false;
  }

  /** Site-root paths ("/display/assets/art/...") belong to this site; others are relative to the media base. */
  function absUrl(u, base) {
    if (/^(https?:|blob:|data:)/.test(u)) return u;
    if (u.charAt(0) === '/') return location.origin + u;
    return base + u;
  }

  Player.prototype.mediaList = function (m) {
    var base = m.media_base_url || (location.origin + '/');
    var list = (m.media || []).slice();
    // Designs (version 2) also need their built-in art, patterns and the mosque logo offline.
    if (window.DesignRenderer && DesignRenderer.isDesign(m.configuration)) {
      DesignRenderer.mediaUrls(m.configuration, m.venue).forEach(function (u) { if (list.indexOf(u) < 0) list.push(u); });
    }
    return list.filter(Boolean).map(function (u) { return absUrl(u, base); })
      .filter(function (u, i, a) { return a.indexOf(u) === i; });
  };

  Player.prototype.resolver = function (m) {
    var base = (m && m.media_base_url) || (location.origin + '/');
    return function (u) {
      if (!u) return u;
      var abs = absUrl(String(u), base);
      return MediaStore.resolve(abs);
    };
  };

  Player.prototype.start = function () {
    var self = this;
    var cached = load(LS.manifest(this.code), true);
    if (cached && cached.state) {
      // Instant start from the last known version (works fully offline), then sync.
      MediaStore.prepare(this.mediaList(cached)).then(function () { self.apply(cached, true); self.sync(); });
    } else {
      this.show(message('Loading display…', [], { spinner: true }));
      this.sync();
    }
    setupChrome(this);
  };

  Player.prototype.show = function (el) {
    if (this.stage) { this.stage.destroy(); this.stage = null; }
    app.innerHTML = '';
    app.appendChild(el);
    this.layer = null;
  };

  Player.prototype.scheduleSync = function () {
    var self = this;
    clearTimeout(this.syncTimer);
    var secs = (this.manifest && this.manifest.screen && this.manifest.screen.settings && this.manifest.screen.settings.sync_interval_seconds) || CFG.syncSeconds || 60;
    // Back off while offline, but keep trying.
    if (this.offlineSince) secs = Math.min(secs, 30);
    this.syncTimer = setTimeout(function () { self.sync(); }, secs * 1000 + Math.random() * 3000);
  };

  Player.prototype.sync = function () {
    var self = this;
    if (this.syncing) return;
    this.syncing = true;
    var q = 'player/manifest.php?code=' + encodeURIComponent(this.code);
    if (this.manifest && this.manifest.content_hash) q += '&since=' + this.manifest.content_hash;
    if (this.token) q += '&device_token=' + this.token;
    q += '&cache=' + encodeURIComponent(JSON.stringify({ cached: MediaStore.stats.cached, total: MediaStore.stats.total, bytes: MediaStore.stats.bytes, sw: !!(navigator.serviceWorker && navigator.serviceWorker.controller), offline_ready: MediaStore.stats.cached === MediaStore.stats.total }));
    api(q).then(function (data) {
      self.setOnline(true);
      if (data.device) {
        if (data.device.revoked) { self.token = null; store(LS.token, null); }
        if (data.device.redirect_code && data.device.redirect_code !== self.code) {
          store(LS.screen, data.device.redirect_code);
          go(data.device.redirect_code);
          return;
        }
      }
      if (data.unchanged) return;
      return self.update(data);
    }).catch(function (e) {
      if (e && e.network) {
        self.setOnline(false);
        if (!self.manifest) self.show(message('Waiting for connection…', ['This display will start as soon as it is online.', 'Address: ' + location.host + PLAYER_PATH + self.code], { spinner: true }));
      } else if (e && e.status === 404) {
        store(LS.manifest(self.code), null);
        if (load(LS.screen) === self.code) store(LS.screen, null);
        self.manifest = null;
        self.show(message('Screen not found', ['The address ' + location.host + PLAYER_PATH + self.code + ' does not match any screen.', 'Check the address, or open ' + location.host + PLAYER_PATH + ' to pair this display.']));
      }
    }).then(function () {
      self.syncing = false;
      self.scheduleSync();
    });
  };

  /** A new manifest arrived: download what it needs first, then show it. */
  Player.prototype.update = function (m) {
    var self = this;
    var list = this.mediaList(m);
    var firstRun = !this.manifest;
    return MediaStore.hasAll(list).then(function (all) {
      if (all || !list.length) return MediaStore.prepare(list);
      if (firstRun) {
        // First ever start: show progress while the media downloads.
        var msg = message('Preparing “' + ((m.screen && m.screen.name) || 'display') + '”', ['Downloading content for offline playback…'], { progress: true });
        self.show(msg);
        var bar = msg.querySelector('.pl-progress > div');
        return Promise.race([
          MediaStore.prepare(list, function (d, t) { bar.style.width = Math.round(d / t * 100) + '%'; }),
          new Promise(function (r) { setTimeout(r, 90000); }) // after 90 s, start anyway; the rest continues in the background
        ]);
      }
      // Already playing: keep showing the current version until all files are here.
      return MediaStore.prepare(list);
    }).then(function () {
      var prevMedia = self.manifest ? self.mediaList(self.manifest) : [];
      self.apply(m, false);
      store(LS.manifest(self.code), m);
      store(LS.screen, self.code);
      // Keep this and the previous version's files (instant rollback), drop the rest.
      MediaStore.prune(list.concat(prevMedia));
    });
  };

  Player.prototype.apply = function (m, fromCache) {
    var self = this;
    var prev = this.manifest;
    this.manifest = m;
    var settings = (m.screen && m.screen.settings) || {};
    document.body.classList.toggle('hide-cursor', settings.cursor_hidden !== false);
    document.title = ((m.screen && m.screen.name) || 'Display') + ' — The Hashir';

    if (m.state !== 'playing') {
      var texts = {
        not_published: ['Waiting for content', ['“' + m.screen.name + '” has not been published yet.', 'It will appear here automatically as soon as it is published.']],
        inactive: ['Display paused', ['“' + m.screen.name + '” is turned off in the dashboard.']],
        deleted: ['Screen removed', ['This screen was deleted. Open ' + location.host + PLAYER_PATH + ' to pair this display with another screen.']]
      }[m.state] || ['Unavailable', []];
      this.show(message(texts[0], texts[1], { code: this.code }));
      return;
    }

    var data = { configuration: m.configuration, designDefaults: m.design_defaults || {}, venue: m.venue, settings: settings };
    var sameDesign = prev && prev.state === 'playing' && this.stage && JSON.stringify(prev.configuration) === JSON.stringify(m.configuration) &&
      JSON.stringify(prev.design_defaults) === JSON.stringify(m.design_defaults);

    if (sameDesign) {
      // Only live data (prayer times, events...) changed: update in place, no flicker.
      this.stage.setData({ venue: m.venue, settings: settings });
      return;
    }

    // New design: build it on a hidden layer, wait until it is painted, cross-fade.
    var layer = $('div', 'pl-stage pl-behind');
    app.appendChild(layer);
    // Template designs use the design renderer; screens built with the classic layout editor keep theirs.
    var R = window.DesignRenderer && DesignRenderer.isDesign(m.configuration) ? window.DesignRenderer : window.SignageRenderer;
    var stage = new R.Stage(layer, { mode: 'player', resolveMedia: this.resolver(m) });
    stage.setData(data);
    var oldStage = this.stage, oldLayer = this.layer;
    this.stage = stage;
    this.layer = layer;
    stage.ready().then(function () {
      if (self.stage !== stage) return;
      // Remove any message screens underneath.
      Array.prototype.slice.call(app.children).forEach(function (c) { if (c !== layer && c !== oldLayer) c.remove(); });
      requestAnimationFrame(function () {
        layer.classList.remove('pl-behind');
        setTimeout(function () {
          if (oldStage) oldStage.destroy();
          if (oldLayer && oldLayer.parentNode) oldLayer.remove();
        }, 900);
      });
      if (!fromCache && prev && prev.state === 'playing') toast('Display updated');
    });
  };

  Player.prototype.setOnline = function (online) {
    var badge = document.getElementById('pl-offline');
    if (online) {
      this.offlineSince = null;
      if (badge) badge.remove();
      return;
    }
    if (!this.offlineSince) this.offlineSince = Date.now();
    var show = !this.manifest || !this.manifest.screen || !this.manifest.screen.settings || this.manifest.screen.settings.show_offline_badge !== false;
    if (show && !badge && Date.now() - this.offlineSince > 60000) {
      badge = $('div', 'pl-badge', 'Offline • playing saved content');
      badge.id = 'pl-offline';
      document.body.appendChild(badge);
    }
  };

  /* ---------------------------------------------- TV chrome (fullscreen...) */

  function setupChrome(player) {
    // Keep the screen awake.
    var wakeLock = null;
    function requestWake() {
      if (navigator.wakeLock && document.visibilityState === 'visible') {
        navigator.wakeLock.request('screen').then(function (l) { wakeLock = l; }).catch(function () {});
      }
    }
    requestWake();
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible') { requestWake(); if (player) player.sync(); }
    });

    function fullscreen() {
      var d = document.documentElement;
      var fn = d.requestFullscreen || d.webkitRequestFullscreen || d.msRequestFullscreen;
      if (fn && !(document.fullscreenElement || document.webkitFullscreenElement)) {
        try { var p = fn.call(d); if (p && p.catch) p.catch(function () {}); } catch (e) { /* not allowed */ }
      }
    }
    // Browsers only allow full screen after a click / key press.
    document.addEventListener('click', fullscreen);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.keyCode === 13) fullscreen();
      if (player && (e.key === 'm' || e.key === 'ContextMenu' || e.keyCode === 93 || e.keyCode === 10133)) openMenu(player);
    });
    // Long-press (touch screens) opens the menu.
    var pressTimer = null;
    document.addEventListener('pointerdown', function () { pressTimer = setTimeout(function () { if (player) openMenu(player); }, 2500); });
    document.addEventListener('pointerup', function () { clearTimeout(pressTimer); });

    // Daily soft reload, only when online and the player shell is cached.
    if (CFG.dailyReloadHour !== null && CFG.dailyReloadHour !== undefined) {
      var started = Date.now();
      setInterval(function () {
        var now = new Date();
        if (now.getHours() === CFG.dailyReloadHour && Date.now() - started > 3600000 && navigator.onLine !== false) location.reload();
      }, 60000);
    }
  }

  function openMenu(player) {
    if (document.querySelector('.pl-menu')) return;
    var m = $('div', 'pl-menu');
    var box = $('div', 'pl-menu-box');
    box.appendChild($('h3', '', (player.manifest && player.manifest.screen && player.manifest.screen.name) || 'Display'));
    box.appendChild($('p', '', location.host + PLAYER_PATH + player.code + (player.token ? ' • paired' : '') + ' • ' + MediaStore.stats.cached + '/' + MediaStore.stats.total + ' files offline'));
    function btn(label, fn) { var b = $('button', 'pl-btn', label); b.onclick = function (e) { e.stopPropagation(); fn(); }; box.appendChild(b); return b; }
    var first = btn('Close', function () { m.remove(); });
    btn('Reload', function () { location.reload(); });
    btn('Pair with another screen', function () {
      store(LS.screen, null);
      store(LS.token, null);
      location.replace(document.baseURI);
    });
    m.appendChild(box);
    m.onclick = function () { m.remove(); };
    box.onclick = function (e) { e.stopPropagation(); };
    document.body.appendChild(m);
    first.focus();
    setTimeout(function () { if (m.parentNode) m.remove(); }, 30000);
  }

  /* -------------------------------------------------------------- pairing */

  function PairingScreen() {
    this.digits = '';
    this.token = null;
  }

  PairingScreen.prototype.render = function () {
    var self = this;
    var root = $('div', 'pl-pair');

    // Left: enter / scan the screen's pairing code.
    var left = $('div', 'pl-pair-col');
    var brand = $('div', 'pl-brand');
    var logo = $('img'); logo.src = 'assets/icon.svg'; logo.alt = '';
    brand.appendChild(logo);
    brand.appendChild(document.createTextNode('The Hashir Display'));
    left.appendChild(brand);
    left.appendChild($('h2', '', 'Connect this display'));
    left.appendChild($('p', 'pl-sub', 'Enter the 6-digit pairing code shown for your screen in the Display Manager, or scan its QR code.'));
    var digits = $('div', 'pl-digits');
    var cells = [];
    for (var i = 0; i < 6; i++) { var c = $('div', 'pl-digit'); cells.push(c); digits.appendChild(c); }
    left.appendChild(digits);
    var keypad = $('div', 'pl-keypad');
    ['1', '2', '3', '4', '5', '6', '7', '8', '9', '⌫', '0', 'OK'].forEach(function (k) {
      var b = $('button', 'pl-key' + (k === 'OK' ? ' pl-ok' : ''), k);
      b.type = 'button';
      b.onclick = function () { k === 'OK' ? self.submit() : k === '⌫' ? self.back() : self.type(k); };
      keypad.appendChild(b);
    });
    left.appendChild(keypad);
    this.err = $('div', 'pl-err');
    left.appendChild(this.err);
    var row = $('div');
    if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
      var scan = $('button', 'pl-btn', 'Scan QR code with camera');
      scan.type = 'button';
      scan.onclick = function () { self.scan(); };
      row.appendChild(scan);
    }
    left.appendChild(row);

    // Right: this device's own code, for TVs without a camera.
    var right = $('div', 'pl-pair-col');
    right.appendChild($('h2', '', 'Or add it from the dashboard'));
    right.appendChild($('p', 'pl-sub', 'In the Display Manager open Displays → Add display and type this code, or scan the QR code with your phone.'));
    this.claimCode = $('div', 'pl-claim-code', '• • •');
    right.appendChild(this.claimCode);
    this.qr = $('div', 'pl-qr');
    right.appendChild(this.qr);
    this.claimHint = $('div', 'pl-hint', 'Connecting…');
    right.appendChild(this.claimHint);

    root.appendChild(left);
    root.appendChild(right);
    app.innerHTML = '';
    app.appendChild(root);
    this.cells = cells;
    this.paint();
    keypad.querySelector('button').focus();

    document.addEventListener('keydown', function (e) {
      if (/^[0-9]$/.test(e.key)) { self.type(e.key); e.preventDefault(); }
      else if (e.key === 'Backspace') { self.back(); e.preventDefault(); }
      else if (e.key && e.key.indexOf('Arrow') === 0) { moveFocus(keypad, e.key); e.preventDefault(); }
    });
    this.register();
  };

  function moveFocus(keypad, key) {
    var keys = Array.prototype.slice.call(keypad.children);
    var i = keys.indexOf(document.activeElement);
    if (i < 0) { keys[0].focus(); return; }
    var n = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -3, ArrowDown: 3 }[key] || 0;
    var j = Math.max(0, Math.min(keys.length - 1, i + n));
    keys[j].focus();
  }

  PairingScreen.prototype.paint = function () {
    for (var i = 0; i < 6; i++) {
      this.cells[i].textContent = this.digits[i] || '';
      this.cells[i].classList.toggle('pl-active', i === this.digits.length);
    }
  };
  PairingScreen.prototype.type = function (d) {
    if (this.digits.length >= 6) return;
    this.digits += d;
    this.err.textContent = '';
    this.paint();
    if (this.digits.length === 6) this.submit();
  };
  PairingScreen.prototype.back = function () { this.digits = this.digits.slice(0, -1); this.paint(); };

  PairingScreen.prototype.submit = function (screenCode, code) {
    var self = this;
    code = code || this.digits;
    if (!/^\d{6}$/.test(code)) { this.err.textContent = 'Enter all 6 digits.'; return; }
    this.err.className = 'pl-ok-msg';
    this.err.textContent = 'Checking…';
    pairWith(code, screenCode).then(function (d) {
      self.err.textContent = 'Connected to “' + d.screen_name + '”';
      setTimeout(function () { go(d.screen_code); }, 600);
    }, function (e) {
      self.err.className = 'pl-err';
      self.err.textContent = e.message || 'Could not pair.';
      self.digits = '';
      self.paint();
    });
  };

  PairingScreen.prototype.register = function () {
    var self = this;
    api('player/register.php', { body: deviceMeta() }).then(function (d) {
      self.token = d.device_token;
      self.showClaim(d);
      self.poll();
    }, function () {
      self.claimHint.textContent = 'Offline. Connect this display to the internet to pair it.';
      setTimeout(function () { self.register(); }, 10000);
    });
  };
  PairingScreen.prototype.showClaim = function (d) {
    if (d.status === 'paired' && d.screen_code) {
      store(LS.token, this.token);
      store(LS.screen, d.screen_code);
      go(d.screen_code);
      return;
    }
    if (d.claim_code && d.claim_code !== this.lastClaim) {
      this.lastClaim = d.claim_code;
      this.claimCode.textContent = d.claim_code;
      this.qr.innerHTML = '';
      this.qr.appendChild(qrImage(d.claim_url, 400));
      this.claimHint.textContent = 'This code refreshes automatically. Waiting for the dashboard…';
    }
  };
  PairingScreen.prototype.poll = function () {
    var self = this;
    setTimeout(function () {
      api('player/status.php?device_token=' + self.token).then(function (d) { self.showClaim(d); self.poll(); }, function (e) {
        if (e && e.status === 404) { self.register(); return; }
        self.poll();
      });
    }, 4000);
  };

  /** Camera QR scanner: native BarcodeDetector when available, else jsQR. */
  PairingScreen.prototype.scan = function () {
    var self = this;
    var overlay = $('div', 'pl-scan');
    var video = $('video');
    video.setAttribute('playsinline', '');
    video.muted = true;
    overlay.appendChild(video);
    overlay.appendChild($('p', '', 'Point the camera at the QR code on the dashboard'));
    var cancel = $('button', 'pl-btn', 'Cancel');
    overlay.appendChild(cancel);
    document.body.appendChild(overlay);
    cancel.focus();
    var stream = null, stopped = false;
    function stop() {
      stopped = true;
      if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
      overlay.remove();
    }
    cancel.onclick = stop;

    function handle(text) {
      var m = /\/display\/([A-Za-z0-9]{4,16})\?pair=(\d{6})/.exec(text || '');
      if (m) { stop(); self.submit(m[1].toUpperCase(), m[2]); return true; }
      if (/^\d{6}$/.test((text || '').trim())) { stop(); self.submit(null, text.trim()); return true; }
      return false;
    }

    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
      stream = s;
      video.srcObject = s;
      return video.play();
    }).then(function () {
      var detector = null;
      if ('BarcodeDetector' in window) {
        try { detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
      }
      var canvas = document.createElement('canvas');
      var ctx2d = canvas.getContext('2d');
      function loop() {
        if (stopped) return;
        if (detector) {
          detector.detect(video).then(function (codes) {
            if (!(codes.length && handle(codes[0].rawValue))) setTimeout(loop, 250);
          }, function () { detector = null; setTimeout(loop, 250); });
          return;
        }
        if (!window.jsQR) {
          var sc = document.createElement('script');
          sc.src = 'assets/vendor/jsQR.min.js';
          sc.onload = function () { setTimeout(loop, 50); };
          document.head.appendChild(sc);
          return;
        }
        var w = video.videoWidth, hgt = video.videoHeight;
        if (w && hgt) {
          var scale = Math.min(1, 640 / w);
          canvas.width = Math.round(w * scale);
          canvas.height = Math.round(hgt * scale);
          ctx2d.drawImage(video, 0, 0, canvas.width, canvas.height);
          var img = ctx2d.getImageData(0, 0, canvas.width, canvas.height);
          var res = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
          if (res && handle(res.data)) return;
        }
        setTimeout(loop, 200);
      }
      loop();
    }).catch(function () {
      stop();
      self.err.className = 'pl-err';
      self.err.textContent = 'No camera available. Type the 6-digit code instead.';
    });
  };

  function pairWith(code, screenCode) {
    var body = deviceMeta();
    body.pairing_code = code;
    if (screenCode) body.screen_code = screenCode;
    return api('player/pair.php', { body: body }).then(function (d) {
      store(LS.token, d.device_token);
      store(LS.screen, d.screen_code);
      return d;
    });
  }

  /* ---------------------------------------------------------------- boot */

  function boot() {
    var code = screenCodeFromPath();
    var params = new URLSearchParams(location.search);
    var pair = params.get('pair');
    // The Android/Flutter app embeds this player and passes the device it
    // already paired, so the TV stays one device (not a second registration).
    var dt = params.get('device_token');
    if (dt && /^[A-Za-z0-9]{16,128}$/.test(dt)) {
      store(LS.token, dt);
      if (code) store(LS.screen, code);
      history.replaceState(null, '', location.pathname);
    }

    if (code && pair) {
      // Opened from the dashboard QR: pair this device with exactly this screen.
      app.appendChild(message('Connecting…', [], { spinner: true }));
      pairWith(pair, code).then(function () {
        history.replaceState(null, '', location.pathname);
        new Player(code).start();
      }, function (e) {
        history.replaceState(null, '', location.pathname);
        if (e && e.network) { new Player(code).start(); return; }
        // A QR whose pairing code does not belong to this screen must never
        // start playing anything: go back to the pairing screen instead.
        history.replaceState(null, '', document.baseURI);
        app.innerHTML = '';
        var ps = new PairingScreen();
        ps.render();
        ps.err.className = 'pl-err';
        ps.err.textContent = (e && e.message) || 'Pairing failed';
        setupChrome(null);
      });
      return;
    }
    if (code) {
      new Player(code).start();
      return;
    }
    var remembered = load(LS.screen);
    if (remembered) { go(remembered); return; }
    new PairingScreen().render();
    setupChrome(null);
  }

  if (!window.SignageRenderer || !window.fetch || !window.Promise) {
    app.appendChild(message('Browser not supported', ['Please use a newer browser on this display (Chrome, Edge, Samsung/LG TV browser 2018+, or the Android app).']));
    return;
  }
  boot();
})();
