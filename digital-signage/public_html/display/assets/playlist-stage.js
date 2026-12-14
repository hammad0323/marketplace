/*
 * The Hashir Display: playlist player.
 *
 * Plays several designs one after another, each for its own duration, with an
 * entrance effect. Same API as DesignRenderer.Stage (new Stage(host, opts),
 * setData, ready, destroy) so the TV player, the previews and the editor can
 * use it the same way.
 *
 * configuration = { kind: 'playlist', canvas, items: [
 *   { design_id, name, document, duration: seconds, transition: 'fade'|..., transition_ms }
 * ] }
 *
 * The next design is built and fully loaded behind the current one before the
 * switch, so there is never a black or half-loaded frame; at most two designs
 * exist at a time. Written in ES5 for older Smart TV browsers.
 */
(function (root) {
  'use strict';

  var EFFECTS = [
    ['fade', 'Fade'], ['slide-left', 'Slide from right'], ['slide-right', 'Slide from left'],
    ['slide-up', 'Slide up'], ['slide-down', 'Slide down'], ['zoom-in', 'Zoom in'],
    ['zoom-out', 'Zoom out'], ['flip', 'Flip'], ['blur', 'Blur'], ['none', 'Cut (no effect)']
  ];

  var cssDone = false;
  function injectCss() {
    if (cssDone) return;
    cssDone = true;
    var k = '@keyframes ', css = [
      '.pls-root{position:absolute;left:0;top:0;width:100%;height:100%;overflow:hidden;background:#000;-webkit-perspective:1600px;perspective:1600px}',
      '.pls-layer{position:absolute;left:0;top:0;width:100%;height:100%;-webkit-backface-visibility:hidden;backface-visibility:hidden}',
      '.pls-wait{visibility:hidden}',
      k + 'pls-fade{from{opacity:0}to{opacity:1}}',
      k + 'pls-slide-left{from{transform:translateX(100%)}to{transform:none}}',
      k + 'pls-slide-right{from{transform:translateX(-100%)}to{transform:none}}',
      k + 'pls-slide-up{from{transform:translateY(100%)}to{transform:none}}',
      k + 'pls-slide-down{from{transform:translateY(-100%)}to{transform:none}}',
      k + 'pls-zoom-in{from{opacity:0;transform:scale(.82)}to{opacity:1;transform:none}}',
      k + 'pls-zoom-out{from{opacity:0;transform:scale(1.18)}to{opacity:1;transform:none}}',
      k + 'pls-flip{from{opacity:0;transform:rotateY(-80deg)}to{opacity:1;transform:none}}',
      k + 'pls-blur{from{opacity:0;filter:blur(24px)}to{opacity:1;filter:none}}',
      k + 'pls-out{from{opacity:1}to{opacity:.0001}}'
    ].join('\n');
    var st = document.createElement('style');
    st.appendChild(document.createTextNode(css));
    (document.head || document.documentElement).appendChild(st);
  }

  function isPlaylist(cfg) {
    return !!(cfg && cfg.kind === 'playlist' && cfg.items && cfg.items.length);
  }

  function Stage(host, opts) {
    injectCss();
    this.opts = opts || {};
    this.host = host;
    this.root = document.createElement('div');
    this.root.className = 'pls-root';
    host.appendChild(this.root);
    this.cfg = null;
    this.venue = null;
    this.settings = null;
    this.idx = -1;
    this.cur = null;      // {stage, layer}
    this.timer = null;
    this.dead = false;
    this._first = null;
  }

  Stage.prototype.setData = function (data) {
    data = data || {};
    if (data.venue) this.venue = data.venue;
    if (data.settings) this.settings = data.settings;
    var cfg = data.configuration || data.document;
    if (cfg && cfg !== this.cfg) {
      this.cfg = cfg;
      this._restart();
    } else if (this.cur && (data.venue || data.settings)) {
      // Live data only (prayer times...): update the design on screen in place.
      this.cur.stage.setData({ venue: this.venue, settings: this.settings });
    }
  };

  Stage.prototype._items = function () {
    return (this.cfg && this.cfg.items || []).filter(function (it) { return it && it.document && it.document.elements; });
  };

  Stage.prototype._restart = function () {
    clearTimeout(this.timer);
    this.idx = -1;
    this._first = this._next(true);
    return this._first;
  };

  /** Builds item i on a hidden layer and resolves once it is painted. */
  Stage.prototype._build = function (i) {
    var it = this._items()[i];
    var layer = document.createElement('div');
    layer.className = 'pls-layer pls-wait';
    this.root.appendChild(layer);
    var R = root.DesignRenderer;
    var stage = new R.Stage(layer, { mode: this.opts.mode || 'player', resolveMedia: this.opts.resolveMedia, fit: this.opts.fit, now: this.opts.now });
    stage.setData({ configuration: it.document, venue: this.venue, settings: this.settings });
    return { stage: stage, layer: layer, item: it };
  };

  Stage.prototype._next = function (first) {
    var self = this, items = this._items();
    if (!items.length || this.dead) return Promise.resolve();
    var i = (this.idx + 1) % items.length;
    // One design only: build it once and keep it.
    if (!first && items.length === 1) return Promise.resolve();
    var nx = this._build(i);
    return nx.stage.ready().then(function () {
      if (self.dead) { nx.stage.destroy(); return; }
      var old = self.cur;
      self.cur = nx;
      self.idx = i;
      var it = nx.item;
      var eff = first ? 'none' : (it.transition || 'fade');
      var ms = Math.max(0, Math.min(5000, +it.transition_ms || 900));
      nx.layer.classList.remove('pls-wait');
      if (eff !== 'none' && ms > 0) {
        nx.layer.style.zIndex = 2;
        nx.layer.style.animation = nx.layer.style.webkitAnimation = 'pls-' + eff + ' ' + ms + 'ms cubic-bezier(.2,.7,.2,1) both';
        if (old) old.layer.style.animation = old.layer.style.webkitAnimation = 'pls-out ' + ms + 'ms ease both';
      }
      // Remove the previous design once the new one has fully arrived.
      setTimeout(function () {
        if (old) { try { old.stage.destroy(); } catch (e) { /* ignore */ } if (old.layer.parentNode) old.layer.remove(); }
        nx.layer.style.zIndex = '';
      }, eff === 'none' ? 0 : ms + 50);
      if (items.length > 1) {
        var secs = Math.max(3, Math.min(86400, +it.duration || 15));
        // When this design's time is up, the next one is built behind it, then shown.
        clearTimeout(self.timer);
        self.timer = setTimeout(function () { self._next(false); }, secs * 1000);
      }
    });
  };

  Stage.prototype.ready = function () { return this._first || Promise.resolve(); };
  Stage.prototype.refresh = function () { if (this.cur && this.cur.stage.refresh) this.cur.stage.refresh(); };
  Stage.prototype.refitAll = function () { return this.cur && this.cur.stage.refitAll ? this.cur.stage.refitAll() : false; };
  Stage.prototype.destroy = function () {
    this.dead = true;
    clearTimeout(this.timer);
    var layers = this.root.querySelectorAll('.pls-layer');
    if (this.cur) { try { this.cur.stage.destroy(); } catch (e) { /* ignore */ } }
    for (var i = 0; i < layers.length; i++) layers[i].remove();
    if (this.root.parentNode) this.root.parentNode.removeChild(this.root);
  };

  /** Every media URL the playlist needs (for offline caching). */
  function mediaUrls(cfg, venue) {
    var out = [];
    if (!isPlaylist(cfg) || !root.DesignRenderer) return out;
    cfg.items.forEach(function (it) {
      if (!it || !it.document) return;
      root.DesignRenderer.mediaUrls(it.document, venue).forEach(function (u) { if (out.indexOf(u) < 0) out.push(u); });
    });
    return out;
  }

  root.PlaylistStage = { Stage: Stage, isPlaylist: isPlaylist, mediaUrls: mediaUrls, EFFECTS: EFFECTS };
})(typeof window !== 'undefined' ? window : this);
