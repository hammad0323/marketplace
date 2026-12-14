/*
 * The Hashir Signage — visual editor.
 *
 * A free-positioning canvas (no grid): every element can be moved, resized,
 * rotated, layered, locked, aligned and styled. The canvas is drawn by the
 * same DesignRenderer the TV player uses, so what you see is what plays.
 * Designs are saved as structured JSON (document version 2) and autosaved.
 */
(function () {
  'use strict';
  var S = window.SG, h = S.h, btn = S.btn, icon = S.icon;
  var R = window.DesignRenderer;
  var ART = (window.SIGNAGE_CONFIG && SIGNAGE_CONFIG.playerBase || '/display/') + 'assets/art/';

  /* ------------------------------------------------------------ utils */

  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function num(v, d) { var n = parseFloat(v); return isFinite(n) ? n : d; }
  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
  function round(v) { return Math.round(v); }
  function uid() { return 'e' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); }

  /** Colour helpers: '#rrggbb', '#rgb', 'rgb()', 'rgba()' <-> {r,g,b,a}. */
  function parseColor(c) {
    if (!c || typeof c !== 'string') return null;
    c = c.trim();
    var m = /^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.exec(c);
    if (m) {
      var x = m[1];
      if (x.length === 3) x = x[0] + x[0] + x[1] + x[1] + x[2] + x[2];
      return { r: parseInt(x.substr(0, 2), 16), g: parseInt(x.substr(2, 2), 16), b: parseInt(x.substr(4, 2), 16), a: x.length === 8 ? parseInt(x.substr(6, 2), 16) / 255 : 1 };
    }
    m = /^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/i.exec(c);
    if (m) return { r: +m[1], g: +m[2], b: +m[3], a: m[4] === undefined ? 1 : +m[4] };
    if (c === 'transparent') return { r: 0, g: 0, b: 0, a: 0 };
    return null;
  }
  function hex2(n) { n = clamp(Math.round(n), 0, 255); return (n < 16 ? '0' : '') + n.toString(16); }
  function toHex(o) { return '#' + hex2(o.r) + hex2(o.g) + hex2(o.b); }
  function colorStr(o) { return o.a >= 1 ? toHex(o).toUpperCase() : 'rgba(' + Math.round(o.r) + ',' + Math.round(o.g) + ',' + Math.round(o.b) + ',' + (Math.round(o.a * 100) / 100) + ')'; }

  var SWATCHES = ['#015957', '#013433', '#027A75', '#5FD4C4', '#E9B949', '#F2B64C', '#B97A1E', '#F6E7B8', '#FFFFFF', '#F4F1EA', '#D0D5DD', '#667085', '#344054', '#101828', '#000000',
    '#C62828', '#F5A623', '#32D583', '#36BFFA', '#3A1D5C', '#0B1F3A', 'rgba(0,0,0,0.18)', 'rgba(255,255,255,0.08)', 'transparent'];
  var GRADIENTS = [
    { from: '#016a67', to: '#012f2e', angle: 160 }, { from: '#027a75', to: '#013433', angle: 180 }, { from: '#4a2470', to: '#1f0f36', angle: 160 },
    { from: '#132f55', to: '#050d1c', angle: 170 }, { from: '#33383d', to: '#1b1e21', angle: 180 }, { from: '#103231', to: '#050a0a', angle: 160 },
    { from: '#F6E7B8', to: '#E9B949', angle: 135 }, { from: '#FFFFFF', to: '#F4F1EA', angle: 180 }, { from: '#1d2939', to: '#0b111c', angle: 160 },
    { from: '#015957', to: '#3a2a10', angle: 200 }, { from: '#E9B949', to: '#B97A1E', angle: 135 }, { from: '#36BFFA', to: '#015957', angle: 135 }
  ];
  var PATTERNS = [['', 'None'], [ART + 'pattern-stars.svg', 'Stars'], [ART + 'pattern-lattice.svg', 'Lattice'], [ART + 'pattern-diamonds.svg', 'Diamonds'], [ART + 'pattern-arabesque.svg', 'Arabesque']];
  var PICTURES = [[ART + 'scene-sunset.svg', 'Sunset masjid'], [ART + 'scene-night.svg', 'Night masjid'], [ART + 'scene-teal.svg', 'Teal masjid'], [ART + 'lanterns.svg', 'Lanterns']];
  var TYPE_LABEL = { text: 'Text', shape: 'Shape', image: 'Image', video: 'Video', icon: 'Graphic', qr: 'QR code', prayer_table: 'Prayer timetable', prayer_cards: 'Prayer times', next_prayer: 'Next prayer', jummah: "Jumu'ah times", feed: 'Mosque feed', ticker: 'Scrolling ticker' };
  var TYPE_ICON = { text: 'format-text', shape: 'shape-outline', image: 'image-outline', video: 'video-outline', icon: 'emoticon-outline', qr: 'qrcode', prayer_table: 'table-large', prayer_cards: 'view-grid-plus-outline', next_prayer: 'timer-sand', jummah: 'mosque-outline', feed: 'view-list-outline', ticker: 'format-text' };

  /* ------------------------------------------------------------ editor */

  function Editor(root, id) {
    this.root = root;
    this.id = +id;
    this.sel = [];
    this.zoom = 0.5;
    this.fitZoom = true;
    this.undoStack = [];
    this.redoStack = [];
    this.tab = S.lsGet('sg_ed_tab') || 'elements';
    this.clip = null;
    this.saveState = 'saved';
    this.destroyed = false;
    root.appendChild(h('div', { class: 'center-screen' }, S.loading(), h('p', { class: 'muted' }, 'Opening the editor…')));
    var self = this;
    Promise.all([S.api('design.php', { query: { id: this.id } }), S.venueData(), S.templates()]).then(function (r) {
      if (self.destroyed) return;
      self.design = r[0];
      self.doc = r[0].document;
      self.venue = r[1];
      self.tpl = r[2];
      self.normalizeDoc();
      self.build();
    }, function (e) {
      S.clear(root);
      root.appendChild(h('div', { class: 'center-screen' }, h('h2', null, 'Could not open this design'), h('p', { class: 'muted' }, e.message), btn('Back to My designs', { cls: 'primary', onclick: function () { S.go('#/designs'); } })));
    });
  }
  var E = Editor.prototype;

  E.normalizeDoc = function () {
    var d = this.doc;
    d.version = 2;
    d.canvas = d.canvas || { width: 1920, height: 1080 };
    d.background = d.background || { type: 'color', color: '#015957' };
    d.settings = d.settings || {};
    d.elements = d.elements || [];
    var seen = {};
    d.elements.forEach(function (el) {
      if (!el.id || seen[el.id]) el.id = uid();
      seen[el.id] = 1;
      el.props = el.props || {};
    });
  };

  /* ---------------- layout ---------------- */

  E.build = function () {
    var self = this;
    S.clear(this.root);
    // Top bar.
    this.nameInput = h('input', { class: 'ed-name', value: this.design.name, maxlength: 150, 'aria-label': 'Design name' });
    this.nameInput.addEventListener('change', function () {
      var n = self.nameInput.value.trim();
      if (!n) { self.nameInput.value = self.design.name; return; }
      self.design.name = n; self.markDirty();
    });
    this.nameInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') self.nameInput.blur(); });
    this.statusEl = h('span', { class: 'ed-status' });
    this.undoBtn = btn('', { cls: 'ghost icon', icon: 'undo', title: 'Undo (Ctrl+Z)', onclick: function () { self.undo(); } });
    this.redoBtn = btn('', { cls: 'ghost icon', icon: 'redo', title: 'Redo (Ctrl+Shift+Z)', onclick: function () { self.redo(); } });
    this.zoomLabel = h('button', { class: 'ed-zoom-l', title: 'Fit to screen', onclick: function () { self.setZoom('fit'); } });
    this.publishBtn = btn('Publish', { cls: 'primary', icon: 'publish', onclick: function () { self.publish(); } });
    var moreBtn = btn('', { cls: 'icon', icon: 'chevron-down', title: 'More', onclick: function () { self.moreMenu(moreBtn); } });
    var top = h('header', { class: 'ed-top' },
      btn('', { cls: 'ghost icon', icon: 'arrow-left', title: 'Back to My designs', onclick: function () { self.leave('#/designs'); } }),
      h('div', { class: 'ed-title' }, this.nameInput, this.statusEl),
      h('div', { class: 'ed-sep' }),
      this.undoBtn, this.redoBtn,
      h('div', { class: 'grow' }),
      h('div', { class: 'ed-zoom' },
        btn('', { cls: 'ghost icon sm', icon: 'magnify-minus-outline', title: 'Zoom out (−)', onclick: function () { self.setZoom(self.zoom / 1.25); } }),
        this.zoomLabel,
        btn('', { cls: 'ghost icon sm', icon: 'magnify-plus-outline', title: 'Zoom in (+)', onclick: function () { self.setZoom(self.zoom * 1.25); } })),
      btn('Preview', { icon: 'play', onclick: function () { S.preview(clone(self.doc), self.design.name); } }),
      h('div', { class: 'split' }, this.publishBtn, moreBtn));

    // Left: rail + panel.
    var tabs = [['templates', 'Templates', 'view-grid-plus-outline'], ['elements', 'Elements', 'shape-outline'], ['text', 'Text', 'format-text'], ['mosque', 'Mosque data', 'mosque-outline'],
      ['media', 'Media', 'image-multiple-outline'], ['background', 'Background', 'format-paint'], ['layers', 'Layers', 'layers-outline']];
    this.rail = h('nav', { class: 'ed-rail' }, tabs.map(function (t) {
      return h('button', { type: 'button', class: 'ed-tab', dataset: { tab: t[0] }, onclick: function () { self.showTab(t[0]); } }, icon(t[2]), h('span', null, t[1]));
    }));
    this.panel = h('div', { class: 'ed-panel' });

    // Canvas.
    this.stageHost = h('div', { class: 'ed-stage' });
    this.overlay = h('div', { class: 'ed-overlay', tabindex: '-1' });
    this.canvasWrap = h('div', { class: 'ed-canvas' }, this.stageHost, this.overlay);
    this.work = h('div', { class: 'ed-work' }, h('div', { class: 'ed-pad' }, this.canvasWrap));
    this.ctxBar = h('div', { class: 'ed-ctx', hidden: true });
    this.inspector = h('aside', { class: 'ed-inspector' });

    this.el = h('div', { class: 'editor' }, top, h('div', { class: 'ed-body' }, this.rail, this.panel, h('div', { class: 'ed-main' }, this.work, this.ctxBar), this.inspector));
    this.root.appendChild(this.el);

    this.stage = new R.Stage(this.stageHost, { mode: 'editor', fit: 'none', resolveMedia: S.mediaUrl });
    this.stage.setData({ document: this.doc, venue: this.venue });
    this.bindCanvas();
    this.bindKeys();
    if (narrow()) this.panel.classList.add('closed');
    this.overlay.addEventListener('pointerdown', function () { if (narrow()) self.panel.classList.add('closed'); });
    this.showTab(this.tab, true);
    this.setZoom('fit');
    this._onResize = function () { if (self.fitZoom) self.setZoom('fit'); };
    window.addEventListener('resize', this._onResize);
    this._beforeUnload = function (e) { if (self.saveState !== 'saved') { self.saveNow(true); e.preventDefault(); e.returnValue = ''; } };
    window.addEventListener('beforeunload', this._beforeUnload);
    this.save = S.debounce(function () { self.saveNow(); }, 1200);
    this.refreshAll();
  };

  E.destroy = function () {
    this.destroyed = true;
    if (this.stage) this.stage.destroy();
    window.removeEventListener('resize', this._onResize);
    window.removeEventListener('beforeunload', this._beforeUnload);
    document.removeEventListener('keydown', this._onKey, true);
    if (this.saveState !== 'saved') this.saveNow(true);
  };
  E.leave = function (hash) {
    // Inside the mobile app, "back" returns to the app's own screens.
    if (S.embedded && window.SignageApp && window.SignageApp.postMessage) {
      var self = this;
      Promise.resolve(this.saveNow()).then(function () { window.SignageApp.postMessage('close'); });
      return;
    }
    S.go(hash);
  };

  E.setZoom = function (z) {
    var W = this.doc.canvas.width, H = this.doc.canvas.height;
    if (z === 'fit') {
      this.fitZoom = true;
      var padd = window.innerWidth <= 600 ? 32 : 80;
      var aw = Math.max(120, this.work.clientWidth - padd), ah = Math.max(120, this.work.clientHeight - padd);
      z = Math.min(aw / W, ah / H);
    } else this.fitZoom = false;
    this.zoom = clamp(z, 0.05, 4);
    this.canvasWrap.style.width = W * this.zoom + 'px';
    this.canvasWrap.style.height = H * this.zoom + 'px';
    this.stage.setScale(this.zoom);
    this.zoomLabel.textContent = Math.round(this.zoom * 100) + '%';
    this.drawSelection();
  };

  /* ---------------- history & saving ---------------- */

  /** Call before a change. key coalesces quick repeated edits (typing, sliders). */
  E.checkpoint = function (key) {
    var now = Date.now();
    if (key && this._lastKey === key && now - this._lastAt < 900) { this._lastAt = now; return; }
    this._lastKey = key || null; this._lastAt = now;
    this.undoStack.push(JSON.stringify(this.doc));
    if (this.undoStack.length > 120) this.undoStack.shift();
    this.redoStack = [];
    this.updateUndo();
  };
  E.updateUndo = function () {
    this.undoBtn.disabled = !this.undoStack.length;
    this.redoBtn.disabled = !this.redoStack.length;
  };
  E.restore = function (json) {
    var ids = this.sel.slice();
    this.doc = JSON.parse(json);
    this.normalizeDoc();
    var byId = {};
    this.doc.elements.forEach(function (e) { byId[e.id] = 1; });
    this.sel = ids.filter(function (i) { return byId[i]; });
    this.stage.setData({ document: this.doc, venue: this.venue });
    this.stage.setScale(this.zoom);
    this.setZoom(this.fitZoom ? 'fit' : this.zoom);
    this.markDirty();
    this.refreshAll();
  };
  E.undo = function () {
    if (!this.undoStack.length) return;
    this.redoStack.push(JSON.stringify(this.doc));
    this._lastKey = null;
    this.restore(this.undoStack.pop());
    this.updateUndo();
  };
  E.redo = function () {
    if (!this.redoStack.length) return;
    this.undoStack.push(JSON.stringify(this.doc));
    this._lastKey = null;
    this.restore(this.redoStack.pop());
    this.updateUndo();
  };
  E.markDirty = function () {
    this.saveState = 'dirty';
    this.design.has_unpublished_changes = true;
    this.showStatus();
    if (this.save) this.save();
  };
  E.showStatus = function () {
    var t = { saved: 'All changes saved', dirty: 'Unsaved changes', saving: 'Saving…', error: 'Not saved: retrying' }[this.saveState];
    this.statusEl.textContent = t;
    this.statusEl.className = 'ed-status ' + this.saveState;
    var pub = this.design.is_published && !this.design.has_unpublished_changes;
    this.publishBtn.lastChild.textContent = pub ? 'Published' : 'Publish';
    this.publishBtn.classList.toggle('done', !!pub);
  };
  E.saveNow = function (beacon) {
    var self = this;
    if (this.saveState === 'saved') return Promise.resolve();
    if (this._saving && !beacon) { this._again = true; return this._saving; }
    this.saveState = 'saving'; this.showStatus();
    var p = S.api('update_design.php', { body: { id: this.id, name: this.design.name, document: this.doc }, keepalive: !!beacon }).then(function (d) {
      self.design = Object.assign(self.design, d, { document: undefined });
      self.saveState = 'saved';
      self._saving = null;
      if (self._again) { self._again = false; self.saveState = 'dirty'; return self.saveNow(); }
      self.showStatus();
    }, function (e) {
      self._saving = null;
      self.saveState = 'error'; self.showStatus();
      if (e.status === 422 || e.status === 413) { S.fail(e); return; }
      setTimeout(function () { if (self.saveState === 'error' && !self.destroyed) self.saveNow(); }, 5000);
    });
    this._saving = p;
    return p;
  };
  E.publish = function () {
    var self = this;
    this.save.cancel();
    this.saveNow().then(function () {
      return S.api('publish_design.php', { body: { id: self.id } });
    }).then(function (d) {
      Object.assign(self.design, d, { document: undefined });
      self.showStatus();
      if (d.screens && d.screens.length) S.toast('Published. ' + d.screens.length + ' screen' + (d.screens.length > 1 ? 's update' : ' updates') + ' within a minute.', 'ok', 4000);
      else S.pages.assignDesign(self.design, function () {});
    }, S.fail);
  };
  E.moreMenu = function (anchor) {
    var self = this;
    S.menu(anchor, [
      { label: 'Publish now', icon: 'publish', onclick: function () { self.publish(); } },
      { label: 'Show on a screen…', icon: 'television-play', onclick: function () { self.saveNow().then(function () { S.pages.assignDesign(self.design, function () {}); }); } },
      '-',
      { label: S.isAdmin() ? 'Save as template (all mosques)' : 'Save as my template', icon: 'bookmark-outline', onclick: function () { self.saveNow().then(function () { S.pages.saveAsTemplate(self.design); }); } },
      { label: 'Make a copy', icon: 'content-copy', onclick: function () { self.saveNow().then(function () { return S.api('duplicate_design.php', { body: { id: self.id } }); }).then(function (d) { S.toast('Copy created', 'ok'); S.go('#/editor/' + d.id); }, S.fail); } },
      this.design.source_template_id ? { label: 'Reset to original template', icon: 'restore', onclick: function () { self.resetToTemplate(); } } : null,
      '-',
      { label: 'Keyboard shortcuts', icon: 'help-circle-outline', onclick: function () { self.shortcuts(); } }
    ]);
  };
  E.resetToTemplate = function () {
    var self = this;
    S.confirm('Reset to the original template?', 'All your changes to this design are replaced by the template. You can undo this.', { ok: 'Reset', danger: true }).then(function (ok) {
      if (!ok) return;
      S.api('design_template.php', { query: { id: self.design.source_template_id } }).then(function (t) {
        self.checkpoint();
        self.restore(JSON.stringify(t.document));
        S.toast('Reset to the original template', 'ok');
      }, S.fail);
    });
  };
  E.shortcuts = function () {
    var rows = [['Undo / redo', 'Ctrl Z · Ctrl Shift Z'], ['Copy / paste / duplicate', 'Ctrl C · Ctrl V · Ctrl D'], ['Delete', 'Delete'], ['Move', 'Arrow keys (Shift = 10 px)'],
      ['Select all', 'Ctrl A'], ['Edit text', 'Double-click or Enter'], ['Bring forward / send backward', 'Ctrl ] · Ctrl ['], ['Lock / unlock', 'Ctrl L'],
      ['Zoom', '+ · − · 0 (fit)'], ['Keep proportions', 'Shift while resizing'], ['Turn off snapping', 'Alt while dragging'], ['Save', 'Ctrl S']];
    S.modal({ title: 'Keyboard shortcuts', size: 'sm', body: h('div', { class: 'kbd-list' }, rows.map(function (r) { return h('div', null, h('span', null, r[0]), h('kbd', null, r[1])); })) });
  };

  /* ---------------- element helpers ---------------- */

  E.byId = function (id) { for (var i = 0; i < this.doc.elements.length; i++) if (this.doc.elements[i].id === id) return this.doc.elements[i]; return null; };
  E.selected = function () { var self = this; return this.sel.map(function (id) { return self.byId(id); }).filter(Boolean); };
  E.select = function (ids) {
    this.sel = ids.filter(Boolean);
    this.endTextEdit();
    this.refreshSelection();
  };
  E.refreshSelection = function () {
    this.drawSelection();
    this.renderInspector();
    if (this.tab === 'layers') this.renderPanel();
  };
  E.refreshAll = function () {
    this.drawSelection();
    this.renderInspector();
    this.renderPanel();
    this.showStatus();
    this.updateUndo();
  };
  /** Re-render one element after its props changed. */
  E.changed = function (el, opts) {
    opts = opts || {};
    this.stage.updateElement(el);
    if (!opts.quiet) this.drawSelection();
    this.markDirty();
    if (this.tab === 'layers' && opts.layers) this.renderPanel();
  };
  E.addElement = function (el, o) {
    o = o || {};
    var W = this.doc.canvas.width, H = this.doc.canvas.height;
    el.id = uid();
    el.rotation = el.rotation || 0;
    el.opacity = el.opacity === undefined ? 1 : el.opacity;
    el.locked = false; el.hidden = false;
    el.props = el.props || {};
    el.name = el.name || TYPE_LABEL[el.type] || 'Element';
    // Fit inside the canvas, centred unless a position is given.
    var maxW = W * 0.9, maxH = H * 0.9;
    if (el.w > maxW) { el.h = el.h * maxW / el.w; el.w = maxW; }
    if (el.h > maxH) { el.w = el.w * maxH / el.h; el.h = maxH; }
    if (el.x === undefined) el.x = round((W - el.w) / 2);
    if (el.y === undefined) el.y = round((H - el.h) / 2);
    el.w = round(el.w); el.h = round(el.h);
    this.checkpoint();
    this.doc.elements.push(el);
    this.stage.addElement(el);
    this.markDirty();
    this.select([el.id]);
    if (this.tab === 'layers') this.renderPanel();
    if (o.edit) { var self = this; setTimeout(function () { self.startTextEdit(el); }, 30); }
    return el;
  };
  E.removeSelected = function () {
    var self = this, els = this.selected();
    if (!els.length) return;
    this.checkpoint();
    els.forEach(function (el) {
      self.stage.removeElement(el.id);
      self.doc.elements.splice(self.doc.elements.indexOf(el), 1);
    });
    this.markDirty();
    this.select([]);
    if (this.tab === 'layers') this.renderPanel();
  };
  E.duplicateSelected = function (offset) {
    var self = this, els = this.selected();
    if (!els.length) return;
    this.checkpoint();
    var ids = [];
    els.forEach(function (el) {
      var c = clone(el);
      c.id = uid(); c.x += offset === undefined ? 30 : offset; c.y += offset === undefined ? 30 : offset; c.locked = false;
      c.name = (el.name || TYPE_LABEL[el.type]) + ' copy';
      self.doc.elements.push(c);
      self.stage.addElement(c);
      ids.push(c.id);
    });
    this.markDirty();
    this.select(ids);
    if (this.tab === 'layers') this.renderPanel();
  };
  E.copy = function () {
    var els = this.selected();
    if (!els.length) return;
    this.clip = clone(els);
    try { S.lsSet('sg_clip', JSON.stringify(this.clip)); } catch (e) { /* ignore */ }
    S.toast(els.length > 1 ? els.length + ' elements copied' : 'Copied', 'ok', 1200);
  };
  E.paste = function () {
    var self = this;
    var clip = this.clip || S.jparse(S.lsGet('sg_clip'));
    if (!clip || !clip.length) return;
    this.checkpoint();
    var ids = [];
    clip.forEach(function (src) {
      var c = clone(src);
      c.id = uid(); c.x += 30; c.y += 30;
      self.doc.elements.push(c);
      self.stage.addElement(c);
      ids.push(c.id);
    });
    this.clip = clone(clip).map(function (c) { c.x += 30; c.y += 30; return c; });
    this.markDirty();
    this.select(ids);
    if (this.tab === 'layers') this.renderPanel();
  };
  /** Layer order: dir = 1 forward, -1 backward, 'front', 'back'. */
  E.arrange = function (dir) {
    var els = this.selected();
    if (!els.length) return;
    this.checkpoint();
    var list = this.doc.elements;
    var sel = els.slice().sort(function (a, b) { return list.indexOf(a) - list.indexOf(b); });
    if (dir === 'front' || dir === 'back') {
      var rest = list.filter(function (e) { return sel.indexOf(e) < 0; });
      this.doc.elements = dir === 'front' ? rest.concat(sel) : sel.concat(rest);
    } else {
      var order = dir > 0 ? sel.slice().reverse() : sel;
      order.forEach(function (el) {
        var i = list.indexOf(el), j = i + dir;
        if (j < 0 || j >= list.length || sel.indexOf(list[j]) >= 0) return;
        list[i] = list[j]; list[j] = el;
      });
    }
    this.stage.syncOrder(this.doc.elements.map(function (e) { return e.id; }));
    this.markDirty();
    this.refreshSelection();
    if (this.tab === 'layers') this.renderPanel();
  };
  E.toggleLock = function () {
    var els = this.selected();
    if (!els.length) return;
    this.checkpoint();
    var lock = !els.every(function (e) { return e.locked; });
    els.forEach(function (e) { e.locked = lock; });
    this.markDirty();
    this.refreshSelection();
  };
  /** Align selection: to the page (one element) or to each other (several). */
  E.align = function (how) {
    var els = this.selected().filter(function (e) { return !e.locked; });
    if (!els.length) return;
    this.checkpoint();
    var b = els.length > 1 ? this.bounds(els) : { x: 0, y: 0, w: this.doc.canvas.width, h: this.doc.canvas.height };
    var self = this;
    els.forEach(function (el) {
      var r = self.elBox(el), dx = 0, dy = 0;
      if (how === 'left') dx = b.x - r.x;
      if (how === 'center') dx = b.x + b.w / 2 - (r.x + r.w / 2);
      if (how === 'right') dx = b.x + b.w - (r.x + r.w);
      if (how === 'top') dy = b.y - r.y;
      if (how === 'middle') dy = b.y + b.h / 2 - (r.y + r.h / 2);
      if (how === 'bottom') dy = b.y + b.h - (r.y + r.h);
      el.x = round(el.x + dx); el.y = round(el.y + dy);
      self.stage.placeElement(el);
    });
    this.markDirty();
    this.refreshSelection();
  };
  E.distribute = function (axis) {
    var els = this.selected().filter(function (e) { return !e.locked; });
    if (els.length < 3) { S.toast('Select three or more elements to distribute them.', 'err', 2500); return; }
    this.checkpoint();
    var self = this, k = axis === 'h' ? 'x' : 'y', s = axis === 'h' ? 'w' : 'h';
    els.sort(function (a, b) { return self.elBox(a)[k] - self.elBox(b)[k]; });
    var first = this.elBox(els[0]), last = this.elBox(els[els.length - 1]);
    var total = 0;
    els.forEach(function (e) { total += self.elBox(e)[s]; });
    var gap = (last[k] + last[s] - first[k] - total) / (els.length - 1);
    var pos = first[k];
    els.forEach(function (el) {
      var r = self.elBox(el);
      el[k] = round(el[k] + (pos - r[k]));
      pos += r[s] + gap;
      self.stage.placeElement(el);
    });
    this.markDirty();
    this.refreshSelection();
  };

  /** Axis-aligned box of an element, rotation included. */
  E.elBox = function (el) {
    var a = (num(el.rotation, 0) % 360) * Math.PI / 180;
    if (!a) return { x: el.x, y: el.y, w: el.w, h: el.h };
    var c = Math.abs(Math.cos(a)), s = Math.abs(Math.sin(a));
    var w = el.w * c + el.h * s, hh = el.w * s + el.h * c;
    return { x: el.x + el.w / 2 - w / 2, y: el.y + el.h / 2 - hh / 2, w: w, h: hh };
  };
  E.bounds = function (els) {
    var self = this, x1 = Infinity, y1 = Infinity, x2 = -Infinity, y2 = -Infinity;
    els.forEach(function (e) { var r = self.elBox(e); x1 = Math.min(x1, r.x); y1 = Math.min(y1, r.y); x2 = Math.max(x2, r.x + r.w); y2 = Math.max(y2, r.y + r.h); });
    return { x: x1, y: y1, w: x2 - x1, h: y2 - y1 };
  };

  /* ---------------- canvas interaction ---------------- */

  E.toDoc = function (e) {
    var r = this.overlay.getBoundingClientRect();
    return { x: (e.clientX - r.left) / this.zoom, y: (e.clientY - r.top) / this.zoom };
  };
  /** Topmost visible element under a document point (rotation-aware). */
  E.hit = function (pt) {
    for (var i = this.doc.elements.length - 1; i >= 0; i--) {
      var el = this.doc.elements[i];
      if (el.hidden) continue;
      var cx = el.x + el.w / 2, cy = el.y + el.h / 2;
      var a = -num(el.rotation, 0) * Math.PI / 180;
      var dx = pt.x - cx, dy = pt.y - cy;
      var lx = dx * Math.cos(a) - dy * Math.sin(a), ly = dx * Math.sin(a) + dy * Math.cos(a);
      var pad = 4 / this.zoom;
      if (Math.abs(lx) <= el.w / 2 + pad && Math.abs(ly) <= el.h / 2 + pad) return el;
    }
    return null;
  };

  E.bindCanvas = function () {
    var self = this, ov = this.overlay;
    ov.addEventListener('pointerdown', function (e) {
      if (e.button !== 0) return;
      if (self.editing) { if (e.target === self.textArea) return; self.endTextEdit(); }
      var handle = e.target.dataset && e.target.dataset.h;
      ov.focus({ preventScroll: true });
      if (handle) { e.preventDefault(); self.startResize(e, handle); return; }
      var pt = self.toDoc(e), el = self.hit(pt);
      if (!el) {
        if (!e.shiftKey) self.select([]);
        self.startMarquee(e, pt);
        return;
      }
      e.preventDefault();
      if (e.shiftKey || e.ctrlKey || e.metaKey) {
        var i = self.sel.indexOf(el.id);
        if (i >= 0) self.sel.splice(i, 1); else self.sel.push(el.id);
        self.select(self.sel.slice());
        return;
      }
      if (self.sel.indexOf(el.id) < 0) self.select([el.id]);
      self.startMove(e, pt);
    });
    ov.addEventListener('dblclick', function (e) {
      var el = self.hit(self.toDoc(e));
      if (!el) return;
      if (el.type === 'text' || el.type === 'ticker') self.startTextEdit(el);
      else if (el.type === 'image' || el.type === 'video') self.showTab('media');
      else if (el.type === 'icon') self.pickIcon(el);
    });
    ov.addEventListener('pointermove', function (e) {
      if (self.drag) return;
      var el = self.hit(self.toDoc(e));
      var id = el ? el.id : null;
      if (id !== self.hoverId) { self.hoverId = id; self.drawHover(); }
      ov.style.cursor = el ? (el.locked ? 'default' : 'move') : 'default';
    });
    ov.addEventListener('pointerleave', function () { if (!self.drag) { self.hoverId = null; self.drawHover(); } });
    ov.addEventListener('contextmenu', function (e) {
      e.preventDefault();
      var el = self.hit(self.toDoc(e));
      if (el && self.sel.indexOf(el.id) < 0) self.select([el.id]);
      var anchor = h('div', { style: { position: 'fixed', left: e.clientX + 'px', top: e.clientY + 'px', width: '1px', height: '1px' } });
      document.body.appendChild(anchor);
      self.contextMenu(anchor, !!el);
      setTimeout(function () { anchor.remove(); }, 0);
    });
    // Ctrl + wheel zooms; plain wheel scrolls the workspace.
    this.work.addEventListener('wheel', function (e) {
      if (!e.ctrlKey && !e.metaKey) return;
      e.preventDefault();
      self.setZoom(self.zoom * (e.deltaY < 0 ? 1.1 : 1 / 1.1));
    }, { passive: false });
    // Drop files from the desktop onto the canvas.
    this.work.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) e.preventDefault(); });
    this.work.addEventListener('drop', function (e) {
      if (!e.dataTransfer || !e.dataTransfer.files.length) return;
      e.preventDefault();
      var f = e.dataTransfer.files[0];
      S.toast('Uploading ' + f.name + '…', 'ok', 1500);
      S.upload(f).then(function (m) { S.invalidate('media'); self.addMedia(m); }, S.fail);
    });
  };

  E.contextMenu = function (anchor, onEl) {
    var self = this, els = this.selected();
    var items = onEl ? [
      { label: 'Copy', icon: 'content-copy', hint: 'Ctrl C', onclick: function () { self.copy(); } },
      { label: 'Paste', icon: 'content-copy', hint: 'Ctrl V', onclick: function () { self.paste(); } },
      { label: 'Duplicate', icon: 'content-copy', hint: 'Ctrl D', onclick: function () { self.duplicateSelected(); } },
      '-',
      { label: 'Bring forward', icon: 'arrange-bring-forward', hint: 'Ctrl ]', onclick: function () { self.arrange(1); } },
      { label: 'Bring to front', icon: 'arrange-bring-to-front', onclick: function () { self.arrange('front'); } },
      { label: 'Send backward', icon: 'arrange-send-backward', hint: 'Ctrl [', onclick: function () { self.arrange(-1); } },
      { label: 'Send to back', icon: 'arrange-send-to-back', onclick: function () { self.arrange('back'); } },
      '-',
      { label: els.every(function (e) { return e.locked; }) ? 'Unlock' : 'Lock', icon: 'lock-outline', hint: 'Ctrl L', onclick: function () { self.toggleLock(); } },
      { label: 'Delete', icon: 'delete-outline', danger: true, hint: 'Del', onclick: function () { self.removeSelected(); } }
    ] : [
      { label: 'Paste', icon: 'content-copy', hint: 'Ctrl V', onclick: function () { self.paste(); } },
      { label: 'Select all', icon: 'select-all', hint: 'Ctrl A', onclick: function () { self.select(self.doc.elements.filter(function (e) { return !e.hidden; }).map(function (e) { return e.id; })); } },
      { label: 'Change background', icon: 'format-paint', onclick: function () { self.showTab('background'); } }
    ];
    S.menu(anchor, items, { alignLeft: true });
  };

  /** Snap lines: canvas edges/centre and the other elements' edges/centres. */
  E.snapTargets = function (exclude) {
    var W = this.doc.canvas.width, H = this.doc.canvas.height, self = this;
    var xs = [0, W / 2, W], ys = [0, H / 2, H];
    this.doc.elements.forEach(function (el) {
      if (el.hidden || exclude.indexOf(el.id) >= 0) return;
      var r = self.elBox(el);
      xs.push(r.x, r.x + r.w / 2, r.x + r.w);
      ys.push(r.y, r.y + r.h / 2, r.y + r.h);
    });
    return { xs: xs, ys: ys };
  };
  function snapAxis(vals, targets, tol) {
    var best = null;
    vals.forEach(function (v) {
      targets.forEach(function (t) {
        var d = t - v;
        if (Math.abs(d) <= tol && (!best || Math.abs(d) < Math.abs(best.d))) best = { d: d, at: t };
      });
    });
    return best;
  }

  E.startMove = function (e, start) {
    var self = this;
    var els = this.selected().filter(function (x) { return !x.locked; });
    if (!els.length) { this.drag = null; return; }
    var origin = els.map(function (x) { return { el: x, x: x.x, y: x.y }; });
    var box0 = this.bounds(els);
    var targets = this.snapTargets(this.sel);
    var moved = false;
    this.drag = { type: 'move' };
    this.overlay.setPointerCapture(e.pointerId);
    function move(ev) {
      var p = self.toDoc(ev);
      var dx = p.x - start.x, dy = p.y - start.y;
      if (!moved && Math.abs(dx) * self.zoom < 3 && Math.abs(dy) * self.zoom < 3) return;
      if (!moved) { moved = true; self.checkpoint(); self.ctxBar.hidden = true; }
      var guides = [];
      if (!ev.altKey) {
        var tol = 6 / self.zoom;
        var nx = box0.x + dx, ny = box0.y + dy;
        var sx = snapAxis([nx, nx + box0.w / 2, nx + box0.w], targets.xs, tol);
        var sy = snapAxis([ny, ny + box0.h / 2, ny + box0.h], targets.ys, tol);
        if (sx) { dx += sx.d; guides.push({ v: sx.at }); }
        if (sy) { dy += sy.d; guides.push({ hz: sy.at }); }
      }
      if (ev.shiftKey) { if (Math.abs(dx) > Math.abs(dy)) dy = 0; else dx = 0; }
      origin.forEach(function (o) { o.el.x = round(o.x + dx); o.el.y = round(o.y + dy); self.stage.placeElement(o.el); });
      self.drawSelection(guides);
      self.showTip(ev, 'X ' + round(box0.x + dx) + '  Y ' + round(box0.y + dy));
    }
    function up() {
      self.overlay.removeEventListener('pointermove', move);
      self.overlay.removeEventListener('pointerup', up);
      self.overlay.removeEventListener('pointercancel', up);
      self.drag = null;
      self.hideTip();
      if (moved) { self.markDirty(); self.renderInspector(); }
      self.drawSelection();
    }
    this.overlay.addEventListener('pointermove', move);
    this.overlay.addEventListener('pointerup', up);
    this.overlay.addEventListener('pointercancel', up);
  };

  E.startMarquee = function (e, start) {
    var self = this;
    var box = h('div', { class: 'ed-marquee' });
    this.overlay.appendChild(box);
    this.drag = { type: 'marquee' };
    this.overlay.setPointerCapture(e.pointerId);
    var keep = e.shiftKey ? this.sel.slice() : [];
    function move(ev) {
      var p = self.toDoc(ev);
      var x = Math.min(p.x, start.x), y = Math.min(p.y, start.y), w = Math.abs(p.x - start.x), hh = Math.abs(p.y - start.y);
      box.style.cssText = 'left:' + x * self.zoom + 'px;top:' + y * self.zoom + 'px;width:' + w * self.zoom + 'px;height:' + hh * self.zoom + 'px';
      var ids = keep.slice();
      self.doc.elements.forEach(function (el) {
        if (el.hidden) return;
        var r = self.elBox(el);
        if (r.x < x + w && r.x + r.w > x && r.y < y + hh && r.y + r.h > y && ids.indexOf(el.id) < 0) ids.push(el.id);
      });
      self.sel = ids;
      self.drawSelection();
    }
    function up() {
      self.overlay.removeEventListener('pointermove', move);
      self.overlay.removeEventListener('pointerup', up);
      box.remove();
      self.drag = null;
      self.select(self.sel.slice());
    }
    this.overlay.addEventListener('pointermove', move);
    this.overlay.addEventListener('pointerup', up);
  };

  /** Resize (8 handles) and rotate, both rotation-aware. */
  E.startResize = function (e, handle) {
    var self = this;
    var el = this.selected()[0];
    if (!el || el.locked) return;
    var o = { x: el.x, y: el.y, w: el.w, h: el.h, r: num(el.rotation, 0) };
    var cx = o.x + o.w / 2, cy = o.y + o.h / 2;
    var a = o.r * Math.PI / 180, cos = Math.cos(a), sin = Math.sin(a);
    var start = this.toDoc(e);
    var changed = false;
    this.drag = { type: handle === 'rot' ? 'rotate' : 'resize' };
    this.overlay.setPointerCapture(e.pointerId);
    this.checkpoint();
    var keepRatio = el.type === 'image' && el.props.fit !== 'fill' || el.type === 'icon' || el.type === 'qr';
    function move(ev) {
      var p = self.toDoc(ev);
      changed = true;
      if (handle === 'rot') {
        var ang = Math.atan2(p.y - cy, p.x - cx) * 180 / Math.PI + 90;
        if (ev.shiftKey) ang = Math.round(ang / 15) * 15;
        else { var near = Math.round(ang / 90) * 90; if (Math.abs(ang - near) < 4) ang = near; }
        ang = ((Math.round(ang) % 360) + 360) % 360;
        el.rotation = ang > 180 ? ang - 360 : ang;
        self.stage.placeElement(el);
        self.drawSelection();
        self.showTip(ev, el.rotation + '°');
        return;
      }
      // Pointer delta in the element's own (rotated) axes.
      var dx = p.x - start.x, dy = p.y - start.y;
      var lx = dx * cos + dy * sin, ly = -dx * sin + dy * cos;
      var sx = handle.indexOf('e') >= 0 ? 1 : handle.indexOf('w') >= 0 ? -1 : 0;
      var sy = handle.indexOf('s') >= 0 ? 1 : handle.indexOf('n') >= 0 ? -1 : 0;
      var w = Math.max(8, o.w + sx * lx), hh = Math.max(8, o.h + sy * ly);
      if ((keepRatio || ev.shiftKey) && sx && sy) {
        var k = Math.max(w / o.w, hh / o.h);
        w = Math.max(8, o.w * k); hh = Math.max(8, o.h * k);
      }
      // Snap the moving edges when not rotated.
      if (!o.r && !ev.altKey) {
        var t = self.snapTargets([el.id]), tol = 6 / self.zoom;
        if (sx > 0) { var s1 = snapAxis([o.x + w], t.xs, tol); if (s1) w += s1.d; }
        if (sx < 0) { var s2 = snapAxis([o.x + o.w - w], t.xs, tol); if (s2) w -= s2.d; }
        if (sy > 0) { var s3 = snapAxis([o.y + hh], t.ys, tol); if (s3) hh += s3.d; }
        if (sy < 0) { var s4 = snapAxis([o.y + o.h - hh], t.ys, tol); if (s4) hh -= s4.d; }
      }
      // Keep the opposite side fixed: shift the centre along the local axes.
      var dw = (w - o.w) / 2 * sx, dh = (hh - o.h) / 2 * sy;
      var ncx = cx + dw * cos - dh * sin, ncy = cy + dw * sin + dh * cos;
      el.w = round(w); el.h = round(hh);
      el.x = round(ncx - w / 2); el.y = round(ncy - hh / 2);
      self.stage.placeElement(el);
      self.drawSelection();
      self.showTip(ev, el.w + ' × ' + el.h);
    }
    function up() {
      self.overlay.removeEventListener('pointermove', move);
      self.overlay.removeEventListener('pointerup', up);
      self.overlay.removeEventListener('pointercancel', up);
      self.drag = null;
      self.hideTip();
      if (changed) {
        // Content that depends on the size (fit-to-box text, prayer cards...) is rebuilt once.
        self.stage.updateElement(el);
        self.markDirty();
        self.renderInspector();
      } else { self.undoStack.pop(); self.updateUndo(); }
      self.drawSelection();
    }
    this.overlay.addEventListener('pointermove', move);
    this.overlay.addEventListener('pointerup', up);
    this.overlay.addEventListener('pointercancel', up);
  };

  E.showTip = function (ev, text) {
    if (!this.tip) { this.tip = h('div', { class: 'ed-tip' }); document.body.appendChild(this.tip); }
    this.tip.textContent = text;
    this.tip.style.left = ev.clientX + 14 + 'px';
    this.tip.style.top = ev.clientY + 16 + 'px';
    this.tip.hidden = false;
  };
  E.hideTip = function () { if (this.tip) this.tip.hidden = true; };

  /* ---------------- selection drawing ---------------- */

  function frame(el, z, cls) {
    var f = h('div', { class: cls });
    f.style.left = el.x * z + 'px'; f.style.top = el.y * z + 'px';
    f.style.width = el.w * z + 'px'; f.style.height = el.h * z + 'px';
    if (el.rotation) f.style.transform = 'rotate(' + el.rotation + 'deg)';
    return f;
  }
  E.drawHover = function () {
    if (this.hoverFrame) { this.hoverFrame.remove(); this.hoverFrame = null; }
    if (!this.hoverId || this.sel.indexOf(this.hoverId) >= 0) return;
    var el = this.byId(this.hoverId);
    if (!el) return;
    this.hoverFrame = frame(el, this.zoom, 'ed-hover');
    this.overlay.appendChild(this.hoverFrame);
  };
  E.drawSelection = function (guides) {
    var self = this, z = this.zoom, ov = this.overlay;
    Array.prototype.slice.call(ov.querySelectorAll('.ed-sel,.ed-guide,.ed-group')).forEach(function (n) { n.remove(); });
    var els = this.selected();
    els.forEach(function (el) {
      var f = frame(el, z, 'ed-sel' + (el.locked ? ' locked' : ''));
      if (els.length === 1 && !el.locked && !self.editing) {
        ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'].forEach(function (k) {
          if ((k === 'n' || k === 's') && el.h * z < 36) return;
          if ((k === 'e' || k === 'w') && el.w * z < 36) return;
          f.appendChild(h('div', { class: 'ed-h ' + k, dataset: { h: k } }));
        });
        f.appendChild(h('div', { class: 'ed-rot', dataset: { h: 'rot' }, title: 'Rotate' }, icon('rotate-right')));
      }
      if (el.locked) f.appendChild(h('div', { class: 'ed-lock-badge' }, icon('lock-outline')));
      ov.appendChild(f);
    });
    if (els.length > 1) {
      var b = this.bounds(els);
      ov.appendChild(frame(b, z, 'ed-group'));
    }
    (guides || []).forEach(function (g) {
      var line = h('div', { class: 'ed-guide ' + (g.v !== undefined ? 'v' : 'hz') });
      if (g.v !== undefined) line.style.left = g.v * z + 'px'; else line.style.top = g.hz * z + 'px';
      ov.appendChild(line);
    });
    this.drawHover();
    this.positionCtx();
  };

  /** Floating quick actions above the selection. */
  E.positionCtx = function () {
    var self = this, els = this.selected(), bar = this.ctxBar;
    if (!els.length || this.drag || this.editing) { bar.hidden = true; return; }
    S.clear(bar);
    var locked = els.every(function (e) { return e.locked; });
    if (els.length === 1 && (els[0].type === 'text' || els[0].type === 'ticker') && !locked) bar.appendChild(btn('Edit text', { cls: 'ghost sm', icon: 'pencil-outline', onclick: function () { self.startTextEdit(els[0]); } }));
    if (els.length === 1 && els[0].type === 'image' && !locked) bar.appendChild(btn('Replace', { cls: 'ghost sm', icon: 'swap-horizontal', onclick: function () { self.showTab('media'); } }));
    bar.appendChild(btn('', { cls: 'ghost icon sm', icon: 'content-copy', title: 'Duplicate (Ctrl+D)', onclick: function () { self.duplicateSelected(); } }));
    bar.appendChild(btn('', { cls: 'ghost icon sm', icon: 'arrange-bring-forward', title: 'Bring forward', onclick: function () { self.arrange(1); } }));
    bar.appendChild(btn('', { cls: 'ghost icon sm', icon: 'arrange-send-backward', title: 'Send backward', onclick: function () { self.arrange(-1); } }));
    bar.appendChild(btn('', { cls: 'ghost icon sm' + (locked ? ' on' : ''), icon: locked ? 'lock-outline' : 'lock-open-variant-outline', title: locked ? 'Unlock' : 'Lock', onclick: function () { self.toggleLock(); } }));
    bar.appendChild(btn('', { cls: 'ghost icon sm danger-text', icon: 'delete-outline', title: 'Delete', onclick: function () { self.removeSelected(); } }));
    bar.hidden = false;
    var b = this.bounds(els);
    var wr = this.canvasWrap.getBoundingClientRect(), mr = this.ctxBar.parentNode.getBoundingClientRect();
    var bw = bar.offsetWidth || 200;
    var x = wr.left - mr.left + (b.x + b.w / 2) * this.zoom - bw / 2;
    var y = wr.top - mr.top + b.y * this.zoom - 56;
    if (y < 8) y = wr.top - mr.top + (b.y + b.h) * this.zoom + 40;
    bar.style.left = clamp(x, 8, mr.width - bw - 8) + 'px';
    bar.style.top = clamp(y, 8, mr.height - 48) + 'px';
  };

  /* ---------------- inline text editing ---------------- */

  E.startTextEdit = function (el) {
    if (!el || el.locked) return;
    var self = this;
    this.endTextEdit();
    if (this.sel.length !== 1 || this.sel[0] !== el.id) { this.sel = [el.id]; this.renderInspector(); }
    var p = el.props, z = this.zoom;
    var ta = h('textarea', { class: 'ed-textedit', spellcheck: 'false' });
    ta.value = p.text || '';
    var isTicker = el.type === 'ticker';
    ta.style.cssText = 'left:' + el.x * z + 'px;top:' + el.y * z + 'px;width:' + el.w * z + 'px;height:' + el.h * z + 'px;' +
      (el.rotation ? 'transform:rotate(' + el.rotation + 'deg);' : '') +
      'font-family:' + R.fontStack(p.font_family) + ';font-size:' + num(p.font_size, isTicker ? 34 : 48) * z + 'px;font-weight:' + (p.font_weight || 400) + ';' +
      'font-style:' + (p.italic ? 'italic' : 'normal') + ';line-height:' + num(p.line_height, 1.25) + ';letter-spacing:' + num(p.letter_spacing, 0) * z + 'px;' +
      'text-align:' + (isTicker ? 'left' : p.align || 'left') + ';color:' + (p.color || '#fff') + ';padding:' + num(p.padding, 0) * z + 'px;' +
      'text-transform:' + (p.uppercase ? 'uppercase' : 'none');
    var node = this.stage.elementNode(el.id);
    if (node) node.style.visibility = 'hidden';
    this.overlay.appendChild(ta);
    this.editing = { el: el, ta: ta, node: node, before: JSON.stringify(this.doc) };
    this.textArea = ta;
    this.drawSelection();
    ta.focus();
    ta.select();
    ta.addEventListener('input', function () {
      el.props.text = ta.value;
      self.saveState = 'dirty'; self.showStatus();
    });
    ta.addEventListener('keydown', function (e) {
      e.stopPropagation();
      if (e.key === 'Escape' || (e.key === 'Enter' && (e.ctrlKey || e.metaKey))) { e.preventDefault(); self.endTextEdit(); }
    });
    ta.addEventListener('blur', function () { setTimeout(function () { if (self.editing && self.editing.ta === ta) self.endTextEdit(); }, 120); });
  };
  E.endTextEdit = function () {
    var ed = this.editing;
    if (!ed) return;
    this.editing = null;
    this.textArea = null;
    ed.ta.remove();
    if (ed.node) ed.node.style.visibility = '';
    var now = JSON.stringify(this.doc);
    if (now !== ed.before) {
      this.undoStack.push(ed.before); this.redoStack = []; this.updateUndo();
      this.changed(ed.el);
      this.renderInspector();
    }
    this.drawSelection();
  };

  /* ---------------- keyboard ---------------- */

  E.bindKeys = function () {
    var self = this;
    this._onKey = function (e) {
      if (!self.el.isConnected || document.querySelector('.backdrop,.preview-full')) return;
      var t = e.target, typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);
      var mod = e.ctrlKey || e.metaKey, k = e.key;
      if (mod && (k === 's' || k === 'S')) { e.preventDefault(); self.save.cancel(); self.saveNow(); return; }
      if (typing) return;
      if (mod && (k === 'z' || k === 'Z')) { e.preventDefault(); if (e.shiftKey) self.redo(); else self.undo(); return; }
      if (mod && (k === 'y' || k === 'Y')) { e.preventDefault(); self.redo(); return; }
      if (mod && (k === 'c' || k === 'C')) { e.preventDefault(); self.copy(); return; }
      if (mod && (k === 'x' || k === 'X')) { e.preventDefault(); self.copy(); self.removeSelected(); return; }
      if (mod && (k === 'v' || k === 'V')) { e.preventDefault(); self.paste(); return; }
      if (mod && (k === 'd' || k === 'D')) { e.preventDefault(); self.duplicateSelected(); return; }
      if (mod && (k === 'a' || k === 'A')) { e.preventDefault(); self.select(self.doc.elements.filter(function (x) { return !x.hidden; }).map(function (x) { return x.id; })); return; }
      if (mod && (k === 'l' || k === 'L')) { e.preventDefault(); self.toggleLock(); return; }
      if (mod && k === ']') { e.preventDefault(); self.arrange(e.shiftKey ? 'front' : 1); return; }
      if (mod && k === '[') { e.preventDefault(); self.arrange(e.shiftKey ? 'back' : -1); return; }
      if (k === 'Delete' || k === 'Backspace') { if (self.sel.length) { e.preventDefault(); self.removeSelected(); } return; }
      if (k === 'Escape') { self.select([]); return; }
      if (k === 'Enter') { var one = self.selected()[0]; if (one && (one.type === 'text' || one.type === 'ticker')) { e.preventDefault(); self.startTextEdit(one); } return; }
      if (!mod && (k === '+' || k === '=')) { self.setZoom(self.zoom * 1.25); return; }
      if (!mod && (k === '-' || k === '_')) { self.setZoom(self.zoom / 1.25); return; }
      if (!mod && k === '0') { self.setZoom('fit'); return; }
      var arrows = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
      if (arrows[k] && self.sel.length) {
        e.preventDefault();
        var step = e.shiftKey ? 10 : 1;
        self.checkpoint('nudge');
        self.selected().forEach(function (el) {
          if (el.locked) return;
          el.x += arrows[k][0] * step; el.y += arrows[k][1] * step;
          self.stage.placeElement(el);
        });
        self.markDirty();
        self.drawSelection();
        self.renderInspectorSoon();
      }
    };
    document.addEventListener('keydown', this._onKey, true);
  };
  E.renderInspectorSoon = function () {
    var self = this;
    clearTimeout(this._insT);
    this._insT = setTimeout(function () { self.renderInspector(); }, 150);
  };

  /* ============================================================ left panel */

  function narrow() { return window.innerWidth <= 900; }
  E.showTab = function (tab, init) {
    // On small screens the panel slides over the canvas: tapping the open tab closes it.
    if (narrow() && !init) {
      var open = !this.panel.classList.contains('closed');
      this.panel.classList.toggle('closed', open && tab === this.tab);
      if (!this.panel.classList.contains('closed')) this.inspector.classList.add('closed');
    }
    this.tab = tab;
    S.lsSet('sg_ed_tab', tab);
    Array.prototype.forEach.call(this.rail.children, function (b) { b.classList.toggle('on', b.dataset.tab === tab); });
    this.renderPanel();
  };
  E.renderPanel = function () {
    var p = this.panel, fn = this['panel_' + this.tab];
    var keep = p.scrollTop;
    S.clear(p);
    if (fn) fn.call(this, p);
    p.scrollTop = this.tab === this._lastPanel ? keep : 0;
    this._lastPanel = this.tab;
  };
  function panelHead(title, sub) { return h('div', { class: 'pn-head' }, h('h3', null, title), sub ? h('p', null, sub) : null); }
  function section(title, body) { return h('div', { class: 'pn-sec' }, title ? h('div', { class: 'pn-sec-t' }, title) : null, body); }

  E.panel_templates = function (p) {
    var self = this;
    var orient = this.doc.canvas.width >= this.doc.canvas.height ? 'landscape' : 'portrait';
    var search = h('input', { class: 'input sm', placeholder: 'Search templates', type: 'search' });
    var grid = h('div', { class: 'pn-tpl-grid ' + orient });
    p.appendChild(panelHead('Templates', 'Switch this design to another template. You can undo.'));
    p.appendChild(search);
    if (this.design.source_template_id) p.appendChild(btn('Reset to original template', { cls: 'sm block', icon: 'restore', onclick: function () { self.resetToTemplate(); } }));
    p.appendChild(grid);
    function draw() {
      S.clear(grid);
      var q = search.value.trim().toLowerCase();
      self.tpl.templates.filter(function (t) { return t.orientation === orient && (!q || (t.name + ' ' + t.category_label + ' ' + (t.tags || []).join(' ')).toLowerCase().indexOf(q) >= 0); }).forEach(function (t) {
        var th = h('div', { class: 'pn-thumb' });
        if (t.thumbnail_url) th.appendChild(h('img', { src: t.thumbnail_url, alt: '', loading: 'lazy' }));
        else S.lazyDesign(th, function () { return S.api('design_template.php', { query: { id: t.id } }).then(function (x) { return x.document; }); });
        grid.appendChild(h('button', { type: 'button', class: 'pn-tpl', title: t.name, onclick: function () {
          S.confirm('Use “' + t.name + '”?', 'Your current design is replaced. You can undo this with Ctrl+Z.', { ok: 'Use template' }).then(function (ok) {
            if (!ok) return;
            S.api('design_template.php', { query: { id: t.id } }).then(function (x) {
              self.checkpoint();
              self.restore(JSON.stringify(x.document));
              S.toast('Template applied', 'ok');
            }, S.fail);
          });
        } }, th, h('span', null, t.name)));
      });
    }
    search.addEventListener('input', draw);
    draw();
  };

  E.panel_elements = function (p) {
    var self = this;
    p.appendChild(panelHead('Elements', 'Click to add. Drag on the canvas to place.'));
    var shapes = [
      ['Rectangle', { shape: 'rect', fill: '#E9B949', radius: 0 }, 400, 240, 'square-outline'],
      ['Rounded box', { shape: 'rect', fill: 'rgba(0,0,0,0.18)', radius: 28 }, 600, 360, 'square-outline'],
      ['Circle', { shape: 'ellipse', fill: '#E9B949' }, 300, 300, 'circle-outline'],
      ['Line', { shape: 'line', fill: '#FFFFFF', stroke_width: 6 }, 600, 30, 'minus'],
      ['Triangle', { shape: 'triangle', fill: '#5FD4C4' }, 300, 260, 'triangle-outline'],
      ['Diamond', { shape: 'diamond', fill: '#E9B949' }, 260, 260, 'rhombus-outline'],
      ['Arch window', { shape: 'arch', fill: 'rgba(255,255,255,0.1)', border_width: 6, border_color: '#E9B949' }, 400, 560, 'mosque-outline'],
      ['Card', { shape: 'rect', fill: '#FFFFFF', radius: 28, shadow: 'soft' }, 640, 400, 'square-outline']
    ];
    p.appendChild(section('Shapes', h('div', { class: 'pn-grid4' }, shapes.map(function (s) {
      return h('button', { type: 'button', class: 'pn-tile', title: s[0], onclick: function () { self.addElement({ type: 'shape', name: s[0], w: s[2], h: s[3], props: clone(s[1]) }); } },
        h('div', { class: 'pn-shape ' + s[1].shape + (s[1].radius ? ' rounded' : '') }), h('span', null, s[0]));
    }))));
    var art = [['star8', 'Star'], ['crescent-star', 'Crescent'], ['skyline', 'Skyline'], ['lantern', 'Lantern'], ['arch', 'Arch frame'], ['pointed-arch', 'Pointed arch'], ['divider', 'Divider'], ['corner', 'Corner']];
    p.appendChild(section('Islamic graphics', h('div', { class: 'pn-grid4' }, art.map(function (a) {
      var dims = { skyline: [900, 260], divider: [420, 42], arch: [500, 700], 'pointed-arch': [500, 700], corner: [220, 220] }[a[0]] || [260, 260];
      return h('button', { type: 'button', class: 'pn-tile', title: a[1], onclick: function () { self.addElement({ type: 'icon', name: a[1], w: dims[0], h: dims[1], props: { icon: a[0], color: '#E9B949' } }); } },
        artSvg(a[0]), h('span', null, a[1]));
    }))));
    var iconGrid = h('div', { class: 'pn-icons' });
    var q = h('input', { class: 'input sm', placeholder: 'Search icons', type: 'search' });
    function drawIcons() {
      S.clear(iconGrid);
      var term = q.value.trim().toLowerCase();
      Object.keys(window.DesignIcons).filter(function (k) { return !term || k.indexOf(term) >= 0; }).forEach(function (k) {
        iconGrid.appendChild(h('button', { type: 'button', title: k.replace(/-/g, ' '), onclick: function () { self.addElement({ type: 'icon', name: k.replace(/-/g, ' '), w: 160, h: 160, props: { icon: k, color: '#FFFFFF' } }); } }, icon(k)));
      });
    }
    q.addEventListener('input', drawIcons);
    drawIcons();
    p.appendChild(section('Icons', h('div', null, q, iconGrid)));
    p.appendChild(section('More', h('div', { class: 'pn-list' },
      listBtn('qrcode', 'QR code', 'Links to your website or donation page', function () { self.addElement({ type: 'qr', name: 'QR code', w: 320, h: 320, props: { data: '{{mosque.website}}', color: '#0B3533', bg_color: '#FFFFFF', margin: 2, radius: 16 } }); }),
      listBtn('image-outline', 'Image', 'Upload or pick a picture', function () { self.showTab('media'); }),
      listBtn('video-outline', 'Video', 'Loops seamlessly, plays offline', function () { self.showTab('media'); }))));
  };
  function artSvg(name) {
    var a = (window.DesignArt || {})[name];
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', a ? a.vb : '0 0 24 24');
    svg.setAttribute('class', 'pn-art');
    var p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    p.setAttribute('d', a ? a.d : '');
    if (a && a.rule) p.setAttribute('fill-rule', a.rule);
    svg.appendChild(p);
    return svg;
  }
  function listBtn(ic, title, sub, onclick) {
    return h('button', { type: 'button', class: 'pn-item', onclick: onclick }, h('span', { class: 'pn-item-ic' }, icon(ic)), h('span', { class: 'grow' }, h('b', null, title), sub ? h('small', null, sub) : null), icon('plus', 'pn-plus'));
  }

  E.panel_text = function (p) {
    var self = this;
    var light = this.isLight();
    var col = light ? '#101828' : '#FFFFFF';
    function add(name, w, hh, props, edit) { self.addElement({ type: 'text', name: name, w: w, h: hh, props: Object.assign({ color: col, align: 'center', valign: 'middle', line_height: 1.2, font_family: 'Poppins' }, props) }, { edit: edit }); }
    p.appendChild(panelHead('Text', 'Double-click any text on the canvas to edit it.'));
    p.appendChild(h('div', { class: 'pn-text-presets' },
      h('button', { type: 'button', class: 'pn-tp h1', onclick: function () { add('Heading', 1200, 140, { text: 'Add a heading', font_size: 110, font_weight: 800 }, true); } }, 'Add a heading'),
      h('button', { type: 'button', class: 'pn-tp h2', onclick: function () { add('Subheading', 1000, 90, { text: 'Add a subheading', font_size: 60, font_weight: 600 }, true); } }, 'Add a subheading'),
      h('button', { type: 'button', class: 'pn-tp body', onclick: function () { add('Body text', 900, 160, { text: 'Add a little bit of body text', font_size: 38, align: 'left', line_height: 1.4 }, true); } }, 'Add a little bit of body text')));
    var styles = [
      ['Arabic title', { text: 'بسم الله الرحمن الرحيم', font_family: 'Amiri', font_size: 96, font_weight: 700, color: '#E9B949' }, 1200, 160, 'arabic'],
      ['Elegant serif', { text: 'Ramadan Kareem', font_family: 'Playfair Display', font_size: 110, font_weight: 700 }, 1100, 160, 'serif'],
      ['Classic capitals', { text: "Jumu'ah Mubarak", font_family: 'Cinzel', font_size: 96, font_weight: 700, color: '#F0D28A' }, 1200, 140, 'cinzel'],
      ['Bold impact', { text: 'BIG NEWS', font_family: 'Bebas Neue', font_size: 160, letter_spacing: 4 }, 900, 190, 'bebas'],
      ['Script', { text: 'Eid Mubarak', font_family: 'Great Vibes', font_size: 140, color: '#F6E7B8' }, 1000, 190, 'script'],
      ['Neon glow', { text: 'Welcome', font_family: 'Poppins', font_size: 120, font_weight: 700, effect: 'neon', effect_color: '#5FD4C4' }, 900, 170, 'neon'],
      ['Outline', { text: 'OUTLINE', font_family: 'Montserrat', font_size: 130, font_weight: 800, effect: 'hollow' }, 1000, 170, 'hollow'],
      ['Label', { text: 'NEXT PRAYER', font_size: 34, letter_spacing: 6, color: light ? '#475467' : 'rgba(255,255,255,0.7)' }, 600, 60, 'label']
    ];
    p.appendChild(section('Font combinations', h('div', { class: 'pn-styles' }, styles.map(function (s) {
      return h('button', { type: 'button', class: 'pn-style ' + s[4], onclick: function () { add(s[0], s[2], s[3], s[1], false); } }, s[1].text);
    }))));
    p.appendChild(section('Live text', h('div', { class: 'pn-list' },
      listBtn('clock-outline', 'Clock', 'Always shows the current time', function () { add('Clock', 700, 160, { text: '{{time}}', font_size: 130, font_weight: 700 }); }),
      listBtn('calendar-month-outline', 'Date', 'Friday, 11 December 2026', function () { add('Date', 900, 70, { text: '{{date}}', font_size: 46 }); }),
      listBtn('moon-waning-crescent', 'Hijri date', 'Islamic calendar date', function () { add('Hijri date', 800, 70, { text: '{{hijri}}', font_size: 46, font_weight: 600, color: '#E9B949' }); }),
      listBtn('timer-sand', 'Countdown to a date', 'Days, hours and minutes left', function () {
        var d = new Date(); d.setDate(d.getDate() + 30);
        var key = d.toISOString().slice(0, 10);
        add('Countdown', 900, 140, { text: '{{countdown:' + key + '}}', font_size: 110, font_weight: 700 });
      }))));
  };

  E.panel_mosque = function (p) {
    var self = this;
    var light = this.isLight();
    var col = light ? '#0D3B3A' : '#FFFFFF', mut = light ? '#4D6F6D' : 'rgba(255,255,255,0.62)', gold = light ? '#B97A1E' : '#E9B949';
    var dark = !light;
    function text(name, w, hh, props) { self.addElement({ type: 'text', name: name, w: w, h: hh, props: Object.assign({ color: col, align: 'center', valign: 'middle', font_family: 'Poppins', line_height: 1.2 }, props) }); }
    function feed(name, source, title, ic) {
      self.addElement({ type: 'feed', name: name, w: 860, h: 420, props: { source: source, title: title, icon: ic, title_size: 40, item_title_size: 40, body_size: 28, title_color: col, accent_color: gold, text_color: dark ? 'rgba(255,255,255,0.85)' : '#475467', muted_color: mut, interval_seconds: 8, show_counter: true, layout: 'rotate', bg_color: dark ? 'rgba(0,0,0,0.18)' : '#FFFFFF', padding: 32, radius: 24 } });
    }
    var rowBg = dark ? 'rgba(255,255,255,0.06)' : '#EEF2F2';
    p.appendChild(panelHead('Mosque data', 'Live from your Hashir profile: prayer times, Jumu\'ah, events and more. Nothing to type; it updates by itself.'));
    p.appendChild(section('Prayer times', h('div', { class: 'pn-list' },
      listBtn('view-grid-plus-outline', 'Prayer time cards', 'Six cards, next prayer highlighted', function () {
        self.addElement({ type: 'prayer_cards', name: 'Prayer times', w: 1700, h: 230, props: { font_size: 44, gap: 14, card_bg: dark ? 'rgba(255,255,255,0.07)' : '#FFFFFF', highlight_bg: '#E9B949', highlight_color: '#0B3533', text_color: col, muted_color: mut, card_radius: 16, show_sunrise: true, show_iqamah: true, show_arabic: true, highlight: 'next' } });
      }),
      listBtn('table-large', 'Prayer timetable', 'Adhan and iqamah in a table', function () {
        self.addElement({ type: 'prayer_table', name: 'Prayer timetable', w: 760, h: 640, props: { font_size: 38, row_gap: 12, row_bg: rowBg, highlight_bg: '#E9B949', highlight_color: '#0B3533', text_color: col, muted_color: mut, iqamah_color: dark ? '#5FD4C4' : '#0E8C82', row_radius: 12, show_sunrise: true, show_iqamah: true, show_arabic: true, show_header: true, highlight: 'next' } });
      }),
      listBtn('timer-sand', 'Next prayer', 'Name, times, Adhan-in and Iqamah-in countdowns', function () {
        self.addElement({ type: 'next_prayer', name: 'Next prayer', w: 900, h: 420, props: { text_color: col, muted_color: mut, accent_color: gold, countdown_bg: dark ? 'rgba(255,255,255,0.08)' : '#FFFFFF', font_size: 96, countdown_size: 72, label_size: 30, times_size: 36, show_azan_countdown: true, show_iqamah_countdown: true } });
      }),
      listBtn('alarm', 'Iqamah countdown', 'Counts down to the next iqamah', function () { text('Iqamah countdown', 900, 150, { text: '{{iqamah.countdown}}', font_size: 120, font_weight: 700 }); }),
      listBtn('weather-sunset-up', 'Sehri & Iftar', 'Today\'s fasting times', function () {
        var x = round(self.doc.canvas.width / 2 - 450), y = 380;
        self.addGroup([
          { type: 'shape', name: 'Sehri card', x: x, y: y, w: 430, h: 220, props: { shape: 'rect', fill: dark ? 'rgba(255,255,255,0.08)' : '#FFFFFF', radius: 26 } },
          { type: 'text', name: 'Sehri label', x: x, y: y + 25, w: 430, h: 50, props: { text: 'SEHRI ENDS', font_size: 28, color: mut, align: 'center', letter_spacing: 4 } },
          { type: 'text', name: 'Sehri', x: x, y: y + 75, w: 430, h: 110, props: { text: '{{sehri}}', font_size: 78, font_weight: 700, color: col, align: 'center' } },
          { type: 'shape', name: 'Iftar card', x: x + 470, y: y, w: 430, h: 220, props: { shape: 'rect', fill: '#E9B949', radius: 26 } },
          { type: 'text', name: 'Iftar label', x: x + 470, y: y + 25, w: 430, h: 50, props: { text: 'IFTAR', font_size: 28, color: '#3A1D5C', align: 'center', letter_spacing: 4 } },
          { type: 'text', name: 'Iftar', x: x + 470, y: y + 75, w: 430, h: 110, props: { text: '{{iftar}}', font_size: 78, font_weight: 700, color: '#2A1145', align: 'center' } }]);
      }),
      listBtn('moon-waning-crescent', 'Ramadan countdown', 'Days until Ramadan', function () { text('Ramadan countdown', 900, 300, { text: '{{ramadan.days_left}} days\nto Ramadan', font_size: 110, font_weight: 800, line_height: 1.1 }); }))));
    p.appendChild(section("Jumu'ah", h('div', { class: 'pn-list' },
      listBtn('mosque-outline', "Jumu'ah times", 'Khutbah and salah for every slot', function () {
        self.addElement({ type: 'jummah', name: "Jumu'ah times", w: 800, h: 360, props: { font_size: 44, gap: 16, card_bg: dark ? 'rgba(255,255,255,0.07)' : '#FFFFFF', text_color: col, muted_color: mut, accent_color: gold, card_radius: 16, show_imam: true } });
      }),
      listBtn('account-tie', 'First khutbah time', 'Single live value', function () { text('Khutbah time', 700, 90, { text: 'Khutbah {{jummah.1.khutbah}}', font_size: 56, font_weight: 600 }); }))));
    p.appendChild(section('Your mosque', h('div', { class: 'pn-list' },
      listBtn('format-text', 'Mosque name', null, function () { text('Mosque name', 1100, 110, { text: '{{mosque.name}}', font_size: 72, font_weight: 700, shrink: true }); }),
      listBtn('map-marker', 'Address', null, function () { text('Address', 1100, 60, { text: '{{mosque.address}}', font_size: 32, color: mut }); }),
      listBtn('mosque', 'Mosque logo', 'From your profile picture', function () { self.addElement({ type: 'image', name: 'Mosque logo', w: 240, h: 240, props: { src: '', bind: 'mosque.logo', fit: 'contain', radius: 24, bg_color: '#FFFFFF' } }); }),
      listBtn('image-outline', 'Cover photo', 'From your profile cover', function () { self.addElement({ type: 'image', name: 'Cover photo', w: 960, h: 540, props: { src: '', bind: 'mosque.cover', fit: 'cover', radius: 24 } }); }),
      listBtn('phone', 'Contact details', 'Phone, email and website', function () { text('Contact details', 900, 200, { text: '{{mosque.phone}}\n{{mosque.email}}\n{{mosque.website}}', font_size: 36, align: 'left', line_height: 1.6 }); }))));
    p.appendChild(section('Announcements & events', h('div', { class: 'pn-list' },
      listBtn('bullhorn-outline', 'Announcements', 'Your latest announcements, one by one', function () { feed('Announcements', 'announcements', 'Announcements', 'bullhorn'); }),
      listBtn('calendar-star', 'Upcoming events', 'Events with dates and places', function () { feed('Upcoming events', 'events', 'Upcoming events', 'calendar-star'); }),
      listBtn('school', 'Programs', 'Classes and regular programs', function () { feed('Programs', 'programs', 'Programs', 'school'); }),
      listBtn('hand-heart', 'Services', 'What your mosque offers', function () { feed('Services', 'services', 'Our services', 'hand-heart'); }),
      listBtn('format-text', 'Announcement ticker', 'Scrolls your announcements along the bottom', function () {
        self.addElement({ type: 'ticker', name: 'Announcement ticker', x: 0, y: self.doc.canvas.height - 90, w: self.doc.canvas.width, h: 90, props: { text: '', source: 'announcements', font_family: 'Poppins', font_size: 34, font_weight: 600, color: '#FFFFFF', speed: 110, separator: '   ✦   ', bg_color: 'rgba(0,0,0,0.25)' } });
      }))));
    // Every field, for connecting text to data.
    var fieldList = h('div', { class: 'pn-fields' });
    R.FIELDS.forEach(function (g) {
      fieldList.appendChild(h('div', { class: 'pn-sec-t' }, g.group));
      g.items.forEach(function (f) {
        fieldList.appendChild(h('button', { type: 'button', class: 'pn-field', title: 'Add as text', onclick: function () {
          var one = self.selected()[0];
          if (one && one.type === 'text') { self.insertToken(one, f[0]); return; }
          text(f[1], 900, 90, { text: '{{' + f[0] + '}}', font_size: 48 });
        } }, h('span', null, f[1]), h('em', null, R.resolveText('{{' + f[0] + '}}', self.venue, self.doc.settings) || '—')));
      });
    });
    p.appendChild(section('All live fields', h('div', null, h('p', { class: 'pn-note' }, 'Click a field to add it. With a text selected, it is inserted into that text.'), fieldList)));
  };
  /** Adds several elements at once (kept as given, selected together). */
  E.addGroup = function (list) {
    var self = this;
    this.checkpoint();
    var ids = [];
    list.forEach(function (el) {
      el.id = uid(); el.rotation = 0; el.opacity = 1; el.locked = false; el.hidden = false;
      el.props = Object.assign({ font_family: 'Poppins', valign: 'middle', line_height: 1.2 }, el.props);
      self.doc.elements.push(el);
      self.stage.addElement(el);
      ids.push(el.id);
    });
    this.markDirty();
    this.select(ids);
    if (this.tab === 'layers') this.renderPanel();
  };
  E.insertToken = function (el, key) {
    this.checkpoint();
    var ta = this.inspector.querySelector('textarea.text-content');
    var t = el.props.text || '', tok = '{{' + key + '}}';
    if (ta && document.activeElement === ta) {
      var s = ta.selectionStart, e = ta.selectionEnd;
      el.props.text = t.slice(0, s) + tok + t.slice(e);
    } else el.props.text = t ? t + ' ' + tok : tok;
    this.changed(el);
    this.renderInspector();
  };
  E.isLight = function () {
    var bg = this.doc.background || {};
    var c = parseColor(bg.type === 'gradient' && bg.gradient ? bg.gradient.from : bg.color);
    if (!c || bg.type === 'image' || bg.type === 'video') return false;
    return (0.299 * c.r + 0.587 * c.g + 0.114 * c.b) > 170;
  };

  E.panel_media = function (p) {
    var self = this;
    var target = this.selected()[0];
    var replacing = target && (target.type === 'image' || target.type === 'video') && !target.locked;
    p.appendChild(panelHead('Media', replacing ? 'Pick a file to replace the selected ' + (target.type === 'video' ? 'video' : 'image') + '.' : 'Upload pictures and videos, or use our illustrations.'));
    p.appendChild(section('Illustrations', h('div', { class: 'pn-pics' }, PICTURES.map(function (pic) {
      return h('button', { type: 'button', class: 'pn-pic', title: pic[1], onclick: function () { self.addMedia({ file_type: 'image', url: pic[0], width: 1920, height: 1080, file_name: pic[1] }); } }, h('img', { src: pic[0], alt: pic[1] }));
    }))));
    var box = h('div');
    p.appendChild(section('Your uploads', box));
    S.pages.mediaLibrary(box, { pick: function (m) { self.addMedia(m); } });
  };
  /** Use a media item: replaces the selected image/video, otherwise adds a new element. */
  E.addMedia = function (m) {
    var url = m.url || m.file_path;
    var isVideo = m.file_type === 'video';
    var t = this.selected()[0];
    if (t && !t.locked && (t.type === 'image' && !isVideo || t.type === 'video' && isVideo)) {
      this.checkpoint();
      t.props.src = url;
      delete t.props.bind;
      this.changed(t);
      this.renderInspector();
      S.toast(isVideo ? 'Video replaced' : 'Image replaced', 'ok', 1500);
      return;
    }
    var W = this.doc.canvas.width, H = this.doc.canvas.height;
    var w = +m.width || 1600, hh = +m.height || 900;
    var k = Math.min(W * 0.6 / w, H * 0.6 / hh, 1);
    if (isVideo) this.addElement({ type: 'video', name: m.file_name || 'Video', w: w * k, h: hh * k, props: { src: url, fit: 'cover', loop: true, radius: 0 } });
    else this.addElement({ type: 'image', name: m.file_name || 'Image', w: w * k, h: hh * k, props: { src: url, fit: 'cover', radius: 0 } });
  };

  E.panel_background = function (p) {
    var self = this, bg = this.doc.background;
    p.appendChild(panelHead('Background'));
    function set(nbg, key) { self.checkpoint(key); self.doc.background = Object.assign({ pattern: bg.pattern, pattern_opacity: bg.pattern_opacity }, nbg); bg = self.doc.background; self.stage.setBackground(bg); self.markDirty(); }
    function setKeep(patch, key) { self.checkpoint(key); Object.assign(self.doc.background, patch); bg = self.doc.background; self.stage.setBackground(bg); self.markDirty(); }
    p.appendChild(section('Colour', h('div', { class: 'pn-swatches' }, SWATCHES.filter(function (c) { return c !== 'transparent'; }).map(function (c) {
      return h('button', { type: 'button', class: 'sw', title: c, style: { background: c }, onclick: function () { set({ type: 'color', color: c }); self.renderPanel(); } });
    }))));
    p.appendChild(section('Gradient', h('div', { class: 'pn-swatches big' }, GRADIENTS.map(function (g) {
      return h('button', { type: 'button', class: 'sw', style: { background: 'linear-gradient(' + g.angle + 'deg,' + g.from + ',' + g.to + ')' }, onclick: function () { set({ type: 'gradient', color: g.from, gradient: clone(g) }); self.renderPanel(); } });
    }))));
    var cur = h('div', { class: 'pn-form' });
    if (bg.type === 'color') cur.appendChild(row('Colour', colorCtl(bg.color, function (v) { setKeep({ color: v }, 'bgc'); })));
    if (bg.type === 'gradient' && bg.gradient) {
      cur.appendChild(row('From', colorCtl(bg.gradient.from, function (v) { self.checkpoint('bgf'); bg.gradient.from = v; bg.color = v; self.stage.setBackground(bg); self.markDirty(); })));
      cur.appendChild(row('To', colorCtl(bg.gradient.to, function (v) { self.checkpoint('bgt'); bg.gradient.to = v; self.stage.setBackground(bg); self.markDirty(); })));
      cur.appendChild(row('Angle', slider(num(bg.gradient.angle, 180), 0, 360, 1, function (v) { self.checkpoint('bga'); bg.gradient.angle = v; self.stage.setBackground(bg); self.markDirty(); }, '°')));
      cur.appendChild(row('Style', segCtl([['linear', 'Linear'], ['radial', 'Radial']], bg.gradient.type === 'radial' ? 'radial' : 'linear', function (v) { self.checkpoint(); if (v === 'radial') bg.gradient.type = 'radial'; else delete bg.gradient.type; self.stage.setBackground(bg); self.markDirty(); })));
    }
    if (bg.type === 'image' || bg.type === 'video') {
      cur.appendChild(h('div', { class: 'pn-bgimg' }, bg.type === 'image' && (bg.src || bg.bind) ? h('img', { src: S.mediaUrl(bg.bind === 'mosque.cover' ? (self.venue.profile || {}).cover_image_url : bg.src), alt: '' }) : h('span', null, bg.type === 'video' ? 'Video background' : '')));
      cur.appendChild(row('Fit', segCtl([['cover', 'Fill'], ['contain', 'Fit']], bg.fit || 'cover', function (v) { setKeep({ fit: v }); })));
      cur.appendChild(row('Darken', colorCtl(bg.overlay || 'rgba(0,0,0,0)', function (v) { setKeep({ overlay: v }, 'bgo'); })));
      cur.appendChild(row('Blur', slider(num(bg.blur, 0), 0, 30, 1, function (v) { setKeep({ blur: v }, 'bgb'); }, 'px')));
    }
    p.appendChild(section('Current background', cur));
    p.appendChild(section('Picture or video', h('div', { class: 'pn-pics' },
      PICTURES.filter(function (x) { return x[0].indexOf('lanterns') < 0; }).map(function (pic) {
        return h('button', { type: 'button', class: 'pn-pic', title: pic[1], onclick: function () { set({ type: 'image', color: '#013433', src: pic[0], fit: 'cover', overlay: 'rgba(0,0,0,0.15)' }); self.renderPanel(); } }, h('img', { src: pic[0], alt: pic[1] }));
      }),
      h('button', { type: 'button', class: 'pn-pic text', onclick: function () { set({ type: 'image', color: '#013433', bind: 'mosque.cover', src: '', fit: 'cover', overlay: 'rgba(0,0,0,0.35)' }); self.renderPanel(); } }, icon('mosque'), 'Mosque cover photo'),
      h('button', { type: 'button', class: 'pn-pic text', onclick: function () {
        pickMedia(null, function (m) { set({ type: m.file_type === 'video' ? 'video' : 'image', color: '#000000', src: m.url || m.file_path, fit: 'cover', overlay: 'rgba(0,0,0,0.2)' }); self.renderPanel(); });
      } }, icon('cloud-upload-outline'), 'From your uploads'))));
    p.appendChild(section('Pattern overlay', h('div', null,
      h('div', { class: 'pn-patterns' }, PATTERNS.map(function (pt) {
        return h('button', { type: 'button', class: 'pn-pat' + ((bg.pattern || '') === pt[0] ? ' on' : ''), title: pt[1], style: pt[0] ? { backgroundImage: 'url(' + pt[0] + ')' } : {}, onclick: function () { setKeep({ pattern: pt[0], pattern_opacity: bg.pattern_opacity || 0.05 }); self.renderPanel(); } }, pt[0] ? '' : 'None');
      })),
      bg.pattern ? row('Strength', slider(Math.round(num(bg.pattern_opacity, 0.05) * 100), 1, 40, 1, function (v) { setKeep({ pattern_opacity: v / 100 }, 'bgp'); }, '%')) : null)));
  };

  E.panel_layers = function (p) {
    var self = this;
    p.appendChild(panelHead('Layers', 'Top of the list is in front. Drag to reorder.'));
    var list = h('div', { class: 'pn-layers' });
    var els = this.doc.elements.slice().reverse();
    var dragId = null;
    els.forEach(function (el) {
      var on = self.sel.indexOf(el.id) >= 0;
      var name = h('span', { class: 'grow ellipsis' }, el.name || TYPE_LABEL[el.type]);
      var rowEl = h('div', { class: 'pn-layer' + (on ? ' on' : '') + (el.hidden ? ' off' : ''), draggable: 'true',
        onclick: function (e) {
          if (e.shiftKey) { var i = self.sel.indexOf(el.id); if (i >= 0) self.sel.splice(i, 1); else self.sel.push(el.id); self.select(self.sel.slice()); }
          else self.select([el.id]);
        },
        ondblclick: function () { S.prompt('Rename layer', 'Name', el.name || '').then(function (n) { if (n) { self.checkpoint(); el.name = n; self.markDirty(); self.renderPanel(); self.renderInspector(); } }); }
      },
        h('span', { class: 'pn-layer-ic' }, icon(TYPE_ICON[el.type] || 'shape-outline')),
        name,
        h('button', { type: 'button', class: 'lyr-btn', title: el.hidden ? 'Show' : 'Hide', onclick: function (e) { e.stopPropagation(); self.checkpoint(); el.hidden = !el.hidden; self.stage.placeElement(el); self.markDirty(); self.renderPanel(); self.drawSelection(); } }, icon(el.hidden ? 'eye-off-outline' : 'eye-outline')),
        h('button', { type: 'button', class: 'lyr-btn' + (el.locked ? ' on' : ''), title: el.locked ? 'Unlock' : 'Lock', onclick: function (e) { e.stopPropagation(); self.checkpoint(); el.locked = !el.locked; self.markDirty(); self.renderPanel(); self.refreshSelection(); } }, icon(el.locked ? 'lock-outline' : 'lock-open-variant-outline')));
      rowEl.addEventListener('dragstart', function (e) { dragId = el.id; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', el.id); } catch (x) { /* IE */ } rowEl.classList.add('dragging'); });
      rowEl.addEventListener('dragend', function () { rowEl.classList.remove('dragging'); });
      rowEl.addEventListener('dragover', function (e) { e.preventDefault(); rowEl.classList.add('drop'); });
      rowEl.addEventListener('dragleave', function () { rowEl.classList.remove('drop'); });
      rowEl.addEventListener('drop', function (e) {
        e.preventDefault(); rowEl.classList.remove('drop');
        if (!dragId || dragId === el.id) return;
        self.checkpoint();
        var arr = self.doc.elements, moving = self.byId(dragId);
        arr.splice(arr.indexOf(moving), 1);
        // The list is shown reversed: dropping on a row puts the layer just in front of it.
        arr.splice(arr.indexOf(el) + 1, 0, moving);
        self.stage.syncOrder(arr.map(function (x) { return x.id; }));
        self.markDirty();
        self.renderPanel();
      });
      list.appendChild(rowEl);
    });
    if (!els.length) list.appendChild(h('p', { class: 'pn-note' }, 'No elements yet. Add some from the left.'));
    p.appendChild(list);
  };

  /* ============================================================ inspector */

  function row(label, ctl, cls) { return h('div', { class: 'in-row ' + (cls || '') }, h('label', null, label), ctl); }
  function numCtl(v, o, onchange) {
    o = o || {};
    var inp = h('input', { class: 'input sm num', type: 'number', value: Math.round(num(v, 0) * 100) / 100, step: o.step || 1, min: o.min, max: o.max });
    inp.addEventListener('input', function () { if (inp.value !== '' && isFinite(+inp.value)) onchange(+inp.value); });
    var wrap = h('div', { class: 'num-wrap' }, o.label ? h('span', { class: 'num-l' }, o.label) : null, inp, o.unit ? h('span', { class: 'num-u' }, o.unit) : null);
    return wrap;
  }
  function slider(v, min, max, step, onchange, unit) {
    var r = h('input', { type: 'range', min: min, max: max, step: step, value: v });
    var out = h('input', { class: 'input sm num', type: 'number', min: min, max: max, step: step, value: v });
    r.addEventListener('input', function () { out.value = r.value; onchange(+r.value); });
    out.addEventListener('input', function () { if (out.value !== '' && isFinite(+out.value)) { r.value = out.value; onchange(+out.value); } });
    return h('div', { class: 'slider' }, r, out, unit ? h('span', { class: 'num-u' }, unit) : null);
  }
  function selectCtl(options, v, onchange) {
    var s = h('select', { class: 'input sm' }, options.map(function (o) { return h('option', { value: o[0], selected: String(v) === String(o[0]) }, o[1]); }));
    s.addEventListener('change', function () { onchange(s.value); });
    return s;
  }
  function segCtl(options, v, onchange) {
    var seg = h('div', { class: 'seg sm' });
    options.forEach(function (o) {
      var b = h('button', { type: 'button', class: String(v) === String(o[0]) ? 'on' : '', title: o[2] || o[1], onclick: function () {
        Array.prototype.forEach.call(seg.children, function (x) { x.classList.remove('on'); }); b.classList.add('on'); onchange(o[0]);
      } }, o[3] ? icon(o[3]) : o[1]);
      seg.appendChild(b);
    });
    return seg;
  }
  function toggleCtl(v, onchange, label) {
    var inp = h('input', { type: 'checkbox', checked: !!v });
    inp.addEventListener('change', function () { onchange(inp.checked); });
    return h('label', { class: 'switch' }, inp, h('i'), label ? h('span', null, label) : null);
  }
  /** Colour control with alpha: swatch → popover with picker, hex/rgba input, opacity and swatches. */
  function colorCtl(v, onchange) {
    var cur = v || '#FFFFFF';
    var sw = h('button', { type: 'button', class: 'color-btn' }, h('i'));
    var txt = h('input', { class: 'input sm mono', value: cur });
    function paint() { sw.firstChild.style.background = cur; txt.value = cur; }
    function set(c, quiet) { cur = c; paint(); onchange(c); }
    txt.addEventListener('change', function () { var c = parseColor(txt.value); if (c || txt.value === 'transparent') set(c ? colorStr(c) : 'transparent'); else paint(); });
    sw.addEventListener('click', function () {
      var c = parseColor(cur) || { r: 255, g: 255, b: 255, a: 1 };
      var pick = h('input', { type: 'color', value: toHex(c) });
      var alpha = h('input', { type: 'range', min: 0, max: 100, value: Math.round(c.a * 100) });
      var pop = h('div', { class: 'color-pop' },
        h('div', { class: 'cp-row' }, pick, h('div', { class: 'grow' }, h('div', { class: 'small muted' }, 'Opacity'), alpha)),
        h('div', { class: 'pn-swatches' }, SWATCHES.map(function (s) {
          return h('button', { type: 'button', class: 'sw' + (s === 'transparent' ? ' clear' : ''), title: s, style: { background: s === 'transparent' ? '' : s }, onclick: function () { set(s); close(); } });
        })));
      function upd() { var o = parseColor(pick.value); o.a = alpha.value / 100; set(colorStr(o)); }
      pick.addEventListener('input', upd);
      alpha.addEventListener('input', upd);
      document.body.appendChild(pop);
      var r = sw.getBoundingClientRect();
      pop.style.top = Math.min(r.bottom + 6, innerHeight - pop.offsetHeight - 8) + 'px';
      pop.style.left = Math.max(8, Math.min(r.left - 160, innerWidth - pop.offsetWidth - 8)) + 'px';
      function off(e) { if (!pop.contains(e.target) && e.target !== sw) close(); }
      function close() { pop.remove(); document.removeEventListener('mousedown', off, true); }
      setTimeout(function () { document.addEventListener('mousedown', off, true); }, 0);
    });
    paint();
    return h('div', { class: 'color-ctl' }, sw, txt);
  }
  function pickMedia(filter, cb) {
    var box = h('div');
    var md = S.modal({ title: 'Choose a file', size: 'lg', body: box });
    S.pages.mediaLibrary(box, { filter: filter, pick: function (m) { md.close(); cb(m); } });
  }

  E.renderInspector = function () {
    var p = this.inspector;
    var keep = p.scrollTop;
    S.clear(p);
    var els = this.selected();
    p.classList.toggle('closed', narrow() && !els.length);
    if (!els.length) this.inspectPage(p);
    else if (els.length > 1) this.inspectMulti(p, els);
    else this.inspectElement(p, els[0]);
    p.scrollTop = this._lastInspected === (els[0] && els[0].id) ? keep : 0;
    this._lastInspected = els[0] && els[0].id;
  };
  function insSec(title, body, open) {
    var d = h('details', { class: 'in-sec', open: open !== false }, h('summary', null, title), h('div', { class: 'in-body' }, body));
    return d;
  }

  E.inspectPage = function (p) {
    var self = this, st = this.doc.settings;
    p.appendChild(h('div', { class: 'in-head' }, h('div', { class: 'in-type' }, icon('monitor'), 'Page'), h('div', { class: 'muted small' }, this.doc.canvas.width + ' × ' + this.doc.canvas.height + ' · ' + (this.doc.canvas.width >= this.doc.canvas.height ? 'Landscape' : 'Portrait'))));
    p.appendChild(h('p', { class: 'pn-note' }, 'Select an element on the canvas to edit it. Drag to move; use the handles to resize and rotate.'));
    p.appendChild(insSec('Background', h('div', null, btn('Change background', { cls: 'sm block', icon: 'format-paint', onclick: function () { self.showTab('background'); } }))));
    p.appendChild(insSec('Time & calendar', h('div', null,
      row('Time format', selectCtl([['12ampm', '8:25 PM'], ['12', '8:25'], ['24', '20:25']], st.time_format || '12ampm', function (v) { self.checkpoint(); st.time_format = v; self.reloadStage(); })),
      row('Hijri date', selectCtl([[-2, '2 days earlier'], [-1, '1 day earlier'], [0, 'As calculated'], [1, '1 day later'], [2, '2 days later']], num(st.hijri_adjust, 0), function (v) { self.checkpoint(); st.hijri_adjust = +v; self.reloadStage(); })),
      h('div', { class: 'pn-note' }, 'Today: ' + R.resolveText('{{hijri}}', this.venue, st) + '. Adjust if your mosque follows a local moon sighting.'),
      row('Ramadan starts', (function () {
        var d = h('input', { class: 'input sm', type: 'date', value: st.ramadan_start || '' });
        d.addEventListener('change', function () { self.checkpoint(); if (d.value) st.ramadan_start = d.value; else delete st.ramadan_start; self.reloadStage(); });
        return d;
      })()),
      h('div', { class: 'pn-note' }, 'Leave empty to work it out from the Islamic calendar.'))));
    p.appendChild(insSec('Help', h('div', { class: 'pn-note' }, 'Ctrl+Z undo · Ctrl+D duplicate · Shift+drag to keep straight · Alt+drag turns off snapping. ', h('a', { href: '#', onclick: function (e) { e.preventDefault(); self.shortcuts(); } }, 'All shortcuts'))));
  };
  E.reloadStage = function () {
    this.stage.setData({ document: clone(this.doc), venue: this.venue });
    // Keep editing the same object the stage now holds.
    this.doc = this.stage.doc;
    this.stage.setScale(this.zoom);
    this.markDirty();
    this.renderInspector();
  };

  E.inspectMulti = function (p, els) {
    var self = this;
    p.appendChild(h('div', { class: 'in-head' }, h('div', { class: 'in-type' }, icon('select-all'), els.length + ' elements selected')));
    p.appendChild(insSec('Align', h('div', null, this.alignButtons(), h('div', { class: 'btn-row' },
      btn('Space horizontally', { cls: 'sm', icon: 'distribute-horizontal-center', onclick: function () { self.distribute('h'); } }),
      btn('Space vertically', { cls: 'sm', icon: 'distribute-vertical-center', onclick: function () { self.distribute('v'); } })))));
    p.appendChild(insSec('Arrange', this.arrangeButtons()));
    p.appendChild(insSec('Opacity', slider(Math.round(num(els[0].opacity, 1) * 100), 0, 100, 1, function (v) {
      self.checkpoint('op'); els.forEach(function (e) { e.opacity = v / 100; self.stage.placeElement(e); }); self.markDirty();
    }, '%')));
    p.appendChild(h('div', { class: 'btn-row pad' },
      btn('Duplicate', { cls: 'sm', icon: 'content-copy', onclick: function () { self.duplicateSelected(); } }),
      btn(els.every(function (e) { return e.locked; }) ? 'Unlock' : 'Lock', { cls: 'sm', icon: 'lock-outline', onclick: function () { self.toggleLock(); } }),
      btn('Delete', { cls: 'sm danger-text', icon: 'delete-outline', onclick: function () { self.removeSelected(); } })));
  };
  E.alignButtons = function () {
    var self = this;
    var one = this.sel.length === 1;
    return h('div', { class: 'align-grid', title: one ? 'Align to the page' : 'Align to each other' },
      [['left', 'align-horizontal-left'], ['center', 'align-horizontal-center'], ['right', 'align-horizontal-right'], ['top', 'align-vertical-top'], ['middle', 'align-vertical-center'], ['bottom', 'align-vertical-bottom']].map(function (a) {
        return btn('', { cls: 'icon sm', icon: a[1], title: 'Align ' + a[0] + (one ? ' of page' : ''), onclick: function () { self.align(a[0]); } });
      }));
  };
  E.arrangeButtons = function () {
    var self = this;
    return h('div', { class: 'align-grid four' },
      btn('', { cls: 'icon sm', icon: 'arrange-bring-to-front', title: 'Bring to front', onclick: function () { self.arrange('front'); } }),
      btn('', { cls: 'icon sm', icon: 'arrange-bring-forward', title: 'Bring forward', onclick: function () { self.arrange(1); } }),
      btn('', { cls: 'icon sm', icon: 'arrange-send-backward', title: 'Send backward', onclick: function () { self.arrange(-1); } }),
      btn('', { cls: 'icon sm', icon: 'arrange-send-to-back', title: 'Send to back', onclick: function () { self.arrange('back'); } }));
  };

  E.inspectElement = function (p, el) {
    var self = this, pr = el.props;
    function set(key, v, coalesce) {
      self.checkpoint(coalesce ? el.id + key : null);
      if (v === null || v === undefined || v === '') delete pr[key]; else pr[key] = v;
      self.changed(el, { quiet: false });
    }
    function setEl(key, v) {
      self.checkpoint(el.id + key);
      el[key] = v;
      self.stage.placeElement(el);
      if (key === 'w' || key === 'h') self.stage.updateElement(el);
      self.markDirty();
      self.drawSelection();
    }
    var nameIn = h('input', { class: 'in-name', value: el.name || TYPE_LABEL[el.type] });
    nameIn.addEventListener('change', function () { self.checkpoint(); el.name = nameIn.value.trim() || TYPE_LABEL[el.type]; self.markDirty(); if (self.tab === 'layers') self.renderPanel(); });
    p.appendChild(h('div', { class: 'in-head' },
      h('div', { class: 'in-type' }, icon(TYPE_ICON[el.type] || 'shape-outline'), TYPE_LABEL[el.type] || el.type),
      nameIn,
      el.locked ? h('div', { class: 'in-locked' }, icon('lock-outline'), 'Locked', btn('Unlock', { cls: 'sm', onclick: function () { self.toggleLock(); } })) : null));

    // Type-specific content first (what people change most).
    var fn = this['ins_' + el.type];
    if (fn) fn.call(this, p, el, set);

    p.appendChild(insSec('Position & size', h('div', null,
      h('div', { class: 'grid2' },
        numCtl(el.x, { label: 'X' }, function (v) { setEl('x', round(v)); }),
        numCtl(el.y, { label: 'Y' }, function (v) { setEl('y', round(v)); }),
        numCtl(el.w, { label: 'W', min: 8 }, function (v) { setEl('w', Math.max(8, round(v))); }),
        numCtl(el.h, { label: 'H', min: 8 }, function (v) { setEl('h', Math.max(8, round(v))); }),
        numCtl(el.rotation || 0, { label: '↻', unit: '°', min: -180, max: 180 }, function (v) { setEl('rotation', clamp(round(v), -180, 180)); })),
      h('div', { class: 'pn-sec-t' }, 'Align to page'), this.alignButtons(),
      h('div', { class: 'pn-sec-t' }, 'Layer'), this.arrangeButtons())));
    p.appendChild(insSec('Appearance', h('div', null,
      row('Opacity', slider(Math.round(num(el.opacity, 1) * 100), 0, 100, 1, function (v) { setEl('opacity', v / 100); }, '%')),
      row('Animation', selectCtl([['', 'None'], ['fade', 'Fade in'], ['rise', 'Rise'], ['zoom', 'Zoom in'], ['slide', 'Slide in']], pr.anim || '', function (v) { set('anim', v || null); })),
      pr.anim ? row('Delay', slider(num(pr.anim_delay, 0), 0, 5, 0.1, function (v) { set('anim_delay', v, true); }, 's')) : null,
      row('Pulse', toggleCtl(pr.pulse, function (v) { set('pulse', v || null); }, 'Gently pulse to draw attention')))));
    p.appendChild(insSec('Show only at certain times', this.scheduleCtl(el, set), !!(pr.schedule_days || pr.schedule_start)));
    p.appendChild(h('div', { class: 'btn-row pad' },
      btn('Duplicate', { cls: 'sm', icon: 'content-copy', onclick: function () { self.duplicateSelected(); } }),
      btn(el.locked ? 'Unlock' : 'Lock', { cls: 'sm', icon: el.locked ? 'lock-open-variant-outline' : 'lock-outline', onclick: function () { self.toggleLock(); } }),
      btn('Delete', { cls: 'sm danger-text', icon: 'delete-outline', onclick: function () { self.removeSelected(); } })));
  };
  E.scheduleCtl = function (el, set) {
    var pr = el.props;
    var days = (pr.schedule_days || []).map(Number);
    var names = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    var dayBox = h('div', { class: 'days' }, names.map(function (n, i) {
      var on = days.indexOf(i) >= 0;
      return h('button', { type: 'button', class: on ? 'on' : '', onclick: function () {
        var d = (pr.schedule_days || []).map(Number);
        var k = d.indexOf(i); if (k >= 0) d.splice(k, 1); else d.push(i);
        set('schedule_days', d.length ? d.sort() : null);
        this.classList.toggle('on');
      } }, n);
    }));
    function timeIn(key) {
      var t = h('input', { class: 'input sm', type: 'time', value: pr[key] || '' });
      t.addEventListener('change', function () { set(key, t.value || null); });
      return t;
    }
    return h('div', null, h('p', { class: 'pn-note' }, 'Leave empty to always show. For example, show a Jumu\'ah notice only on Fridays.'), dayBox,
      h('div', { class: 'grid2' }, row('From', timeIn('schedule_start')), row('Until', timeIn('schedule_end'))));
  };

  /* ---- type sections ---- */

  function fontSelect(v, onchange) {
    var s = h('select', { class: 'input sm font-select' }, R.FONTS.map(function (f) { return h('option', { value: f, selected: (v || 'Poppins') === f, style: { fontFamily: R.fontStack(f) } }, f); }));
    s.style.fontFamily = R.fontStack(v || 'Poppins');
    s.addEventListener('change', function () { s.style.fontFamily = R.fontStack(s.value); onchange(s.value); });
    return s;
  }
  var WEIGHTS = [[300, 'Light'], [400, 'Regular'], [500, 'Medium'], [600, 'Semibold'], [700, 'Bold'], [800, 'Extra bold']];

  E.ins_text = function (p, el, set) {
    var self = this, pr = el.props;
    var ta = h('textarea', { class: 'input text-content', rows: 3, spellcheck: 'false' });
    ta.value = pr.text || '';
    ta.addEventListener('input', function () { set('text', ta.value, true); });
    var fieldBtn = btn('Insert live data', { cls: 'sm', icon: 'database-outline', onclick: function () { self.fieldMenu(fieldBtn, el); } });
    var preview = R.resolveText(pr.text || '', this.venue, this.doc.settings);
    p.appendChild(insSec('Text', h('div', null, ta,
      /\{\{/.test(pr.text || '') ? h('div', { class: 'live-preview' }, icon('database-outline'), h('span', null, 'Shows: ' + (preview || '(empty right now)'))) : null,
      h('div', { class: 'btn-row' }, fieldBtn, btn('Edit on canvas', { cls: 'sm ghost', icon: 'pencil-outline', onclick: function () { self.startTextEdit(el); } })))));
    p.appendChild(insSec('Font', h('div', null,
      fontSelect(pr.font_family, function (v) { set('font_family', v); }),
      h('div', { class: 'grid2' },
        numCtl(num(pr.font_size, 48), { label: 'Size', min: 6, max: 800 }, function (v) { set('font_size', clamp(v, 6, 800), true); }),
        selectCtl(WEIGHTS, pr.font_weight || 400, function (v) { set('font_weight', +v); })),
      h('div', { class: 'tgl-row' },
        tgl('format-bold', 'Bold', (pr.font_weight || 400) >= 700, function (on) { set('font_weight', on ? 700 : 400); }),
        tgl('format-italic', 'Italic', pr.italic, function (on) { set('italic', on || null); }),
        tgl('format-underline', 'Underline', pr.underline, function (on) { set('underline', on || null); }),
        tgl('format-strikethrough', 'Strikethrough', pr.strike, function (on) { set('strike', on || null); }),
        tgl('format-letter-case-upper', 'Capitals', pr.uppercase, function (on) { set('uppercase', on || null); })),
      row('Colour', colorCtl(pr.color || '#FFFFFF', function (v) { set('color', v, true); })),
      row('Align', segCtl([['left', 'Left', 'Left', 'format-align-left'], ['center', 'Centre', 'Centre', 'format-align-center'], ['right', 'Right', 'Right', 'format-align-right'], ['justify', 'Justify', 'Justify', 'format-align-justify']], pr.align || 'left', function (v) { set('align', v); })),
      row('Vertical', segCtl([['top', 'Top', 'Top', 'align-vertical-top'], ['middle', 'Middle', 'Middle', 'align-vertical-center'], ['bottom', 'Bottom', 'Bottom', 'align-vertical-bottom']], pr.valign || 'top', function (v) { set('valign', v); })),
      row('Line height', slider(num(pr.line_height, 1.25), 0.7, 3, 0.05, function (v) { set('line_height', v, true); })),
      row('Spacing', slider(num(pr.letter_spacing, 0), -10, 40, 0.5, function (v) { set('letter_spacing', v, true); }, 'px')),
      row('Fit', toggleCtl(pr.shrink, function (v) { set('shrink', v || null); }, 'Shrink to fit the box')))));
    p.appendChild(insSec('Effects', h('div', null,
      h('div', { class: 'effects' }, [['', 'None'], ['shadow', 'Shadow'], ['lift', 'Lift'], ['glow', 'Glow'], ['neon', 'Neon'], ['outline', 'Outline'], ['hollow', 'Hollow']].map(function (e) {
        return h('button', { type: 'button', class: 'fx fx-' + (e[0] || 'none') + ((pr.effect || '') === e[0] ? ' on' : ''), onclick: function () { set('effect', e[0] || null); self.renderInspector(); } }, h('b', null, 'Ag'), h('span', null, e[1]));
      })),
      pr.effect && pr.effect !== 'lift' && pr.effect !== 'hollow' ? row('Effect colour', colorCtl(pr.effect_color || 'rgba(0,0,0,0.45)', function (v) { set('effect_color', v, true); })) : null,
      pr.effect ? row('Strength', slider(num(pr.effect_size, 1), 0.2, 4, 0.1, function (v) { set('effect_size', v, true); })) : null,
      row('Background', colorCtl(pr.bg_color || 'transparent', function (v) { set('bg_color', v === 'transparent' ? null : v, true); })),
      pr.bg_color ? row('Padding', slider(num(pr.padding, 0), 0, 120, 1, function (v) { set('padding', v, true); }, 'px')) : null,
      pr.bg_color ? row('Corners', slider(num(pr.radius, 0), 0, 200, 1, function (v) { set('radius', v, true); }, 'px')) : null), !!pr.effect || !!pr.bg_color));
  };
  function tgl(ic, title, on, onchange) {
    var b = h('button', { type: 'button', class: 'tgl' + (on ? ' on' : ''), title: title, 'aria-pressed': on ? 'true' : 'false', onclick: function () { on = !on; b.classList.toggle('on', on); onchange(on); } }, icon(ic));
    return b;
  }
  E.fieldMenu = function (anchor, el) {
    var self = this;
    var items = [];
    R.FIELDS.forEach(function (g) {
      items.push({ header: g.group });
      g.items.forEach(function (f) { items.push({ label: f[1], onclick: function () { self.insertToken(el, f[0]); } }); });
    });
    var m = S.menu(anchor, items);
    m.classList.add('tall');
  };

  E.ins_shape = function (p, el, set) {
    var self = this, pr = el.props;
    var grad = pr.gradient && pr.gradient.from;
    p.appendChild(insSec('Shape', h('div', null,
      row('Shape', selectCtl([['rect', 'Rectangle'], ['ellipse', 'Circle / ellipse'], ['line', 'Line'], ['triangle', 'Triangle'], ['diamond', 'Diamond'], ['arch', 'Arch window']], pr.shape || 'rect', function (v) { set('shape', v); self.renderInspector(); })),
      row('Fill', segCtl([['solid', 'Solid'], ['gradient', 'Gradient']], grad ? 'gradient' : 'solid', function (v) {
        if (v === 'gradient') set('gradient', { from: pr.fill || '#E9B949', to: '#B97A1E', angle: 135 }); else set('gradient', null);
        self.renderInspector();
      })),
      grad ? h('div', null,
        row('From', colorCtl(pr.gradient.from, function (v) { self.checkpoint(el.id + 'gf'); pr.gradient.from = v; self.changed(el); })),
        row('To', colorCtl(pr.gradient.to, function (v) { self.checkpoint(el.id + 'gt'); pr.gradient.to = v; self.changed(el); })),
        row('Angle', slider(num(pr.gradient.angle, 135), 0, 360, 1, function (v) { self.checkpoint(el.id + 'ga'); pr.gradient.angle = v; self.changed(el); }, '°')))
        : row('Colour', colorCtl(pr.fill || '#FFFFFF', function (v) { set('fill', v, true); })),
      pr.shape === 'line' ? row('Thickness', slider(num(pr.stroke_width, 4), 1, 60, 1, function (v) { set('stroke_width', v, true); }, 'px')) : null,
      !pr.shape || pr.shape === 'rect' ? row('Corners', slider(num(pr.radius, 0), 0, 400, 1, function (v) { set('radius', v, true); }, 'px')) : null,
      pr.shape !== 'line' ? row('Border', slider(num(pr.border_width, 0), 0, 40, 1, function (v) { set('border_width', v || null, true); self.renderInspectorSoon(); }, 'px')) : null,
      num(pr.border_width, 0) > 0 ? row('Border colour', colorCtl(pr.border_color || '#FFFFFF', function (v) { set('border_color', v, true); })) : null,
      num(pr.border_width, 0) > 0 && (!pr.shape || pr.shape === 'rect' || pr.shape === 'ellipse') ? row('Border style', selectCtl([['solid', 'Solid'], ['dashed', 'Dashed'], ['dotted', 'Dotted']], pr.border_style || 'solid', function (v) { set('border_style', v); })) : null,
      row('Shadow', selectCtl([['', 'None'], ['soft', 'Soft'], ['medium', 'Medium'], ['strong', 'Strong'], ['glow', 'Glow']], pr.shadow || '', function (v) { set('shadow', v || null); })))));
  };

  E.ins_image = function (p, el, set) {
    var self = this, pr = el.props;
    var src = pr.bind === 'mosque.logo' ? (this.venue.profile || {}).profile_image_url : pr.bind === 'mosque.cover' ? (this.venue.profile || {}).cover_image_url : pr.src;
    p.appendChild(insSec('Image', h('div', null,
      h('div', { class: 'in-img' }, src ? h('img', { src: S.mediaUrl(src), alt: '' }) : h('span', { class: 'muted small' }, 'No image yet')),
      h('div', { class: 'btn-row' },
        btn('Replace', { cls: 'sm primary', icon: 'swap-horizontal', onclick: function () { pickMedia('image', function (m) { self.checkpoint(); pr.src = m.url || m.file_path; delete pr.bind; self.changed(el); self.renderInspector(); }); } }),
        btn('Upload', { cls: 'sm', icon: 'upload', onclick: function () {
          var f = h('input', { type: 'file', accept: 'image/*' });
          f.addEventListener('change', function () { if (!f.files[0]) return; S.upload(f.files[0]).then(function (m) { S.invalidate('media'); self.checkpoint(); pr.src = m.url || m.file_path; delete pr.bind; self.changed(el); self.renderInspector(); }, S.fail); });
          f.click();
        } })),
      row('Source', selectCtl([['', 'This picture'], ['mosque.logo', 'Mosque logo (live)'], ['mosque.cover', 'Mosque cover (live)']], pr.bind || '', function (v) { set('bind', v || null); self.renderInspector(); })))));
    p.appendChild(insSec('Crop & fit', h('div', null,
      row('Fit', segCtl([['cover', 'Fill'], ['contain', 'Fit'], ['fill', 'Stretch']], pr.fit || 'cover', function (v) { set('fit', v); })),
      row('Zoom', slider(num(pr.zoom, 1), 1, 4, 0.05, function (v) { set('zoom', v === 1 ? null : v, true); })),
      row('Focus ←→', slider(num(pr.focus_x, 50), 0, 100, 1, function (v) { set('focus_x', v, true); }, '%')),
      row('Focus ↑↓', slider(num(pr.focus_y, 50), 0, 100, 1, function (v) { set('focus_y', v, true); }, '%')),
      h('div', { class: 'tgl-row' },
        tgl('flip-horizontal', 'Flip horizontally', pr.flip_h, function (on) { set('flip_h', on || null); }),
        tgl('flip-vertical', 'Flip vertically', pr.flip_v, function (on) { set('flip_v', on || null); })))));
    p.appendChild(insSec('Style', h('div', null,
      row('Shape', segCtl([['', 'Box'], ['circle', 'Circle']], pr.shape || '', function (v) { set('shape', v || null); self.renderInspector(); })),
      pr.shape !== 'circle' ? row('Corners', slider(num(pr.radius, 0), 0, 400, 1, function (v) { set('radius', v, true); }, 'px')) : null,
      row('Filter', selectCtl([['', 'None'], ['grayscale', 'Black & white'], ['sepia', 'Sepia'], ['vivid', 'Vivid'], ['darken', 'Darken'], ['lighten', 'Lighten'], ['blur', 'Blur']], pr.filter || '', function (v) { set('filter', v || null); })),
      row('Tint', colorCtl(pr.overlay || 'transparent', function (v) { set('overlay', v === 'transparent' ? null : v, true); })),
      row('Border', slider(num(pr.border_width, 0), 0, 40, 1, function (v) { set('border_width', v || null, true); }, 'px')),
      num(pr.border_width, 0) > 0 ? row('Border colour', colorCtl(pr.border_color || '#FFFFFF', function (v) { set('border_color', v, true); })) : null,
      row('Backdrop', colorCtl(pr.bg_color || 'transparent', function (v) { set('bg_color', v === 'transparent' ? null : v, true); })),
      row('Shadow', selectCtl([['', 'None'], ['soft', 'Soft'], ['medium', 'Medium'], ['strong', 'Strong']], pr.shadow || '', function (v) { set('shadow', v || null); })))));
  };

  E.ins_video = function (p, el, set) {
    var self = this, pr = el.props;
    p.appendChild(insSec('Video', h('div', null,
      h('p', { class: 'pn-note' }, pr.src ? 'Plays muted and loops without a gap. TVs keep a copy for offline playback.' : 'Choose a video to play here.'),
      h('div', { class: 'btn-row' }, btn(pr.src ? 'Replace video' : 'Choose video', { cls: 'sm primary', icon: 'swap-horizontal', onclick: function () { pickMedia('video', function (m) { self.checkpoint(); pr.src = m.url || m.file_path; self.changed(el); self.renderInspector(); }); } }),
        btn('Cover picture', { cls: 'sm', icon: 'image-outline', onclick: function () { pickMedia('image', function (m) { set('poster', m.url || m.file_path); }); } })),
      row('Fit', segCtl([['cover', 'Fill'], ['contain', 'Fit']], pr.fit || 'cover', function (v) { set('fit', v); })),
      row('Loop', toggleCtl(pr.loop !== false, function (v) { set('loop', v ? null : false); }, 'Play again and again')),
      row('Corners', slider(num(pr.radius, 0), 0, 200, 1, function (v) { set('radius', v, true); }, 'px')))));
  };

  E.ins_icon = function (p, el, set) {
    var self = this, pr = el.props;
    p.appendChild(insSec('Graphic', h('div', null,
      h('div', { class: 'btn-row' }, btn('Change graphic', { cls: 'sm', icon: 'emoticon-outline', onclick: function () { self.pickIcon(el); } })),
      row('Colour', colorCtl(pr.color || '#FFFFFF', function (v) { set('color', v, true); })),
      row('Backdrop', selectCtl([['', 'None'], ['circle', 'Circle'], ['rounded', 'Rounded square']], pr.bg_shape || '', function (v) { set('bg_shape', v || null); self.renderInspector(); })),
      pr.bg_shape ? row('Backdrop colour', colorCtl(pr.bg_color || 'rgba(255,255,255,0.12)', function (v) { set('bg_color', v, true); })) : null,
      pr.bg_shape ? row('Padding', slider(num(pr.padding, 22), 0, 40, 1, function (v) { set('padding', v, true); }, '%')) : null,
      row('Stretch', toggleCtl(pr.stretch, function (v) { set('stretch', v || null); }, 'Fill the whole box')))));
  };
  E.pickIcon = function (el) {
    var self = this;
    var grid = h('div', { class: 'pn-icons big' });
    var q = h('input', { class: 'input', placeholder: 'Search graphics and icons', type: 'search' });
    var md = S.modal({ title: 'Choose a graphic', size: 'lg', body: h('div', null, q, grid) });
    function draw() {
      S.clear(grid);
      var t = q.value.trim().toLowerCase();
      Object.keys(window.DesignArt).concat(Object.keys(window.DesignIcons)).filter(function (k) { return !t || k.indexOf(t) >= 0; }).forEach(function (k) {
        grid.appendChild(h('button', { type: 'button', title: k.replace(/-/g, ' '), class: el.props.icon === k ? 'on' : '', onclick: function () {
          self.checkpoint(); el.props.icon = k; self.changed(el); md.close(); self.renderInspector();
        } }, window.DesignArt[k] ? artSvg(k) : icon(k)));
      });
    }
    q.addEventListener('input', draw);
    draw();
  };

  E.ins_qr = function (p, el, set) {
    var self = this, pr = el.props;
    var inp = h('input', { class: 'input sm', value: pr.data || '' });
    inp.addEventListener('input', function () { set('data', inp.value, true); });
    p.appendChild(insSec('QR code', h('div', null,
      h('p', { class: 'pn-note' }, 'Where the QR code leads: a web address, phone number or any text.'), inp,
      h('div', { class: 'btn-row' },
        btn('Mosque website', { cls: 'sm', onclick: function () { set('data', '{{mosque.website}}'); self.renderInspector(); } }),
        btn('Phone number', { cls: 'sm', onclick: function () { set('data', 'tel:{{mosque.phone}}'); self.renderInspector(); } })),
      row('Colour', colorCtl(pr.color || '#000000', function (v) { set('color', v, true); })),
      row('Background', colorCtl(pr.bg_color || '#FFFFFF', function (v) { set('bg_color', v, true); })),
      row('Corners', slider(num(pr.radius, 0), 0, 80, 1, function (v) { set('radius', v, true); }, 'px')))));
  };

  /** Shared controls for the data blocks. */
  function dataColors(self, el, set, list) {
    var pr = el.props;
    return list.map(function (c) { return row(c[1], colorCtl(pr[c[0]] || c[2], function (v) { set(c[0], v, true); })); });
  }
  E.ins_prayer_cards = function (p, el, set) {
    var pr = el.props;
    p.appendChild(insSec('Prayer times', h('div', null,
      h('p', { class: 'pn-note' }, 'Live from your mosque\'s timetable on The Hashir. On Fridays Dhuhr shows as Jumu\'ah.'),
      row('Text size', slider(num(pr.font_size, 40), 12, 140, 1, function (v) { set('font_size', v, true); }, 'px')),
      row('Gap', slider(num(pr.gap, 12), 0, 60, 1, function (v) { set('gap', v, true); }, 'px')),
      row('Corners', slider(num(pr.card_radius, 14), 0, 80, 1, function (v) { set('card_radius', v, true); }, 'px')),
      row('Highlight', selectCtl([['next', 'Next prayer'], ['current', 'Current prayer'], ['none', 'Nothing']], pr.highlight || 'next', function (v) { set('highlight', v); })),
      row('Sunrise', toggleCtl(pr.show_sunrise !== false, function (v) { set('show_sunrise', v); }, 'Show sunrise')),
      row('Iqamah', toggleCtl(pr.show_iqamah !== false, function (v) { set('show_iqamah', v); }, 'Show iqamah times')),
      row('Iqamah size', slider(num(pr.iqamah_size, 44), 20, 120, 1, function (v) { set('iqamah_size', v, true); }, '%')),
      row('Iqamah bold', toggleCtl(num(pr.iqamah_weight, 500) >= 700, function (v) { set('iqamah_weight', v ? 700 : null); }, 'Bold iqamah times')),
      row('Iqamah colour', colorCtl(pr.iqamah_color || 'rgba(255,255,255,0.6)', function (v) { set('iqamah_color', v, true); })),
      row('Arabic', toggleCtl(pr.show_arabic !== false, function (v) { set('show_arabic', v); }, 'Show Arabic names')),
      row('Time format', selectCtl([['', 'Same as page'], ['12ampm', '8:25 PM'], ['12', '8:25'], ['24', '20:25']], pr.time_format || '', function (v) { set('time_format', v || null); })))));
    p.appendChild(insSec('Colours', h('div', null, dataColors(this, el, set, [['card_bg', 'Cards', 'rgba(255,255,255,0.07)'], ['text_color', 'Text', '#FFFFFF'], ['muted_color', 'Small text', 'rgba(255,255,255,0.6)'], ['highlight_bg', 'Highlight', '#E9B949'], ['highlight_color', 'Highlight text', '#0B2B2A']]))));
  };
  E.ins_next_prayer = function (p, el, set) {
    var self = this, pr = el.props;
    function txt(key, ph) {
      var i = h('input', { class: 'input sm', value: pr[key] === undefined ? '' : pr[key], placeholder: ph });
      i.addEventListener('input', function () { set(key, i.value === '' ? null : i.value, true); });
      return i;
    }
    function tog(key, label, def) { return toggleCtl(def === false ? !!pr[key] : pr[key] !== false, function (v) { set(key, v); }, label); }
    p.appendChild(insSec('Next prayer', h('div', null,
      h('p', { class: 'pn-note' }, 'Live from your mosque\'s timetable. After the adhan it keeps showing that prayer until its iqamah.'),
      row('Adhan in', tog('show_azan_countdown', 'Show the “Adhan in” countdown')),
      row('Iqamah in', tog('show_iqamah_countdown', 'Show the “Iqamah in” countdown')),
      row('Layout', selectCtl([['row', 'Side by side'], ['column', 'One under the other']], pr.countdown_layout || 'row', function (v) { set('countdown_layout', v); })),
      row('Style', selectCtl([['', '1:25:30'], ['in', 'in 1 h 25 min'], ['hm', '1h 25m']], pr.countdown_format || '', function (v) { set('countdown_format', v || null); })),
      row('Boxes', tog('countdown_box', 'Box behind each countdown')),
      row('Title', tog('show_label', 'Show the title')),
      row('Title text', txt('label', 'NEXT PRAYER')),
      row('Name', tog('show_name', 'Show the prayer name')),
      row('Arabic', tog('show_arabic', 'Show the Arabic name', false)),
      row('Adhan time', tog('show_azan_time', 'Show the adhan time')),
      row('Iqamah time', tog('show_iqamah_time', 'Show the iqamah time')),
      row('Adhan label', txt('azan_label', 'Adhan in')),
      row('Iqamah label', txt('iqamah_label', 'Iqamah in')),
      row('Align', selectCtl([['center', 'Centre'], ['left', 'Left'], ['right', 'Right']], pr.align || 'center', function (v) { set('align', v); })),
      row('Time format', selectCtl([['', 'Same as page'], ['12ampm', '8:25 PM'], ['12', '8:25'], ['24', '20:25']], pr.time_format || '', function (v) { set('time_format', v || null); })))));
    p.appendChild(insSec('Sizes', h('div', null,
      h('p', { class: 'pn-note' }, 'Everything shrinks automatically if it does not fit the box.'),
      row('Prayer name', slider(num(pr.font_size, 104), 20, 220, 1, function (v) { set('font_size', v, true); }, 'px')),
      row('Countdowns', slider(num(pr.countdown_size, 76), 16, 200, 1, function (v) { set('countdown_size', v, true); }, 'px')),
      row('Times line', slider(num(pr.times_size, 38), 12, 120, 1, function (v) { set('times_size', v, true); }, 'px')),
      row('Title', slider(num(pr.label_size, 32), 10, 100, 1, function (v) { set('label_size', v, true); }, 'px')))));
    p.appendChild(insSec('Colours', h('div', null, dataColors(this, el, set, [['accent_color', 'Prayer name', '#E9B949'], ['text_color', 'Text', '#FFFFFF'], ['countdown_color', 'Countdown numbers', '#FFFFFF'], ['muted_color', 'Small text', 'rgba(255,255,255,0.62)'], ['countdown_bg', 'Countdown boxes', 'rgba(255,255,255,0.08)'], ['bg_color', 'Background', 'rgba(0,0,0,0)']]))));
    void self;
  };
  E.ins_prayer_table = function (p, el, set) {
    var pr = el.props;
    p.appendChild(insSec('Prayer timetable', h('div', null,
      h('p', { class: 'pn-note' }, 'Live from your mosque\'s timetable on The Hashir.'),
      row('Text size', slider(num(pr.font_size, 36), 12, 120, 1, function (v) { set('font_size', v, true); }, 'px')),
      row('Row gap', slider(num(pr.row_gap, 10), 0, 60, 1, function (v) { set('row_gap', v, true); }, 'px')),
      row('Corners', slider(num(pr.row_radius, 10), 0, 60, 1, function (v) { set('row_radius', v, true); }, 'px')),
      row('Highlight', selectCtl([['next', 'Next prayer'], ['current', 'Current prayer'], ['none', 'Nothing']], pr.highlight || 'next', function (v) { set('highlight', v); })),
      row('Header', toggleCtl(pr.show_header !== false, function (v) { set('show_header', v); }, 'Adhan / Iqamah titles')),
      row('Sunrise', toggleCtl(pr.show_sunrise !== false, function (v) { set('show_sunrise', v); }, 'Show sunrise')),
      row('Iqamah', toggleCtl(pr.show_iqamah !== false, function (v) { set('show_iqamah', v); }, 'Show iqamah column')),
      row('Iqamah size', slider(num(pr.iqamah_size, 100), 40, 160, 1, function (v) { set('iqamah_size', v, true); }, '%')),
      row('Arabic', toggleCtl(pr.show_arabic !== false, function (v) { set('show_arabic', v); }, 'Show Arabic names')),
      row('Time format', selectCtl([['', 'Same as page'], ['12ampm', '8:25 PM'], ['12', '8:25'], ['24', '20:25']], pr.time_format || '', function (v) { set('time_format', v || null); })))));
    p.appendChild(insSec('Colours', h('div', null, dataColors(this, el, set, [['row_bg', 'Rows', 'rgba(255,255,255,0.06)'], ['text_color', 'Text', '#FFFFFF'], ['muted_color', 'Small text', 'rgba(255,255,255,0.6)'], ['iqamah_color', 'Iqamah', '#5FD4C4'], ['highlight_bg', 'Highlight', '#E9B949'], ['highlight_color', 'Highlight text', '#0B2B2A'], ['header_color', 'Header', 'rgba(255,255,255,0.6)']]))));
  };
  E.ins_jummah = function (p, el, set) {
    var pr = el.props;
    p.appendChild(insSec("Jumu'ah times", h('div', null,
      h('p', { class: 'pn-note' }, 'Live from your Jumu\'ah timings on The Hashir: khutbah, salah and khateeb.'),
      row('Text size', slider(num(pr.font_size, 36), 12, 120, 1, function (v) { set('font_size', v, true); }, 'px')),
      row('Gap', slider(num(pr.gap, 14), 0, 60, 1, function (v) { set('gap', v, true); }, 'px')),
      row('Slots', selectCtl([[1, '1'], [2, '2'], [3, '3'], [4, '4']], pr.max_slots || 3, function (v) { set('max_slots', +v); })),
      row('Khateeb', toggleCtl(pr.show_imam !== false, function (v) { set('show_imam', v); }, 'Show khateeb and place')),
      row('Numbers', toggleCtl(pr.show_number !== false, function (v) { set('show_number', v); }, 'Number each slot')))));
    p.appendChild(insSec('Colours', h('div', null, dataColors(this, el, set, [['card_bg', 'Cards', 'rgba(255,255,255,0.07)'], ['text_color', 'Text', '#FFFFFF'], ['accent_color', 'Salah time', '#E9B949'], ['muted_color', 'Small text', 'rgba(255,255,255,0.6)']]))));
  };
  E.ins_feed = function (p, el, set) {
    var self = this, pr = el.props;
    var items = h('div');
    if (pr.source === 'custom') {
      (pr.items || []).forEach(function (it, i) {
        var t = h('input', { class: 'input sm', value: it.title || '', placeholder: 'Title' });
        var d = h('textarea', { class: 'input sm', rows: 2, placeholder: 'Details' });
        d.value = it.description || '';
        t.addEventListener('input', function () { self.checkpoint(el.id + 'it' + i); pr.items[i].title = t.value; self.changed(el, { quiet: true }); });
        d.addEventListener('input', function () { self.checkpoint(el.id + 'id' + i); pr.items[i].description = d.value; self.changed(el, { quiet: true }); });
        items.appendChild(h('div', { class: 'feed-item' }, t, d, btn('', { cls: 'ghost icon sm', icon: 'delete-outline', title: 'Remove', onclick: function () { self.checkpoint(); pr.items.splice(i, 1); self.changed(el); self.renderInspector(); } })));
      });
      items.appendChild(btn('Add item', { cls: 'sm', icon: 'plus', onclick: function () { self.checkpoint(); pr.items = pr.items || []; pr.items.push({ title: 'New item', description: '' }); self.changed(el); self.renderInspector(); } }));
    }
    var titleIn = h('input', { class: 'input sm', value: pr.title || '' });
    titleIn.addEventListener('input', function () { set('title', titleIn.value, true); });
    p.appendChild(insSec('Content', h('div', null,
      row('Shows', selectCtl([['announcements', 'Announcements'], ['events', 'Events'], ['programs', 'Programs'], ['services', 'Services'], ['custom', 'My own list']], pr.source || 'announcements', function (v) {
        if (v === 'custom' && !(pr.items && pr.items.length)) pr.items = [{ title: 'First item', description: 'A few words about it.' }];
        set('source', v); self.renderInspector();
      })),
      pr.source !== 'custom' ? h('p', { class: 'pn-note' }, 'Live from your mosque\'s ' + (pr.source || 'announcements') + ' on The Hashir.') : null,
      items,
      row('Title', titleIn),
      row('Layout', segCtl([['rotate', 'One at a time'], ['list', 'List']], pr.layout || 'rotate', function (v) { set('layout', v); self.renderInspector(); })),
      (pr.layout || 'rotate') === 'rotate' ? row('Change every', slider(num(pr.interval_seconds, 8), 3, 60, 1, function (v) { set('interval_seconds', v, true); }, 's')) : null,
      row('Most items', slider(num(pr.max_items, 10), 1, 20, 1, function (v) { set('max_items', v, true); })),
      row('Pictures', toggleCtl(pr.show_image, function (v) { set('show_image', v || null); }, 'Show pictures when there are any')),
      row('Details', toggleCtl(pr.show_description !== false, function (v) { set('show_description', v); }, 'Show descriptions')),
      row('Dates', toggleCtl(pr.show_meta !== false, function (v) { set('show_meta', v); }, 'Show date, time and place')),
      row('Header', toggleCtl(pr.show_header !== false, function (v) { set('show_header', v); }, 'Show title and icon')))));
    p.appendChild(insSec('Text & colours', h('div', null,
      row('Title size', slider(num(pr.title_size, 34), 12, 120, 1, function (v) { set('title_size', v, true); }, 'px')),
      row('Item size', slider(num(pr.item_title_size, 34), 12, 140, 1, function (v) { set('item_title_size', v, true); }, 'px')),
      row('Detail size', slider(num(pr.body_size, 24), 10, 90, 1, function (v) { set('body_size', v, true); }, 'px')),
      dataColors(this, el, set, [['title_color', 'Title', '#FFFFFF'], ['text_color', 'Text', 'rgba(255,255,255,0.85)'], ['accent_color', 'Accent', '#E9B949'], ['bg_color', 'Box', 'transparent']]),
      pr.bg_color ? row('Padding', slider(num(pr.padding, 0), 0, 120, 1, function (v) { set('padding', v, true); }, 'px')) : null,
      pr.bg_color ? row('Corners', slider(num(pr.radius, 0), 0, 80, 1, function (v) { set('radius', v, true); }, 'px')) : null)));
  };
  E.ins_ticker = function (p, el, set) {
    var self = this, pr = el.props;
    var ta = h('textarea', { class: 'input text-content', rows: 4, placeholder: 'One message per line' });
    ta.value = pr.text || '';
    ta.addEventListener('input', function () { set('text', ta.value, true); });
    p.appendChild(insSec('Ticker', h('div', null,
      row('Shows', selectCtl([['', 'My messages'], ['announcements', 'Announcements (live)'], ['events', 'Events (live)'], ['programs', 'Programs (live)']], pr.source || '', function (v) { set('source', v || null); self.renderInspector(); })),
      !pr.source ? h('div', null, h('p', { class: 'pn-note' }, 'One message per line. Live fields like {{next.name}} work here too.'), ta) : null,
      row('Speed', slider(num(pr.speed, 110), 20, 400, 5, function (v) { set('speed', v, true); })),
      row('Separator', (function () { var s = h('input', { class: 'input sm', value: pr.separator || '   ✦   ' }); s.addEventListener('input', function () { set('separator', s.value, true); }); return s; })()),
      fontSelect(pr.font_family, function (v) { set('font_family', v); }),
      h('div', { class: 'grid2' },
        numCtl(num(pr.font_size, 34), { label: 'Size', min: 10, max: 200 }, function (v) { set('font_size', v, true); }),
        selectCtl(WEIGHTS, pr.font_weight || 600, function (v) { set('font_weight', +v); })),
      row('Text colour', colorCtl(pr.color || '#FFFFFF', function (v) { set('color', v, true); })),
      row('Bar colour', colorCtl(pr.bg_color || 'transparent', function (v) { set('bg_color', v === 'transparent' ? null : v, true); })))));
  };

  /* ------------------------------------------------------------ page entry */

  S.pages.editor = function (root, id) {
    var ed = new Editor(root, id);
    S.onLeave = function () { ed.destroy(); };
  };
  S.Editor = Editor;
})();
