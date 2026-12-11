/*
 * The Hashir — web screen editor.
 *
 * The canvas is the TV player's own renderer (SignageRenderer.Stage in
 * 'editor' mode), so what you see is exactly what the TVs show. On top of it
 * sits an overlay for selecting, dragging and resizing widgets. Geometry is
 * stored like the mobile app stores it: x/y/w/h in % of the widget's area.
 */
(function () {
  'use strict';
  var DS = window.DS, h = DS.h, icon = DS.icon, btn = DS.btn;

  var FONTS = ['Inter', 'Plus Jakarta Sans', 'Playfair Display', 'Amiri'];
  var COMMON_LABELS = {
    padding: 'Padding', margin: 'Margin', background_color: 'Background', border_radius: 'Corner radius',
    border_width: 'Border width', border_color: 'Border colour', opacity: 'Opacity', align: 'Alignment',
    font_family: 'Font', font_size: 'Font size', font_color: 'Text colour', font_weight: 'Font weight'
  };
  // Palette icons (Material Symbols names).
  var ICONS = {
    image: 'image', carousel: 'view_carousel', video: 'movie', text: 'notes', rich_text: 'format_paint', heading: 'title',
    ticker: 'text_rotation_none', clock: 'schedule', date_time: 'calendar_month', announcement: 'campaign', text_carousel: 'view_day',
    prayer_times: 'mosque', next_prayer: 'timer', jummah: 'groups', mosque_info: 'info', mosque_logo: 'account_balance',
    mosque_announcements: 'notifications', programs: 'school', events: 'event', services: 'volunteer_activism'
  };
  // Sensible starting size (in % of the area) for a new widget.
  var SIZES = {
    heading: [80, 16], ticker: [100, 10], clock: [36, 22], date_time: [44, 22], image: [50, 50], carousel: [70, 60], video: [70, 60],
    text: [60, 30], rich_text: [60, 40], announcement: [60, 40], text_carousel: [70, 20], prayer_times: [80, 70], next_prayer: [44, 30],
    jummah: [50, 40], mosque_info: [50, 30], mosque_logo: [22, 22], mosque_announcements: [70, 50], programs: [60, 60], events: [60, 60], services: [60, 60]
  };
  var ANIMS = [['fade', 'Fade'], ['slide_up', 'Slide up'], ['slide_left', 'Slide left'], ['zoom', 'Zoom'], ['none', 'None']];
  var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
  function round2(v) { return Math.round(v * 100) / 100; }
  function uid() { return 'w-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); }
  /* Colours are stored Flutter-style: #AARRGGBB or #RRGGBB. */
  function toHex6(c) {
    if (!c || typeof c !== 'string') return '#000000';
    var s = c.replace('#', '');
    if (s.length === 8) s = s.slice(2);
    if (s.length === 3) s = s.replace(/./g, '$&$&');
    return /^[0-9a-f]{6}$/i.test(s) ? '#' + s.toUpperCase() : '#000000';
  }
  function alphaOf(c) {
    if (!c || typeof c !== 'string') return 1;
    var s = c.replace('#', '');
    return s.length === 8 ? parseInt(s.slice(0, 2), 16) / 255 : 1;
  }
  function withAlpha(hex6, a) {
    var aa = Math.round(clamp(a, 0, 1) * 255).toString(16).toUpperCase();
    if (aa.length < 2) aa = '0' + aa;
    return '#' + aa + hex6.replace('#', '');
  }

  DS.pages.editor = function (root, screenId) {
    var ed = new Editor(root, +screenId);
    return function () { ed.destroy(); };
  };

  function Editor(root, id) {
    this.root = root;
    this.id = id;
    this.undo = [];
    this.redo = [];
    this.sel = null;       // selected widget id
    this.area = null;      // selected area key
    this.dirty = false;
    this.saving = false;
    this.rightTab = 'widget';
    this.mobileTab = 'canvas';
    var self = this;
    root.appendChild(DS.loading());
    Promise.all([DS.api('screen.php', { query: { id: id } }), DS.catalog(), DS.venueData().catch(function () { return null; })]).then(function (r) {
      root.innerHTML = '';
      self.screen = r[0];
      self.cat = r[1];
      self.venue = r[2];
      self.cfg = r[0].configuration;
      self.settings = r[0].settings || {};
      self.build();
    }, function (e) {
      root.innerHTML = '';
      root.appendChild(h('div', { class: 'page' }, h('div', { class: 'card empty' }, h('h2', null, 'Could not open this screen'), h('p', null, e.message), h('a', { href: '#/screens' }, '← Back to screens'))));
    });
    this._beforeUnload = function (e) { if (self.dirty) { e.preventDefault(); e.returnValue = ''; } };
    window.addEventListener('beforeunload', this._beforeUnload);
  }

  Editor.prototype.destroy = function () {
    window.removeEventListener('beforeunload', this._beforeUnload);
    document.removeEventListener('keydown', this._onKey);
    clearTimeout(this._autosave);
    if (this.stage) this.stage.destroy();
    if (this.dirty && this.cfg) this.save(true, true); // keep work when navigating away
  };

  /* ------------------------------------------------------------ layout */

  Editor.prototype.build = function () {
    var self = this;
    this.nameInput = h('input', { class: 'name-input', value: this.screen.name, maxlength: 150, 'aria-label': 'Screen name' });
    this.nameInput.addEventListener('change', function () {
      var n = self.nameInput.value.trim();
      if (!n) { self.nameInput.value = self.screen.name; return; }
      self.screen.name = n; self.markDirty();
    });
    this.statusEl = h('span', { class: 'status' });
    this.undoBtn = btn('', { cls: 'ghost icon', icon: 'undo', title: 'Undo (Ctrl+Z)', onclick: function () { self.doUndo(); } });
    this.redoBtn = btn('', { cls: 'ghost icon', icon: 'redo', title: 'Redo (Ctrl+Shift+Z)', onclick: function () { self.doRedo(); } });
    this.saveBtn = btn('Save draft', { icon: 'save', onclick: function () { self.save(true); } });
    this.publishBtn = btn('Publish', { icon: 'publish', cls: 'primary', onclick: function () { self.publish(); } });
    var more = btn('', { cls: 'ghost icon', icon: 'more_vert', title: 'More' });
    more.onclick = function () {
      DS.menu(more, [
        { label: 'Connect a TV (QR code)', icon: 'qr_code_2', onclick: function () { DS.connectDialog(self.screen); } },
        { label: 'Open display URL', icon: 'open_in_new', onclick: function () { window.open(self.screen.public_url, '_blank', 'noopener'); } },
        { label: 'Version history', icon: 'history', onclick: function () { self.saveIfDirty().then(function () { DS.versionsDialog(self.id, function (s) { self.reloadFrom(s); }); }); } },
        { label: 'Save layout as reusable', icon: 'dashboard_customize', onclick: function () { self.saveGridAsLayout(); } }
      ]);
    };

    var top = h('div', { class: 'ed-top' },
      btn('', { cls: 'ghost icon', icon: 'arrow_back', title: 'Back to screens', onclick: function () { location.hash = '#/screens'; } }),
      this.nameInput, this.statusEl, h('span', { class: 'spacer' }),
      h('div', { class: 'group' }, this.undoBtn, this.redoBtn,
        btn('Preview', { icon: 'play_circle', onclick: function () { DS.preview(self.cfg, self.settings, self.screen.name); } }),
        this.saveBtn, this.publishBtn, h('div', { class: 'menu-wrap' }, more)));

    // Left: palette + layers.
    this.left = h('div', { class: 'ed-left' });
    // Center: toolbar + canvas.
    this.canvasHost = h('div', { class: 'ed-canvas' });
    this.areaSelect = h('select', { class: 'input sm', style: { width: 'auto' }, title: 'Zone new widgets are added to' });
    this.areaSelect.addEventListener('change', function () { self.selectArea(self.areaSelect.value); });
    this.snapChk = h('input', { type: 'checkbox', checked: true });
    var center = h('div', { class: 'ed-center' },
      h('div', { class: 'ed-tools' },
        h('span', { class: 'small muted' }, 'Zone'), this.areaSelect,
        h('label', { class: 'check small', title: 'Snap to edges and centres while dragging' }, this.snapChk, 'Snap'),
        h('span', { class: 'spacer' }),
        h('span', { class: 'small muted', html: 'Drag widgets from the left onto a zone · <b>Del</b> removes · arrows nudge' })),
      h('div', { class: 'ed-canvas-wrap' }, this.canvasHost));
    // Right: properties.
    this.right = h('div', { class: 'ed-right' });

    var mt = h('div', { class: 'mobile-tabs' });
    [['add', 'add_box', 'Add'], ['canvas', 'tv', 'Canvas'], ['props', 'tune', 'Properties']].forEach(function (t) {
      mt.appendChild(h('button', { type: 'button', dataset: { t: t[0] }, onclick: function () { self.setMobileTab(t[0]); } }, icon(t[1]), h('div', null, t[2])));
    });
    this.mt = mt;
    this.el = h('div', { class: 'editor' }, top, h('div', { class: 'ed-body' }, this.left, center, this.right), mt);
    this.root.appendChild(this.el);
    this.setMobileTab('canvas');

    this.stage = new window.SignageRenderer.Stage(this.canvasHost, { mode: 'editor', resolveMedia: DS.mediaUrl, onError: function (e) { if (window.console) console.warn(e); } });
    this.ov = this.stage.overlay;
    this.ov.style.pointerEvents = 'auto';
    this.bindCanvas();
    this.area = (this.cfg.grid.areas[0] || {}).key || 'main';
    this.renderAll();
    this.updateStatus();

    this._onKey = function (e) { self.onKey(e); };
    document.addEventListener('keydown', this._onKey);
  };

  Editor.prototype.setMobileTab = function (t) {
    this.mobileTab = t;
    this.el.dataset.tab = t;
    Array.prototype.forEach.call(this.mt.children, function (b) { b.classList.toggle('on', b.dataset.t === t); });
    if (t === 'canvas' && this.stage) { var s = this.stage; setTimeout(function () { s.layout(); }, 30); }
  };

  /* ------------------------------------------------------------ rendering */

  Editor.prototype.renderAll = function () {
    this.renderStage();
    this.renderLeft();
    this.renderRight();
    this.renderAreaSelect();
  };

  Editor.prototype.renderStage = function () {
    this.stage.setData({ configuration: clone(this.cfg), designDefaults: this.cat.designDefaults, venue: this.venue, settings: this.settings });
    var self = this;
    // Hidden widgets stay visible in the editor, faded.
    (this.cfg.widgets || []).forEach(function (w) {
      var rec = self.stage.widgets[w.id];
      if (rec) rec.el.style.opacity = w.visible === false ? '0.3' : '';
    });
    this.renderOverlay();
  };

  Editor.prototype.renderAreaSelect = function () {
    var self = this;
    this.areaSelect.innerHTML = '';
    this.cfg.grid.areas.forEach(function (a) {
      self.areaSelect.appendChild(h('option', { value: a.key, selected: a.key === self.area }, a.label || a.key));
    });
  };

  Editor.prototype.widget = function (id) {
    var ws = this.cfg.widgets || [];
    for (var i = 0; i < ws.length; i++) if (ws[i].id === id) return ws[i];
    return null;
  };

  /** Selection boxes, drawn in canvas pixels (the overlay is inside the scaled canvas). */
  Editor.prototype.renderOverlay = function () {
    var self = this, st = this.stage, ov = this.ov;
    if (!st.cfg) return;
    var inv = 1 / (st.scale || 1);
    ov.innerHTML = '';
    st.cfg.grid.areas.forEach(function (a) {
      var r = st.areaRect(a);
      var box = h('div', { class: 'ov-area' + (a.key === self.area ? ' on' : ''), style: { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px', borderWidth: (a.key === self.area ? 2 : 1) * inv + 'px' } });
      if (st.cfg.grid.areas.length > 1) box.appendChild(h('div', { class: 'ov-label', style: { transform: 'scale(' + inv + ')' } }, a.label || a.key));
      ov.appendChild(box);
    });
    var ws = (this.cfg.widgets || []).slice().sort(function (a, b) { return (a.z_index || 1) - (b.z_index || 1); });
    ws.forEach(function (w) {
      var r = st.widgetRect(w);
      var on = w.id === self.sel;
      var box = h('div', { class: 'ov-w' + (on ? ' sel' : '') + (w.visible === false ? ' hiddenw' : ''), dataset: { id: w.id },
        style: { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px', zIndex: String(1000 + (w.z_index || 1)), outlineWidth: (on ? 2 : 1) * inv + 'px' } });
      if (on) {
        var def = self.cat.widgetByKey[w.type];
        var dur = +(w.properties && w.properties.duration_seconds) || 0;
        box.appendChild(h('div', { class: 'ov-tag', style: { transform: 'scale(' + inv + ')' } }, (def ? def.name : w.type) + (dur > 0 ? ' · ⟳ ' + dur + 's' : '')));
        ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'].forEach(function (k) {
          var hs = 14 * inv;
          var hd = h('div', { class: 'ov-h', dataset: { h: k } });
          hd.style.width = hd.style.height = hs + 'px';
          hd.style.borderWidth = 2 * inv + 'px';
          var off = -hs / 2 + 'px';
          if (k.indexOf('n') >= 0) hd.style.top = off;
          if (k.indexOf('s') >= 0) { hd.style.bottom = off; hd.style.top = 'auto'; }
          if (k.indexOf('w') >= 0) hd.style.left = off;
          if (k.indexOf('e') >= 0) { hd.style.right = off; hd.style.left = 'auto'; }
          if (k === 'n' || k === 's') { hd.style.left = '50%'; hd.style.marginLeft = off; }
          if (k === 'e' || k === 'w') { hd.style.top = '50%'; hd.style.marginTop = off; }
          box.appendChild(hd);
        });
      }
      ov.appendChild(box);
    });
  };

  /* ------------------------------------------------------------ canvas interaction */

  Editor.prototype.canvasPoint = function (e) {
    var r = this.stage.canvas.getBoundingClientRect();
    var s = this.stage.scale || 1;
    return { x: (e.clientX - r.left) / s, y: (e.clientY - r.top) / s };
  };
  Editor.prototype.areaAt = function (p) {
    var st = this.stage, areas = st.cfg.grid.areas;
    for (var i = areas.length - 1; i >= 0; i--) {
      var r = st.areaRect(areas[i]);
      if (p.x >= r.left && p.x <= r.left + r.width && p.y >= r.top && p.y <= r.top + r.height) return areas[i];
    }
    return null;
  };

  Editor.prototype.bindCanvas = function () {
    var self = this, st = this.stage;
    var ro = window.ResizeObserver ? new ResizeObserver(function () { self.renderOverlay(); }) : null;
    if (ro) ro.observe(this.canvasHost); else window.addEventListener('resize', function () { self.renderOverlay(); });

    this.ov.addEventListener('pointerdown', function (e) {
      if (e.button !== 0) return;
      var handle = e.target.closest('.ov-h');
      var box = e.target.closest('.ov-w');
      if (!box) {
        var a = self.areaAt(self.canvasPoint(e));
        self.select(null);
        if (a) self.selectArea(a.key);
        return;
      }
      var w = self.widget(box.dataset.id);
      if (!w) return;
      if (self.sel !== w.id) self.select(w.id);
      e.preventDefault();
      self.startDrag(e, w, handle ? handle.dataset.h : null);
    });

    // Palette → canvas drop.
    this.canvasHost.addEventListener('dragover', function (e) {
      if (!self._dragType) return;
      e.preventDefault();
      e.dataTransfer.dropEffect = 'copy';
      var a = self.areaAt(self.canvasPoint(e));
      if (a && a.key !== self.area) self.selectArea(a.key, true);
    });
    this.canvasHost.addEventListener('drop', function (e) {
      var type = self._dragType;
      self._dragType = null;
      if (!type) return;
      e.preventDefault();
      var p = self.canvasPoint(e);
      var a = self.areaAt(p) || st.cfg.grid.areas[0];
      self.addWidget(type, a.key, p);
    });
  };

  Editor.prototype.startDrag = function (e, w, handle) {
    var self = this, st = this.stage;
    var start = { x: e.clientX, y: e.clientY };
    var orig = { x: w.x || 0, y: w.y || 0, w: w.w === undefined ? 100 : w.w, h: w.h === undefined ? 100 : w.h };
    var rect = st.widgetRect(w);
    var area = rect.area;
    var moved = false;
    var before = JSON.stringify(this.cfg);
    var guides = [];

    function clearGuides() { guides.forEach(function (g) { g.remove(); }); guides = []; }
    function guide(vertical, pos) {
      var inv = 1 / (st.scale || 1);
      var g = h('div', { class: 'ov-guide', style: vertical
        ? { left: pos + 'px', top: '0', bottom: '0', width: inv + 'px' }
        : { top: pos + 'px', left: '0', right: '0', height: inv + 'px' } });
      self.ov.appendChild(g); guides.push(g);
    }
    // Snap targets in canvas px: area edges/centre and other widgets' edges/centres in the same area.
    var tx = [area.left, area.left + area.width / 2, area.left + area.width];
    var ty = [area.top, area.top + area.height / 2, area.top + area.height];
    (this.cfg.widgets || []).forEach(function (o) {
      if (o.id === w.id || o.area_key !== w.area_key) return;
      var r = st.widgetRect(o);
      tx.push(r.left, r.left + r.width / 2, r.left + r.width);
      ty.push(r.top, r.top + r.height / 2, r.top + r.height);
    });
    function snap(vals, targets, thr) {
      var best = null;
      vals.forEach(function (v, i) {
        targets.forEach(function (t) {
          var d = t - v;
          if (Math.abs(d) <= thr && (!best || Math.abs(d) < Math.abs(best.d))) best = { d: d, t: t, i: i };
        });
      });
      return best;
    }

    function onMove(ev) {
      var s = st.scale || 1;
      var dx = (ev.clientX - start.x) / s, dy = (ev.clientY - start.y) / s;
      if (!moved && Math.abs(dx) + Math.abs(dy) < 2 / s) return;
      moved = true;
      var pxW = area.width / 100, pxH = area.height / 100;
      var nx = orig.x, ny = orig.y, nw = orig.w, nh = orig.h;
      if (!handle) { nx = orig.x + dx / pxW; ny = orig.y + dy / pxH; }
      else {
        if (handle.indexOf('e') >= 0) nw = orig.w + dx / pxW;
        if (handle.indexOf('s') >= 0) nh = orig.h + dy / pxH;
        if (handle.indexOf('w') >= 0) { nx = orig.x + dx / pxW; nw = orig.w - dx / pxW; }
        if (handle.indexOf('n') >= 0) { ny = orig.y + dy / pxH; nh = orig.h - dy / pxH; }
      }
      clearGuides();
      if (self.snapChk.checked && !ev.altKey) {
        var thr = 8 / s;
        var L = area.left + nx * pxW, T = area.top + ny * pxH, R = L + nw * pxW, B = T + nh * pxH;
        if (!handle) {
          var sx = snap([L, (L + R) / 2, R], tx, thr), sy = snap([T, (T + B) / 2, B], ty, thr);
          if (sx) { nx += sx.d / pxW; guide(true, sx.t); }
          if (sy) { ny += sy.d / pxH; guide(false, sy.t); }
        } else {
          if (handle.indexOf('e') >= 0) { var se = snap([R], tx, thr); if (se) { nw += se.d / pxW; guide(true, se.t); } }
          if (handle.indexOf('w') >= 0) { var sw = snap([L], tx, thr); if (sw) { nx += sw.d / pxW; nw -= sw.d / pxW; guide(true, sw.t); } }
          if (handle.indexOf('s') >= 0) { var ss = snap([B], ty, thr); if (ss) { nh += ss.d / pxH; guide(false, ss.t); } }
          if (handle.indexOf('n') >= 0) { var sn = snap([T], ty, thr); if (sn) { ny += sn.d / pxH; nh -= sn.d / pxH; guide(false, sn.t); } }
        }
      }
      nw = clamp(nw, 2, 100); nh = clamp(nh, 2, 100);
      if (!handle) {
        // Moving may leave the area (to switch zones on drop); keep at least part inside.
        nx = clamp(nx, -nw + 5, 95); ny = clamp(ny, -nh + 5, 95);
      } else {
        nx = clamp(nx, -50, 100); ny = clamp(ny, -50, 100);
      }
      w.x = round2(nx); w.y = round2(ny); w.w = round2(nw); w.h = round2(nh);
      st.moveWidget(clone(w), !!handle);
      self.positionOverlayBox(w);
    }
    function onUp() {
      document.removeEventListener('pointermove', onMove);
      document.removeEventListener('pointerup', onUp);
      clearGuides();
      if (!moved) return;
      // Dropped over another zone? Move the widget there, keeping its size on screen.
      if (!handle) {
        var r = st.widgetRect(w);
        var c = { x: r.left + r.width / 2, y: r.top + r.height / 2 };
        var target = self.areaAt(c);
        if (target && target.key !== w.area_key) {
          var tr = st.widgetRect({ area_key: target.key, x: 0, y: 0, w: 100, h: 100 }).area;
          w.area_key = target.key;
          w.w = round2(clamp(r.width / tr.width * 100, 2, 100));
          w.h = round2(clamp(r.height / tr.height * 100, 2, 100));
          w.x = round2((r.left - tr.left) / tr.width * 100);
          w.y = round2((r.top - tr.top) / tr.height * 100);
          self.area = target.key;
        }
        w.x = round2(clamp(w.x, 0, 100 - w.w));
        w.y = round2(clamp(w.y, 0, 100 - w.h));
      }
      self.pushUndo(before);
      self.changed({ stage: true, right: true, left: true });
    }
    document.addEventListener('pointermove', onMove);
    document.addEventListener('pointerup', onUp);
  };

  Editor.prototype.positionOverlayBox = function (w) {
    var box = this.ov.querySelector('.ov-w[data-id="' + w.id + '"]');
    if (!box) return;
    var r = this.stage.widgetRect(w);
    box.style.left = r.left + 'px'; box.style.top = r.top + 'px'; box.style.width = r.width + 'px'; box.style.height = r.height + 'px';
  };

  /* ------------------------------------------------------------ state changes */

  Editor.prototype.pushUndo = function (snapshot) {
    this.undo.push(snapshot || JSON.stringify(this.cfg));
    if (this.undo.length > 80) this.undo.shift();
    this.redo = [];
  };
  Editor.prototype.doUndo = function () {
    if (!this.undo.length) return;
    this.redo.push(JSON.stringify(this.cfg));
    this.cfg = JSON.parse(this.undo.pop());
    if (this.sel && !this.widget(this.sel)) this.sel = null;
    this.changed({ all: true });
  };
  Editor.prototype.doRedo = function () {
    if (!this.redo.length) return;
    this.undo.push(JSON.stringify(this.cfg));
    this.cfg = JSON.parse(this.redo.pop());
    if (this.sel && !this.widget(this.sel)) this.sel = null;
    this.changed({ all: true });
  };

  /** Re-render the parts that depend on what changed, and schedule an autosave. */
  Editor.prototype.changed = function (what) {
    what = what || {};
    if (what.all) { this.renderAll(); }
    else {
      if (what.stage !== false) this.renderStage();
      if (what.left) this.renderLeft();
      if (what.right) this.renderRight();
      if (what.areas) this.renderAreaSelect();
    }
    this.markDirty();
  };
  Editor.prototype.markDirty = function () {
    this.dirty = true;
    this.updateStatus();
    var self = this;
    clearTimeout(this._autosave);
    this._autosave = setTimeout(function () { self.save(true, true); }, 4000);
  };

  /** Edit one widget: fn(w) mutates it. */
  Editor.prototype.edit = function (id, fn, opts) {
    var w = this.widget(id);
    if (!w) return;
    var before = JSON.stringify(this.cfg);
    fn(w);
    if (JSON.stringify(this.cfg) === before) return;
    // Typing in a field coalesces into one undo step.
    var now = Date.now();
    if (!(opts && opts.coalesce && this._lastEditKey === opts.coalesce && now - this._lastEditAt < 1500)) this.pushUndo(before);
    this._lastEditKey = opts && opts.coalesce; this._lastEditAt = now;
    this.changed({ stage: true, right: !!(opts && opts.right), left: !!(opts && opts.left) });
  };
  Editor.prototype.setProp = function (id, key, value, opts) {
    this.edit(id, function (w) {
      w.properties = w.properties || {};
      if (value === undefined || value === null || value === '') delete w.properties[key];
      else w.properties[key] = value;
    }, Object.assign({ coalesce: id + ':' + key }, opts || {}));
  };
  Editor.prototype.editCfg = function (fn, what) {
    var before = JSON.stringify(this.cfg);
    fn(this.cfg);
    if (JSON.stringify(this.cfg) === before) return;
    this.pushUndo(before);
    this.changed(what || { stage: true });
  };

  Editor.prototype.select = function (id) {
    this.sel = id;
    var w = id && this.widget(id);
    if (w) this.area = w.area_key;
    this.rightTab = id ? 'widget' : this.rightTab;
    this.renderOverlay();
    this.renderRight();
    this.renderLeft();
    this.renderAreaSelect();
  };
  Editor.prototype.selectArea = function (key, quiet) {
    this.area = key;
    this.areaSelect.value = key;
    this.renderOverlay();
    if (!quiet) this.renderLeft();
  };

  Editor.prototype.addWidget = function (type, areaKey, point) {
    var def = this.cat.widgetByKey[type];
    if (!def) return;
    var props = {};
    ((def.schema && def.schema.fields) || []).forEach(function (f) {
      if (f.default !== null && f.default !== undefined && !(Array.isArray(f.default) && !f.default.length && f.type !== 'multiselect')) props[f.key] = clone(f.default);
    });
    var designs = this.cat.designsByType[type] || [];
    // SIZES are relative to the whole screen; convert to % of this zone so a
    // widget dropped into a narrow header isn't a sliver.
    var a = this.stage.widgetRect({ area_key: areaKey, x: 0, y: 0, w: 100, h: 100 }).area;
    var base = SIZES[type] || [50, 30], cv = this.cfg.canvas;
    var size = [
      round2(clamp(base[0] * cv.width / Math.max(1, a.width), 10, 100)),
      round2(clamp(base[1] * cv.height / Math.max(1, a.height), 10, 100))
    ];
    var x = (100 - size[0]) / 2, y = (100 - size[1]) / 2;
    if (point) {
      x = (point.x - a.left) / a.width * 100 - size[0] / 2;
      y = (point.y - a.top) / a.height * 100 - size[1] / 2;
    }
    var z = 1;
    (this.cfg.widgets || []).forEach(function (o) { if (o.area_key === areaKey) z = Math.max(z, (o.z_index || 1) + 1); });
    var w = {
      id: uid(), type: type, design_key: designs.length ? designs[0].design_key : 'default', area_key: areaKey,
      x: round2(clamp(x, 0, 100 - size[0])), y: round2(clamp(y, 0, 100 - size[1])), w: size[0], h: size[1],
      z_index: z, visible: true, properties: props
    };
    if ((this.cfg.widgets || []).length >= 120) { DS.toast('A screen can hold up to 120 widgets.', 'err'); return; }
    this.pushUndo();
    this.cfg.widgets = this.cfg.widgets || [];
    this.cfg.widgets.push(w);
    this.sel = w.id;
    this.area = areaKey;
    this.rightTab = 'widget';
    this.changed({ all: true });
    if (window.innerWidth <= 860) this.setMobileTab('props');
  };
  Editor.prototype.removeWidget = function (id) {
    var self = this;
    this.editCfg(function (c) { c.widgets = c.widgets.filter(function (w) { return w.id !== id; }); }, { stage: true, left: true, right: true });
    if (this.sel === id) { this.sel = null; this.renderRight(); this.renderOverlay(); }
    DS.toast('Widget removed — Ctrl+Z to undo.', '', 2200);
    void self;
  };
  Editor.prototype.duplicateWidget = function (id) {
    var w = this.widget(id);
    if (!w) return;
    var c = clone(w);
    c.id = uid();
    c.x = round2(clamp((c.x || 0) + 3, 0, Math.max(0, 100 - c.w)));
    c.y = round2(clamp((c.y || 0) + 3, 0, Math.max(0, 100 - c.h)));
    c.z_index = (c.z_index || 1) + 1;
    this.pushUndo();
    this.cfg.widgets.push(c);
    this.sel = c.id;
    this.changed({ all: true });
  };
  Editor.prototype.reorder = function (id, dir) {
    var w = this.widget(id);
    if (!w) return;
    var same = this.cfg.widgets.filter(function (o) { return o.area_key === w.area_key; })
      .sort(function (a, b) { return (a.z_index || 1) - (b.z_index || 1); });
    var i = same.indexOf(w);
    if (dir === 'front') { same.splice(i, 1); same.push(w); }
    else if (dir === 'back') { same.splice(i, 1); same.unshift(w); }
    else {
      var j = i + (dir === 'up' ? 1 : -1);
      if (j < 0 || j >= same.length) return;
      same[i] = same[j]; same[j] = w;
    }
    this.editCfg(function () { same.forEach(function (o, k) { o.z_index = k + 1; }); }, { stage: true, left: true });
  };

  /* ------------------------------------------------------------ keyboard */

  Editor.prototype.onKey = function (e) {
    if (document.querySelector('.backdrop, .preview-full')) return;
    var tag = (e.target.tagName || '').toLowerCase();
    var typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable;
    var mod = e.ctrlKey || e.metaKey;
    if (mod && e.key.toLowerCase() === 's') { e.preventDefault(); this.save(true); return; }
    if (typing) return;
    if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); if (e.shiftKey) this.doRedo(); else this.doUndo(); return; }
    if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); this.doRedo(); return; }
    if (!this.sel) return;
    if (mod && e.key.toLowerCase() === 'd') { e.preventDefault(); this.duplicateWidget(this.sel); return; }
    if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); this.removeWidget(this.sel); return; }
    if (e.key === 'Escape') { this.select(null); return; }
    var step = e.shiftKey ? 5 : 0.5;
    var d = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
    if (d) {
      e.preventDefault();
      this.edit(this.sel, function (w) {
        w.x = round2(clamp((w.x || 0) + d[0], 0, 100 - w.w));
        w.y = round2(clamp((w.y || 0) + d[1], 0, 100 - w.h));
      }, { coalesce: 'nudge', right: true });
    }
  };

  /* ------------------------------------------------------------ left panel */

  Editor.prototype.renderLeft = function () {
    var self = this;
    var L = this.left;
    var scroll = L.scrollTop;
    L.innerHTML = '';
    var groups = { general: [], mosque: [] };
    this.cat.widgets.forEach(function (w) { (groups[w.category] || groups.general).push(w); });
    [['mosque', 'Mosque (live from The Hashir)'], ['general', 'General']].forEach(function (g) {
      var pal = h('div', { class: 'palette' });
      groups[g[0]].forEach(function (w) {
        var p = h('div', { class: 'pal', draggable: 'true', title: (w.description || w.name) + '\nDrag onto a zone, or click to add to the selected zone.', role: 'button', tabindex: '0' },
          icon(ICONS[w.widget_key] || 'widgets', 'pi'), w.name);
        p.addEventListener('dragstart', function (e) { self._dragType = w.widget_key; e.dataTransfer.effectAllowed = 'copy'; try { e.dataTransfer.setData('text/plain', w.widget_key); } catch (x) {} });
        p.addEventListener('dragend', function () { self._dragType = null; });
        p.addEventListener('click', function () { self.addWidget(w.widget_key, self.area || self.cfg.grid.areas[0].key); });
        p.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); p.click(); } });
        pal.appendChild(p);
      });
      L.appendChild(h('div', { class: 'sec' }, h('div', { class: 'sec-title' }, g[1]), pal));
    });

    // Layers, grouped by zone.
    var layers = h('div', { class: 'layers' });
    this.cfg.grid.areas.forEach(function (a) {
      var ws = (self.cfg.widgets || []).filter(function (w) { return w.area_key === a.key; })
        .sort(function (x, y) { return (y.z_index || 1) - (x.z_index || 1); });
      if (self.cfg.grid.areas.length > 1) layers.appendChild(h('div', { class: 'small muted', style: { margin: '8px 0 2px', fontWeight: '600', cursor: 'pointer' }, onclick: function () { self.select(null); self.selectArea(a.key); } }, (a.key === self.area ? '▸ ' : '') + (a.label || a.key)));
      if (!ws.length) layers.appendChild(h('div', { class: 'small muted', style: { padding: '2px 8px' } }, 'Empty'));
      ws.forEach(function (w) {
        var def = self.cat.widgetByKey[w.type];
        var p = w.properties || {};
        var label = p.title || p.text || (def ? def.name : w.type);
        label = String(label).replace(/<[^>]*>/g, '').slice(0, 40);
        var dur = +p.duration_seconds || 0;
        layers.appendChild(h('div', { class: 'layer' + (w.id === self.sel ? ' on' : '') + (w.visible === false ? ' off' : ''), onclick: function () { self.select(w.id); } },
          icon(ICONS[w.type] || 'widgets'),
          h('span', { class: 'ln', title: label }, label),
          dur > 0 ? h('span', { class: 'small muted', title: 'Takes turns with other timed widgets in this zone' }, dur + 's') : null,
          h('button', { class: 'lb', type: 'button', title: w.visible === false ? 'Show' : 'Hide', onclick: function (e) {
            e.stopPropagation();
            self.edit(w.id, function (x) { x.visible = x.visible === false; }, { left: true, right: true });
          } }, icon(w.visible === false ? 'visibility_off' : 'visibility'))));
      });
    });
    L.appendChild(h('div', { class: 'sec' }, h('div', { class: 'sec-title' }, 'Layers'), layers));
    L.scrollTop = scroll;
  };

  /* ------------------------------------------------------------ right panel */

  Editor.prototype.renderRight = function () {
    var R = this.right, self = this;
    var scroll = R.scrollTop;
    R.innerHTML = '';
    var tabs = h('div', { class: 'tabs', style: { margin: '0', padding: '0 8px' } });
    [['widget', 'Widget'], ['screen', 'Screen & zones']].forEach(function (t) {
      tabs.appendChild(h('button', { type: 'button', class: self.rightTab === t[0] ? 'on' : '', onclick: function () { self.rightTab = t[0]; self.renderRight(); } }, t[1]));
    });
    R.appendChild(tabs);
    if (this.rightTab === 'widget') this.renderWidgetProps(R);
    else this.renderScreenProps(R);
    R.scrollTop = scroll;
  };

  function field(label, control, hint) {
    return h('label', { class: 'field' }, h('span', null, label), control, hint ? h('div', { class: 'hint' }, hint) : null);
  }
  function sec(title, kids, extra) { return h('div', { class: 'sec props' }, h('div', { class: 'sec-title' }, title, extra ? h('span', { class: 'spacer' }) : null, extra || null), kids); }

  Editor.prototype.renderWidgetProps = function (R) {
    var self = this;
    var w = this.sel && this.widget(this.sel);
    if (!w) {
      R.appendChild(h('div', { class: 'sec' }, h('p', { class: 'muted' }, 'Select a widget on the canvas to edit it, or drag one in from the left.'),
        h('p', { class: 'muted small' }, 'Tip: give several widgets in the same zone a display duration (Playback) and they take turns, like a playlist.')));
      return;
    }
    var def = this.cat.widgetByKey[w.type] || { name: w.type, schema: { fields: [], common: [] } };
    var schema = def.schema || { fields: [], common: [] };
    var props = window.SignageRenderer.mergedProps(w, this.cat.designDefaults);
    var id = w.id;

    R.appendChild(h('div', { class: 'sec' },
      h('div', { class: 'row' }, icon(ICONS[w.type] || 'widgets'), h('b', null, def.name), h('span', { class: 'spacer' }),
        btn('', { cls: 'ghost icon sm', icon: 'content_copy', title: 'Duplicate (Ctrl+D)', onclick: function () { self.duplicateWidget(id); } }),
        btn('', { cls: 'ghost icon sm danger', icon: 'delete', title: 'Delete (Del)', onclick: function () { self.removeWidget(id); } })),
      def.category === 'mosque' ? h('div', { class: 'small muted', style: { marginTop: '4px' } }, 'Filled automatically from your mosque profile on The Hashir.') : null));

    // Design picker.
    var designs = this.cat.designsByType[w.type] || [];
    if (designs.length > 1) {
      var dg = h('div', { class: 'design-grid' });
      designs.forEach(function (d) {
        dg.appendChild(h('button', { type: 'button', class: 'pick' + (d.design_key === w.design_key ? ' on' : ''), onclick: function () {
          self.edit(id, function (x) {
            x.design_key = d.design_key;
            // Like the mobile app: the design's look replaces style overrides it defines.
            Object.keys(d.default_properties || {}).forEach(function (k) { if (x.properties) delete x.properties[k]; });
          }, { right: true });
        } }, d.name));
      });
      R.appendChild(sec('Design', dg));
    }

    // Content fields from the widget's schema.
    var content = h('div');
    (schema.fields || []).forEach(function (f) { content.appendChild(self.fieldControl(w, f, props)); });
    if (w.type === 'clock' || w.type === 'date_time' || w.type === 'prayer_times' || w.type === 'jummah' || w.type === 'next_prayer') {
      if (!(schema.fields || []).some(function (f) { return f.key === 'format' || f.key === 'time_format'; })) {
        content.appendChild(self.fieldControl(w, { key: 'time_format', label: 'Time format', type: 'select', options: ['12', '12ampm', '24'], default: '12' }, props));
      }
      content.appendChild(self.fieldControl(w, { key: 'auto_fit', label: 'Grow to fill the box', type: 'boolean', default: true }, props));
    }
    if ((schema.fields || []).length || content.childNodes.length) R.appendChild(sec('Content', content));

    // Playback: rotation, animation, schedule.
    R.appendChild(sec('Playback', this.playbackControls(w, props)));

    // Position.
    var areaSel = h('select', { class: 'input sm' });
    this.cfg.grid.areas.forEach(function (a) { areaSel.appendChild(h('option', { value: a.key, selected: a.key === w.area_key }, a.label || a.key)); });
    areaSel.addEventListener('change', function () { self.edit(id, function (x) { x.area_key = areaSel.value; }, { right: true, left: true }); self.area = areaSel.value; });
    function num(k, label) {
      var inp = h('input', { class: 'input sm', type: 'number', step: '0.5', min: k === 'w' || k === 'h' ? 2 : -100, max: 100, value: round2(w[k] === undefined ? (k === 'w' || k === 'h' ? 100 : 0) : w[k]) });
      inp.addEventListener('change', function () { var v = parseFloat(inp.value); if (isNaN(v)) return; self.edit(id, function (x) { x[k] = round2(k === 'w' || k === 'h' ? clamp(v, 2, 100) : clamp(v, -100, 100)); }, { coalesce: id + k }); });
      return field(label, inp);
    }
    var quick = h('div', { class: 'row wrap', style: { marginBottom: '8px' } },
      btn('Fill zone', { cls: 'sm', onclick: function () { self.edit(id, function (x) { x.x = 0; x.y = 0; x.w = 100; x.h = 100; }, { right: true }); } }),
      btn('Centre', { cls: 'sm', onclick: function () { self.edit(id, function (x) { x.x = round2((100 - x.w) / 2); x.y = round2((100 - x.h) / 2); }, { right: true }); } }));
    var order = h('div', { class: 'row wrap' },
      btn('', { cls: 'sm icon', icon: 'flip_to_front', title: 'Bring to front', onclick: function () { self.reorder(id, 'front'); } }),
      btn('', { cls: 'sm icon', icon: 'arrow_upward', title: 'Forward', onclick: function () { self.reorder(id, 'up'); } }),
      btn('', { cls: 'sm icon', icon: 'arrow_downward', title: 'Backward', onclick: function () { self.reorder(id, 'down'); } }),
      btn('', { cls: 'sm icon', icon: 'flip_to_back', title: 'Send to back', onclick: function () { self.reorder(id, 'back'); } }));
    var vis = h('input', { type: 'checkbox', checked: w.visible !== false });
    vis.addEventListener('change', function () { self.edit(id, function (x) { x.visible = vis.checked; }, { left: true }); });
    R.appendChild(sec('Position (% of zone)', [field('Zone', areaSel), h('div', { class: 'grid2' }, num('x', 'X'), num('y', 'Y'), num('w', 'Width'), num('h', 'Height')), quick, order,
      h('label', { class: 'check', style: { marginTop: '10px' } }, vis, 'Visible')]));

    // Style (the widget's common properties).
    var common = schema.common || [];
    var style = h('div');
    var has = function (k) { return common.indexOf(k) >= 0; };
    if (has('font_family')) {
      var ff = h('select', { class: 'input sm' }, h('option', { value: '' }, 'Design default'));
      FONTS.forEach(function (f) { ff.appendChild(h('option', { value: f, selected: props.font_family === f }, f)); });
      ff.addEventListener('change', function () { self.setProp(id, 'font_family', ff.value || null); });
      style.appendChild(field('Font', ff));
    }
    if (has('font_size')) style.appendChild(this.slider(w, 'font_size', 'Font size', 8, 160, 1, props.font_size || 22));
    if (has('font_weight')) {
      var fw = h('select', { class: 'input sm' });
      [['300', 'Light'], ['400', 'Regular'], ['500', 'Medium'], ['600', 'Semi-bold'], ['700', 'Bold'], ['800', 'Extra bold']].forEach(function (o) {
        fw.appendChild(h('option', { value: o[0], selected: String(props.font_weight || '400') === o[0] || (props.font_weight === 'bold' && o[0] === '700') }, o[1]));
      });
      fw.addEventListener('change', function () { self.setProp(id, 'font_weight', fw.value); });
      style.appendChild(field('Font weight', fw));
    }
    if (has('font_color')) style.appendChild(this.colorControl(w, 'font_color', 'Text colour', props.font_color || '#FFFFFF'));
    if (has('align')) {
      var al = h('div', { class: 'chips' });
      ['left', 'center', 'right'].forEach(function (a) {
        al.appendChild(h('span', { class: 'chip' + ((props.align || 'center') === a ? ' on' : ''), onclick: function () { self.setProp(id, 'align', a, { right: true }); } }, a.charAt(0).toUpperCase() + a.slice(1)));
      });
      style.appendChild(field('Alignment', al));
    }
    if (has('background_color')) style.appendChild(this.colorControl(w, 'background_color', 'Background', props.background_color || '#00000000', true));
    if (has('border_radius')) style.appendChild(this.slider(w, 'border_radius', 'Corner radius', 0, 80, 1, props.border_radius || 0));
    if (has('border_width')) style.appendChild(this.slider(w, 'border_width', 'Border width', 0, 20, 1, props.border_width || 0));
    if (has('border_color')) style.appendChild(this.colorControl(w, 'border_color', 'Border colour', props.border_color || '#FFFFFFFF'));
    if (has('padding')) style.appendChild(this.slider(w, 'padding', 'Padding', 0, 120, 1, props.padding || 0));
    if (has('opacity')) style.appendChild(this.slider(w, 'opacity', 'Opacity', 0, 1, 0.05, props.opacity === undefined ? 1 : props.opacity));
    R.appendChild(sec('Style', style));
  };

  Editor.prototype.playbackControls = function (w, props) {
    var self = this, id = w.id;
    var out = h('div');
    var dur = h('input', { class: 'input sm', type: 'number', min: 0, max: 3600, step: 1, value: +props.duration_seconds || 0 });
    dur.addEventListener('change', function () { var v = Math.max(0, Math.round(+dur.value || 0)); self.setProp(id, 'duration_seconds', v || null, { left: true }); });
    out.appendChild(field('Display duration (seconds)', dur, '0 = always shown. Widgets with a duration in the same zone take turns.'));
    var an = h('select', { class: 'input sm' });
    ANIMS.forEach(function (a) { an.appendChild(h('option', { value: a[0], selected: (props.animation || 'fade') === a[0] }, a[1])); });
    an.addEventListener('change', function () { self.setProp(id, 'animation', an.value); });
    out.appendChild(field('Entrance animation', an));

    var days = Array.isArray(props.schedule_days) ? props.schedule_days.map(Number) : [];
    var chips = h('div', { class: 'chips' });
    DAYS.forEach(function (d, i) {
      chips.appendChild(h('span', { class: 'chip' + (days.indexOf(i) >= 0 ? ' on' : ''), onclick: function () {
        var nd = days.indexOf(i) >= 0 ? days.filter(function (x) { return x !== i; }) : days.concat([i]).sort();
        self.setProp(id, 'schedule_days', nd.length ? nd : null, { right: true });
      } }, d));
    });
    out.appendChild(field('Show on these days', chips, days.length ? '' : 'Every day'));
    var st = h('input', { class: 'input sm', type: 'time', value: props.schedule_start || '' });
    var en = h('input', { class: 'input sm', type: 'time', value: props.schedule_end || '' });
    st.addEventListener('change', function () { self.setProp(id, 'schedule_start', st.value || null); });
    en.addEventListener('change', function () { self.setProp(id, 'schedule_end', en.value || null); });
    out.appendChild(h('div', { class: 'grid2' }, field('From', st), field('Until', en)));
    out.appendChild(h('div', { class: 'hint small muted' }, 'Leave the times empty to show all day. A range like 22:00–02:00 crosses midnight.'));
    return out;
  };

  Editor.prototype.slider = function (w, key, label, min, max, step, value) {
    var self = this;
    var r = h('input', { type: 'range', min: min, max: max, step: step, value: value });
    var v = h('span', { class: 'val' }, String(value));
    r.addEventListener('input', function () { v.textContent = r.value; self.setProp(w.id, key, +r.value); });
    return field(label, h('div', { class: 'range-row' }, r, v));
  };

  Editor.prototype.colorControl = function (w, key, label, value, withAlphaCtl) {
    var self = this;
    var c = h('input', { type: 'color', value: toHex6(value) });
    var a = alphaOf(value);
    var al = h('input', { type: 'range', min: 0, max: 1, step: 0.05, value: a, title: 'Transparency', style: { flex: 1 } });
    function push() { self.setProp(w.id, key, withAlpha(c.value, +al.value)); }
    c.addEventListener('input', push);
    al.addEventListener('input', push);
    var clr = btn('', { cls: 'ghost icon sm', icon: 'format_color_reset', title: 'Reset to design default', onclick: function () { self.setProp(w.id, key, null, { right: true }); } });
    return field(label, h('div', { class: 'color-row' }, c, withAlphaCtl || a < 1 ? al : h('span', { class: 'spacer' }), clr));
  };

  /** Schema-driven control for one widget field. */
  Editor.prototype.fieldControl = function (w, f, props) {
    var self = this, id = w.id, key = f.key;
    var val = props[key] !== undefined ? props[key] : f.default;
    var set = function (v, o) { self.setProp(id, key, v, o); };
    var label = f.label || key;
    switch (f.type) {
      case 'textarea': {
        var ta = h('textarea', { class: 'input', rows: 3 });
        ta.value = val == null ? '' : String(val);
        ta.addEventListener('input', function () { set(ta.value); });
        return field(label, ta, key === 'text' && w.type === 'heading' ? 'Use {{mosque_name}} to insert your mosque name.' : null);
      }
      case 'number': {
        var n = h('input', { class: 'input sm', type: 'number', value: val == null ? '' : val });
        n.addEventListener('change', function () { set(n.value === '' ? null : +n.value); });
        return field(label, n);
      }
      case 'boolean': {
        var cb = h('input', { type: 'checkbox', checked: val === true || val === 'true' || val === 1 });
        cb.addEventListener('change', function () { set(cb.checked); });
        return h('label', { class: 'check field' }, cb, label);
      }
      case 'slider': {
        return this.slider(w, key, label, f.min === undefined ? 0 : f.min, f.max === undefined ? 100 : f.max, (f.max - f.min) <= 3 ? 0.05 : (f.max - f.min) > 5000 ? 500 : 1, val == null ? f.min : val);
      }
      case 'select': {
        var s = h('select', { class: 'input sm' });
        (f.options || []).forEach(function (o) {
          var lbl = key === 'time_format' || key === 'format' ? ({ '12': '12-hour (1:30)', '12ampm': '12-hour with AM/PM', '24': '24-hour (13:30)' })[o] || o : String(o).replace(/_/g, ' ');
          s.appendChild(h('option', { value: o, selected: String(val) === String(o) }, lbl.charAt(0).toUpperCase() + lbl.slice(1)));
        });
        s.addEventListener('change', function () { set(s.value); });
        return field(label, s);
      }
      case 'multiselect': {
        var cur = Array.isArray(val) ? val.slice() : [];
        var chips = h('div', { class: 'chips' });
        (f.options || []).forEach(function (o) {
          chips.appendChild(h('span', { class: 'chip' + (cur.indexOf(o) >= 0 ? ' on' : ''), onclick: function () {
            var nv = cur.indexOf(o) >= 0 ? cur.filter(function (x) { return x !== o; }) : (f.options || []).filter(function (x) { return x === o || cur.indexOf(x) >= 0; });
            set(nv, { right: true });
          } }, String(o).charAt(0).toUpperCase() + String(o).slice(1)));
        });
        return field(label, chips);
      }
      case 'color':
        return this.colorControl(w, key, label, val || '#FFFFFFFF');
      case 'date': {
        var d = h('input', { class: 'input sm', type: 'date', value: val || '' });
        d.addEventListener('change', function () { set(d.value || null); });
        return field(label, d);
      }
      case 'image': {
        var isVideo = w.type === 'video';
        var url = props.media_url;
        var prev = h('div', { class: 'mprev' });
        if (url && !isVideo) prev.style.backgroundImage = 'url("' + DS.mediaUrl(url).replace(/"/g, '%22') + '")';
        else prev.appendChild(icon(isVideo ? 'movie' : 'image'));
        return field(label, h('div', { class: 'media-field' }, prev,
          h('div', null,
            btn(url ? 'Change' : 'Choose', { cls: 'sm', onclick: function () {
              DS.pickMedia(isVideo ? 'video' : 'image').then(function (m) {
                if (!m) return;
                self.edit(id, function (x) { x.properties = x.properties || {}; x.properties.media_id = m.id; x.properties.media_url = m.url; }, { right: true });
              });
            } }),
            url ? btn('Remove', { cls: 'sm ghost danger', onclick: function () { self.edit(id, function (x) { delete x.properties.media_id; delete x.properties.media_url; }, { right: true }); } }) : null,
            url ? h('div', { class: 'small muted', style: { marginTop: '4px', maxWidth: '170px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }, url.split('/').pop()) : null)));
      }
      case 'slides': {
        var slides = Array.isArray(val) ? val : [];
        var list = h('div', { class: 'slides' });
        slides.forEach(function (sl, i) {
          list.appendChild(h('div', { class: 'slide' },
            h('img', { src: DS.mediaUrl(sl.media_url), alt: '' }),
            h('span', { class: 'grow' }, (i + 1) + '. ' + String(sl.media_url || '').split('/').pop()),
            btn('', { cls: 'ghost icon sm', icon: 'arrow_upward', title: 'Move up', disabled: i === 0, onclick: function () { var n = slides.slice(); n.splice(i - 1, 0, n.splice(i, 1)[0]); set(n, { right: true }); } }),
            btn('', { cls: 'ghost icon sm danger', icon: 'close', title: 'Remove', onclick: function () { set(slides.filter(function (_, k) { return k !== i; }), { right: true }); } })));
        });
        list.appendChild(btn('Add image', { cls: 'sm', icon: 'add_photo_alternate', onclick: function () {
          DS.pickMedia('image').then(function (m) { if (m) set(slides.concat([{ media_id: m.id, media_url: m.url }]), { right: true }); });
        } }));
        return field(label, list);
      }
      case 'text_slides': {
        var ts = Array.isArray(val) ? val : [];
        var tl = h('div', { class: 'slides' });
        ts.forEach(function (sl, i) {
          var t = h('textarea', { class: 'input', rows: 2, style: { minHeight: '52px' } });
          t.value = sl.text || '';
          t.addEventListener('input', function () { var n = clone(ts); n[i] = { text: t.value }; set(n); });
          tl.appendChild(h('div', { class: 'slide', style: { alignItems: 'flex-start' } }, h('div', { class: 'grow', style: { whiteSpace: 'normal' } }, t),
            btn('', { cls: 'ghost icon sm danger', icon: 'close', title: 'Remove', onclick: function () { set(ts.filter(function (_, k) { return k !== i; }), { right: true }); } })));
        });
        tl.appendChild(btn('Add slide', { cls: 'sm', icon: 'add', onclick: function () { set(ts.concat([{ text: 'New slide' }]), { right: true }); } }));
        return field(label, tl);
      }
      case 'rich_text':
        return field(label, this.richText(w, key, val));
      case 'text':
      default: {
        var inp = h('input', { class: 'input sm', value: val == null ? '' : String(val) });
        inp.addEventListener('input', function () { set(inp.value); });
        return field(label, inp, key === 'text' && (w.type === 'heading' || w.type === 'text') ? 'Use {{mosque_name}} to insert your mosque name.' : null);
      }
    }
  };

  /** Minimal rich-text editor (bold/italic/underline/lists/colour/size). Output is sanitised by the renderer. */
  Editor.prototype.richText = function (w, key, val) {
    var self = this;
    var area = h('div', { class: 'rte', contenteditable: 'true', spellcheck: 'true' });
    area.innerHTML = window.SignageRenderer.sanitizeHtml(String(val || ''));
    function cmd(c, arg) { area.focus(); document.execCommand(c, false, arg); push(); }
    function push() { self.setProp(w.id, key, window.SignageRenderer.sanitizeHtml(area.innerHTML)); }
    area.addEventListener('input', push);
    var col = h('input', { type: 'color', value: '#FFFFFF', title: 'Text colour', style: { width: '28px', height: '28px', border: '0', padding: '0', background: 'none' } });
    col.addEventListener('input', function () { cmd('foreColor', col.value); });
    var size = h('select', { class: 'input sm', style: { width: 'auto', height: '28px' }, title: 'Size' },
      [['3', 'Normal'], ['2', 'Small'], ['5', 'Large'], ['6', 'Larger'], ['7', 'Huge']].map(function (o) { return h('option', { value: o[0] }, o[1]); }));
    size.addEventListener('change', function () { cmd('fontSize', size.value); });
    var bar = h('div', { class: 'rte-bar' },
      h('button', { type: 'button', title: 'Bold', onmousedown: function (e) { e.preventDefault(); cmd('bold'); } }, h('b', null, 'B')),
      h('button', { type: 'button', title: 'Italic', onmousedown: function (e) { e.preventDefault(); cmd('italic'); } }, h('i', null, 'I')),
      h('button', { type: 'button', title: 'Underline', onmousedown: function (e) { e.preventDefault(); cmd('underline'); } }, h('u', null, 'U')),
      h('button', { type: 'button', title: 'Bulleted list', onmousedown: function (e) { e.preventDefault(); cmd('insertUnorderedList'); } }, icon('format_list_bulleted')),
      h('button', { type: 'button', title: 'Numbered list', onmousedown: function (e) { e.preventDefault(); cmd('insertOrderedList'); } }, icon('format_list_numbered')),
      h('button', { type: 'button', title: 'Clear formatting', onmousedown: function (e) { e.preventDefault(); cmd('removeFormat'); } }, icon('format_clear')),
      col, size);
    return h('div', null, bar, area);
  };

  /* ------------------------------------------------------------ screen panel */

  Editor.prototype.renderScreenProps = function (R) {
    var self = this, cfg = this.cfg;
    // Canvas.
    var size = h('select', { class: 'input sm' });
    var presets = [[1920, 1080, 'Landscape 1920×1080 (Full HD)'], [1080, 1920, 'Portrait 1080×1920'], [3840, 2160, 'Landscape 4K 3840×2160'], [1280, 720, 'Landscape 1280×720']];
    var cur = cfg.canvas.width + 'x' + cfg.canvas.height, found = false;
    presets.forEach(function (p) { var v = p[0] + 'x' + p[1]; if (v === cur) found = true; size.appendChild(h('option', { value: v, selected: v === cur }, p[2])); });
    if (!found) size.appendChild(h('option', { value: cur, selected: true }, 'Custom ' + cur.replace('x', '×')));
    size.addEventListener('change', function () {
      var p = size.value.split('x');
      self.editCfg(function (c) { c.canvas = { width: +p[0], height: +p[1] }; }, { stage: true });
      self.settings.orientation = +p[1] > +p[0] ? 'portrait' : 'landscape';
    });
    R.appendChild(sec('Canvas', field('Size', size, 'Widgets keep their positions in % so they adapt to the new size.')));

    // Background.
    var bg = cfg.background || (cfg.background = { type: 'color', color: '#FF0B1B2B' });
    var bgType = h('select', { class: 'input sm' }, [['color', 'Colour'], ['image', 'Image'], ['video', 'Video']].map(function (o) { return h('option', { value: o[0], selected: (bg.type || 'color') === o[0] }, o[1]); }));
    bgType.addEventListener('change', function () { self.editCfg(function (c) { c.background.type = bgType.value; }, { stage: true, right: true }); });
    var bgKids = [field('Type', bgType)];
    var bc = h('input', { type: 'color', value: toHex6(bg.color || '#0B1B2B') });
    bc.addEventListener('input', function () { self.editCfg(function (c) { c.background.color = withAlpha(bc.value, 1); }); });
    bgKids.push(field('Colour', h('div', { class: 'color-row' }, bc, h('span', { class: 'small muted' }, 'Shown behind everything'))));
    if (bg.type === 'image' || bg.type === 'video') {
      var url = bg.image_url;
      bgKids.push(field(bg.type === 'video' ? 'Background video' : 'Background image', h('div', { class: 'media-field' },
        h('div', { class: 'mprev', style: url && bg.type === 'image' ? { backgroundImage: 'url("' + DS.mediaUrl(url) + '")' } : {} }, url && bg.type === 'image' ? null : icon(bg.type === 'video' ? 'movie' : 'image')),
        btn(url ? 'Change' : 'Choose', { cls: 'sm', onclick: function () {
          DS.pickMedia(bg.type).then(function (m) { if (m) self.editCfg(function (c) { c.background.image_media_id = m.id; c.background.image_url = m.url; }, { stage: true, right: true }); });
        } }))));
      var fit = h('select', { class: 'input sm' }, ['cover', 'contain', 'fill'].map(function (o) { return h('option', { value: o, selected: (bg.fit || 'cover') === o }, o); }));
      fit.addEventListener('change', function () { self.editCfg(function (c) { c.background.fit = fit.value; }); });
      var op = h('input', { type: 'range', min: 0, max: 1, step: 0.05, value: bg.opacity === undefined ? 1 : bg.opacity });
      op.addEventListener('input', function () { self.editCfg(function (c) { c.background.opacity = +op.value; }); });
      bgKids.push(field('Fit', fit), field('Opacity', h('div', { class: 'range-row' }, op)));
    }
    R.appendChild(sec('Background', bgKids));

    // Zones (grid areas).
    R.appendChild(sec('Zones', this.zoneControls(), btn('Layouts', { cls: 'sm ghost', icon: 'grid_view', onclick: function () { self.pickLayout(); } })));

    // Borders between zones.
    var bw = h('input', { type: 'range', min: 0, max: 40, step: 1, value: cfg.grid_border_width || 0 });
    var bwv = h('span', { class: 'val' }, String(cfg.grid_border_width || 0));
    bw.addEventListener('input', function () { bwv.textContent = bw.value; self.editCfg(function (c) { c.grid_border_width = +bw.value; }); });
    var bcol = h('input', { type: 'color', value: toHex6(cfg.grid_border_color || '#FFFFFF') });
    bcol.addEventListener('input', function () { self.editCfg(function (c) { c.grid_border_color = withAlpha(bcol.value, 1); }); });
    R.appendChild(sec('Zone borders', [field('Width', h('div', { class: 'range-row' }, bw, bwv)), field('Colour', h('div', { class: 'color-row' }, bcol))]));

    // Player settings.
    var s = this.settings;
    function setS(k, v) { s[k] = v; self.markDirty(); }
    var sync = h('select', { class: 'input sm' }, [[30, 'Every 30 seconds'], [60, 'Every minute'], [300, 'Every 5 minutes'], [900, 'Every 15 minutes']].map(function (o) { return h('option', { value: o[0], selected: +s.sync_interval_seconds === o[0] }, o[1]); }));
    sync.addEventListener('change', function () { setS('sync_interval_seconds', +sync.value); });
    var tr = h('select', { class: 'input sm' }, [[0, 'Instant'], [400, 'Quick (0.4 s)'], [800, 'Smooth (0.8 s)'], [1500, 'Slow (1.5 s)']].map(function (o) { return h('option', { value: o[0], selected: +s.transition_ms === o[0] }, o[1]); }));
    tr.addEventListener('change', function () { setS('transition_ms', +tr.value); });
    var badge = h('input', { type: 'checkbox', checked: s.show_offline_badge !== false });
    badge.addEventListener('change', function () { setS('show_offline_badge', badge.checked); });
    var cur2 = h('input', { type: 'checkbox', checked: s.cursor_hidden !== false });
    cur2.addEventListener('change', function () { setS('cursor_hidden', cur2.checked); });
    R.appendChild(sec('TV player', [
      field('Check for updates', sync),
      field('Cross-fade when the design changes', tr),
      h('label', { class: 'check field' }, badge, 'Show a small “offline” badge when the TV loses internet'),
      h('label', { class: 'check field' }, cur2, 'Hide the mouse cursor')
    ]));
  };

  Editor.prototype.zoneControls = function () {
    var self = this, g = this.cfg.grid;
    var out = h('div');
    out.appendChild(h('div', { class: 'hint small muted', style: { marginBottom: '8px' } }, 'The screen is a ' + g.cols + '×' + g.rows + ' grid. Each zone covers some of its cells.'));
    g.areas.forEach(function (a, i) {
      function num(k, max) {
        var inp = h('input', { class: 'input sm', type: 'number', min: k === 'w' || k === 'h' ? 1 : 0, max: max, value: a[k], style: { padding: '0 6px' } });
        inp.addEventListener('change', function () {
          var v = Math.round(+inp.value);
          self.editCfg(function (c) {
            var ar = c.grid.areas[i];
            ar[k] = clamp(v, k === 'w' || k === 'h' ? 1 : 0, max);
            ar.w = clamp(ar.w, 1, c.grid.cols - ar.x); ar.h = clamp(ar.h, 1, c.grid.rows - ar.y);
          }, { stage: true, right: true });
        });
        return h('label', { style: { flex: 1 } }, h('div', { class: 'small muted' }, k.toUpperCase()), inp);
      }
      var lbl = h('input', { class: 'input sm', value: a.label || a.key });
      lbl.addEventListener('change', function () { self.editCfg(function (c) { c.grid.areas[i].label = lbl.value.trim() || a.key; }, { stage: true, areas: true, left: true }); });
      var bgc = h('input', { type: 'color', value: toHex6(a.background_color || '#000000'), title: 'Zone background' });
      bgc.addEventListener('input', function () { self.editCfg(function (c) { c.grid.areas[i].background_color = withAlpha(bgc.value, 1); }); });
      var count = (self.cfg.widgets || []).filter(function (w) { return w.area_key === a.key; }).length;
      out.appendChild(h('div', { style: { border: '1px solid ' + (a.key === self.area ? 'var(--accent)' : 'var(--border)'), borderRadius: '8px', padding: '8px', marginBottom: '8px' }, onclick: function (e) { if (e.target === this) self.selectArea(a.key); } },
        h('div', { class: 'row' }, lbl, bgc,
          a.background_color ? btn('', { cls: 'ghost icon sm', icon: 'format_color_reset', title: 'No zone background', onclick: function () { self.editCfg(function (c) { delete c.grid.areas[i].background_color; }, { stage: true, right: true }); } }) : null,
          g.areas.length > 1 ? btn('', { cls: 'ghost icon sm danger', icon: 'delete', title: 'Remove zone', onclick: function () { self.removeZone(i); } }) : null),
        h('div', { class: 'row', style: { marginTop: '6px' } }, num('x', g.cols - 1), num('y', g.rows - 1), num('w', g.cols), num('h', g.rows)),
        h('div', { class: 'small muted', style: { marginTop: '4px' } }, count + ' widget' + (count === 1 ? '' : 's'))));
    });
    out.appendChild(btn('Add zone', { cls: 'sm', icon: 'add', onclick: function () {
      self.editCfg(function (c) {
        var n = 1, key;
        do { key = 'zone' + n++; } while (c.grid.areas.some(function (a) { return a.key === key; }));
        c.grid.areas.push({ key: key, label: 'Zone ' + (n - 1), x: 0, y: Math.max(0, c.grid.rows - 3), w: c.grid.cols, h: Math.min(3, c.grid.rows) });
        self.area = key;
      }, { stage: true, right: true, left: true, areas: true });
    } }));
    return out;
  };

  Editor.prototype.removeZone = function (i) {
    var self = this, a = this.cfg.grid.areas[i];
    var count = (this.cfg.widgets || []).filter(function (w) { return w.area_key === a.key; }).length;
    var go = function () {
      self.editCfg(function (c) {
        c.grid.areas.splice(i, 1);
        var first = c.grid.areas[0].key;
        c.widgets.forEach(function (w) { if (w.area_key === a.key) w.area_key = first; });
        self.area = first;
      }, { stage: true, right: true, left: true, areas: true });
    };
    if (!count) return go();
    DS.confirm('Remove zone “' + (a.label || a.key) + '”?', 'Its ' + count + ' widget(s) move to the first zone.', { ok: 'Remove' }).then(function (ok) { if (ok) go(); });
  };

  /** Replace the zones with a saved layout; widgets of removed zones move to the first zone. */
  Editor.prototype.pickLayout = function () {
    var self = this;
    var body = h('div', { class: 'pick-grid' });
    var md = DS.modal({ title: 'Choose a layout', body: body, size: 'wide', foot: [btn('Cancel', { onclick: function () { md.close(); } })] });
    this.cat.grids.forEach(function (g) {
      var gc = g.grid_config;
      var mini = h('div', { class: 'mini' });
      gc.areas.forEach(function (a) { mini.appendChild(h('i', { style: { left: a.x / gc.cols * 100 + '%', top: a.y / gc.rows * 100 + '%', width: a.w / gc.cols * 100 + '%', height: a.h / gc.rows * 100 + '%' } })); });
      body.appendChild(h('button', { type: 'button', class: 'pick', onclick: function () {
        md.close();
        self.editCfg(function (c) {
          c.grid = clone(gc);
          var keys = c.grid.areas.map(function (a) { return a.key; });
          c.widgets.forEach(function (w) { if (keys.indexOf(w.area_key) < 0) w.area_key = keys[0]; });
          self.area = keys[0];
        }, { all: true });
        DS.toast('Layout applied — widgets of zones that no longer exist moved to “' + (gc.areas[0].label || gc.areas[0].key) + '”.', '', 4000);
      } }, mini, h('b', null, g.name), h('small', null, g.is_custom ? 'Your layout' : (g.description || ''))));
    });
  };

  Editor.prototype.saveGridAsLayout = function () {
    var self = this;
    DS.prompt('Save zones as a layout', 'Layout name', this.screen.name + ' layout').then(function (n) {
      if (!n) return;
      DS.api('grids.php', { body: { name: n, grid_config: self.cfg.grid } }).then(function () {
        DS.invalidate('catalog');
        DS.catalog().then(function (c) { self.cat = c; });
        DS.toast('Layout saved — use it for new screens.', 'ok');
      }, DS.fail);
    });
  };

  /* ------------------------------------------------------------ save / publish */

  Editor.prototype.updateStatus = function () {
    var s = this.screen;
    var txt;
    if (this.saving) txt = 'Saving…';
    else if (this.dirty) txt = 'Unsaved changes';
    else if (s.has_unpublished_changes || s.status !== 'published') txt = 'Draft saved · not published yet';
    else txt = 'Published · v' + s.published_version;
    this.statusEl.textContent = txt;
    this.undoBtn.disabled = !this.undo.length;
    this.redoBtn.disabled = !this.redo.length;
    this.publishBtn.textContent = '';
    this.publishBtn.appendChild(icon('publish', 'ic'));
    this.publishBtn.appendChild(h('span', { class: 'lbl' }, s.status === 'published' && !s.has_unpublished_changes && !this.dirty ? 'Published' : 'Publish'));
  };

  Editor.prototype.save = function (draft, quiet) {
    var self = this;
    clearTimeout(this._autosave);
    if (this.saving) { this._again = true; return this._savingP; }
    if (!this.dirty && quiet) return Promise.resolve();
    this.saving = true;
    this.updateStatus();
    var sentCfg = JSON.stringify(this.cfg), sentSettings = JSON.stringify(this.settings);
    this._savingP = DS.api('update_screen.php', { body: { id: this.id, name: this.screen.name, configuration: this.cfg, settings: this.settings, save_as_draft: true } })
      .then(function (s) {
        self.saving = false;
        Object.assign(self.screen, s, { configuration: undefined });
        // Still dirty if something changed while saving.
        self.dirty = JSON.stringify(self.cfg) !== sentCfg || JSON.stringify(self.settings) !== sentSettings;
        self.updateStatus();
        if (!quiet) DS.toast('Draft saved. Press Publish to send it to your TVs.', 'ok');
        if (self._again || self.dirty) { self._again = false; if (self.dirty) self.markDirty(); }
      }, function (e) {
        self.saving = false;
        self.updateStatus();
        DS.fail(e);
        throw e;
      });
    void draft;
    return this._savingP;
  };
  Editor.prototype.saveIfDirty = function () { return this.dirty ? this.save(true, true) : Promise.resolve(); };

  Editor.prototype.publish = function () {
    var self = this;
    this.publishBtn.disabled = true;
    this.saveIfDirty().then(function () {
      return DS.api('publish_screen.php', { body: { id: self.id, status: 'published' } });
    }).then(function (s) {
      Object.assign(self.screen, s);
      self.updateStatus();
      DS.toast('Published. TVs showing this screen update within a minute.', 'ok', 4000);
    }, function (e) { if (e) DS.fail(e); }).then(function () { self.publishBtn.disabled = false; });
  };

  Editor.prototype.reloadFrom = function (s) {
    this.screen = s;
    this.cfg = s.configuration;
    this.settings = s.settings || this.settings;
    this.sel = null;
    this.dirty = false;
    this.undo = []; this.redo = [];
    this.area = this.cfg.grid.areas[0].key;
    this.renderAll();
    this.updateStatus();
  };
})();
