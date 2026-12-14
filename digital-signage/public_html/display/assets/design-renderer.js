/*
 * The Hashir design renderer (design format version 2).
 *
 * One renderer for the web designer, template previews and the TV player, so
 * a design looks the same everywhere. A design is a free-positioned canvas
 * (see display_api/lib/designs.php for the document format).
 *
 *   var stage = new DesignRenderer.Stage(host, {mode: 'player'|'preview'|'editor'|'static',
 *                                               fit: 'contain'|'none', resolveMedia: fn, now: Date});
 *   stage.setData({document: doc, venue: venueBundle});
 *   stage.ready().then(...);
 *
 * Text can contain live fields such as {{mosque.name}}, {{prayer.fajr}},
 * {{next.countdown}} (see DesignRenderer.FIELDS). Written in ES5 without
 * newer CSS (no grid, flex gap or inset) so 2017+ Smart TV browsers run it.
 */
(function (root) {
  'use strict';

  var PRAYERS = ['fajr', 'sunrise', 'dhuhr', 'asr', 'maghrib', 'isha'];
  var LABELS = { fajr: 'Fajr', sunrise: 'Sunrise', dhuhr: 'Dhuhr', asr: 'Asr', maghrib: 'Maghrib', isha: 'Isha', jumuah: "Jumu'ah" };
  var ARABIC = { fajr: 'الفجر', sunrise: 'الشروق', dhuhr: 'الظهر', asr: 'العصر', maghrib: 'المغرب', isha: 'العشاء', jumuah: 'الجمعة' };
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var HIJRI_MONTHS = ['Muharram', 'Safar', "Rabi' al-Awwal", "Rabi' al-Thani", 'Jumada al-Ula', 'Jumada al-Akhirah', 'Rajab', "Sha'ban", 'Ramadan', 'Shawwal', "Dhu al-Qi'dah", 'Dhu al-Hijjah'];

  var FONT_STACKS = {
    'Poppins': "'Poppins', 'Inter', Arial, sans-serif",
    'Inter': "'Inter', Arial, sans-serif",
    'Montserrat': "'Montserrat', Arial, sans-serif",
    'Raleway': "'Raleway', Arial, sans-serif",
    'Roboto': "'Roboto', Arial, sans-serif",
    'Oswald': "'Oswald', 'Arial Narrow', sans-serif",
    'Bebas Neue': "'Bebas Neue', 'Oswald', sans-serif",
    'Playfair Display': "'Playfair Display', Georgia, serif",
    'Cinzel': "'Cinzel', Georgia, serif",
    'Lora': "'Lora', Georgia, serif",
    'Merriweather': "'Merriweather', Georgia, serif",
    'Great Vibes': "'Great Vibes', cursive",
    'Amiri': "'Amiri', 'Times New Roman', serif",
    'Reem Kufi': "'Reem Kufi', 'Cairo', sans-serif",
    'Cairo': "'Cairo', Arial, sans-serif"
  };
  var FONTS = Object.keys(FONT_STACKS);

  /* ------------------------------------------------------------- helpers */

  function h(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined && text !== null) e.textContent = String(text);
    return e;
  }
  function svgEl(tag) { return document.createElementNS('http://www.w3.org/2000/svg', tag); }
  function pad2(n) { return (n < 10 ? '0' : '') + n; }
  function num(v, d) { var n = parseFloat(v); return isFinite(n) ? n : d; }
  function str(v, d) { return typeof v === 'string' ? v : (v === undefined || v === null ? d : String(v)); }
  function px(v) { return Math.round(v * 100) / 100 + 'px'; }
  function fontStack(f) { return FONT_STACKS[f] || (f ? "'" + String(f).replace(/['";]/g, '') + "', 'Poppins', sans-serif" : FONT_STACKS.Poppins); }
  function isBlank(v) { return !v || /^0{1,2}:0{2}(:0{2})?$/.test(String(v).trim()); }
  function safeColor(c, d) { return typeof c === 'string' && c && !/url\(|expression|;|javascript:/i.test(c) ? c : d; }
  function dateKey(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }
  function parseDate(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{1,2}):(\d{2}))?/.exec(s || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3], m[4] ? +m[4] : 0, m[5] ? +m[5] : 0) : null;
  }
  function atTime(day, hhmm) {
    var m = /^(\d{1,2}):(\d{2})/.exec(hhmm || '');
    return m ? new Date(day.getFullYear(), day.getMonth(), day.getDate(), +m[1], +m[2], 0, 0) : null;
  }
  function addDays(d, n) { return new Date(d.getFullYear(), d.getMonth(), d.getDate() + n); }
  function fmtTime(hhmm, format) {
    var m = /^(\d{1,2}):(\d{2})/.exec(hhmm || '');
    if (!m) return hhmm || '';
    var hh = +m[1], mm = m[2];
    if (format === '24') return pad2(hh) + ':' + mm;
    var h12 = hh % 12 === 0 ? 12 : hh % 12;
    return format === '12' ? h12 + ':' + mm : h12 + ':' + mm + ' ' + (hh < 12 ? 'AM' : 'PM');
  }
  function fmtClock(d, format, seconds) {
    var t = fmtTime(pad2(d.getHours()) + ':' + pad2(d.getMinutes()), format);
    if (!seconds) return t;
    return t.replace(/^(\d{1,2}:\d{2})/, '$1:' + pad2(d.getSeconds()));
  }
  function fmtDuration(ms, style) {
    if (ms < 0) ms = 0;
    var s = Math.floor(ms / 1000), hh = Math.floor(s / 3600), mm = Math.floor((s % 3600) / 60), ss = s % 60;
    if (style === 'in') {
      if (s < 60) return 'now';
      return 'in ' + (hh ? hh + ' h ' : '') + mm + ' min';
    }
    if (style === 'hm') return (hh ? hh + 'h ' : '') + mm + 'm';
    return (hh ? hh + ':' + pad2(mm) : mm) + ':' + pad2(ss);
  }
  function shortDate(d) { return d.getDate() + ' ' + MONTHS[d.getMonth()].substr(0, 3) + ' ' + d.getFullYear(); }

  /* --------------------------------------------------------------- hijri */
  // Arithmetic (tabular) Islamic calendar, the same in the app; mosques can
  // shift it with settings.hijri_adjust (days). A date stored in the prayer
  // timetable for that day always wins.

  function gToJd(y, m, d) {
    if (m < 3) { y -= 1; m += 12; }
    var a = Math.floor(y / 100), b = 2 - a + Math.floor(a / 4);
    return Math.floor(365.25 * (y + 4716)) + Math.floor(30.6001 * (m + 1)) + d + b - 1524;
  }
  function hToJd(y, m, d) {
    return d + Math.ceil(29.5 * (m - 1)) + (y - 1) * 354 + Math.floor((3 + 11 * y) / 30) + 1948439;
  }
  function hijriOf(date, adjust) {
    var jd = gToJd(date.getFullYear(), date.getMonth() + 1, date.getDate()) + (adjust || 0);
    var y = Math.floor((30 * (jd - 1948440) + 10646) / 10631);
    var m = Math.min(12, Math.ceil((jd - 29 - hToJd(y, 1, 1)) / 29.5) + 1);
    if (m < 1) m = 1;
    var d = jd - hToJd(y, m, 1) + 1;
    return { y: y, m: m, d: d };
  }

  // Umm al-Qura (the calendar most mosques follow) when the browser has it.
  var umq = null;
  function umalqura(date) {
    if (umq === false) return null;
    try {
      if (!umq) {
        umq = new Intl.DateTimeFormat('en-u-ca-islamic-umalqura-nu-latn', { day: 'numeric', month: 'numeric', year: 'numeric' });
        if (!umq.formatToParts || umq.resolvedOptions().calendar !== 'islamic-umalqura') { umq = false; return null; }
      }
      var o = {};
      umq.formatToParts(date).forEach(function (part) { o[part.type] = part.value; });
      var y = parseInt(o.year, 10), m = parseInt(o.month, 10), d = parseInt(o.day, 10);
      return y && m && d ? { y: y, m: m, d: d } : null;
    } catch (e) { umq = false; return null; }
  }

  /* -------------------------------------------------------- data context */

  function Ctx(venue, settings) {
    this.venue = venue || {};
    this.settings = settings || {};
    this.timeFormat = this.settings.time_format || '12ampm';
    this._cache = {};
  }
  Ctx.prototype.profile = function () { return this.venue.profile || {}; };
  Ctx.prototype.prayerDay = function (date) {
    var days = this.venue.prayer_days || [];
    var key = dateKey(date);
    for (var i = 0; i < days.length; i++) if (days[i].date === key && days[i].available !== false) return days[i];
    return null;
  };
  /** Latest known day on or before date (keeps showing times while offline past the window). */
  Ctx.prototype.prayerDayOrLatest = function (date) {
    var exact = this.prayerDay(date);
    if (exact) return exact;
    var days = (this.venue.prayer_days || []).filter(function (d) { return d.available !== false && d.prayer_times; });
    var key = dateKey(date), best = null;
    for (var i = 0; i < days.length; i++) if (days[i].date <= key) best = days[i];
    return best || days[0] || null;
  };
  Ctx.prototype.jummahSlots = function (date) {
    var slots = this.venue.jummah || [];
    var friday = addDays(date, (5 - date.getDay() + 7) % 7), fk = dateKey(friday);
    return slots.filter(function (s) {
      if (isBlank(s.azan_time)) return false;
      return !s.from_date || !s.to_date || (s.from_date <= fk && s.to_date >= fk);
    });
  };
  /** Prayers of a day: [{key, label, arabic, azan, iqama, khutbah}] with Jumu'ah on Fridays. */
  Ctx.prototype.dayPrayers = function (date) {
    var ck = 'dp' + dateKey(date);
    if (this._cache[ck]) return this._cache[ck];
    var pd = this.prayerDayOrLatest(date);
    var times = (pd && pd.prayer_times) || {};
    var friday = date.getDay() === 5;
    var slots = friday ? this.jummahSlots(date) : [];
    var out = [];
    for (var i = 0; i < PRAYERS.length; i++) {
      var k = PRAYERS[i], t = times[k] || {};
      var p = { key: k, label: LABELS[k], arabic: ARABIC[k], azan: isBlank(t.azan) ? null : t.azan, iqama: isBlank(t.iqama) ? null : t.iqama, khutbah: null };
      if (k === 'dhuhr' && friday) {
        p.label = LABELS.jumuah;
        p.arabic = ARABIC.jumuah;
        p.jumuah = true;
        if (slots.length) {
          p.khutbah = slots[0].azan_time;
          if (!isBlank(slots[0].iqama_time)) p.iqama = slots[0].iqama_time;
        }
      }
      out.push(p);
    }
    this._cache[ck] = out;
    return out;
  };
  Ctx.prototype.prayer = function (date, key) {
    var list = this.dayPrayers(date);
    for (var i = 0; i < list.length; i++) if (list[i].key === key) return list[i];
    return null;
  };
  /** Next adhan after now (sunrise excluded): {p, at, day}. */
  Ctx.prototype.next = function (now) {
    for (var off = 0; off < 3; off++) {
      var day = addDays(now, off), list = this.dayPrayers(day);
      for (var i = 0; i < list.length; i++) {
        var p = list[i];
        if (p.key === 'sunrise' || !p.azan) continue;
        var at = atTime(day, p.azan);
        if (at > now) return { p: p, at: at, day: day };
      }
    }
    return null;
  };
  /** Next iqamah after now: {p, at}. */
  Ctx.prototype.nextIqamah = function (now) {
    for (var off = 0; off < 3; off++) {
      var day = addDays(now, off), list = this.dayPrayers(day);
      for (var i = 0; i < list.length; i++) {
        var p = list[i];
        if (p.key === 'sunrise') continue;
        var at = atTime(day, p.iqama || p.azan);
        if (at && at > now) return { p: p, at: at, day: day };
      }
    }
    return null;
  };
  /** Prayer whose time has started and the next one hasn't. */
  Ctx.prototype.current = function (now) {
    var list = this.dayPrayers(now), cur = null;
    for (var i = 0; i < list.length; i++) {
      var p = list[i];
      if (p.key === 'sunrise' || !p.azan) continue;
      if (atTime(now, p.azan) <= now) cur = p;
    }
    return cur;
  };
  Ctx.prototype.hijri = function (date) {
    var adj = parseInt(this.settings.hijri_adjust, 10) || 0;
    var ck = 'hj' + dateKey(date) + adj;
    if (!this._cache[ck]) this._cache[ck] = umalqura(adj ? addDays(date, adj) : date) || hijriOf(date, adj);
    return this._cache[ck];
  };
  Ctx.prototype.hijriText = function (date) {
    var pd = this.prayerDay(date);
    if (pd && pd.islamic_date && /[A-Za-z]/.test(pd.islamic_date)) return pd.islamic_date;
    var hd = this.hijri(date);
    return hd.d + ' ' + HIJRI_MONTHS[hd.m - 1] + ' ' + hd.y;
  };
  /** First day of the next (or current) Ramadan. */
  Ctx.prototype.ramadanStart = function (now) {
    var fixed = parseDate(this.settings.ramadan_start);
    if (fixed && addDays(fixed, 30) > now) return fixed;
    var ck = 'rs' + dateKey(now);
    if (this._cache[ck]) return this._cache[ck];
    var hd = this.hijri(now);
    var start = null;
    if (hd.m === 9) start = addDays(now, -(hd.d - 1));
    else {
      for (var i = 1; i < 400; i++) {
        var d = addDays(now, i), x = this.hijri(d);
        if (x.m === 9 && x.d === 1) { start = d; break; }
      }
    }
    this._cache[ck] = start;
    return start;
  };

  /* ---------------------------------------------------------- live fields */

  function feedItems(ctx, source) {
    var v = ctx.venue || {};
    return ({ announcements: v.announcements, events: v.events, programs: v.programs, services: v.services })[source] || [];
  }
  function itemMeta(it) {
    var bits = [];
    var d = parseDate(it.start_date);
    if (d) bits.push(DAYS[d.getDay()].substr(0, 3) + ' ' + d.getDate() + ' ' + MONTHS[d.getMonth()].substr(0, 3));
    else if (it.day) bits.push(it.day);
    if (it.time) bits.push(it.time);
    if (it.location) bits.push(it.location);
    if (!bits.length && it.date) { var a = parseDate(it.date); if (a) bits.push(a.getDate() + ' ' + MONTHS[a.getMonth()] + ' ' + a.getFullYear()); }
    if (!bits.length && it.category) bits.push(it.category);
    return bits.join(' · ');
  }

  /**
   * Value of one live field. Modifiers after "|": 24 / 12 / 12ampm (time
   * format), upper, lower.
   */
  function field(key, ctx, now) {
    var parts = key.split('|'), base = parts[0], fmt = ctx.timeFormat, upper = false, lower = false;
    for (var i = 1; i < parts.length; i++) {
      if (parts[i] === '24' || parts[i] === '12' || parts[i] === '12ampm') fmt = parts[i];
      else if (parts[i] === 'upper') upper = true;
      else if (parts[i] === 'lower') lower = true;
    }
    var v = rawField(base, ctx, now, fmt);
    if (v === null || v === undefined) v = '';
    v = String(v);
    return upper ? v.toUpperCase() : lower ? v.toLowerCase() : v;
  }

  function rawField(key, ctx, now, fmt) {
    var pr = ctx.profile(), m, p, n;
    switch (key) {
      case 'mosque.name': return pr.venue_title || '';
      case 'mosque.aka': return pr.venue_aka || '';
      case 'mosque.street': return pr.street_address || '';
      case 'mosque.city': return pr.city || '';
      case 'mosque.state': return pr.state || '';
      case 'mosque.country': return pr.country || '';
      case 'mosque.postal': return pr.postal_code || '';
      case 'mosque.address': return [pr.street_address, pr.city, pr.state].filter(Boolean).join(', ');
      case 'mosque.full_address': return [pr.street_address, pr.city, pr.state, pr.postal_code, pr.country].filter(Boolean).join(', ');
      case 'mosque.phone': return pr.phone_number || '';
      case 'mosque.email': return pr.email_address || '';
      case 'mosque.website': return String(pr.website_link || '').replace(/^https?:\/\//, '').replace(/\/$/, '');
      case 'mosque.about': return pr.about_details || '';
      case 'time': return fmtClock(now, fmt, false);
      case 'time.seconds': return fmtClock(now, fmt, true);
      case 'time.ampm': return now.getHours() < 12 ? 'AM' : 'PM';
      case 'date': return DAYS[now.getDay()] + ', ' + now.getDate() + ' ' + MONTHS[now.getMonth()] + ' ' + now.getFullYear();
      case 'date.long': return now.getDate() + ' ' + MONTHS[now.getMonth()] + ' ' + now.getFullYear();
      case 'date.short': return shortDate(now);
      case 'date.numeric': return pad2(now.getDate()) + '/' + pad2(now.getMonth() + 1) + '/' + now.getFullYear();
      case 'weekday': return DAYS[now.getDay()];
      case 'day': return String(now.getDate());
      case 'month': return MONTHS[now.getMonth()];
      case 'year': return String(now.getFullYear());
      case 'hijri': return ctx.hijriText(now);
      case 'hijri.day': return String(ctx.hijri(now).d);
      case 'hijri.month': return HIJRI_MONTHS[ctx.hijri(now).m - 1];
      case 'hijri.year': return String(ctx.hijri(now).y);
      case 'next.name': n = ctx.next(now); return n ? n.p.label : '';
      case 'next.arabic': n = ctx.next(now); return n ? n.p.arabic : '';
      case 'next.time': n = ctx.next(now); return n ? fmtTime(n.p.azan, fmt) : '';
      case 'next.iqamah': n = ctx.next(now); return n && n.p.iqama ? fmtTime(n.p.iqama, fmt) : '';
      case 'next.detail':
        n = ctx.next(now);
        if (!n) return '';
        if (n.p.khutbah) return 'Khutbah · ' + fmtTime(n.p.khutbah, fmt);
        return n.p.iqama ? 'Iqamah · ' + fmtTime(n.p.iqama, fmt) : 'Adhan · ' + fmtTime(n.p.azan, fmt);
      case 'next.countdown': n = ctx.next(now); return n ? fmtDuration(n.at - now) : '';
      case 'next.in': n = ctx.next(now); return n ? fmtDuration(n.at - now, 'in') : '';
      case 'next.hm': n = ctx.next(now); return n ? fmtDuration(n.at - now, 'hm') : '';
      case 'iqamah.name': n = ctx.nextIqamah(now); return n ? n.p.label : '';
      case 'iqamah.time': n = ctx.nextIqamah(now); return n ? fmtTime(n.p.iqama || n.p.azan, fmt) : '';
      case 'iqamah.countdown': n = ctx.nextIqamah(now); return n ? fmtDuration(n.at - now) : '';
      case 'iqamah.in': n = ctx.nextIqamah(now); return n ? fmtDuration(n.at - now, 'in') : '';
      case 'sehri': p = ctx.prayer(now, 'fajr'); return p && p.azan ? fmtTime(p.azan, fmt) : '';
      case 'iftar': p = ctx.prayer(now, 'maghrib'); return p && p.azan ? fmtTime(p.azan, fmt) : '';
      case 'sehri.tomorrow': p = ctx.prayer(addDays(now, 1), 'fajr'); return p && p.azan ? fmtTime(p.azan, fmt) : '';
      case 'iftar.countdown':
      case 'iftar.in':
      case 'sehri.countdown': {
        var k = key.indexOf('iftar') === 0 ? 'maghrib' : 'fajr';
        for (var off = 0; off < 2; off++) {
          var dd = addDays(now, off), pp = ctx.prayer(dd, k), at = pp && atTime(dd, pp.azan);
          if (at && at > now) return fmtDuration(at - now, key === 'iftar.in' ? 'in' : null);
        }
        return '';
      }
      case 'ramadan.days_left': {
        var rs = ctx.ramadanStart(now);
        if (!rs) return '';
        var diff = Math.ceil((rs - new Date(now.getFullYear(), now.getMonth(), now.getDate())) / 86400000);
        return String(Math.max(0, diff));
      }
      case 'ramadan.countdown': {
        var start = ctx.ramadanStart(now), hd = ctx.hijri(now);
        if (hd.m === 9) return 'Day ' + hd.d + ' of Ramadan';
        if (!start) return '';
        var left = Math.ceil((start - new Date(now.getFullYear(), now.getMonth(), now.getDate())) / 86400000);
        return left <= 0 ? 'Ramadan Mubarak' : left === 1 ? '1 day' : left + ' days';
      }
      case 'ramadan.day': { var x = ctx.hijri(now); return x.m === 9 ? String(x.d) : ''; }
      case 'ramadan.start': { var s0 = ctx.ramadanStart(now); return s0 ? DAYS[s0.getDay()] + ', ' + s0.getDate() + ' ' + MONTHS[s0.getMonth()] + ' ' + s0.getFullYear() : ''; }
      case 'ramadan.year': { var y0 = ctx.ramadanStart(now); return y0 ? String(ctx.hijri(y0).y) : ''; }
    }
    if ((m = /^prayer\.(fajr|sunrise|dhuhr|asr|maghrib|isha)(?:\.(adhan|azan|iqamah|name|arabic))?$/.exec(key))) {
      p = ctx.prayer(now, m[1]);
      if (!p) return '';
      if (m[2] === 'name') return p.label;
      if (m[2] === 'arabic') return p.arabic;
      if (m[2] === 'iqamah') return p.iqama ? fmtTime(p.iqama, fmt) : '';
      return p.azan ? fmtTime(p.azan, fmt) : '';
    }
    if ((m = /^jummah(?:\.(\d))?\.(khutbah|salah|imam|place)$/.exec(key))) {
      var slot = ctx.jummahSlots(now)[(m[1] ? +m[1] : 1) - 1];
      if (!slot) return '';
      if (m[2] === 'khutbah') return fmtTime(slot.azan_time, fmt);
      if (m[2] === 'salah') return isBlank(slot.iqama_time) ? '' : fmtTime(slot.iqama_time, fmt);
      if (m[2] === 'imam') return slot.imam_name || '';
      return slot.place || '';
    }
    if (key === 'jummah.count') return String(ctx.jummahSlots(now).length);
    if ((m = /^(announcement|event|program|service)\.(\d+)\.(title|description|text|date|meta|time|location|day)$/.exec(key))) {
      var it = feedItems(ctx, m[1] + 's')[+m[2] - 1];
      if (!it) return '';
      if (m[3] === 'text') return it.description || '';
      if (m[3] === 'meta') return itemMeta(it);
      if (m[3] === 'date') { var dt = parseDate(it.start_date || it.date); return dt ? shortDate(dt) : ''; }
      return it[m[3]] || '';
    }
    if ((m = /^(countdown|days):(\d{4}-\d{2}-\d{2}(?:[T ]\d{1,2}:\d{2})?)$/.exec(key))) {
      var target = parseDate(m[2]);
      if (!target) return '';
      var ms = target - now;
      if (m[1] === 'days') return String(Math.max(0, Math.ceil(ms / 86400000)));
      if (ms <= 0) return '0:00';
      return ms >= 86400000 ? Math.floor(ms / 86400000) + (ms >= 172800000 ? ' days' : ' day') : fmtDuration(ms);
    }
    return null;
  }

  var TOKEN = /\{\{\s*([A-Za-z0-9_.:|\- ]+?)\s*\}\}/g;
  function resolveText(text, ctx, now) {
    return String(text === undefined || text === null ? '' : text).replace(TOKEN, function (all, key) {
      var v = field(key.replace(/\s+/g, ''), ctx, now);
      return v === null ? all : v;
    });
  }
  function hasTokens(text) { return typeof text === 'string' && text.indexOf('{{') >= 0; }

  /** Live fields offered in the designer ("Insert field"). */
  var FIELDS = [
    { group: 'Mosque', items: [['mosque.name', 'Mosque name'], ['mosque.aka', 'Also known as'], ['mosque.address', 'Address'], ['mosque.full_address', 'Full address'], ['mosque.city', 'City'], ['mosque.phone', 'Phone'], ['mosque.email', 'Email'], ['mosque.website', 'Website'], ['mosque.about', 'About']] },
    { group: 'Date & time', items: [['time', 'Time'], ['time.seconds', 'Time with seconds'], ['date', 'Date (Friday, 11 December 2026)'], ['date.short', 'Date (11 Dec 2026)'], ['date.numeric', 'Date (11/12/2026)'], ['weekday', 'Day of week'], ['hijri', 'Hijri date'], ['hijri.month', 'Hijri month'], ['year', 'Year']] },
    { group: 'Next prayer', items: [['next.name', 'Next prayer name'], ['next.arabic', 'Next prayer (Arabic)'], ['next.time', 'Next adhan time'], ['next.iqamah', 'Next iqamah time'], ['next.detail', 'Khutbah / iqamah line'], ['next.countdown', 'Countdown (4:29:24)'], ['next.in', 'Countdown (in 4 h 29 min)'], ['iqamah.name', 'Next iqamah prayer'], ['iqamah.countdown', 'Iqamah countdown']] },
    { group: 'Prayer times', items: [['prayer.fajr', 'Fajr adhan'], ['prayer.fajr.iqamah', 'Fajr iqamah'], ['prayer.sunrise', 'Sunrise'], ['prayer.dhuhr', 'Dhuhr adhan'], ['prayer.dhuhr.iqamah', 'Dhuhr iqamah'], ['prayer.asr', 'Asr adhan'], ['prayer.asr.iqamah', 'Asr iqamah'], ['prayer.maghrib', 'Maghrib adhan'], ['prayer.maghrib.iqamah', 'Maghrib iqamah'], ['prayer.isha', 'Isha adhan'], ['prayer.isha.iqamah', 'Isha iqamah']] },
    { group: "Jumu'ah", items: [['jummah.1.khutbah', '1st khutbah'], ['jummah.1.salah', '1st salah'], ['jummah.1.imam', '1st khateeb'], ['jummah.2.khutbah', '2nd khutbah'], ['jummah.2.salah', '2nd salah'], ['jummah.2.imam', '2nd khateeb']] },
    { group: 'Ramadan', items: [['sehri', 'Sehri ends (Fajr)'], ['iftar', 'Iftar (Maghrib)'], ['iftar.countdown', 'Time to iftar'], ['ramadan.countdown', 'Ramadan countdown'], ['ramadan.days_left', 'Days to Ramadan'], ['ramadan.day', 'Day of Ramadan'], ['ramadan.start', 'Ramadan start date']] },
    { group: 'Latest items', items: [['announcement.1.title', 'Announcement 1 title'], ['announcement.1.text', 'Announcement 1 text'], ['event.1.title', 'Next event title'], ['event.1.meta', 'Next event date & place'], ['program.1.title', 'Program 1 title'], ['service.1.title', 'Service 1 title']] }
  ];

  /* --------------------------------------------------------------- styles */

  var STYLE_ID = 'dr-styles';
  function injectStyles() {
    if (document.getElementById(STYLE_ID)) return;
    var s = document.createElement('style');
    s.id = STYLE_ID;
    s.textContent = [
      '.dr-root{position:absolute;left:0;top:0;width:100%;height:100%;overflow:hidden}',
      '.dr-root.dr-natural{position:relative}',
      '.dr-canvas{position:absolute;left:0;top:0;overflow:hidden;transform-origin:0 0;-webkit-transform-origin:0 0;background:#015957}',
      '.dr-bg,.dr-bg>*{position:absolute;left:0;top:0;width:100%;height:100%}',
      '.dr-bg img,.dr-bg video{-o-object-fit:cover;object-fit:cover}',
      '.dr-el{position:absolute;box-sizing:border-box}',
      '.dr-el>.dr-c{position:absolute;left:0;top:0;width:100%;height:100%;box-sizing:border-box;overflow:hidden}',
      '.dr-el>.dr-c.dr-visible{overflow:visible}',
      '.dr-text{display:-webkit-box;display:flex;-webkit-box-orient:vertical;flex-direction:column}',
      '.dr-text>div{white-space:pre-wrap;word-wrap:break-word;overflow-wrap:break-word}',
      '.dr-img{position:absolute;left:0;top:0;width:100%;height:100%;display:block}',
      '.dr-ph{position:absolute;left:0;top:0;width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.08);border:2px dashed rgba(255,255,255,.35);box-sizing:border-box;color:rgba(255,255,255,.7);font:600 22px Poppins,sans-serif;text-align:center}',
      '.dr-row{display:-webkit-box;display:flex;-webkit-box-align:center;align-items:center;box-sizing:border-box}',
      '.dr-col{display:-webkit-box;display:flex;-webkit-box-orient:vertical;flex-direction:column;box-sizing:border-box}',
      '.dr-grow{-webkit-box-flex:1;flex:1 1 0;min-width:0;min-height:0}',
      '.dr-nowrap{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
      '.dr-feed-item{position:absolute;left:0;top:0;width:100%;height:100%;transition:opacity .6s ease}',
      '.dr-ticker{white-space:nowrap;position:absolute;top:50%;left:0;-webkit-transform:translateY(-50%);transform:translateY(-50%)}',
      '@keyframes dr-scroll{from{transform:translateX(0)}to{transform:translateX(-50%)}}',
      '@-webkit-keyframes dr-scroll{from{-webkit-transform:translateX(0)}to{-webkit-transform:translateX(-50%)}}',
      '.dr-anim-fade{animation:dr-fade .9s ease both}',
      '.dr-anim-rise{animation:dr-rise .9s cubic-bezier(.2,.7,.2,1) both}',
      '.dr-anim-zoom{animation:dr-zoom .9s cubic-bezier(.2,.7,.2,1) both}',
      '.dr-anim-slide{animation:dr-slide .9s cubic-bezier(.2,.7,.2,1) both}',
      '@keyframes dr-fade{from{opacity:0}to{opacity:1}}',
      '@keyframes dr-rise{from{opacity:0;transform:translateY(40px)}to{opacity:1;transform:none}}',
      '@keyframes dr-zoom{from{opacity:0;transform:scale(.85)}to{opacity:1;transform:none}}',
      '@keyframes dr-slide{from{opacity:0;transform:translateX(-60px)}to{opacity:1;transform:none}}',
      '.dr-pulse{animation:dr-pulse 2s ease-in-out infinite}',
      '@keyframes dr-pulse{0%,100%{opacity:1}50%{opacity:.55}}'
    ].join('\n');
    var head = document.head || document.getElementsByTagName('head')[0];
    head.insertBefore(s, head.firstChild);
  }

  function shadowCss(v) {
    return ({ soft: '0 8px 24px rgba(0,0,0,.18)', medium: '0 14px 40px rgba(0,0,0,.28)', strong: '0 24px 60px rgba(0,0,0,.45)', glow: '0 0 40px rgba(255,255,255,.35)' })[v] || 'none';
  }
  function fillCss(p, fallback) {
    var g = p.gradient;
    if (g && g.from && g.to) {
      if (g.type === 'radial') return 'radial-gradient(circle at ' + num(g.x, 50) + '% ' + num(g.y, 40) + '%, ' + safeColor(g.from, '#000') + ', ' + safeColor(g.to, '#000') + ')';
      return 'linear-gradient(' + num(g.angle, 180) + 'deg, ' + safeColor(g.from, '#000') + ', ' + safeColor(g.to, '#000') + ')';
    }
    return safeColor(p.fill, fallback);
  }
  function textEffect(e, p) {
    var c = safeColor(p.effect_color, 'rgba(0,0,0,.45)'), s = num(p.effect_size, 1);
    e.style.textShadow = '';
    e.style.webkitTextStroke = '';
    switch (p.effect) {
      case 'shadow': e.style.textShadow = '0 ' + px(4 * s) + ' ' + px(10 * s) + ' ' + c; break;
      case 'lift': e.style.textShadow = '0 ' + px(8 * s) + ' ' + px(28 * s) + ' rgba(0,0,0,.35)'; break;
      case 'glow': e.style.textShadow = '0 0 ' + px(18 * s) + ' ' + c + ', 0 0 ' + px(36 * s) + ' ' + c; break;
      case 'neon': e.style.textShadow = '0 0 ' + px(4 * s) + ' #fff, 0 0 ' + px(12 * s) + ' ' + c + ', 0 0 ' + px(28 * s) + ' ' + c + ', 0 0 ' + px(48 * s) + ' ' + c; break;
      case 'outline': e.style.webkitTextStroke = px(2 * s) + ' ' + c; break;
      case 'hollow': e.style.webkitTextStroke = px(2 * s) + ' ' + safeColor(p.color, '#fff'); e.style.color = 'transparent'; break;
    }
  }
  function applyFont(e, p, defSize) {
    e.style.fontFamily = fontStack(p.font_family);
    e.style.fontSize = px(num(p.font_size, defSize));
    e.style.fontWeight = String(p.font_weight || 400);
    e.style.fontStyle = p.italic ? 'italic' : 'normal';
    e.style.color = safeColor(p.color, '#ffffff');
    e.style.lineHeight = String(num(p.line_height, 1.25));
    e.style.letterSpacing = px(num(p.letter_spacing, 0));
    e.style.textTransform = p.uppercase ? 'uppercase' : 'none';
    e.style.textDecoration = p.underline ? 'underline' : (p.strike ? 'line-through' : 'none');
  }

  /* ------------------------------------------------------------- elements */
  // Each builder returns {node, update(now)?, dynamic: bool, ready: Promise?, destroy()?}

  var BUILD = {};

  BUILD.text = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c dr-text');
    var inner = h('div');
    inner.setAttribute('dir', 'auto');
    box.appendChild(inner);
    var pad = num(p.padding, 0);
    box.style.padding = px(pad);
    box.style.background = p.bg_color ? safeColor(p.bg_color, 'transparent') : 'transparent';
    box.style.borderRadius = px(num(p.radius, 0));
    box.style.webkitBoxPack = box.style.justifyContent = ({ top: 'flex-start', bottom: 'flex-end' })[p.valign] || 'center';
    applyFont(inner, p, 48);
    inner.style.textAlign = p.align || 'left';
    textEffect(inner, p);
    var dynamic = hasTokens(p.text), last = null, baseSize = num(p.font_size, 48);
    // Live text (mosque name, address...) has an unknown length: always shrink it to fit its box.
    var autoShrink = p.shrink || (dynamic && p.shrink !== false);
    function fit() {
      if (!autoShrink) return;
      var size = baseSize;
      inner.style.fontSize = px(size);
      var maxH = el.h - pad * 2, maxW = el.w - pad * 2;
      for (var i = 0; i < 40 && size > 8 && (inner.scrollHeight > maxH + 1 || inner.scrollWidth > maxW + 1); i++) {
        size = size * 0.93;
        inner.style.fontSize = px(size);
      }
    }
    function update(now) {
      var t = resolveText(p.text, stage.ctx, now);
      if (t === last) return;
      last = t;
      inner.textContent = t;
      if (autoShrink) fit();
    }
    update(stage.now());
    return { node: box, dynamic: dynamic, update: update, refit: function () { last = null; update(stage.now()); } };
  };

  BUILD.shape = function (el) {
    var p = el.props, kind = p.shape || 'rect';
    var box = h('div', 'dr-c');
    if (kind === 'line') {
      var line = h('div');
      var t = num(p.stroke_width, 4);
      line.style.cssText = 'position:absolute;left:0;width:100%;top:50%;margin-top:' + px(-t / 2) + ';height:' + px(t) + ';border-radius:' + px(t / 2);
      line.style.background = fillCss(p, '#ffffff');
      if (p.dashed) { line.style.background = 'transparent'; line.style.borderTop = px(t) + ' dashed ' + safeColor(p.fill, '#fff'); line.style.height = '0'; }
      box.appendChild(line);
      box.className += ' dr-visible';
      return { node: box };
    }
    box.style.background = fillCss(p, '#ffffff');
    box.style.boxShadow = shadowCss(p.shadow);
    if (num(p.border_width, 0) > 0) box.style.border = px(num(p.border_width, 0)) + ' ' + (p.border_style || 'solid') + ' ' + safeColor(p.border_color, '#ffffff');
    if (kind === 'ellipse') box.style.borderRadius = '50%';
    else box.style.borderRadius = px(num(p.radius, 0));
    if (kind === 'triangle') box.style.webkitClipPath = box.style.clipPath = 'polygon(50% 0, 100% 100%, 0 100%)';
    if (kind === 'diamond') box.style.webkitClipPath = box.style.clipPath = 'polygon(50% 0, 100% 50%, 50% 100%, 0 50%)';
    if (kind === 'arch') box.style.borderRadius = px(el.w / 2) + ' ' + px(el.w / 2) + ' ' + px(num(p.radius, 0)) + ' ' + px(num(p.radius, 0));
    if (p.shadow && p.shadow !== 'none') box.className += ' dr-visible';
    return { node: box };
  };

  function mediaSrc(p, stage) {
    var src = p.src;
    var pr = stage.ctx.profile();
    if (p.bind === 'mosque.logo') src = pr.profile_image_url || '';
    else if (p.bind === 'mosque.cover') src = pr.cover_image_url || '';
    return src ? stage.media(src) : '';
  }
  function loadPromise(img) {
    return new Promise(function (res) {
      if (img.complete && img.naturalWidth) return res();
      var done = function () { res(); };
      img.addEventListener('load', done);
      img.addEventListener('error', done);
      setTimeout(done, 6000);
    });
  }

  BUILD.image = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c');
    box.style.borderRadius = p.shape === 'circle' ? '50%' : px(num(p.radius, 0));
    if (num(p.border_width, 0) > 0) box.style.border = px(num(p.border_width, 0)) + ' solid ' + safeColor(p.border_color, '#ffffff');
    box.style.boxShadow = shadowCss(p.shadow);
    box.style.background = p.bg_color ? safeColor(p.bg_color, 'transparent') : 'transparent';
    var src = mediaSrc(p, stage), ready = null;
    if (src) {
      var img = h('img', 'dr-img');
      img.alt = '';
      img.setAttribute('draggable', 'false');
      var fit = p.fit === 'contain' ? 'contain' : p.fit === 'fill' ? 'fill' : 'cover';
      img.style.objectFit = fit;
      var fx = num(p.focus_x, 50), fy = num(p.focus_y, 50), zoom = Math.max(1, num(p.zoom, 1));
      img.style.objectPosition = fx + '% ' + fy + '%';
      var tf = [];
      if (zoom !== 1) tf.push('scale(' + zoom + ')');
      if (p.flip_h) tf.push('scaleX(-1)');
      if (p.flip_v) tf.push('scaleY(-1)');
      if (tf.length) { img.style.transform = tf.join(' '); img.style.transformOrigin = fx + '% ' + fy + '%'; }
      var filters = { grayscale: 'grayscale(1)', sepia: 'sepia(.7)', darken: 'brightness(.6)', lighten: 'brightness(1.2)', blur: 'blur(6px)', vivid: 'saturate(1.5) contrast(1.05)' };
      if (filters[p.filter]) img.style.filter = filters[p.filter];
      img.addEventListener('error', function () { img.style.visibility = 'hidden'; });
      img.src = src;
      box.appendChild(img);
      ready = loadPromise(img);
    } else if (stage.mode === 'editor' || stage.mode === 'static') {
      box.appendChild(h('div', 'dr-ph', p.bind === 'mosque.logo' ? 'Mosque logo' : 'Image'));
    }
    if (p.overlay) {
      var ov = h('div');
      ov.style.cssText = 'position:absolute;left:0;top:0;width:100%;height:100%';
      ov.style.background = safeColor(p.overlay, 'transparent');
      box.appendChild(ov);
    }
    return { node: box, ready: ready };
  };

  BUILD.video = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c');
    box.style.borderRadius = px(num(p.radius, 0));
    box.style.background = '#000';
    var src = p.src ? stage.media(p.src) : '';
    if (p.poster) {
      // The poster stays underneath, so there is never a black frame while the video loads.
      box.style.backgroundImage = 'url("' + String(stage.media(p.poster)).replace(/"/g, '%22') + '")';
      box.style.backgroundSize = p.fit === 'contain' ? 'contain' : 'cover';
      box.style.backgroundPosition = 'center';
      box.style.backgroundRepeat = 'no-repeat';
    }
    if (!src) {
      if (stage.mode === 'editor' || (stage.mode !== 'player' && !p.poster)) box.appendChild(h('div', 'dr-ph', 'Video'));
      return { node: box };
    }
    var v = h('video', 'dr-img');
    v.muted = true;
    v.setAttribute('muted', '');
    v.setAttribute('playsinline', '');
    v.setAttribute('webkit-playsinline', '');
    v.loop = p.loop !== false;
    v.style.objectFit = p.fit === 'contain' ? 'contain' : 'cover';
    if (p.poster) v.poster = stage.media(p.poster);
    var live = stage.mode === 'player' || stage.mode === 'preview';
    v.preload = live ? 'auto' : 'metadata';
    if (live) {
      v.autoplay = true;
      v.setAttribute('autoplay', '');
      // Some TV browsers ignore `loop`: restart by hand so the video never stops.
      v.addEventListener('ended', function () { try { v.currentTime = 0; v.play(); } catch (e) { /* ignore */ } });
    }
    v.src = src;
    box.appendChild(v);
    var ready = new Promise(function (res) {
      var done = function () { res(); };
      v.addEventListener('loadeddata', done);
      v.addEventListener('error', done);
      setTimeout(done, 5000);
    });
    if (live) {
      ready.then(function () { var pr = v.play(); if (pr && pr.catch) pr.catch(function () {}); });
    }
    return { node: box, ready: ready, destroy: function () { try { v.pause(); v.removeAttribute('src'); v.load(); } catch (e) { /* ignore */ } } };
  };

  function iconShape(name) {
    var art = root.DesignArt || {}, icons = root.DesignIcons || {};
    if (art[name]) return art[name];
    if (icons[name]) return { vb: '0 0 24 24', d: icons[name] };
    return null;
  }

  BUILD.icon = function (el) {
    var p = el.props;
    var box = h('div', 'dr-c');
    var shape = iconShape(p.icon || 'star8');
    var bgShape = p.bg_shape || 'none';
    if (bgShape !== 'none') {
      box.style.background = fillCss({ fill: p.bg_color || 'rgba(255,255,255,.12)', gradient: p.bg_gradient }, 'transparent');
      box.style.borderRadius = bgShape === 'circle' ? '50%' : px(num(p.radius, 24));
      box.style.boxShadow = shadowCss(p.shadow);
    }
    if (!shape) return { node: box };
    var svg = svgEl('svg');
    svg.setAttribute('viewBox', shape.vb);
    svg.setAttribute('preserveAspectRatio', p.stretch ? 'none' : 'xMidYMid meet');
    var inset = bgShape !== 'none' ? num(p.padding, 22) : 0;
    svg.style.cssText = 'position:absolute;left:' + inset + '%;top:' + inset + '%;width:' + (100 - 2 * inset) + '%;height:' + (100 - 2 * inset) + '%;overflow:visible';
    var path = svgEl('path');
    path.setAttribute('d', shape.d);
    if (shape.rule) path.setAttribute('fill-rule', shape.rule);
    path.setAttribute('fill', safeColor(p.color, '#ffffff'));
    svg.appendChild(path);
    box.appendChild(svg);
    return { node: box };
  };

  BUILD.qr = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c');
    box.style.background = safeColor(p.bg_color, '#ffffff');
    box.style.borderRadius = px(num(p.radius, 0));
    var data = resolveText(p.data || '', stage.ctx, stage.now());
    if (!root.qrcode || !data) {
      if (stage.mode !== 'player') box.appendChild(h('div', 'dr-ph', 'QR code'));
      return { node: box };
    }
    try {
      var q = root.qrcode(0, 'M');
      q.addData(data);
      q.make();
      var n = q.getModuleCount(), margin = num(p.margin, 2), d = [];
      for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (q.isDark(r, c)) d.push('M' + (c + margin) + ' ' + (r + margin) + 'h1v1h-1z');
      var svg = svgEl('svg');
      svg.setAttribute('viewBox', '0 0 ' + (n + 2 * margin) + ' ' + (n + 2 * margin));
      svg.setAttribute('shape-rendering', 'crispEdges');
      svg.style.cssText = 'position:absolute;left:0;top:0;width:100%;height:100%';
      var path = svgEl('path');
      path.setAttribute('d', d.join(''));
      path.setAttribute('fill', safeColor(p.color, '#000000'));
      svg.appendChild(path);
      box.appendChild(svg);
    } catch (e) {
      box.appendChild(h('div', 'dr-ph', 'Text too long for a QR code'));
    }
    return { node: box };
  };

  /** Prayer list in rows (ADHAN / IQAMAH columns). */
  BUILD.prayer_table = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c dr-col');
    box.style.background = p.bg_color ? safeColor(p.bg_color, 'transparent') : 'transparent';
    box.style.borderRadius = px(num(p.radius, 0));
    var pad = num(p.padding, 0);
    box.style.padding = px(pad);
    var fmt = p.time_format || stage.ctx.timeFormat;
    var fs = num(p.font_size, 40), gap = num(p.row_gap, 10);
    var font = fontStack(p.font_family || 'Poppins');
    var showIq = p.show_iqamah !== false, showHeader = p.show_header !== false, showAr = p.show_arabic !== false;
    var colW = num(p.time_col_width, 26);
    var key = '';
    function cell(text, cls, styles) {
      var c = h('div', cls, text);
      for (var k in styles) if (styles.hasOwnProperty(k)) c.style[k] = styles[k];
      return c;
    }
    function render(now) {
      var list = stage.ctx.dayPrayers(now).filter(function (x) { return p.show_sunrise !== false || x.key !== 'sunrise'; });
      var nx = stage.ctx.next(now), cur = stage.ctx.current(now);
      var hl = p.highlight === 'none' ? null : p.highlight === 'current' ? (cur && cur.key) : (nx && dateKey(nx.day) === dateKey(now) ? nx.p.key : null);
      var k = JSON.stringify(list) + hl + dateKey(now);
      if (k === key) return;
      key = k;
      box.innerHTML = '';
      if (showHeader) {
        var hr = h('div', 'dr-row');
        hr.style.cssText += ';padding:0 ' + px(fs * 0.6) + ';margin-bottom:' + px(gap * 0.6) + ';font-family:' + font + ';font-size:' + px(fs * 0.42) + ';letter-spacing:' + px(fs * 0.06) + ';font-weight:500;color:' + safeColor(p.header_color, safeColor(p.muted_color, 'rgba(255,255,255,.6)'));
        hr.appendChild(h('div', 'dr-grow'));
        hr.appendChild(cell(p.label_adhan || 'ADHAN', '', { width: colW + '%', textAlign: 'right' }));
        if (showIq) hr.appendChild(cell(p.label_iqamah || 'IQAMAH', '', { width: colW + '%', textAlign: 'right' }));
        box.appendChild(hr);
      }
      for (var i = 0; i < list.length; i++) {
        var pr = list[i], on = pr.key === hl;
        var row = h('div', 'dr-row dr-grow');
        row.style.padding = '0 ' + px(fs * 0.6);
        row.style.marginTop = i ? px(gap) : '0';
        row.style.borderRadius = px(num(p.row_radius, 12));
        row.style.background = on ? safeColor(p.highlight_bg, '#E9B949') : safeColor(p.row_bg, 'rgba(255,255,255,.06)');
        row.style.fontFamily = font;
        var textC = on ? safeColor(p.highlight_color, '#0b2b2a') : safeColor(p.text_color, '#ffffff');
        var name = h('div', 'dr-grow dr-nowrap');
        var nm = h('span', '', pr.label);
        nm.style.cssText = 'font-weight:700;font-size:' + px(fs) + ';color:' + textC;
        name.appendChild(nm);
        if (showAr) {
          var ar = h('span', '', pr.arabic);
          ar.style.cssText = 'font-family:' + fontStack('Amiri') + ';font-size:' + px(fs * 0.72) + ';margin-left:' + px(fs * 0.35) + ';color:' + (on ? textC : safeColor(p.muted_color, 'rgba(255,255,255,.6)'));
          name.appendChild(ar);
        }
        row.appendChild(name);
        row.appendChild(cell(pr.azan ? fmtTime(pr.azan, fmt) : '—', 'dr-nowrap', { width: colW + '%', textAlign: 'right', fontWeight: '700', fontSize: px(fs), color: textC }));
        if (showIq) {
          row.appendChild(cell(pr.iqama ? fmtTime(pr.iqama, fmt) : (pr.key === 'sunrise' ? '' : '—'), 'dr-nowrap', {
            width: colW + '%', textAlign: 'right', fontWeight: '700', fontSize: px(fs * num(p.iqamah_size, 100) / 100),
            color: on ? textC : safeColor(p.iqamah_color, '#4fd1c5')
          }));
        }
        box.appendChild(row);
      }
    }
    render(stage.now());
    return { node: box, dynamic: true, update: render };
  };

  /** Prayer times as a row of cards. */
  BUILD.prayer_cards = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c dr-row');
    box.style.background = p.bg_color ? safeColor(p.bg_color, 'transparent') : 'transparent';
    box.style.borderRadius = px(num(p.radius, 0));
    box.style.padding = px(num(p.padding, 0));
    box.style.webkitBoxPack = box.style.justifyContent = 'center';
    var fmt = p.time_format || stage.ctx.timeFormat;
    var fs = num(p.font_size, 40), gap = num(p.gap, 12);
    var font = fontStack(p.font_family || 'Poppins');
    var key = '';
    function render(now) {
      var list = stage.ctx.dayPrayers(now).filter(function (x) { return p.show_sunrise !== false || x.key !== 'sunrise'; });
      var nx = stage.ctx.next(now), cur = stage.ctx.current(now);
      var hl = p.highlight === 'none' ? null : p.highlight === 'current' ? (cur && cur.key) : (nx && dateKey(nx.day) === dateKey(now) ? nx.p.key : null);
      var k = JSON.stringify(list) + hl + dateKey(now);
      if (k === key) return;
      key = k;
      box.innerHTML = '';
      // Keep the times inside their cards: shrink the type when the cards are narrow.
      var cw = (num(el.w, 1600) - 2 * num(p.padding, 0) - gap * (list.length - 1)) / Math.max(1, list.length);
      var longest = 0;
      for (var j = 0; j < list.length; j++) longest = Math.max(longest, (list[j].azan ? fmtTime(list[j].azan, fmt) : '').length);
      var f = Math.min(fs, cw * 0.88 / (Math.max(5, longest) * 0.6));
      for (var i = 0; i < list.length; i++) {
        var pr = list[i], on = pr.key === hl;
        var c = h('div', 'dr-col dr-grow');
        c.style.cssText += ';height:100%;-webkit-box-pack:center;justify-content:center;-webkit-box-align:center;align-items:center;text-align:center;font-family:' + font;
        c.style.marginLeft = i ? px(gap) : '0';
        c.style.borderRadius = px(num(p.card_radius, 14));
        c.style.background = on ? safeColor(p.highlight_bg, '#E9B949') : safeColor(p.card_bg, 'rgba(255,255,255,.07)');
        var col = on ? safeColor(p.highlight_color, '#0b2b2a') : safeColor(p.text_color, '#ffffff');
        var muted = on ? col : safeColor(p.muted_color, 'rgba(255,255,255,.6)');
        var n = h('div', 'dr-nowrap', pr.label);
        n.style.cssText = 'font-weight:600;font-size:' + px(f * 0.6) + ';line-height:1.2;color:' + col;
        c.appendChild(n);
        if (p.show_arabic !== false) {
          var a = h('div', '', pr.arabic);
          a.style.cssText = 'font-family:' + fontStack('Amiri') + ';font-size:' + px(f * 0.5) + ';line-height:1.1;color:' + muted;
          c.appendChild(a);
        }
        var t = h('div', 'dr-nowrap', pr.azan ? fmtTime(pr.azan, fmt) : '—');
        t.style.cssText = 'font-weight:700;font-size:' + px(f) + ';line-height:1.15;color:' + col;
        c.appendChild(t);
        if (p.show_iqamah !== false && pr.key !== 'sunrise') {
          var iq = h('div', 'dr-nowrap', pr.iqama ? (p.iqamah_prefix === undefined ? 'Iqamah ' : p.iqamah_prefix) + fmtTime(pr.iqama, fmt) : '');
          iq.style.cssText = 'font-weight:' + (num(p.iqamah_weight, 500)) + ';font-size:' + px(f * num(p.iqamah_size, 44) / 100) + ';line-height:1.2;color:' + (on ? col : safeColor(p.iqamah_color, muted));
          c.appendChild(iq);
        } else if (p.show_iqamah !== false) {
          var sp = h('div', '', ' ');
          sp.style.fontSize = px(f * num(p.iqamah_size, 44) / 100);
          c.appendChild(sp);
        }
        box.appendChild(c);
      }
    }
    render(stage.now());
    return { node: box, dynamic: true, update: render };
  };

  /**
   * Next prayer: name, adhan / iqamah times and two live countdowns
   * ("Adhan in" and "Iqamah in"). Every part can be shown or hidden.
   * Between the adhan and the iqamah of a prayer it stays on that prayer and
   * only the iqamah countdown runs.
   */
  BUILD.next_prayer = function (el, stage) {
    var p = el.props;
    var fmt = p.time_format || stage.ctx.timeFormat;
    var font = fontStack(p.font_family || 'Poppins');
    var col = safeColor(p.text_color, '#FFFFFF'), muted = safeColor(p.muted_color, 'rgba(255,255,255,0.62)');
    var accent = safeColor(p.accent_color, '#E9B949'), cdCol = safeColor(p.countdown_color, col);
    var align = p.align === 'left' ? 'flex-start' : p.align === 'right' ? 'flex-end' : 'center';
    var box = h('div', 'dr-c dr-col');
    box.style.cssText += ';-webkit-box-pack:center;justify-content:center;align-items:' + align + ';text-align:' + (p.align || 'center') + ';font-family:' + font;
    if (p.bg_color) { box.style.background = safeColor(p.bg_color, 'transparent'); box.style.borderRadius = px(num(p.radius, 0)); }
    var inner = h('div', 'dr-col');
    inner.style.cssText += ';align-items:' + align + ';max-width:100%';
    box.appendChild(inner);
    var k = 1; // shrink factor so everything fits the box
    function line(cls) { var d = h('div', cls || 'dr-nowrap'); inner.appendChild(d); return d; }
    var label = line(), name = line(), arabic = line(), times = line();
    var counters = h('div', p.countdown_layout === 'column' ? 'dr-col' : 'dr-row');
    counters.style.cssText += ';align-items:' + (p.countdown_layout === 'column' ? align : 'flex-start') + ';-webkit-box-pack:' + (p.align === 'left' ? 'start' : 'center') + ';justify-content:' + align;
    inner.appendChild(counters);
    function counter() {
      var c = h('div', 'dr-col'), cap = h('div', 'dr-nowrap'), val = h('div', 'dr-nowrap');
      c.style.alignItems = p.countdown_layout === 'column' ? align : 'center';
      c.appendChild(cap); c.appendChild(val); counters.appendChild(c);
      return { box: c, cap: cap, val: val };
    }
    var cAz = counter(), cIq = counter();
    function style() {
      var nameSize = num(p.font_size, 104) * k, cd = num(p.countdown_size, 76) * k, small = num(p.label_size, 32) * k, ts = num(p.times_size, 38) * k;
      label.style.cssText = 'font-size:' + px(small) + ';letter-spacing:' + px(small * 0.18) + ';color:' + muted + ';line-height:1.3;font-weight:500';
      name.style.cssText = 'font-size:' + px(nameSize) + ';font-weight:700;color:' + accent + ';line-height:1.12';
      arabic.style.cssText = 'font-family:' + fontStack('Amiri') + ';font-size:' + px(nameSize * 0.45) + ';color:' + muted + ';line-height:1.2';
      times.style.cssText = 'font-size:' + px(ts) + ';font-weight:500;color:' + col + ';line-height:1.35;margin-top:' + px(ts * 0.15);
      counters.style.marginTop = px(cd * 0.18);
      [cAz, cIq].forEach(function (c, i) {
        var row = p.countdown_layout !== 'column';
        c.box.style.margin = row ? '0 ' + px(cd * 0.35) : (i ? px(cd * 0.12) : '0') + ' 0 0 0';
        if (p.countdown_box !== false) {
          c.box.style.background = safeColor(p.countdown_bg, 'rgba(255,255,255,0.08)');
          c.box.style.borderRadius = px(cd * 0.25);
          c.box.style.padding = px(cd * 0.12) + ' ' + px(cd * 0.35);
        }
        c.cap.style.cssText = 'font-size:' + px(cd * 0.36) + ';font-weight:600;letter-spacing:' + px(cd * 0.03) + ';color:' + (i ? accent : muted) + ';line-height:1.3';
        c.val.style.cssText = 'font-size:' + px(cd) + ';font-weight:700;color:' + cdCol + ';line-height:1.1;font-variant-numeric:tabular-nums';
      });
      // Setting cssText cleared any "hidden" state: put it back.
      [label, name, arabic, times].forEach(function (n) { if (n._off) n.style.display = 'none'; });
    }
    function show(node, on) { node._off = !on; node.style.display = on ? '' : 'none'; }
    var cdStyle = p.countdown_format === 'in' ? 'in' : p.countdown_format === 'hm' ? 'hm' : null;
    function update(now) {
      var n = stage.ctx.nextIqamah(now);
      if (!n) {
        label.textContent = p.label == null ? 'NEXT PRAYER' : p.label;
        name.textContent = '—';
        show(arabic, false); show(times, false); show(cAz.box, false); show(cIq.box, false);
        return;
      }
      var pr = n.p;
      var azAt = pr.azan ? atTime(n.day, pr.azan) : null;
      var iqAt = pr.iqama ? atTime(n.day, pr.iqama) : null;
      show(label, p.show_label !== false);
      label.textContent = p.label == null ? 'NEXT PRAYER' : p.label;
      show(name, p.show_name !== false);
      name.textContent = pr.label;
      show(arabic, !!p.show_arabic);
      arabic.textContent = pr.arabic || '';
      var parts = [];
      if (pr.khutbah && p.show_khutbah !== false) parts.push((p.khutbah_text || 'Khutbah') + ' ' + fmtTime(pr.khutbah, fmt));
      if (pr.azan && p.show_azan_time !== false && !pr.khutbah) parts.push((p.azan_text || 'Adhan') + ' ' + fmtTime(pr.azan, fmt));
      if (pr.iqama && p.show_iqamah_time !== false) parts.push((p.iqamah_text || 'Iqamah') + ' ' + fmtTime(pr.iqama, fmt));
      times.textContent = parts.join('   ·   ');
      show(times, parts.length > 0);
      var azLeft = azAt && azAt > now;
      show(cAz.box, p.show_azan_countdown !== false && !!azLeft);
      if (azLeft) { cAz.cap.textContent = p.azan_label || ((pr.khutbah ? 'Khutbah' : 'Adhan') + (cdStyle === 'in' ? '' : ' in')); cAz.val.textContent = fmtDuration((pr.khutbah ? atTime(n.day, pr.khutbah) : azAt) - now, cdStyle); }
      var iqLeft = iqAt && iqAt > now;
      show(cIq.box, p.show_iqamah_countdown !== false && !!iqLeft);
      if (iqLeft) { cIq.cap.textContent = p.iqamah_label || (cdStyle === 'in' ? 'Iqamah' : 'Iqamah in'); cIq.val.textContent = fmtDuration(iqAt - now, cdStyle); }
    }
    function fit() {
      k = 1; style();
      if (!box.offsetWidth) return;
      var maxH = el.h, maxW = el.w;
      for (var i = 0; i < 30 && k > 0.2 && (inner.scrollHeight > maxH + 1 || inner.scrollWidth > maxW + 1); i++) { k *= 0.92; style(); }
    }
    style();
    update(stage.now());
    return { node: box, dynamic: true, update: update, refit: function () { update(stage.now()); fit(); } };
  };

  /** Jumu'ah khutbah / salah slots from the mosque's timetable. */
  BUILD.jummah = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c dr-col');
    var fmt = p.time_format || stage.ctx.timeFormat;
    var fs = num(p.font_size, 36), gap = num(p.gap, 14);
    var font = fontStack(p.font_family || 'Poppins');
    var key = '';
    function render(now) {
      var slots = stage.ctx.jummahSlots(now).slice(0, num(p.max_slots, 3));
      var k = JSON.stringify(slots);
      if (k === key) return;
      key = k;
      box.innerHTML = '';
      if (!slots.length) {
        var e = h('div', '', p.empty_text || "Jumu'ah times will appear here once they are added to your mosque profile.");
        e.style.cssText = 'font-family:' + font + ';font-size:' + px(fs * 0.6) + ';color:' + safeColor(p.muted_color, 'rgba(255,255,255,.6)');
        box.appendChild(e);
        return;
      }
      for (var i = 0; i < slots.length; i++) {
        var s = slots[i];
        var card = h('div', 'dr-row dr-grow');
        card.style.cssText += ';font-family:' + font + ';padding:0 ' + px(fs * 0.7) + ';border-radius:' + px(num(p.card_radius, 14)) + ';background:' + safeColor(p.card_bg, 'rgba(255,255,255,.07)');
        card.style.marginTop = i ? px(gap) : '0';
        if (p.show_number !== false && slots.length > 1) {
          var no = h('div', '', String(i + 1));
          no.style.cssText = 'font-weight:700;font-size:' + px(fs * 0.7) + ';color:' + safeColor(p.accent_color, '#E9B949') + ';width:' + px(fs * 1.3);
          card.appendChild(no);
        }
        var inner = h('div', 'dr-grow');
        var times = h('div', 'dr-row');
        [['KHUTBAH', s.azan_time, safeColor(p.text_color, '#fff')], ['SALAH', s.iqama_time, safeColor(p.accent_color, '#E9B949')]].forEach(function (pair, j) {
          if (isBlank(pair[1])) return;
          var col = h('div', 'dr-col');
          col.style.marginRight = px(fs * 1.4);
          var l = h('div', '', j === 0 ? (p.label_khutbah || pair[0]) : (p.label_salah || pair[0]));
          l.style.cssText = 'font-weight:600;font-size:' + px(fs * 0.42) + ';letter-spacing:' + px(fs * 0.06) + ';color:' + safeColor(p.muted_color, 'rgba(255,255,255,.6)');
          var t = h('div', 'dr-nowrap', fmtTime(pair[1], fmt));
          t.style.cssText = 'font-weight:700;font-size:' + px(fs) + ';line-height:1.15;color:' + pair[2];
          col.appendChild(l);
          col.appendChild(t);
          times.appendChild(col);
        });
        inner.appendChild(times);
        if (p.show_imam !== false && (s.imam_name || s.place)) {
          var im = h('div', 'dr-nowrap', [s.imam_name ? (p.label_imam || 'Khateeb') + ': ' + s.imam_name : '', s.place || ''].filter(Boolean).join(' · '));
          im.style.cssText = 'font-size:' + px(fs * 0.42) + ';margin-top:' + px(fs * 0.15) + ';color:' + safeColor(p.muted_color, 'rgba(255,255,255,.7)');
          inner.appendChild(im);
        }
        card.appendChild(inner);
        box.appendChild(card);
      }
    }
    render(stage.now());
    return { node: box, dynamic: true, update: render };
  };

  /** Announcements / events / programs / services (or your own items): one at a time, or a list. */
  BUILD.feed = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c dr-col');
    box.style.background = p.bg_color ? safeColor(p.bg_color, 'transparent') : 'transparent';
    box.style.borderRadius = px(num(p.radius, 0));
    var pad = num(p.padding, 0);
    box.style.padding = px(pad);
    var font = fontStack(p.font_family || 'Poppins');
    var ts = num(p.title_size, 34), its = num(p.item_title_size, 34), bs = num(p.body_size, 24);
    var header = null, counter = null;
    if (p.show_header !== false && (p.title || p.icon)) {
      header = h('div', 'dr-row');
      header.style.marginBottom = px(ts * 0.5);
      if (p.icon) {
        var shape = iconShape(p.icon);
        if (shape) {
          var svg = svgEl('svg');
          svg.setAttribute('viewBox', shape.vb);
          svg.style.cssText = 'width:' + px(ts) + ';height:' + px(ts) + ';margin-right:' + px(ts * 0.35) + ';flex:0 0 auto';
          var path = svgEl('path');
          path.setAttribute('d', shape.d);
          path.setAttribute('fill', safeColor(p.accent_color, '#E9B949'));
          svg.appendChild(path);
          header.appendChild(svg);
        }
      }
      var title = h('div', 'dr-grow dr-nowrap', p.title || '');
      title.style.cssText += ';font-family:' + font + ';font-weight:700;font-size:' + px(ts) + ';color:' + safeColor(p.title_color, '#ffffff');
      header.appendChild(title);
      if (p.show_counter !== false && p.layout !== 'list') {
        counter = h('div', '');
        counter.style.cssText = 'font-family:' + font + ';font-size:' + px(ts * 0.55) + ';font-weight:600;color:' + safeColor(p.muted_color, 'rgba(255,255,255,.6)');
        header.appendChild(counter);
      }
      box.appendChild(header);
    }
    var body = h('div', 'dr-grow');
    body.style.position = 'relative';
    box.appendChild(body);

    function items() {
      var list = p.source && p.source !== 'custom' ? feedItems(stage.ctx, p.source) : (p.items || []);
      return list.filter(function (x) { return x && (x.title || x.description); }).slice(0, num(p.max_items, 10));
    }
    function itemNode(it, compact) {
      var n = h('div', compact ? '' : 'dr-feed-item');
      n.style.fontFamily = font;
      var showImg = p.show_image && it.image && !compact;
      if (showImg) {
        var img = h('img', '');
        img.src = stage.media(it.image);
        img.alt = '';
        img.style.cssText = 'float:right;width:38%;height:100%;object-fit:cover;border-radius:' + px(num(p.image_radius, 14)) + ';margin-left:' + px(its * 0.6);
        img.addEventListener('error', function () { img.remove(); });
        n.appendChild(img);
      }
      var meta = itemMeta(it);
      if (meta && p.show_meta !== false) {
        var m = h('div', 'dr-nowrap', meta);
        m.style.cssText = 'font-weight:700;font-size:' + px(bs * 0.8) + ';color:' + safeColor(p.accent_color, '#E9B949') + ';margin-bottom:' + px(bs * 0.2);
        n.appendChild(m);
      }
      var t = h('div', '', it.title || '');
      t.style.cssText = 'font-weight:700;font-size:' + px(its) + ';line-height:1.2;color:' + safeColor(p.item_title_color, safeColor(p.title_color, '#ffffff'));
      t.setAttribute('dir', 'auto');
      n.appendChild(t);
      if (it.description && p.show_description !== false) {
        var d = h('div', '', it.description);
        d.setAttribute('dir', 'auto');
        d.style.cssText = 'font-size:' + px(bs) + ';line-height:1.4;margin-top:' + px(bs * 0.3) + ';color:' + safeColor(p.text_color, 'rgba(255,255,255,.85)') + ';overflow:hidden';
        if (compact) d.style.maxHeight = px(bs * 1.4 * num(p.list_lines, 2));
        n.appendChild(d);
      }
      return n;
    }
    var idx = 0, current = null, key = '', since = 0;
    function show(i, immediate) {
      var list = items();
      if (!list.length) return;
      idx = (i + list.length) % list.length;
      var node = itemNode(list[idx]);
      if (!immediate) node.style.opacity = '0';
      body.appendChild(node);
      var old = current;
      current = node;
      if (counter) counter.textContent = list.length > 1 ? (idx + 1) + ' / ' + list.length : '';
      if (!immediate) {
        requestAnimationFrame(function () { node.style.opacity = '1'; if (old) old.style.opacity = '0'; });
        setTimeout(function () { if (old && old.parentNode) old.parentNode.removeChild(old); }, 700);
      } else if (old && old.parentNode) old.parentNode.removeChild(old);
    }
    /** In a list, hide the rows that would be cut off at the bottom. */
    function trim() {
      if (p.layout !== 'list' || !body.parentNode) return;
      var bottom = body.getBoundingClientRect().bottom + 1;
      for (var c = body.firstChild; c; c = c.nextSibling) {
        c.style.visibility = '';
        if (c.getBoundingClientRect().bottom > bottom) c.style.visibility = 'hidden';
      }
    }
    function render(now) {
      var list = items();
      var k = JSON.stringify(list);
      trim();
      if (k !== key) {
        key = k;
        body.innerHTML = '';
        current = null;
        if (!list.length) {
          if (counter) counter.textContent = '';
          var e = h('div', '', p.empty_text || 'Nothing to show right now.');
          e.style.cssText = 'font-family:' + font + ';font-size:' + px(bs) + ';color:' + safeColor(p.muted_color, 'rgba(255,255,255,.6)');
          body.appendChild(e);
          return;
        }
        if (p.layout === 'list') {
          for (var i = 0; i < list.length; i++) {
            var row = itemNode(list[i], true);
            row.style.marginBottom = px(num(p.gap, 18));
            if (p.list_bar !== false) {
              row.style.borderLeft = px(Math.max(3, bs * 0.18)) + ' solid ' + safeColor(p.accent_color, '#E9B949');
              row.style.paddingLeft = px(bs * 0.6);
            }
            body.appendChild(row);
          }
          setTimeout(trim, 30);
          if (document.fonts && document.fonts.ready) document.fonts.ready.then(trim);
          return;
        }
        show(0, true);
        since = now.getTime();
        return;
      }
      if (p.layout !== 'list' && stage.live && list.length > 1 && now.getTime() - since >= num(p.interval_seconds, 8) * 1000) {
        since = now.getTime();
        show(idx + 1, false);
      }
    }
    render(stage.now());
    return { node: box, dynamic: true, update: render };
  };

  /** Scrolling ticker. */
  BUILD.ticker = function (el, stage) {
    var p = el.props;
    var box = h('div', 'dr-c');
    box.style.background = p.bg_color ? safeColor(p.bg_color, 'transparent') : 'transparent';
    box.style.borderRadius = px(num(p.radius, 0));
    var track = h('div', 'dr-ticker');
    applyFont(track, p, 34);
    box.appendChild(track);
    var last = null;
    function text(now) {
      var sep = p.separator === undefined ? '   ✦   ' : p.separator;
      if (p.source && p.source !== 'custom') {
        var t = feedItems(stage.ctx, p.source).map(function (x) { return x.title + (p.show_description && x.description ? ': ' + x.description : ''); });
        if (t.length) return t.join(sep) + sep;
      }
      return resolveText(p.text || '', stage.ctx, now).split('\n').filter(Boolean).join(sep) + sep;
    }
    function render(now) {
      var t = text(now);
      if (t === last) return;
      last = t;
      track.innerHTML = '';
      var a = h('span', '', t), b = h('span', '', t);
      a.style.paddingRight = b.style.paddingRight = '0';
      track.appendChild(a);
      track.appendChild(b);
      if (stage.live) {
        requestAnimationFrame(function () {
          var w = a.offsetWidth || 1000;
          var dur = Math.max(6, w / num(p.speed, 120));
          track.style.animation = track.style.webkitAnimation = 'dr-scroll ' + dur + 's linear infinite';
        });
      } else {
        track.style.left = px(num(p.padding, 20));
      }
    }
    render(stage.now());
    return { node: box, dynamic: hasTokens(p.text) || (p.source && p.source !== 'custom'), update: render };
  };

  /* ---------------------------------------------------------------- stage */

  function scheduleAllows(p, now) {
    var days = p.schedule_days;
    if (days && days.length && days.map(Number).indexOf(now.getDay()) < 0) return false;
    var m1 = /^(\d{1,2}):(\d{2})/.exec(p.schedule_start || ''), m2 = /^(\d{1,2}):(\d{2})/.exec(p.schedule_end || '');
    if (!m1 && !m2) return true;
    var cur = now.getHours() * 60 + now.getMinutes();
    var s = m1 ? +m1[1] * 60 + +m1[2] : 0, e = m2 ? +m2[1] * 60 + +m2[2] : 1440;
    return s <= e ? (cur >= s && cur < e) : (cur >= s || cur < e);
  }

  function Stage(host, opts) {
    injectStyles();
    opts = opts || {};
    this.host = host;
    this.mode = opts.mode || 'player';
    this.live = this.mode === 'player' || this.mode === 'preview';
    this.fit = opts.fit || 'contain';
    this.fixedNow = opts.now || null;
    this.resolveMedia = opts.resolveMedia || null;
    this.doc = null;
    this.ctx = new Ctx({}, {});
    this.recs = {};
    this.order = [];
    this.scale = 1;
    this.root = h('div', 'dr-root' + (this.fit === 'none' ? ' dr-natural' : ''));
    this.canvas = h('div', 'dr-canvas');
    this.bg = h('div', 'dr-bg');
    this.layer = h('div', 'dr-bg');
    this.canvas.appendChild(this.bg);
    this.canvas.appendChild(this.layer);
    this.root.appendChild(this.canvas);
    host.appendChild(this.root);
    var self = this;
    if (this.fit !== 'none') {
      this._onResize = function () { self.layout(); };
      window.addEventListener('resize', this._onResize);
      this._sizeTimer = setInterval(function () { self.layout(); }, 1500);
    }
    if (this.mode !== 'static') {
      this._timer = setInterval(function () { self._tick(); }, 1000);
    }
  }
  Stage.prototype.now = function () { return this.fixedNow ? new Date(this.fixedNow.getTime()) : new Date(); };
  Stage.prototype.media = function (u) {
    if (!u) return u;
    u = siteUrl(u);
    return this.resolveMedia ? this.resolveMedia(u) : u;
  };
  /** setData({document?, venue?}) — same call shape as the classic renderer. */
  Stage.prototype.setData = function (data) {
    data = data || {};
    var doc = data.document || data.configuration || this.doc;
    var venueChanged = data.venue && data.venue !== this.ctx.venue;
    if (doc !== this.doc || venueChanged) {
      this.doc = doc;
      this.ctx = new Ctx(data.venue || this.ctx.venue, (doc && doc.settings) || {});
      this.render();
    }
  };
  Stage.prototype.setVenue = function (venue) { this.setData({ venue: venue }); };
  Stage.prototype.layout = function () {
    if (!this.doc || this.fit === 'none') return;
    var W = this.doc.canvas.width, H = this.doc.canvas.height;
    var bw = this.host.clientWidth, bh = this.host.clientHeight;
    if (!bw || !bh) return;
    var s = this.fit === 'cover' ? Math.max(bw / W, bh / H) : Math.min(bw / W, bh / H);
    var key = s + ':' + bw + ':' + bh;
    if (key === this._layoutKey) return;
    this._layoutKey = key;
    this.scale = s;
    var ox = (bw - W * s) / 2, oy = (bh - H * s) / 2;
    this.canvas.style.transform = this.canvas.style.webkitTransform = 'translate(' + px(ox) + ',' + px(oy) + ') scale(' + s + ')';
  };
  Stage.prototype.setScale = function (s) {
    this.scale = s;
    this.canvas.style.transform = this.canvas.style.webkitTransform = 'scale(' + s + ')';
  };
  Stage.prototype.render = function () {
    var doc = this.doc;
    for (var id in this.recs) if (this.recs.hasOwnProperty(id)) this._destroyRec(this.recs[id]);
    this.recs = {};
    this.order = [];
    this.layer.innerHTML = '';
    if (!doc) return;
    this.canvas.style.width = px(doc.canvas.width);
    this.canvas.style.height = px(doc.canvas.height);
    if (this.fit === 'none') {
      this.root.style.width = px(doc.canvas.width * this.scale);
      this.root.style.height = px(doc.canvas.height * this.scale);
    }
    this.setBackground(doc.background || {});
    var els = doc.elements || [];
    for (var i = 0; i < els.length; i++) this._add(els[i], null);
    this._layoutKey = null;
    this.layout();
    this._applySchedules(this.now());
  };
  Stage.prototype.setBackground = function (bg) {
    this.bg.innerHTML = '';
    var c = this.canvas;
    c.style.background = '#000';
    if (bg.type === 'gradient' && bg.gradient) c.style.background = fillCss({ gradient: bg.gradient }, safeColor(bg.color, '#015957'));
    else c.style.background = safeColor(bg.color, '#015957');
    var self = this, ready = null;
    var src = bg.bind === 'mosque.cover' ? (this.ctx.profile().cover_image_url || '') : bg.src;
    if ((bg.type === 'image' || bg.type === 'video') && src) {
      var m;
      if (bg.type === 'video') {
        m = h('video');
        m.muted = true; m.loop = true; m.setAttribute('playsinline', ''); m.setAttribute('muted', '');
        if (this.live) { m.autoplay = true; m.setAttribute('autoplay', ''); }
        m.src = this.media(src);
        m.style.objectFit = bg.fit === 'contain' ? 'contain' : 'cover';
      } else {
        m = h('img');
        m.alt = '';
        m.src = this.media(src);
        m.style.objectFit = bg.fit === 'contain' ? 'contain' : 'cover';
        if (bg.blur) m.style.filter = 'blur(' + num(bg.blur, 0) + 'px)';
        ready = loadPromise(m);
      }
      this.bg.appendChild(m);
    }
    if (bg.pattern) {
      var pt = h('img');
      pt.alt = '';
      pt.src = this.media(bg.pattern);
      pt.style.opacity = String(num(bg.pattern_opacity, 0.06));
      pt.style.objectFit = 'cover';
      this.bg.appendChild(pt);
    }
    if (bg.overlay) {
      var ov = h('div');
      ov.style.background = safeColor(bg.overlay, 'transparent');
      this.bg.appendChild(ov);
    }
    this._bgReady = ready;
    return self;
  };
  Stage.prototype._wrap = function (el) {
    var w = h('div', 'dr-el');
    w.setAttribute('data-id', el.id);
    this._place(w, el);
    return w;
  };
  Stage.prototype._place = function (w, el) {
    w.style.left = px(el.x);
    w.style.top = px(el.y);
    w.style.width = px(el.w);
    w.style.height = px(el.h);
    var rot = num(el.rotation, 0);
    w.style.transform = w.style.webkitTransform = rot ? 'rotate(' + rot + 'deg)' : '';
    w.style.opacity = String(num(el.opacity, 1));
    w.style.display = el.hidden ? 'none' : '';
  };
  Stage.prototype._build = function (el) {
    var b = BUILD[el.type];
    el.props = el.props || {};
    var rec = { el: el, wrap: this._wrap(el), api: null };
    try {
      rec.api = b ? b(el, this) : { node: h('div', 'dr-c') };
    } catch (e) {
      if (root.console) console.error('[design] element failed', el.type, e);
      rec.api = { node: h('div', 'dr-c') };
    }
    rec.wrap.appendChild(rec.api.node);
    var anim = el.props.anim;
    if (this.live && anim && anim !== 'none') {
      rec.wrap.className += ' dr-anim-' + anim;
      rec.wrap.style.animationDelay = num(el.props.anim_delay, 0) + 's';
    }
    if (el.props.pulse && this.live) rec.api.node.className += ' dr-pulse';
    return rec;
  };
  Stage.prototype._add = function (el, beforeId) {
    var rec = this._build(el);
    this.recs[el.id] = rec;
    var before = beforeId && this.recs[beforeId] ? this.recs[beforeId].wrap : null;
    this.layer.insertBefore(rec.wrap, before);
    if (before) this.order.splice(this.order.indexOf(beforeId), 0, el.id);
    else this.order.push(el.id);
    // Text that shrinks to fit needs to be measured once it is in the page.
    if (rec.api.refit) rec.api.refit();
    return rec;
  };
  Stage.prototype._destroyRec = function (rec) {
    if (rec.api && rec.api.destroy) { try { rec.api.destroy(); } catch (e) { /* ignore */ } }
    if (rec.wrap.parentNode) rec.wrap.parentNode.removeChild(rec.wrap);
  };
  /** Editor: rebuild one element after its props changed (keeps its stacking position). */
  Stage.prototype.updateElement = function (el) {
    var old = this.recs[el.id];
    if (!old) return this.addElement(el);
    var rec = this._build(el);
    this.layer.replaceChild(rec.wrap, old.wrap);
    if (old.api && old.api.destroy) { try { old.api.destroy(); } catch (e) { /* ignore */ } }
    this.recs[el.id] = rec;
    if (rec.api.refit) rec.api.refit();
  };
  /** Editor: move/resize/rotate only (no rebuild unless the content depends on size). */
  Stage.prototype.placeElement = function (el) {
    var rec = this.recs[el.id];
    if (!rec) return;
    var resized = rec.el.w !== el.w || rec.el.h !== el.h;
    rec.el = el;
    this._place(rec.wrap, el);
    if (resized && (el.type === 'text' && el.props.shrink || el.type === 'shape' && el.props.shape === 'arch')) this.updateElement(el);
  };
  Stage.prototype.addElement = function (el, beforeId) { return this._add(el, beforeId); };
  Stage.prototype.removeElement = function (id) {
    var rec = this.recs[id];
    if (!rec) return;
    this._destroyRec(rec);
    delete this.recs[id];
    this.order.splice(this.order.indexOf(id), 1);
  };
  /** Editor: re-stack to match the document order. */
  Stage.prototype.syncOrder = function (ids) {
    for (var i = 0; i < ids.length; i++) {
      var rec = this.recs[ids[i]];
      if (rec) this.layer.appendChild(rec.wrap);
    }
    this.order = ids.slice();
  };
  Stage.prototype.elementNode = function (id) { return this.recs[id] ? this.recs[id].wrap : null; };
  Stage.prototype._applySchedules = function (now) {
    if (!this.live) return;
    for (var id in this.recs) {
      if (!this.recs.hasOwnProperty(id)) continue;
      var rec = this.recs[id], el = rec.el;
      if (el.hidden) continue;
      var p = el.props || {};
      if (!p.schedule_days && !p.schedule_start && !p.schedule_end) continue;
      rec.wrap.style.display = scheduleAllows(p, now) ? '' : 'none';
    }
  };
  Stage.prototype._tick = function () {
    var now = this.now();
    for (var id in this.recs) {
      if (!this.recs.hasOwnProperty(id)) continue;
      var api = this.recs[id].api;
      if (api && api.dynamic && api.update) {
        try { api.update(now); } catch (e) { /* keep playing */ }
      }
    }
    if (now.getSeconds() === 0) this._applySchedules(now);
    // A stage built while hidden measured its text at size 0: fit it once it shows.
    if (!this._fitted) this._fitted = this.refitAll();
  };
  /** Resolves when images/videos are loaded (max ~6 s), for flicker-free switching. */
  Stage.prototype.ready = function () {
    var waits = [this._bgReady];
    for (var id in this.recs) if (this.recs.hasOwnProperty(id) && this.recs[id].api.ready) waits.push(this.recs[id].api.ready);
    var fonts = document.fonts && document.fonts.ready ? document.fonts.ready.catch(function () {}) : null;
    if (fonts) waits.push(Promise.race([fonts, new Promise(function (r) { setTimeout(r, 3000); })]));
    var self = this;
    // Web fonts change text widths: measure shrink-to-fit text again once they are in.
    return Promise.all(waits.filter(Boolean)).then(function () { self.refitAll(); });
  };
  /** Re-measures shrink-to-fit text (after fonts load or once the stage becomes visible). */
  Stage.prototype.refitAll = function () {
    if (!this.root || !this.root.offsetWidth) return false;
    for (var id in this.recs) {
      if (this.recs.hasOwnProperty(id) && this.recs[id].api.refit) {
        try { this.recs[id].api.refit(); } catch (e) { /* ignore */ }
      }
    }
    return true;
  };
  Stage.prototype.refresh = function () { this._tick(); };
  Stage.prototype.destroy = function () {
    clearInterval(this._timer);
    clearInterval(this._sizeTimer);
    if (this._onResize) window.removeEventListener('resize', this._onResize);
    for (var id in this.recs) if (this.recs.hasOwnProperty(id)) this._destroyRec(this.recs[id]);
    this.recs = {};
    if (this.root.parentNode) this.root.parentNode.removeChild(this.root);
  };

  /**
   * Templates store their built-in art as "/display/assets/art/...". When the
   * folders are uploaded inside a sub-folder (e.g. /thehashirapi/), prefix it.
   * The prefix is read from where this script itself was loaded from.
   */
  var DISPLAY_ROOT = (function () {
    try {
      var s = document.currentScript && document.currentScript.src;
      var m = s && /^https?:\/\/[^/]+(\/.*?)?\/display\/assets\/design-renderer\.js/.exec(s);
      return m ? (m[1] || '') : '';
    } catch (e) { return ''; }
  })();
  function siteUrl(u) {
    return (DISPLAY_ROOT && typeof u === 'string' && u.indexOf('/display/') === 0) ? DISPLAY_ROOT + u : u;
  }

  /** Media URLs a document needs (for offline caching and preloading). */
  function mediaUrls(doc, venue) {
    var out = [];
    function add(u) { u = siteUrl(u); if (u && out.indexOf(u) < 0) out.push(u); }
    var bg = (doc && doc.background) || {};
    if (bg.type === 'image' || bg.type === 'video') add(bg.src);
    add(bg.pattern);
    ((doc && doc.elements) || []).forEach(function (el) {
      var p = el.props || {};
      if (el.type === 'image' || el.type === 'video') add(p.src);
      if (p.poster) add(p.poster);
      if (p.bind === 'mosque.logo' && venue && venue.profile) add(venue.profile.profile_image_url);
    });
    return out;
  }

  root.DesignRenderer = {
    Stage: Stage,
    FONTS: FONTS,
    FIELDS: FIELDS,
    PRAYERS: PRAYERS,
    LABELS: LABELS,
    ARABIC: ARABIC,
    HIJRI_MONTHS: HIJRI_MONTHS,
    Context: Ctx,
    resolveText: function (text, venue, settings, now) { return resolveText(text, new Ctx(venue, settings), now || new Date()); },
    field: function (key, venue, settings, now) { return field(key, new Ctx(venue, settings), now || new Date()); },
    hijri: function (date, adjust) { return new Ctx({}, { hijri_adjust: adjust || 0 }).hijri(date); },
    fmtTime: fmtTime,
    fontStack: fontStack,
    iconShape: iconShape,
    mediaUrls: mediaUrls,
    isDesign: function (cfg) { return !!(cfg && cfg.version === 2 && cfg.elements); }
  };
})(typeof window !== 'undefined' ? window : this);
