/*!
 * The Hashir Signage Renderer
 *
 * Renders a screen configuration (the same JSON the Flutter app edits: canvas,
 * background, grid areas, widgets positioned in % of their area) to the DOM.
 * Used by the TV/browser player (/display), the web editor and the preview
 * (/display_admin), so what is designed is exactly what plays.
 *
 * Plain ES2017, no dependencies, works in Chromium-based TV browsers
 * (Tizen 4+, webOS 4+, Android TV WebView, Fire TV Silk).
 *
 * Smooth playback rules followed here:
 *  - the stage is laid out at the design resolution (e.g. 1920x1080) and
 *    scaled with one GPU transform, so nothing re-flows on resize;
 *  - images are decoded before they are shown (no half-painted frames);
 *  - timed widgets in the same area form a playlist and cross-fade, with the
 *    next item already rendered underneath (no black gaps);
 *  - only changed widgets are rebuilt when a new version arrives;
 *  - one shared 1-second clock drives every clock/countdown.
 */
(function (global) {
  'use strict';

  var SR = {};
  var PRAYER_ORDER = ['fajr', 'sunrise', 'dhuhr', 'asr', 'sunset', 'maghrib', 'isha'];
  var PRAYER_LABELS = { fajr: 'Fajr', sunrise: 'Sunrise', dhuhr: 'Dhuhr', asr: 'Asr', sunset: 'Sunset', maghrib: 'Maghrib', isha: 'Isha' };
  var FIT_SCALE_DOWN = { clock: 1, prayer_times: 1, jummah: 1, mosque_info: 1, announcement: 1, date_time: 1, next_prayer: 1 };
  var FIT_CONTAIN = { text: 1, heading: 1 };
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

  /* ---------------------------------------------------------------- utils */

  function h(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined && text !== null) e.textContent = String(text);
    return e;
  }
  function css(e, styles) {
    for (var k in styles) if (Object.prototype.hasOwnProperty.call(styles, k)) e.style[k] = styles[k];
    return e;
  }
  function num(p, k, d) {
    var v = p[k];
    if (v === null || v === undefined || v === '') return d;
    var n = typeof v === 'number' ? v : parseFloat(v);
    return isFinite(n) ? n : d;
  }
  function str(p, k, d) { var v = p[k]; return typeof v === 'string' ? v : d; }
  function bool(p, k, d) { var v = p[k]; return typeof v === 'boolean' ? v : d; }
  function list(p, k, d) { var v = p[k]; return Array.isArray(v) ? v.map(String) : d; }
  function pad2(n) { return (n < 10 ? '0' : '') + n; }
  function isBlankTime(v) { return !v || /^0{1,2}:0{2}(:0{2})?$/.test(String(v).trim()); }

  /** Flutter-compatible colour: #RRGGBB, #AARRGGBB (alpha first), 'transparent'. */
  function color(v, fallback) {
    if (v === 'transparent') return 'transparent';
    if (typeof v !== 'string' || !v) return fallback;
    var hex = v.replace('#', '');
    if (/^[0-9a-fA-F]{6}$/.test(hex)) return '#' + hex;
    if (/^[0-9a-fA-F]{8}$/.test(hex)) {
      var a = parseInt(hex.substr(0, 2), 16) / 255;
      return 'rgba(' + parseInt(hex.substr(2, 2), 16) + ',' + parseInt(hex.substr(4, 2), 16) + ',' + parseInt(hex.substr(6, 2), 16) + ',' + a.toFixed(3) + ')';
    }
    if (/^(rgb|hsl)a?\(/.test(v)) return v;
    return fallback;
  }
  function withAlpha(c, alpha) {
    var m = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(c || '');
    if (m) return 'rgba(' + parseInt(m[1], 16) + ',' + parseInt(m[2], 16) + ',' + parseInt(m[3], 16) + ',' + alpha + ')';
    var r = /^rgba?\((\d+),\s*(\d+),\s*(\d+)/.exec(c || '');
    if (r) return 'rgba(' + r[1] + ',' + r[2] + ',' + r[3] + ',' + alpha + ')';
    return 'rgba(255,255,255,' + alpha + ')';
  }
  function fontWeight(v) {
    var s = v === undefined || v === null ? '400' : String(v);
    return ({ '300': '300', '500': '500', '600': '600', '700': '700', '800': '800', bold: '700' })[s] || '400';
  }
  function fontStack(f) {
    return '"' + String(f || 'Inter').replace(/"/g, '') + '", "Inter", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';
  }
  function fitCss(v) { return ({ contain: 'contain', fill: 'fill', cover: 'cover' })[v] || 'cover'; }
  function alignFlex(a) { return a === 'left' ? 'flex-start' : a === 'right' ? 'flex-end' : 'center'; }
  function dateKey(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }
  function parseDate(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
  }
  function atTime(day, hhmm) {
    var m = /^(\d{1,2}):(\d{2})/.exec(hhmm || '');
    if (!m) return null;
    var d = new Date(day.getFullYear(), day.getMonth(), day.getDate(), +m[1], +m[2], 0, 0);
    return d;
  }
  /** "18:07" -> "6:07" (12), "6:07 PM" (12ampm) or "18:07" (24). */
  function fmtTime(hhmm, format) {
    var m = /^(\d{1,2}):(\d{2})/.exec(hhmm || '');
    if (!m) return hhmm || '';
    var hh = +m[1], mm = m[2];
    if (format === '24') return pad2(hh) + ':' + mm;
    var h12 = hh % 12 === 0 ? 12 : hh % 12;
    return format === '12ampm' ? h12 + ':' + mm + ' ' + (hh < 12 ? 'AM' : 'PM') : h12 + ':' + mm;
  }
  function fmtClock(d, format, seconds) {
    var hh = d.getHours(), mm = pad2(d.getMinutes()), ss = seconds ? ':' + pad2(d.getSeconds()) : '';
    if (format === '24') return pad2(hh) + ':' + mm + ss;
    return (hh % 12 === 0 ? 12 : hh % 12) + ':' + mm + ss + ' ' + (hh < 12 ? 'AM' : 'PM');
  }
  function fmtDate(d, style) {
    if (style === 'numeric') return pad2(d.getDate()) + '/' + pad2(d.getMonth() + 1) + '/' + d.getFullYear();
    if (style === 'short') return d.getDate() + ' ' + MONTHS[d.getMonth()].substr(0, 3) + ' ' + d.getFullYear();
    return d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear();
  }
  var hijriFormatter = null;
  function hijriDate(d) {
    try {
      if (hijriFormatter === null) {
        hijriFormatter = new Intl.DateTimeFormat('en-u-ca-islamic-umalqura', { day: 'numeric', month: 'long', year: 'numeric' });
        if (hijriFormatter.resolvedOptions().calendar.indexOf('islamic') !== 0) hijriFormatter = false;
      }
      return hijriFormatter ? hijriFormatter.format(d).replace(/\s?AH$/, ' AH') : null;
    } catch (e) { hijriFormatter = false; return null; }
  }
  function interpolate(text, ctx) {
    var name = (ctx.venue && ctx.venue.profile && ctx.venue.profile.venue_title) || '';
    return String(text).replace(/\{\{\s*mosque_name\s*\}\}/g, name);
  }

  /** Allows simple formatting only: no scripts, no event handlers, no external content. */
  var ALLOWED_TAGS = { B: 1, STRONG: 1, I: 1, EM: 1, U: 1, S: 1, BR: 1, P: 1, DIV: 1, SPAN: 1, UL: 1, OL: 1, LI: 1, H1: 1, H2: 1, H3: 1, SMALL: 1, BIG: 1, FONT: 1 };
  var ALLOWED_STYLE = /^(color|background-color|font-size|font-weight|font-style|text-align|text-decoration|line-height|letter-spacing)$/;
  function sanitizeHtml(html) {
    var tpl = document.createElement('template');
    tpl.innerHTML = String(html || '');
    (function walk(node) {
      var children = Array.prototype.slice.call(node.childNodes);
      for (var i = 0; i < children.length; i++) {
        var c = children[i];
        if (c.nodeType === 3) continue;
        if (c.nodeType !== 1 || !ALLOWED_TAGS[c.tagName]) {
          if (c.nodeType === 1 && !/^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|LINK|META)$/.test(c.tagName)) {
            walk(c);
            while (c.firstChild) node.insertBefore(c.firstChild, c);
          }
          node.removeChild(c);
          continue;
        }
        var style = c.getAttribute('style') || '';
        var colorAttr = c.tagName === 'FONT' ? c.getAttribute('color') : null;
        for (var a = c.attributes.length - 1; a >= 0; a--) c.removeAttribute(c.attributes[a].name);
        var clean = style.split(';').map(function (d) { return d.trim(); }).filter(function (d) {
          var p = d.split(':')[0].trim().toLowerCase();
          return ALLOWED_STYLE.test(p) && !/url\(|expression|javascript:/i.test(d);
        }).join(';');
        if (colorAttr && /^#?[0-9a-z]+$/i.test(colorAttr)) clean += (clean ? ';' : '') + 'color:' + colorAttr;
        if (clean) c.setAttribute('style', clean);
        walk(c);
      }
    })(tpl.content);
    return tpl.innerHTML;
  }

  /* ----------------------------------------------------------- live data */

  function prayerDayFor(ctx, date) {
    var days = (ctx.venue && ctx.venue.prayer_days) || [];
    var key = dateKey(date);
    for (var i = 0; i < days.length; i++) if (days[i].date === key) return days[i];
    return null;
  }
  /** Latest known day on or before $date (keeps showing times if the data window ran out while offline). */
  function prayerDayOrLatest(ctx, date) {
    var exact = prayerDayFor(ctx, date);
    if (exact) return exact;
    var days = ((ctx.venue && ctx.venue.prayer_days) || []).filter(function (d) { return d.available; });
    return days.length ? days[days.length - 1] : null;
  }
  /**
   * Next prayer event after `now`: {key, label, phase:'azan'|'iqama', at:Date, azan, iqama}.
   * Looks into tomorrow (and the following days we have data for) after Isha.
   */
  function nextPrayerEvent(ctx, now, keys, countTo) {
    for (var offset = 0; offset < 3; offset++) {
      var day = new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset);
      var pd = prayerDayFor(ctx, day) || (offset === 0 ? null : prayerDayOrLatest(ctx, day));
      if (!pd || !pd.available) continue;
      var times = pd.prayer_times || {};
      for (var i = 0; i < PRAYER_ORDER.length; i++) {
        var k = PRAYER_ORDER[i];
        if (keys.indexOf(k) < 0 || !times[k] || isBlankTime(times[k].azan)) continue;
        var azan = atTime(day, times[k].azan);
        var iqama = times[k].iqama && !isBlankTime(times[k].iqama) ? atTime(day, times[k].iqama) : null;
        if (azan > now) return { key: k, label: PRAYER_LABELS[k] || k, phase: 'azan', at: azan, azan: times[k].azan, iqama: times[k].iqama };
        if (countTo === 'iqama' && iqama && iqama > now) return { key: k, label: PRAYER_LABELS[k] || k, phase: 'iqama', at: iqama, azan: times[k].azan, iqama: times[k].iqama };
      }
    }
    return null;
  }
  function jummahSlots(ctx, now) {
    var slots = (ctx.venue && ctx.venue.jummah) || [];
    var friday = new Date(now.getFullYear(), now.getMonth(), now.getDate() + ((5 - now.getDay() + 7) % 7));
    var fk = dateKey(friday);
    return slots.filter(function (s) {
      if (isBlankTime(s.azan_time)) return false;
      if (!s.from_date || !s.to_date) return true;
      return s.from_date <= fk && s.to_date >= fk;
    });
  }

  /* --------------------------------------------------------------- styles */

  var STYLE_ID = 'sr-styles';
  function injectStyles() {
    if (document.getElementById(STYLE_ID)) return;
    var s = h('style');
    s.id = STYLE_ID;
    s.textContent = [
      '.sr-host{position:relative;overflow:hidden;background:#000}',
      '.sr-canvas{position:absolute;left:0;top:0;transform-origin:0 0;overflow:hidden;contain:layout paint;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}',
      '.sr-bg,.sr-bg img,.sr-bg video{position:absolute;top:0;left:0;right:0;bottom:0;width:100%;height:100%}',
      '.sr-area-bg,.sr-area-border{position:absolute;pointer-events:none}',
      '.sr-w{position:absolute;box-sizing:border-box;overflow:hidden;--sr-t:600ms;transition:opacity var(--sr-t) ease,transform var(--sr-t) ease,visibility 0s linear 0s}',
      '.sr-w.sr-off{opacity:0;visibility:hidden;transition:opacity var(--sr-t) ease,transform var(--sr-t) ease,visibility 0s linear var(--sr-t)}',
      '.sr-w.sr-off[data-anim=none]{transition:none}',
      '.sr-w.sr-off[data-anim=slide_up]{transform:translateY(6%)}',
      '.sr-w.sr-off[data-anim=slide_left]{transform:translateX(6%)}',
      '.sr-w.sr-off[data-anim=zoom]{transform:scale(.94)}',
      '.sr-w.sr-hidden{display:none}',
      '.sr-box{position:absolute;top:0;left:0;right:0;bottom:0;box-sizing:border-box;overflow:hidden}',
      '.sr-content{position:relative;width:100%;height:100%;overflow:hidden}',
      '.sr-fit{position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;overflow:hidden}',
      '.sr-fit-inner{flex:none;transform-origin:center center;will-change:transform}',
      '.sr-pre{white-space:pre;line-height:1.3}',
      '.sr-img{width:100%;height:100%;display:block}',
      '.sr-layer{position:absolute;top:0;left:0;right:0;bottom:0;transition:opacity .6s ease,transform .5s ease}',
      '.sr-layer.sr-hide{opacity:0}',
      '.sr-layer.sr-slide-out{transform:translateX(-100%)}',
      '.sr-layer.sr-slide-in{transform:translateX(100%)}',
      '.sr-placeholder{position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.3);font:500 22px system-ui,sans-serif;text-align:center;padding:8px;box-sizing:border-box}',
      '.sr-ticker{position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;overflow:hidden}',
      '.sr-ticker-track{display:inline-flex;white-space:nowrap;will-change:transform}',
      '.sr-ticker-track>span{padding-right:80px}',
      '@keyframes sr-marquee{from{transform:translate3d(0,0,0)}to{transform:translate3d(-50%,0,0)}}',
      '.sr-tnum{font-variant-numeric:tabular-nums}',
      '.sr-table{border-collapse:collapse}',
      '.sr-table td{padding:.17em 0;vertical-align:middle}',
      '.sr-row{display:flex;align-items:center}',
      '.sr-col{display:flex;flex-direction:column;align-items:center}',
      '.sr-list{position:absolute;top:0;left:0;right:0;bottom:0;display:flex;flex-direction:column;overflow:hidden}',
      '.sr-item{display:flex;align-items:center;padding:.35em 0;border-bottom:1px solid rgba(255,255,255,.12)}',
      '.sr-item:last-child{border-bottom:none}',
      '.sr-thumb{flex:none;margin-right:.6em;width:3.2em;height:3.2em;border-radius:.4em;object-fit:cover;background:rgba(255,255,255,.08)}',
      '.sr-clamp1{display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden}',
      '.sr-clamp2{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}',
      '.sr-clamp4{display:-webkit-box;-webkit-line-clamp:4;-webkit-box-orient:vertical;overflow:hidden}',
      '.sr-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));grid-gap:.6em;flex:1;min-height:0}',
      '.sr-card{background:rgba(255,255,255,.07);border-radius:.5em;overflow:hidden;display:flex;flex-direction:column;min-height:0}',
      '.sr-card img{width:100%;height:45%;object-fit:cover;flex:none}',
      '.sr-card-body{padding:.45em .6em;min-height:0;overflow:hidden}',
      '.sr-rich{position:absolute;top:0;left:0;right:0;bottom:0;display:flex;flex-direction:column;overflow:hidden;word-wrap:break-word}',
      '.sr-rich p,.sr-rich h1,.sr-rich h2,.sr-rich h3{margin:0 0 .35em}',
      '.sr-rich ul,.sr-rich ol{margin:0 0 .35em;padding-left:1.3em}',
      '.sr-muted{opacity:.7}'
    ].join('\n');
    // First in <head>, so the page's own stylesheets win at equal specificity
    // (e.g. a host that the page positions absolutely).
    var head = document.head || document.documentElement;
    head.insertBefore(s, head.firstChild);
  }

  /* ------------------------------------------------------------ fitting */

  /**
   * Scales `inner` to fit `outer`, like Flutter's FittedBox. mode 'down' only
   * shrinks, 'contain' also grows. Uses layout sizes (unaffected by the
   * stage's own scale transform).
   */
  function fitInto(outer, inner, mode) {
    inner.style.transform = 'none';
    var ow = outer.clientWidth, oh = outer.clientHeight;
    var iw = inner.offsetWidth, ih = inner.offsetHeight;
    if (!ow || !oh || !iw || !ih) return;
    var s = Math.min(ow / iw, oh / ih);
    if (mode === 'down') s = Math.min(1, s);
    else s = Math.min(s, 8);
    inner.style.transform = 'scale(' + s.toFixed(4) + ')';
  }

  /* ------------------------------------------------------------ widgets */

  var AUTO_FIT_TYPES = { clock: 1, date_time: 1, prayer_times: 1, next_prayer: 1, jummah: 1 };

  var W = {};

  function baseText(props, d) {
    return {
      fontFamily: fontStack(str(props, 'font_family', 'Inter')),
      fontSize: num(props, 'font_size', d) + 'px',
      color: color(props.font_color, '#FFFFFF'),
      fontWeight: fontWeight(props.font_weight)
    };
  }
  function placeholder(text) { return h('div', 'sr-placeholder', text); }
  function imgEl(src, fit, ctx) {
    var img = h('img', 'sr-img');
    img.alt = '';
    img.decoding = 'async';
    img.draggable = false;
    img.style.objectFit = fitCss(fit);
    // A missing file must never show the browser's broken-image icon on a TV.
    img.addEventListener('error', function () { img.style.visibility = 'hidden'; });
    img.addEventListener('load', function () { img.style.visibility = ''; });
    img.src = ctx.resolveMedia(src);
    return img;
  }
  function waitImage(img) {
    if (!img) return Promise.resolve();
    if (img.decode) return img.decode().catch(function () {});
    if (img.complete) return Promise.resolve();
    return new Promise(function (r) { img.onload = img.onerror = function () { r(); }; });
  }

  W.image = function (box, props, ctx) {
    var url = str(props, 'media_url', '');
    if (!url) { box.appendChild(placeholder('Image')); return {}; }
    var img = imgEl(url, str(props, 'fit', 'cover'), ctx);
    var rot = num(props, 'rotation', 0);
    if (rot) img.style.transform = 'rotate(' + rot + 'deg)';
    box.appendChild(img);
    return { ready: waitImage(img) };
  };

  function textWidget(heading) {
    return function (box, props, ctx) {
      var fit = h('div', 'sr-fit');
      fit.style.justifyContent = alignFlex(str(props, 'align', 'center'));
      var t = h('div', 'sr-fit-inner sr-pre', interpolate(str(props, 'text', heading ? 'Heading' : 'Text'), ctx));
      css(t, baseText(props, heading ? 32 : 22));
      css(t, {
        textAlign: str(props, 'align', 'center'),
        lineHeight: String(num(props, 'line_height', 1.3)),
        letterSpacing: num(props, 'letter_spacing', 0) + 'px',
        direction: str(props, 'direction', 'ltr') === 'rtl' ? 'rtl' : 'ltr'
      });
      if (str(props, 'align', 'center') === 'left') t.style.transformOrigin = 'left center';
      if (str(props, 'align', 'center') === 'right') t.style.transformOrigin = 'right center';
      fit.appendChild(t);
      box.appendChild(fit);
      return { fit: 'contain', fitEl: t, fitOuter: fit };
    };
  }
  W.text = textWidget(false);
  W.heading = textWidget(true);

  W.rich_text = function (box, props, ctx) {
    var wrap = h('div', 'sr-rich');
    css(wrap, baseText(props, 28));
    css(wrap, {
      textAlign: str(props, 'align', 'left'),
      lineHeight: String(num(props, 'line_height', 1.4)),
      justifyContent: ({ top: 'flex-start', bottom: 'flex-end' })[str(props, 'vertical_align', 'middle')] || 'center'
    });
    var inner = h('div');
    inner.innerHTML = sanitizeHtml(interpolate(str(props, 'html', ''), ctx));
    wrap.appendChild(inner);
    box.appendChild(wrap);
    var base = num(props, 'font_size', 28);
    function shrink() {
      var size = base;
      wrap.style.fontSize = size + 'px';
      var guard = 0;
      while (inner.offsetHeight > wrap.clientHeight && size > 8 && guard++ < 40) {
        size = size * 0.92;
        wrap.style.fontSize = size + 'px';
      }
    }
    return { refit: shrink };
  };

  W.carousel = function (box, props, ctx) {
    var slides = (Array.isArray(props.slides) ? props.slides : []).filter(function (s) { return s && s.media_url; });
    if (!slides.length) { box.appendChild(placeholder('Image carousel')); return {}; }
    var fit = str(props, 'fit', 'cover');
    var transition = str(props, 'transition', 'fade');
    var interval = Math.max(1000, num(props, 'interval_ms', 5000));
    var autoplay = bool(props, 'autoplay', true), loop = bool(props, 'loop', true);
    var layers = [h('div', 'sr-layer'), h('div', 'sr-layer sr-hide')];
    layers.forEach(function (l) { box.appendChild(l); });
    var index = 0, front = 0, timer = null, active = true, destroyed = false;
    var first = imgEl(slides[0].media_url, fit, ctx);
    layers[0].appendChild(first);
    // Warm every slide in the background so the first rotation is instant.
    var warm = slides.slice(1).map(function (s) { var i = new Image(); i.src = ctx.resolveMedia(s.media_url); return i; });

    function show(next) {
      var back = 1 - front;
      var img = imgEl(slides[next].media_url, fit, ctx);
      var layer = layers[back];
      layer.innerHTML = '';
      layer.appendChild(img);
      waitImage(img).then(function () {
        if (destroyed) return;
        if (transition === 'slide') {
          layer.style.transition = 'none';
          layer.className = 'sr-layer sr-slide-in';
          void layer.offsetWidth;
          layer.style.transition = '';
          layer.className = 'sr-layer';
          layers[front].className = 'sr-layer sr-slide-out';
        } else if (transition === 'none') {
          layer.style.transition = layers[front].style.transition = 'none';
          layer.className = 'sr-layer';
          layers[front].className = 'sr-layer sr-hide';
        } else {
          layer.className = 'sr-layer';
          layers[front].className = 'sr-layer sr-hide';
        }
        front = back;
        index = next;
      });
    }
    function schedule() {
      clearTimeout(timer);
      if (!autoplay || slides.length < 2 || !active || destroyed) return;
      timer = setTimeout(function () {
        var next = index + 1;
        if (next >= slides.length) { if (!loop) return; next = 0; }
        show(next);
        schedule();
      }, interval);
    }
    schedule();
    return {
      ready: waitImage(first),
      setActive: function (on) { active = on; if (on) schedule(); else clearTimeout(timer); },
      destroy: function () { destroyed = true; clearTimeout(timer); warm.length = 0; }
    };
  };

  W.video = function (box, props, ctx) {
    var url = str(props, 'media_url', '');
    if (!url) { box.appendChild(placeholder('Video')); return {}; }
    var v = h('video', 'sr-img');
    v.style.objectFit = fitCss(str(props, 'fit', 'cover'));
    v.muted = bool(props, 'muted', true) || ctx.mode === 'editor';
    v.defaultMuted = v.muted;
    v.loop = bool(props, 'loop', true);
    v.playsInline = true;
    v.setAttribute('playsinline', '');
    v.setAttribute('webkit-playsinline', '');
    v.preload = 'auto';
    v.volume = Math.max(0, Math.min(1, num(props, 'volume', 0)));
    v.disablePictureInPicture = true;
    v.src = ctx.resolveMedia(url);
    box.appendChild(v);
    var autoplay = bool(props, 'autoplay', true);
    var active = true, lastT = -1, stuck = 0, destroyed = false;

    function play() {
      if (!autoplay || !active || destroyed) return;
      var p = v.play();
      if (p && p.catch) p.catch(function () {
        // Autoplay with sound is blocked until someone interacts: fall back to muted.
        if (!v.muted) { v.muted = true; v.play().catch(function () {}); }
      });
    }
    // Some TV browsers ignore `loop` or stall at the end: restart manually.
    v.addEventListener('ended', function () { if (v.loop || bool(props, 'loop', true)) { v.currentTime = 0; play(); } });
    v.addEventListener('canplay', play, { once: true });
    // Watchdog: if playback is frozen for ~15 s, reload the source.
    var watchdog = setInterval(function () {
      if (destroyed || !active || v.paused || ctx.mode === 'editor') return;
      if (v.currentTime === lastT) {
        if (++stuck >= 3) { stuck = 0; var t = v.currentTime; v.load(); v.currentTime = t; play(); }
      } else { stuck = 0; lastT = v.currentTime; }
    }, 5000);
    play();
    return {
      ready: new Promise(function (r) {
        if (v.readyState >= 3) return r();
        var done = function () { r(); };
        v.addEventListener('canplay', done, { once: true });
        v.addEventListener('error', done, { once: true });
        setTimeout(done, 8000);
      }),
      setActive: function (on) {
        active = on;
        if (on) { try { v.currentTime = 0; } catch (e) { /* not seekable yet */ } play(); } else v.pause();
      },
      destroy: function () { destroyed = true; clearInterval(watchdog); v.pause(); v.removeAttribute('src'); v.load(); }
    };
  };

  W.clock = function (box, props, ctx) {
    var fit = h('div', 'sr-fit');
    var col = h('div', 'sr-fit-inner sr-col sr-tnum');
    css(col, baseText(props, 48));
    col.style.alignItems = alignFlex(str(props, 'align', 'center'));
    col.style.textAlign = str(props, 'align', 'center');
    var t = h('div'), d = h('div');
    css(d, { fontSize: '0.4em', fontWeight: '400' });
    col.appendChild(t);
    if (bool(props, 'show_date', true)) col.appendChild(d);
    fit.appendChild(col);
    box.appendChild(fit);
    var format = str(props, 'format', '12'), secs = bool(props, 'show_seconds', false), lastMin = -1;
    function tick(now) {
      t.textContent = fmtClock(now, format, secs);
      d.textContent = DAYS[now.getDay()] + ', ' + MONTHS[now.getMonth()] + ' ' + now.getDate();
      var changed = now.getMinutes() !== lastMin;
      lastMin = now.getMinutes();
      return changed; // refit when the text length may have changed
    }
    tick(ctx.now());
    return { fit: 'down', fitEl: col, fitOuter: fit, tick: tick };
  };

  W.date_time = function (box, props, ctx) {
    var inline = props.__design === 'inline';
    var fit = h('div', 'sr-fit');
    var col = h('div', 'sr-fit-inner ' + (inline ? 'sr-row' : 'sr-col') + ' sr-tnum');
    css(col, baseText(props, 36));
    col.style.alignItems = inline ? 'baseline' : alignFlex(str(props, 'align', 'center'));
    col.style.textAlign = str(props, 'align', 'center');
    col.style.whiteSpace = 'nowrap';
    fit.appendChild(col);
    box.appendChild(fit);
    var lastKey = '';
    function tick(now) {
      var parts = [];
      if (bool(props, 'show_time', true)) parts.push({ t: fmtClock(now, str(props, 'format', '12'), false), s: 1 });
      if (bool(props, 'show_day', true)) parts.push({ t: DAYS[now.getDay()], s: 0.6 });
      if (bool(props, 'show_gregorian', true)) parts.push({ t: fmtDate(now, str(props, 'date_style', 'long')), s: 0.6 });
      if (bool(props, 'show_hijri', true)) {
        var pd = prayerDayFor(ctx, now);
        var hj = (pd && pd.islamic_date) || hijriDate(now);
        if (hj) parts.push({ t: hj, s: 0.55, muted: true });
      }
      var key = parts.map(function (p) { return p.t; }).join('|');
      if (key === lastKey) return false;
      lastKey = key;
      col.innerHTML = '';
      parts.forEach(function (p, i) {
        if (inline && i > 0) col.appendChild(css(h('span', 'sr-muted', '\u2022'), { fontSize: '0.6em', margin: '0 .5em' }));
        var e = h(inline ? 'span' : 'div', p.muted ? 'sr-muted' : '', p.t);
        if (!inline || i > 0) e.style.fontSize = p.s + 'em';
        if (p.s === 1) e.style.fontWeight = '700';
        col.appendChild(e);
      });
      return true;
    }
    tick(ctx.now());
    return { fit: 'down', fitEl: col, fitOuter: fit, tick: tick };
  };

  W.prayer_times = function (box, props, ctx, design) {
    var fit = h('div', 'sr-fit');
    var root = h('div', 'sr-fit-inner sr-tnum');
    css(root, baseText(props, 24));
    fit.appendChild(root);
    box.appendChild(fit);
    var show = list(props, 'prayers_to_show', ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha']);
    var showIqama = bool(props, 'show_iqama', true);
    var highlightNext = bool(props, 'highlight_next', false);
    var tf = str(props, 'time_format', '12');
    var accent = color(props.font_color, '#FFFFFF');
    var lastKey = '';

    function render(now) {
      var pd = prayerDayOrLatest(ctx, now);
      if (!pd || !pd.available) { root.innerHTML = ''; root.appendChild(css(h('div', '', 'Prayer times unavailable'), { fontSize: '16px', opacity: '.55' })); return 'na'; }
      var times = pd.prayer_times;
      var keys = PRAYER_ORDER.filter(function (k) { return show.indexOf(k) >= 0 && times[k] && !isBlankTime(times[k].azan); });
      if (!keys.length) { root.textContent = 'Prayer times unavailable'; return 'na'; }
      var ev = nextPrayerEvent(ctx, now, keys, 'azan');
      var nextKey = ev ? ev.key : keys[0];
      var renderKey = pd.date + nextKey + design;
      if (renderKey === lastKey) return renderKey;
      lastKey = renderKey;
      root.innerHTML = '';
      var T = function (k) { return fmtTime(times[k].azan, tf); };
      var I = function (k) { return times[k].iqama && !isBlankTime(times[k].iqama) ? fmtTime(times[k].iqama, tf) : null; };
      var L = function (k) { return PRAYER_LABELS[k] || k; };
      var hl = highlightNext ? nextKey : null;

      function tile(k, on) {
        var c = h('div', 'sr-col');
        css(c, { width: '4.7em', margin: '.25em', padding: '.58em .33em', borderRadius: '.58em', background: on ? withAlpha(accent, 0.18) : 'rgba(255,255,255,.06)', border: on ? '2px solid ' + accent : '2px solid transparent', boxSizing: 'border-box' });
        c.appendChild(css(h('div', '', L(k).toUpperCase()), { fontSize: '.42em', fontWeight: '600', letterSpacing: '1px' }));
        c.appendChild(css(h('div', '', T(k)), { fontSize: on ? '.8em' : '.7em', fontWeight: on ? '800' : '', marginTop: '.25em' }));
        if (showIqama && I(k)) c.appendChild(css(h('div', '', 'Iqama ' + I(k)), { fontSize: '.4em', color: withAlpha(accent, 0.7) }));
        return c;
      }

      if (design === 'card' || design === 'bold') {
        var hero = nextKey, rest = keys.filter(function (k) { return k !== hero; });
        var col = h('div', 'sr-col');
        if (design === 'card') {
          var card = h('div', 'sr-col');
          css(card, { padding: '.67em 1.17em', borderRadius: '.75em', background: withAlpha(accent, 0.16), border: '2px solid ' + accent });
          card.appendChild(css(h('div', '', 'NOW • ' + L(hero).toUpperCase()), { fontSize: '.5em', fontWeight: '700', letterSpacing: '1.5px' }));
          card.appendChild(css(h('div', '', T(hero)), { fontSize: '1.4em', fontWeight: '800', marginTop: '.15em' }));
          if (showIqama && I(hero)) card.appendChild(css(h('div', '', 'Iqama ' + I(hero)), { fontSize: '.6em', color: withAlpha(accent, 0.75) }));
          col.appendChild(card);
          if (rest.length) { var row = h('div', 'sr-row'); row.style.marginTop = '.5em'; rest.forEach(function (k) { row.appendChild(tile(k, false)); }); col.appendChild(row); }
        } else {
          col.appendChild(css(h('div', '', L(hero).toUpperCase()), { fontSize: '.55em', fontWeight: '700', letterSpacing: '2px' }));
          col.appendChild(css(h('div', '', T(hero)), { fontSize: '1.8em', fontWeight: '800', lineHeight: '1.1' }));
          if (showIqama && I(hero)) col.appendChild(css(h('div', '', 'Iqama ' + I(hero)), { fontSize: '.7em', color: withAlpha(accent, 0.8) }));
          if (rest.length) {
            var wrap = css(h('div', 'sr-row'), { flexWrap: 'wrap', justifyContent: 'center', marginTop: '.6em', maxWidth: '22em' });
            rest.forEach(function (k) { wrap.appendChild(css(h('span', '', L(k) + ' ' + T(k)), { fontSize: '.42em', margin: '0 .5em', color: withAlpha(accent, 0.7) })); });
            col.appendChild(wrap);
          }
        }
        root.appendChild(col);
      } else if (design === 'grid') {
        var g = h('div', 'sr-col');
        for (var i = 0; i < keys.length; i += 3) {
          var r = h('div', 'sr-row');
          keys.slice(i, i + 3).forEach(function (k) { r.appendChild(tile(k, k === hl)); });
          g.appendChild(r);
        }
        root.appendChild(g);
      } else if (design === 'minimal') {
        var m = h('div', 'sr-row');
        keys.forEach(function (k, idx) {
          if (idx) m.appendChild(css(h('span', '', '•'), { margin: '0 .42em', color: withAlpha(accent, 0.4) }));
          var c = h('div', 'sr-col');
          c.appendChild(css(h('div', '', L(k).toUpperCase()), { fontSize: '.4em', letterSpacing: '1px', color: withAlpha(accent, 0.6) }));
          c.appendChild(css(h('div', '', T(k)), { fontWeight: k === hl ? '800' : '' }));
          m.appendChild(c);
        });
        root.appendChild(m);
      } else if (design === 'split') {
        var sp = h('div', 'sr-row');
        sp.style.alignItems = 'flex-start';
        var mk = function (title, fn) {
          var b = css(h('div'), { padding: '.42em .67em', border: '1px solid ' + withAlpha(accent, 0.25), borderRadius: '.42em' });
          b.appendChild(css(h('div', '', title.toUpperCase()), { fontSize: '.5em', fontWeight: '700', letterSpacing: '1.5px', color: withAlpha(accent, 0.6), marginBottom: '.33em' }));
          keys.forEach(function (k) { b.appendChild(css(h('div', '', L(k) + ': ' + fn(k)), { padding: '.12em 0', fontWeight: k === hl ? '800' : '' })); });
          return b;
        };
        sp.appendChild(mk('Azan', T));
        if (showIqama) { sp.appendChild(css(h('div'), { width: '.67em' })); sp.appendChild(mk('Iqama', function (k) { return I(k) || '—'; })); }
        root.appendChild(sp);
      } else {
        var tb = h('table', 'sr-table');
        keys.forEach(function (k) {
          var tr = h('tr');
          var bold = k === hl ? '800' : '';
          tr.appendChild(css(h('td', '', L(k)), { fontWeight: bold }));
          tr.appendChild(css(h('td'), { width: '20px' }));
          var cell = css(h('td'), { textAlign: 'right' });
          cell.appendChild(css(h('span', '', T(k)), { fontWeight: bold }));
          if (showIqama && I(k)) cell.appendChild(css(h('span', '', ' (' + I(k) + ')'), { fontSize: '.75em', marginLeft: '.5em', opacity: '.7' }));
          tr.appendChild(cell);
          tb.appendChild(tr);
        });
        root.appendChild(tb);
      }
      return renderKey;
    }
    var prev = render(ctx.now());
    return {
      fit: 'down', fitEl: root, fitOuter: fit,
      tick: function (now) { var k = render(now); var changed = k !== prev; prev = k; return changed; },
      dataChanged: function () { lastKey = ''; prev = render(ctx.now()); return true; }
    };
  };

  W.next_prayer = function (box, props, ctx, design) {
    var fit = h('div', 'sr-fit');
    var root = h('div', 'sr-fit-inner sr-tnum');
    css(root, baseText(props, 40));
    root.style.textAlign = 'center';
    fit.appendChild(root);
    box.appendChild(fit);
    var keys = list(props, 'prayers_to_show', ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha']);
    var countTo = str(props, 'count_to', 'azan');
    var tf = str(props, 'time_format', '12');
    var label = str(props, 'label', 'Next prayer');
    var lastShape = '';
    function dur(ms) {
      var s = Math.max(0, Math.floor(ms / 1000));
      var hh = Math.floor(s / 3600), mm = Math.floor((s % 3600) / 60), ss = s % 60;
      return hh > 0 ? hh + ':' + pad2(mm) + ':' + pad2(ss) : pad2(mm) + ':' + pad2(ss);
    }
    function tick(now) {
      var ev = nextPrayerEvent(ctx, now, keys, countTo);
      if (!ev) { if (lastShape !== 'na') { root.textContent = 'Prayer times unavailable'; root.style.fontSize = '16px'; lastShape = 'na'; return true; } return false; }
      root.style.fontSize = num(props, 'font_size', 40) + 'px';
      var title = ev.phase === 'iqama' ? ev.label + ' iqama in' : (label ? label + ' • ' + ev.label : ev.label);
      var at = fmtTime(ev.phase === 'iqama' ? ev.iqama : ev.azan, tf === '24' ? '24' : '12ampm');
      var cd = dur(ev.at - now);
      var shape = design + title + at + cd.length;
      if (design === 'pill') {
        root.textContent = ev.label + (ev.phase === 'iqama' ? ' iqama' : '') + ' in ' + cd;
      } else {
        if (shape !== lastShape) {
          root.innerHTML = '';
          root.appendChild(css(h('div', 'np-t', title.toUpperCase()), { fontSize: '.45em', fontWeight: '700', letterSpacing: '2px', opacity: '.85' }));
          root.appendChild(css(h('div', 'np-c', cd), { fontSize: '1.6em', fontWeight: '800', lineHeight: '1.1' }));
          if (bool(props, 'show_prayer_time', true)) root.appendChild(css(h('div', 'np-a', 'at ' + at), { fontSize: '.5em', opacity: '.75' }));
        } else {
          root.querySelector('.np-c').textContent = cd;
        }
      }
      var changed = shape !== lastShape;
      lastShape = shape;
      return changed;
    }
    tick(ctx.now());
    return { fit: 'down', fitEl: root, fitOuter: fit, tick: tick, dataChanged: function () { lastShape = ''; tick(ctx.now()); return true; } };
  };

  W.jummah = function (box, props, ctx) {
    var fit = h('div', 'sr-fit');
    var col = h('div', 'sr-fit-inner sr-col sr-tnum');
    css(col, baseText(props, 22));
    fit.appendChild(col);
    box.appendChild(fit);
    var tf = str(props, 'time_format', '12ampm');
    var lastKey = '';
    function render(now) {
      var slots = jummahSlots(ctx, now);
      var key = JSON.stringify(slots);
      if (key === lastKey) return false;
      lastKey = key;
      col.innerHTML = '';
      if (!slots.length) { col.appendChild(css(h('div', '', 'No Jummah scheduled'), { fontSize: '14px', opacity: '.55' })); return true; }
      col.appendChild(css(h('div', '', 'JUMU’AH'), { fontWeight: '800', letterSpacing: '1.5px', marginBottom: '.25em' }));
      slots.forEach(function (s) {
        var txt = fmtTime(s.azan_time, tf) + (isBlankTime(s.iqama_time) ? '' : ' (Iqama ' + fmtTime(s.iqama_time, tf) + ')') +
          (bool(props, 'show_imam', true) && s.imam_name ? ' — ' + s.imam_name : '');
        col.appendChild(css(h('div', '', txt), { fontSize: '.8em', padding: '.1em 0', textAlign: 'center' }));
      });
      return true;
    }
    render(ctx.now());
    return { fit: 'down', fitEl: col, fitOuter: fit, tick: function (now) { return now.getSeconds() === 0 ? render(now) : false; }, dataChanged: function () { lastKey = ''; return render(ctx.now()); } };
  };

  W.mosque_logo = function (box, props, ctx) {
    var url = ctx.venue && ctx.venue.profile && ctx.venue.profile.profile_image_url;
    if (!url) { box.appendChild(placeholder('Mosque logo')); return {}; }
    var img = imgEl(url, str(props, 'fit', 'contain'), ctx);
    box.appendChild(img);
    return { ready: waitImage(img) };
  };

  W.mosque_info = function (box, props, ctx) {
    var fit = h('div', 'sr-fit');
    var col = h('div', 'sr-fit-inner');
    css(col, baseText(props, 18));
    col.style.textAlign = str(props, 'align', 'left');
    fit.appendChild(col);
    box.appendChild(fit);
    function render() {
      col.innerHTML = '';
      var p = ctx.venue && ctx.venue.profile;
      if (!p) return true;
      var map = {
        name: p.venue_title, address: p.street_address, phone: p.phone_number, website: p.website_link, email: p.email_address,
        city: [p.city, p.state].filter(Boolean).join(', ')
      };
      list(props, 'fields', ['name', 'address', 'city']).forEach(function (f) {
        if (map[f]) col.appendChild(css(h('div', '', map[f]), { padding: '.1em 0', fontWeight: f === 'name' ? '700' : '' }));
      });
      return true;
    }
    render();
    return { fit: 'down', fitEl: col, fitOuter: fit, dataChanged: render };
  };

  function inDateRange(start, end, now) {
    var s = parseDate(start), e = parseDate(end);
    if (s && now < s) return false;
    if (e && now >= new Date(e.getFullYear(), e.getMonth(), e.getDate() + 1)) return false;
    return true;
  }

  W.announcement = function (box, props, ctx) {
    var fit = h('div', 'sr-fit');
    var col = h('div', 'sr-fit-inner');
    css(col, baseText(props, 20));
    fit.appendChild(col);
    box.appendChild(fit);
    var visible = null, ready;
    function render(now) {
      var ok = inDateRange(props.start_date, props.end_date, now);
      if (ok === visible) return false;
      visible = ok;
      col.innerHTML = '';
      if (!ok) return true;
      var title = str(props, 'title', ''), desc = str(props, 'description', ''), media = str(props, 'media_url', '');
      if (title) col.appendChild(css(h('div', '', title), { fontWeight: '800', fontSize: '1.2em', marginBottom: '.3em' }));
      if (media) {
        var img = imgEl(media, 'cover', ctx);
        css(img, { width: '12em', height: '7em', borderRadius: '.4em', margin: '.3em 0' });
        col.appendChild(img);
        ready = waitImage(img);
      }
      if (desc) col.appendChild(css(h('div', 'sr-clamp4', desc), { maxWidth: '16em' }));
      if (!title && !desc && !media && ctx.mode === 'editor') col.appendChild(css(h('div', '', 'Announcement'), { opacity: '.4' }));
      return true;
    }
    render(ctx.now());
    return { fit: 'down', fitEl: col, fitOuter: fit, ready: ready, tick: function (now) { return now.getSeconds() === 0 ? render(now) : false; } };
  };

  function fmtListingDate(it) {
    var bits = [];
    var d = parseDate(it.start_date);
    if (d) bits.push(DAYS[d.getDay()].substr(0, 3) + ', ' + d.getDate() + ' ' + MONTHS[d.getMonth()].substr(0, 3));
    else if (it.day) bits.push(it.day);
    if (it.time) bits.push(it.time);
    if (it.date && !d) { var a = parseDate(it.date); if (a) bits.push(a.getDate() + ' ' + MONTHS[a.getMonth()].substr(0, 3)); }
    return bits.join(' • ');
  }

  /** Shared by mosque_announcements, programs, events and services. */
  function listingWidget(sourceKey, defaultTitle) {
    return function (box, props, ctx) {
      var wrap = h('div', 'sr-list');
      css(wrap, baseText(props, 24));
      wrap.style.textAlign = str(props, 'align', 'left');
      box.appendChild(wrap);
      var timer = null, idx = 0, active = true, lastKey = '';
      var layout = str(props, 'layout', sourceKey === 'announcements' ? 'rotate' : 'list');
      var showImg = bool(props, 'show_images', true), showDate = bool(props, 'show_date', true);
      var interval = Math.max(3000, num(props, 'interval_ms', 8000));

      function items() {
        var all = (ctx.venue && ctx.venue[sourceKey]) || [];
        return all.slice(0, Math.max(1, num(props, 'max_items', 4)));
      }
      function meta(it) { return showDate ? fmtListingDate(it) : ''; }
      function rotateItem(it) {
        var row = css(h('div', 'sr-row'), { alignItems: 'center', height: '100%', minHeight: '0' });
        if (showImg && it.image) {
          var img = imgEl(it.image, 'cover', ctx);
          css(img, { width: '38%', height: '100%', maxHeight: '100%', borderRadius: '.5em', flex: 'none', marginRight: '.8em' });
          row.appendChild(img);
        }
        var body = css(h('div'), { minWidth: '0', flex: '1' });
        body.appendChild(css(h('div', 'sr-clamp2', it.title), { fontWeight: '800', fontSize: '1.15em' }));
        var m = meta(it);
        if (m) body.appendChild(css(h('div', 'sr-clamp1', m), { fontSize: '.7em', opacity: '.8', margin: '.2em 0' }));
        if (it.description) body.appendChild(css(h('div', 'sr-clamp4', it.description), { fontSize: '.75em', opacity: '.9' }));
        row.appendChild(body);
        return row;
      }
      function render() {
        clearTimeout(timer);
        var its = items();
        lastKey = JSON.stringify(its) + layout;
        wrap.innerHTML = '';
        var title = str(props, 'title', defaultTitle);
        if (title && sourceKey !== 'announcements') wrap.appendChild(css(h('div', 'sr-clamp1', title), { fontWeight: '800', fontSize: '1.1em', marginBottom: '.3em', flex: 'none' }));
        if (!its.length) {
          wrap.appendChild(css(h('div', '', ctx.mode === 'editor' ? 'No ' + defaultTitle.toLowerCase() + ' published on The Hashir yet' : ''), { opacity: '.5', fontSize: '.7em' }));
          return;
        }
        if (layout === 'rotate') {
          var stage = css(h('div'), { position: 'relative', flex: '1', minHeight: '0' });
          wrap.appendChild(stage);
          var layers = [h('div', 'sr-layer'), h('div', 'sr-layer sr-hide')], front = 0;
          layers.forEach(function (l) { stage.appendChild(l); });
          idx = idx % its.length;
          layers[0].appendChild(rotateItem(its[idx]));
          var next = function () {
            if (!active || its.length < 2) return;
            idx = (idx + 1) % its.length;
            var back = 1 - front;
            layers[back].innerHTML = '';
            layers[back].appendChild(rotateItem(its[idx]));
            var img = layers[back].querySelector('img');
            waitImage(img).then(function () {
              layers[back].className = 'sr-layer';
              layers[front].className = 'sr-layer sr-hide';
              front = back;
            });
            timer = setTimeout(next, interval);
          };
          timer = setTimeout(next, interval);
        } else if (layout === 'cards') {
          var grid = h('div', 'sr-cards');
          its.forEach(function (it) {
            var c = h('div', 'sr-card');
            if (showImg && it.image) c.appendChild(imgEl(it.image, 'cover', ctx));
            var b = h('div', 'sr-card-body');
            b.appendChild(css(h('div', 'sr-clamp2', it.title), { fontWeight: '700' }));
            var m = meta(it);
            if (m) b.appendChild(css(h('div', 'sr-clamp1', m), { fontSize: '.65em', opacity: '.8' }));
            c.appendChild(b);
            grid.appendChild(c);
          });
          wrap.appendChild(grid);
        } else {
          its.forEach(function (it) {
            var row = h('div', 'sr-item');
            if (showImg && it.image) { var img = imgEl(it.image, 'cover', ctx); img.className = 'sr-thumb'; row.appendChild(img); }
            var b = css(h('div'), { minWidth: '0' });
            b.appendChild(css(h('div', 'sr-clamp1', it.title), { fontWeight: '700' }));
            var m = meta(it);
            if (m) b.appendChild(css(h('div', 'sr-clamp1', m), { fontSize: '.65em', opacity: '.8' }));
            row.appendChild(b);
            wrap.appendChild(row);
          });
        }
      }
      render();
      return {
        dataChanged: function () { var its = items(); if (JSON.stringify(its) + layout !== lastKey) render(); return false; },
        setActive: function (on) { active = on; },
        destroy: function () { clearTimeout(timer); }
      };
    };
  }
  W.mosque_announcements = listingWidget('announcements', 'Announcements');
  W.programs = listingWidget('programs', 'Upcoming Programs');
  W.events = listingWidget('events', 'Upcoming Events');
  W.services = listingWidget('services', 'Our Services');

  W.ticker = function (box, props, ctx) {
    var wrap = h('div', 'sr-ticker');
    var track = h('div', 'sr-ticker-track');
    css(track, baseText(props, 24));
    var text = interpolate(str(props, 'text', 'Add your ticker text in the properties panel'), ctx);
    track.appendChild(h('span', '', text));
    track.appendChild(h('span', '', text));
    wrap.appendChild(track);
    box.appendChild(wrap);
    var speed = Math.max(5, Math.abs(num(props, 'speed', 80)));
    function start() {
      var half = track.scrollWidth / 2;
      if (!half) return;
      // Repeat the text until one copy is wider than the box: seamless loop.
      while (track.firstChild.offsetWidth < wrap.clientWidth && track.children.length < 40) {
        track.firstChild.textContent += '     ' + text;
        track.lastChild.textContent = track.firstChild.textContent;
      }
      half = track.scrollWidth / 2;
      track.style.animation = 'sr-marquee ' + (half / speed).toFixed(2) + 's linear infinite';
      track.style.animationDirection = str(props, 'direction', 'left') === 'right' ? 'reverse' : 'normal';
    }
    return { refit: start };
  };

  W.text_carousel = function (box, props, ctx) {
    var slides = (Array.isArray(props.slides) ? props.slides : []).map(function (s) { return s && typeof s === 'object' ? String(s.text || '') : String(s || ''); }).filter(Boolean);
    if (!slides.length) { box.appendChild(placeholder('Text carousel')); return {}; }
    var layers = [h('div', 'sr-layer'), h('div', 'sr-layer sr-hide')];
    var made = layers.map(function (l) {
      var f = h('div', 'sr-fit');
      f.style.justifyContent = alignFlex(str(props, 'align', 'center'));
      var t = h('div', 'sr-fit-inner sr-pre');
      css(t, baseText(props, 26));
      t.style.textAlign = str(props, 'align', 'center');
      f.appendChild(t);
      l.appendChild(f);
      box.appendChild(l);
      return { f: f, t: t };
    });
    var idx = 0, front = 0, timer = null, active = true;
    var transition = str(props, 'transition', 'fade');
    made[0].t.textContent = interpolate(slides[0], ctx);
    function fitBoth() { made.forEach(function (m) { fitInto(m.f, m.t, 'down'); }); }
    function next() {
      if (!active) return;
      var n = idx + 1;
      if (n >= slides.length) { if (!bool(props, 'loop', true)) return; n = 0; }
      var back = 1 - front;
      made[back].t.textContent = interpolate(slides[n], ctx);
      fitInto(made[back].f, made[back].t, 'down');
      if (transition === 'none') layers[back].style.transition = layers[front].style.transition = 'none';
      layers[back].className = 'sr-layer';
      layers[front].className = 'sr-layer sr-hide';
      front = back;
      idx = n;
      timer = setTimeout(next, Math.max(1000, num(props, 'interval_ms', 5000)));
    }
    if (bool(props, 'autoplay', true) && slides.length > 1) timer = setTimeout(next, Math.max(1000, num(props, 'interval_ms', 5000)));
    return { refit: fitBoth, setActive: function (on) { active = on; if (on && !timer && slides.length > 1) timer = setTimeout(next, num(props, 'interval_ms', 5000)); }, destroy: function () { clearTimeout(timer); } };
  };

  /* -------------------------------------------------------------- stage */

  function mergedProps(widget, designDefaults) {
    var dd = (designDefaults && designDefaults[widget.type] && designDefaults[widget.type][widget.design_key || 'default']) || {};
    var out = {};
    var k;
    for (k in dd) out[k] = dd[k];
    var p = widget.properties || {};
    for (k in p) out[k] = p[k];
    out.__design = widget.design_key || 'default';
    return out;
  }

  function scheduleAllows(props, now) {
    var days = props.schedule_days;
    if (Array.isArray(days) && days.length && days.map(Number).indexOf(now.getDay()) < 0) return false;
    var s = props.schedule_start, e = props.schedule_end;
    if (s || e) {
      var cur = pad2(now.getHours()) + ':' + pad2(now.getMinutes());
      if (s && e && s > e) return cur >= s || cur < e; // overnight window
      if (s && cur < s) return false;
      if (e && cur >= e) return false;
    }
    return true;
  }

  /**
   * new SR.Stage(hostElement, {mode, resolveMedia, now, onError})
   *   mode: 'player' (rotation + schedules), 'preview' (same as player) or
   *         'editor' (everything visible, nothing rotates)
   * stage.setData({configuration, designDefaults, venue, settings})
   * stage.ready()  -> Promise resolved when visible media is decoded
   */
  function Stage(host, opts) {
    injectStyles();
    opts = opts || {};
    this.host = host;
    this.mode = opts.mode || 'player';
    this.onError = opts.onError || function (e) { if (global.console) console.warn('[signage]', e); };
    this.ctx = {
      mode: this.mode,
      venue: null,
      resolveMedia: opts.resolveMedia || function (u) { return u; },
      now: opts.now || function () { return new Date(); }
    };
    this.designDefaults = {};
    this.settings = {};
    this.cfg = null;
    this.widgets = {}; // id -> record
    this.zones = {};   // area key -> {ids, index, timer}
    host.classList.add('sr-host');
    this.canvas = h('div', 'sr-canvas');
    this.bgLayer = h('div', 'sr-bg');
    this.areaLayer = h('div');
    this.widgetLayer = h('div');
    this.overlay = h('div');
    css(this.overlay, { position: 'absolute', top: '0', left: '0', right: '0', bottom: '0', pointerEvents: 'none' });
    this.canvas.appendChild(this.bgLayer);
    this.canvas.appendChild(this.areaLayer);
    this.canvas.appendChild(this.widgetLayer);
    this.canvas.appendChild(this.overlay);
    host.appendChild(this.canvas);
    var self = this;
    this._onResize = function () { self.layout(); };
    if (global.ResizeObserver) { this._ro = new ResizeObserver(this._onResize); this._ro.observe(host); }
    global.addEventListener('resize', this._onResize);
    this._startClock();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { self.refitAll(); });
  }

  Stage.prototype._startClock = function () {
    var self = this;
    function loop() {
      var now = self.ctx.now();
      try { self._tick(now); } catch (e) { self.onError(e); }
      self._clock = setTimeout(loop, 1000 - (Date.now() % 1000) + 5);
    }
    this._clock = setTimeout(loop, 1000 - (Date.now() % 1000) + 5);
  };

  Stage.prototype._tick = function (now) {
    var refit = [];
    for (var id in this.widgets) {
      var r = this.widgets[id];
      if (r.api.tick && r.api.tick(now) && r.api.fit) refit.push(r);
    }
    refit.forEach(function (r) { fitInto(r.api.fitOuter, r.api.fitEl, r.api.fit); });
    if (this.mode !== 'editor' && now.getSeconds() % 15 === 0) this._applySchedules(now);
  };

  Stage.prototype.layout = function () {
    if (!this.cfg) return;
    var W0 = this.cfg.canvas.width, H0 = this.cfg.canvas.height;
    var hw = this.host.clientWidth, hh = this.host.clientHeight;
    if (!hw || !hh) return;
    var s = Math.min(hw / W0, hh / H0);
    this.scale = s;
    css(this.canvas, {
      width: W0 + 'px', height: H0 + 'px',
      transform: 'translate(' + ((hw - W0 * s) / 2).toFixed(2) + 'px,' + ((hh - H0 * s) / 2).toFixed(2) + 'px) scale(' + s.toFixed(5) + ')'
    });
  };

  Stage.prototype.areaRect = function (area) {
    var g = this.cfg.grid, cw = this.cfg.canvas.width, ch = this.cfg.canvas.height;
    if (!area) return { left: 0, top: 0, width: cw, height: ch };
    var uw = cw / g.cols, uh = ch / g.rows;
    return { left: area.x * uw, top: area.y * uh, width: area.w * uw, height: area.h * uh };
  };

  Stage.prototype.areaByKey = function (key) {
    var a = (this.cfg && this.cfg.grid && this.cfg.grid.areas) || [];
    for (var i = 0; i < a.length; i++) if (a[i].key === key) return a[i];
    return null;
  };

  /** Pixel box of a widget in canvas coordinates (same maths as the Flutter CanvasView). */
  Stage.prototype.widgetRect = function (w) {
    var r = this.areaRect(this.areaByKey(w.area_key));
    var inset = Math.min(this.cfg.grid_border_width || 0, Math.min(r.width, r.height) * 0.4);
    var aw = Math.max(0, r.width - inset * 2), ah = Math.max(0, r.height - inset * 2);
    return {
      left: r.left + inset + (w.x || 0) / 100 * aw,
      top: r.top + inset + (w.y || 0) / 100 * ah,
      width: (w.w === undefined ? 100 : w.w) / 100 * aw,
      height: (w.h === undefined ? 100 : w.h) / 100 * ah,
      area: { left: r.left + inset, top: r.top + inset, width: aw, height: ah }
    };
  };

  Stage.prototype._renderBackground = function () {
    var bg = this.cfg.background || {};
    var key = JSON.stringify(bg);
    if (key === this._bgKey) return;
    this._bgKey = key;
    this.bgLayer.innerHTML = '';
    this.canvas.style.background = bg.type === 'color' || !bg.type ? color(bg.color, '#0B1B2B') : '#000';
    var url = bg.image_url || bg.media_url;
    if ((bg.type === 'image' || bg.type === 'video') && url) {
      var m;
      if (bg.type === 'video') {
        m = h('video');
        m.muted = true; m.loop = true; m.autoplay = true; m.playsInline = true; m.setAttribute('playsinline', '');
        m.src = this.ctx.resolveMedia(url);
        var p = m.play(); if (p && p.catch) p.catch(function () {});
      } else {
        m = h('img');
        m.src = this.ctx.resolveMedia(url);
        m.alt = '';
      }
      m.style.objectFit = fitCss(bg.fit);
      m.style.opacity = String(bg.opacity === undefined ? 1 : bg.opacity);
      this.bgLayer.appendChild(m);
    }
  };

  Stage.prototype._renderAreas = function () {
    var cfg = this.cfg;
    var key = JSON.stringify([cfg.grid, cfg.grid_border_width, cfg.grid_border_color, cfg.canvas]);
    if (key === this._areaKey) return;
    this._areaKey = key;
    this.areaLayer.innerHTML = '';
    var bw = cfg.grid_border_width || 0, bc = color(cfg.grid_border_color, '#FFFFFF');
    var self = this;
    (cfg.grid.areas || []).forEach(function (a) {
      var r = self.areaRect(a);
      var pos = { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' };
      if (a.background_color) self.areaLayer.appendChild(css(h('div', 'sr-area-bg'), Object.assign({ background: color(a.background_color, 'transparent') }, pos)));
      if (bw > 0) self.areaLayer.appendChild(css(h('div', 'sr-area-border'), Object.assign({ border: bw + 'px solid ' + bc, boxSizing: 'border-box' }, pos)));
    });
  };

  Stage.prototype._buildWidget = function (w) {
    var props = mergedProps(w, this.designDefaults);
    var el = h('div', 'sr-w');
    el.dataset.id = w.id;
    el.dataset.anim = str(props, 'animation', 'fade');
    el.style.setProperty('--sr-t', (this.settings.transition_ms === undefined ? 600 : this.settings.transition_ms) + 'ms');
    var boxEl = h('div', 'sr-box');
    var bgc = color(props.background_color, 'transparent');
    var radius = num(props, 'border_radius', 0), bwid = num(props, 'border_width', 0);
    var mg = num(props, 'margin', 0) + 'px';
    css(boxEl, {
      top: mg, left: mg, right: mg, bottom: mg,
      padding: num(props, 'padding', 0) + 'px',
      background: bgc,
      borderRadius: radius + 'px',
      border: bwid > 0 ? bwid + 'px solid ' + color(props.border_color, '#000000') : 'none',
      opacity: String(Math.max(0, Math.min(1, num(props, 'opacity', 1))))
    });
    var content = h('div', 'sr-content');
    boxEl.appendChild(content);
    el.appendChild(boxEl);
    var api;
    try {
      var factory = W[w.type];
      api = factory ? factory(content, props, this.ctx, w.design_key || 'default') || {} : (content.appendChild(placeholder('Unknown widget: ' + w.type)), {});
      // Information widgets grow to fill their zone on large screens unless
      // the widget turns auto_fit off (then they only shrink, as before).
      if (api.fit === 'down' && AUTO_FIT_TYPES[w.type] && props.auto_fit !== false && props.auto_fit !== 'false') api.fit = 'contain';
    } catch (e) {
      this.onError(e);
      content.innerHTML = '';
      content.appendChild(placeholder(this.mode === 'editor' ? 'Could not render ' + w.type : ''));
      api = {};
    }
    return { w: w, el: el, api: api, props: props, json: JSON.stringify(w) };
  };

  Stage.prototype._place = function (rec) {
    var r = this.widgetRect(rec.w);
    css(rec.el, { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px', zIndex: String(rec.w.z_index || 1) });
  };

  Stage.prototype._refit = function (rec) {
    var a = rec.api;
    try {
      if (a.fit && a.fitEl) fitInto(a.fitOuter, a.fitEl, a.fit);
      if (a.refit) a.refit();
    } catch (e) { this.onError(e); }
  };

  Stage.prototype.refitAll = function () {
    for (var id in this.widgets) this._refit(this.widgets[id]);
  };

  /** Update geometry only (editor drag/resize) without rebuilding content. */
  Stage.prototype.moveWidget = function (w, refit) {
    var rec = this.widgets[w.id];
    if (!rec) return;
    rec.w = w;
    rec.json = JSON.stringify(w);
    this._place(rec);
    if (refit) this._refit(rec);
  };

  Stage.prototype.setData = function (data) {
    var cfg = data.configuration || this.cfg;
    if (!cfg) return;
    cfg.canvas = cfg.canvas || { width: 1920, height: 1080 };
    cfg.grid = cfg.grid || { cols: 12, rows: 12, areas: [] };
    if (!cfg.grid.areas || !cfg.grid.areas.length) cfg.grid.areas = [{ key: 'main', label: 'Main', x: 0, y: 0, w: cfg.grid.cols, h: cfg.grid.rows }];
    var venueChanged = data.venue !== undefined && JSON.stringify(data.venue) !== this._venueKey;
    var ddChanged = data.designDefaults !== undefined && JSON.stringify(data.designDefaults) !== this._ddKey;
    var settingsChanged = data.settings !== undefined && JSON.stringify(data.settings) !== this._setKey;
    if (data.venue !== undefined) { this.ctx.venue = data.venue; this._venueKey = JSON.stringify(data.venue); }
    if (data.designDefaults !== undefined) { this.designDefaults = data.designDefaults || {}; this._ddKey = JSON.stringify(data.designDefaults); }
    if (data.settings !== undefined) { this.settings = data.settings || {}; this._setKey = JSON.stringify(data.settings); }
    var geometryChanged = !this.cfg || JSON.stringify([this.cfg.canvas, this.cfg.grid, this.cfg.grid_border_width]) !== JSON.stringify([cfg.canvas, cfg.grid, cfg.grid_border_width]);
    this.cfg = cfg;
    this.layout();
    this._renderBackground();
    this._renderAreas();

    var keep = {};
    var self = this;
    var fresh = [];
    (cfg.widgets || []).forEach(function (w) {
      if (!w || !w.id) return;
      keep[w.id] = true;
      var old = self.widgets[w.id];
      var json = JSON.stringify(w);
      // Dynamic (mosque data) widgets with a "rendering" dependency on venue
      // data are rebuilt only when their own config changes; data changes go
      // through dataChanged() so lists don't flicker.
      if (old && old.json === json && !ddChanged && !settingsChanged) {
        if (geometryChanged) { self._place(old); fresh.push(old); }
        if (venueChanged && old.api.dataChanged && old.api.dataChanged() && old.api.fit) fresh.push(old);
        if (venueChanged && !old.api.dataChanged && (w.type === 'mosque_logo')) {
          self._replace(old, w); fresh.push(self.widgets[w.id]);
        }
        return;
      }
      if (old) { self._replace(old, w); fresh.push(self.widgets[w.id]); return; }
      var rec = self._buildWidget(w);
      self.widgets[w.id] = rec;
      self._place(rec);
      self.widgetLayer.appendChild(rec.el);
      fresh.push(rec);
    });
    Object.keys(this.widgets).forEach(function (id) {
      if (!keep[id]) { self._destroy(self.widgets[id]); delete self.widgets[id]; }
    });
    // Layout must exist before measuring: refit on the next frame.
    var raf = global.requestAnimationFrame || function (f) { return setTimeout(f, 16); };
    raf(function () { fresh.forEach(function (r) { self._refit(r); }); });
    this._buildZones();
    this._applySchedules(this.ctx.now());
  };

  Stage.prototype._replace = function (old, w) {
    var rec = this._buildWidget(w);
    this._place(rec);
    if (old.el.classList.contains('sr-off')) rec.el.classList.add('sr-off');
    if (old.el.classList.contains('sr-hidden')) rec.el.classList.add('sr-hidden');
    this.widgetLayer.insertBefore(rec.el, old.el);
    this._destroy(old);
    this.widgets[w.id] = rec;
  };

  Stage.prototype._destroy = function (rec) {
    try { if (rec.api.destroy) rec.api.destroy(); } catch (e) { this.onError(e); }
    if (rec.el.parentNode) rec.el.parentNode.removeChild(rec.el);
  };

  /** Timed widgets (properties.duration_seconds > 0) in the same area take turns. */
  Stage.prototype._buildZones = function () {
    var self = this;
    Object.keys(this.zones).forEach(function (k) { clearTimeout(self.zones[k].timer); });
    var prevActive = {};
    Object.keys(this.zones).forEach(function (k) { prevActive[k] = self.zones[k].current; });
    this.zones = {};
    if (this.mode === 'editor') return;
    (this.cfg.widgets || []).forEach(function (w) {
      var rec = self.widgets[w.id];
      if (!rec || num(rec.props, 'duration_seconds', 0) <= 0 || w.visible === false) return;
      var key = w.area_key || '_';
      (self.zones[key] = self.zones[key] || { ids: [], index: -1, timer: null, current: prevActive[key] }).ids.push(w.id);
    });
    Object.keys(this.zones).forEach(function (k) {
      var z = self.zones[k];
      z.ids.forEach(function (id) { self.widgets[id].el.classList.add('sr-off'); });
      var start = z.current && z.ids.indexOf(z.current) >= 0 ? z.ids.indexOf(z.current) : 0;
      self._showZoneItem(k, start, true);
    });
  };

  Stage.prototype._eligible = function (rec, now) {
    return rec.w.visible !== false && scheduleAllows(rec.props, now);
  };

  Stage.prototype._showZoneItem = function (key, startIndex, immediate) {
    var z = this.zones[key];
    if (!z) return;
    var now = this.ctx.now();
    var n = z.ids.length, pick = -1;
    for (var i = 0; i < n; i++) {
      var idx = (startIndex + i) % n;
      if (this._eligible(this.widgets[z.ids[idx]], now)) { pick = idx; break; }
    }
    var self = this;
    clearTimeout(z.timer);
    if (pick < 0) {
      z.ids.forEach(function (id) { self.widgets[id].el.classList.add('sr-off'); });
      z.current = null;
      z.timer = setTimeout(function () { self._showZoneItem(key, 0); }, 15000);
      return;
    }
    var id = z.ids[pick], rec = this.widgets[id];
    if (z.current !== id) {
      var prev = z.current && this.widgets[z.current];
      var reveal = function () {
        if (self.zones[key] !== z) return;
        rec.el.classList.remove('sr-off');
        if (rec.api.setActive) rec.api.setActive(true);
        if (prev && prev !== rec) {
          prev.el.classList.add('sr-off');
          if (prev.api.setActive) setTimeout(function () { prev.api.setActive(false); }, self.settings.transition_ms || 600);
        }
      };
      // Make sure the incoming item is painted before it fades in.
      Promise.resolve(immediate ? null : rec.api.ready).then(reveal, reveal);
      z.current = id;
    }
    z.index = pick;
    if (n > 1) z.timer = setTimeout(function () { self._showZoneItem(key, pick + 1); }, Math.max(2, num(rec.props, 'duration_seconds', 10)) * 1000);
  };

  Stage.prototype._applySchedules = function (now) {
    if (this.mode === 'editor') {
      for (var i in this.widgets) this.widgets[i].el.classList.toggle('sr-hidden', false);
      return;
    }
    var inZone = {};
    for (var k in this.zones) this.zones[k].ids.forEach(function (id) { inZone[id] = true; });
    for (var id in this.widgets) {
      if (inZone[id]) continue;
      var rec = this.widgets[id];
      var on = this._eligible(rec, now);
      rec.el.classList.toggle('sr-off', !on);
      if (rec.api.setActive && rec._on !== on) rec.api.setActive(on);
      rec._on = on;
    }
    // A zone whose current item fell out of its schedule moves on now.
    for (var key in this.zones) {
      var z = this.zones[key];
      if (z.current && !this._eligible(this.widgets[z.current], now)) this._showZoneItem(key, z.index + 1);
      if (!z.current) this._showZoneItem(key, 0);
    }
  };

  /** Resolves when images/videos of the widgets currently on screen are ready (max 15 s). */
  Stage.prototype.ready = function () {
    var ps = [];
    for (var id in this.widgets) if (this.widgets[id].api.ready) ps.push(this.widgets[id].api.ready);
    var all = Promise.all(ps.map(function (p) { return Promise.resolve(p).catch(function () {}); }));
    return Promise.race([all, new Promise(function (r) { setTimeout(r, 15000); })]);
  };

  Stage.prototype.destroy = function () {
    clearTimeout(this._clock);
    var self = this;
    Object.keys(this.zones).forEach(function (k) { clearTimeout(self.zones[k].timer); });
    Object.keys(this.widgets).forEach(function (id) { self._destroy(self.widgets[id]); });
    this.widgets = {};
    if (this._ro) this._ro.disconnect();
    global.removeEventListener('resize', this._onResize);
    if (this.canvas.parentNode) this.canvas.parentNode.removeChild(this.canvas);
  };

  SR.Stage = Stage;
  SR.mergedProps = mergedProps;
  SR.sanitizeHtml = sanitizeHtml;
  SR.fmtTime = fmtTime;
  SR.nextPrayerEvent = nextPrayerEvent;
  SR.widgetTypes = Object.keys(W);
  SR.version = '1.0.0';
  global.SignageRenderer = SR;
})(typeof window !== 'undefined' ? window : this);
