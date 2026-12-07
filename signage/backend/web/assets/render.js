/*
 * Signal Signage browser renderer.
 * Draws the same layout JSON the Flutter player uses: a design-resolution stage (e.g. 1920x1080)
 * with normalized widget boxes, scaled to fit its host. Font sizes are design pixels.
 *
 *   const r = SignRender.mount(hostEl, layout, { media, mode: 'preview' });   // scaled, letter-boxed
 *   r.destroy();
 *   const stage = SignRender.buildStage(layout, ctx);   // unscaled stage (used by the editor)
 *
 * mode: 'editor' (static, placeholders), 'preview' / 'live' (animated, timers, video), 'thumb' (static, thumbnails, no video/iframes)
 */
(function () {
  const TEAL = '#008C86';
  const PRESETS = {
    teal_night: ['#006B66', '#17191C'], ocean: ['#008C86', '#1E88E5'], sunset: ['#FB8C00', '#D81B60'], charcoal: ['#2A2D31', '#17191C'],
    mint: ['#E5F5F3', '#FFFFFF'], forest: ['#1B5E20', '#004D40'], royal: ['#311B92', '#006B66'], gold: ['#3E2723', '#C49A2C'],
  };
  const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
  const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

  // ---------------------------------------------------------------- helpers
  const num = (v, d = 0) => { const n = parseFloat(v); return Number.isFinite(n) ? n : d; };
  const str = (v, d = '') => (v === null || v === undefined ? d : String(v));
  const bool = (v, d = false) => (v === null || v === undefined ? d : v === true || v === 1 || v === '1' || v === 'true');
  const arr = (v) => (Array.isArray(v) ? v : []);
  const obj = (v) => (v && typeof v === 'object' && !Array.isArray(v) ? v : {});
  const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
  function color(v, fallback = null) {
    if (typeof v !== 'string') return fallback;
    let s = v.trim().replace('#', '');
    if (s.length === 3) s = s.split('').map((c) => c + c).join('');
    if (s.length === 6 || s.length === 8) return '#' + s; // CSS understands #RRGGBBAA (same order as the app)
    return fallback;
  }
  function withAlpha(c, a) {
    c = color(c, '#FFFFFF').slice(1, 7);
    return `rgba(${parseInt(c.slice(0, 2), 16)},${parseInt(c.slice(2, 4), 16)},${parseInt(c.slice(4, 6), 16)},${a})`;
  }
  function h(tag, style, ...kids) {
    const n = document.createElement(tag);
    if (style) for (const k in style) if (style[k] !== null && style[k] !== undefined && style[k] !== '') n.style[k] = style[k];
    for (const k of kids.flat()) if (k !== null && k !== undefined && k !== false) n.append(k instanceof Node ? k : document.createTextNode(String(k)));
    return n;
  }
  const ico = (name, size, col) => { const s = h('span', { fontSize: size + 'px', color: col, lineHeight: 1, flex: 'none' }, name); s.className = 'ms'; return s; };
  const fam = (f) => (f ? `'${String(f).replace(/'/g, '')}', 'Inter', sans-serif` : `'Inter', sans-serif`);
  const fitOf = (v) => ({ contain: 'contain', fill: 'fill', fit_width: 'cover', fit_height: 'cover', none: 'none' }[v] || 'cover');
  const posOf = (h2, v2) => `${h2 === 'left' ? 'left' : h2 === 'right' ? 'right' : 'center'} ${v2 === 'top' ? 'top' : v2 === 'bottom' ? 'bottom' : 'center'}`;

  /** CSS text style from a widget config (mirrors the app's textStyleFrom). */
  function textCss(c, size = 40, weight = 400, col = '#FFFFFF') {
    const eff = c.text_effect, ec = color(c.effect_color, '#00000066');
    let shadow = null;
    if (eff === 'shadow') shadow = `0 ${num(c.effect_offset_y, 4)}px ${num(c.effect_blur, 12)}px ${ec}`;
    else if (eff === 'glow') shadow = `0 0 24px ${ec}, 0 0 8px ${ec}`;
    else if (eff === 'outline') shadow = [[-2, -2], [2, -2], [-2, 2], [2, 2]].map(([x, y]) => `${x}px ${y}px 0 ${ec}`).join(',');
    return {
      fontFamily: fam(c.font_family), fontSize: num(c.font_size, size) + 'px', fontWeight: c.font_weight !== undefined && c.font_weight !== null ? String(clamp(num(c.font_weight, 400), 100, 900)) : String(weight),
      fontStyle: bool(c.italic) ? 'italic' : 'normal', textDecoration: bool(c.underline) ? 'underline' : 'none', color: color(c.color, col),
      letterSpacing: num(c.letter_spacing) ? num(c.letter_spacing) + 'px' : null, lineHeight: c.line_height === null || c.line_height === undefined ? '1.2' : String(num(c.line_height, 1.2)),
      textShadow: shadow,
    };
  }
  function panel(c, pad, extra = {}) {
    return h('div', { position: 'absolute', inset: '0', background: color(c.background_color), borderRadius: num(c.border_radius) + 'px', padding: pad + 'px', boxSizing: 'border-box', overflow: 'hidden', ...extra });
  }

  /**
   * Scale-down box (like Flutter's FittedBox(scaleDown)). `inner` is laid out at its natural size
   * (fixed width or max-content) and shrunk to fit; ax/ay align it (0 start, .5 center, 1 end).
   */
  function fit(inner, { width = null, ax = 0.5, ay = 0.5, grow = false } = {}) {
    const wrap = h('div', { position: 'relative', width: '100%', height: '100%', overflow: 'hidden' });
    wrap.className = 'sg-fitw';
    Object.assign(inner.style, { position: 'absolute', left: '0', top: '0', width: width ? width + 'px' : 'max-content', transformOrigin: '0 0' });
    wrap.dataset.ax = ax; wrap.dataset.ay = ay; if (grow) wrap.dataset.grow = '1';
    wrap.append(inner);
    return wrap;
  }
  function refit(root) {
    (root || document).querySelectorAll('.sg-fitw').forEach((w) => {
      const inner = w.firstElementChild; if (!inner) return;
      const W = w.clientWidth, H = w.clientHeight, iw = inner.offsetWidth, ih = inner.offsetHeight;
      if (!W || !H || !iw || !ih) return;
      let s = Math.min(W / iw, H / ih); if (!w.dataset.grow) s = Math.min(1, s);
      const tx = (W - iw * s) * num(w.dataset.ax, 0.5), ty = (H - ih * s) * num(w.dataset.ay, 0.5);
      inner.style.transform = `translate(${tx}px, ${ty}px) scale(${s})`;
    });
  }
  let refitTimer = null;
  const refitSoon = () => { clearTimeout(refitTimer); refitTimer = setTimeout(() => refit(document), 60); };
  if (document.fonts) { document.fonts.addEventListener && document.fonts.addEventListener('loadingdone', refitSoon); document.fonts.ready.then(refitSoon); }

  function placeholder(ctx, icon, label) {
    if (ctx.mode === 'live') return h('div');
    const p = h('div', null, ico(icon, 80), h('div', { padding: '0 10px' }, label));
    p.className = 'sg-ph';
    return p;
  }
  function mediaUrl(ctx, id, thumb = false) {
    if (id === null || id === undefined || id === '') return null;
    const m = (ctx.media || {})[id] || (ctx.media || {})[String(id)];
    if (!m) return null;
    return thumb && m.thumbnail_url ? m.thumbnail_url : m.url;
  }
  const isThumb = (ctx) => ctx.mode === 'thumb';
  const isLive = (ctx) => ctx.mode === 'live' || ctx.mode === 'preview';
  function every(ctx, el, ms, fn) {
    fn();
    if (!isLive(ctx) && ctx.mode !== 'editor') return;
    const t = setInterval(() => { if (!el.isConnected) { clearInterval(t); return; } fn(); }, ms);
    ctx.timers.push(() => clearInterval(t));
  }

  // ---------------------------------------------------------------- time
  const WD = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };
  function zoned(tz) {
    const d = new Date();
    if (tz && tz !== 'device') {
      try {
        const p = {};
        new Intl.DateTimeFormat('en-US', { timeZone: tz, year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric', hourCycle: 'h23', weekday: 'short' })
          .formatToParts(d).forEach((x) => (p[x.type] = x.value));
        return { Y: +p.year, M: +p.month, D: +p.day, h: +p.hour % 24, m: +p.minute, s: +p.second, wd: WD[p.weekday] ?? d.getDay() };
      } catch (e) { /* unknown zone → device time */ }
    }
    return { Y: d.getFullYear(), M: d.getMonth() + 1, D: d.getDate(), h: d.getHours(), m: d.getMinutes(), s: d.getSeconds(), wd: d.getDay() };
  }
  const pad2 = (n) => String(n).padStart(2, '0');
  /** ICU-style date pattern (EEEE, d MMMM yyyy · HH:mm · h:mm a). Quoted text is literal. */
  function fmt(z, pattern) {
    const dayName = DAYS[(z.wd + 6) % 7];
    return String(pattern).split(/('[^']*')/).map((seg) => (seg.startsWith("'") ? seg.slice(1, -1) : seg.replace(/EEEE|EEE|MMMM|MMM|MM|M|yyyy|yy|dd|d|HH|H|hh|h|mm|ss|a/g, (t) => ({
      EEEE: dayName, EEE: dayName.slice(0, 3), MMMM: MONTHS[z.M - 1], MMM: MONTHS[z.M - 1].slice(0, 3), MM: pad2(z.M), M: z.M, yyyy: z.Y, yy: String(z.Y).slice(2),
      dd: pad2(z.D), d: z.D, HH: pad2(z.h), H: z.h, hh: pad2(z.h % 12 || 12), h: z.h % 12 || 12, mm: pad2(z.m), ss: pad2(z.s), a: z.h < 12 ? 'AM' : 'PM',
    }[t])))).join('');
  }
  const timeFmt = (c, sec = false) => { const s = sec || bool(c.show_seconds); return c.format === '12h' ? (s ? 'h:mm:ss a' : 'h:mm a') : (s ? 'HH:mm:ss' : 'HH:mm'); };


  // ---------------------------------------------------------------- video cache
  /**
   * Smooth, uninterrupted, offline-capable video: every video is downloaded once, completely, into
   * the browser's IndexedDB and then played from the device, so loops, playlist rotations, reloads
   * and TV restarts never touch the network again (not even with Wi-Fi switched off).
   *
   * Why IndexedDB (and not cookies, localStorage or the HTTP cache): it is the only browser store
   * built for large binary files (Chromium keeps each Blob as a file on the TV's flash storage),
   * it survives restarts on LG webOS where the HTTP cache does not, and it is available on plain
   * HTTP as well as HTTPS. Cache Storage is only used when IndexedDB is unavailable.
   *
   * Storage limits: the browser gives each site a quota (about 200 MB on an LG 55NU700BPUA / webOS
   * 26; it is read live with navigator.storage.estimate()). Before saving, room is made by removing
   * videos that are no longer in the published content (least recently played first). A video that
   * still does not fit is played from memory for this session instead of failing.
   *
   * How the stored file reaches the video player depends on the browser ("mode"):
   *   'blob'   – a local blob: URL (most browsers);
   *   'mse'    – Media Source Extensions fed from storage (LG webOS: its media engine cannot open
   *              blob: file URLs, but plays Media Source like streaming apps do). The MP4 is
   *              repackaged in the browser with mp4box.js, so it works even without server-side ffmpeg;
   *   'stream' – last resort when neither works: the (TV-optimised) file is streamed.
   * A failing mode is stepped down automatically and remembered on the device.
   * The cache key is media id + checksum, not the signed URL (which changes daily).
   */
  const VideoCache = (() => {
    const LEGACY_CACHE = 'sg-video-v1', DB = 'sg-video-cache', STORE = 'videos', META = 'meta', PREFIX = '/__sg_video__/';
    const MB = 1048576;
    const UA = navigator.userAgent;
    const IS_TV = /Tizen|Web0S|webOS|SMART-TV|SmartTV|HbbTV|BRAVIA|NetCast|Colt\/|AFT[A-Z]|CrKey|VIDAA|Hisense|Android TV|GoogleTV/i.test(UA) || (navigator.deviceMemory && navigator.deviceMemory <= 2);
    const IS_LG = /Web0S|webOS|NetCast|Colt\//i.test(UA);
    const MEM_GB = navigator.deviceMemory || (IS_TV ? 1 : 4);
    const blobUrls = new Map(), inflight = new Map(), progress = new Map(), listeners = new Set();
    const where = new Map();                                   // key → 'saved' | 'memory' | 'nospace'
    const hasCaches = typeof caches !== 'undefined' && window.isSecureContext;
    let dbp = null, keep = new Set(), backend = window.indexedDB ? 'indexeddb' : hasCaches ? 'cache' : 'memory';
    const key = (m, id) => 'v' + (m.media_id || id) + '-' + String(m.checksum_sha256 || m.checksum || m.file_size || '0').slice(0, 16);

    function idb() {
      if (dbp) return dbp;
      dbp = new Promise((res, rej) => {
        if (!window.indexedDB) return rej(new Error('no IndexedDB'));
        let r;
        try { r = indexedDB.open(DB, 2); } catch (e) { return rej(e); }
        r.onupgradeneeded = () => {
          const db = r.result;
          if (!db.objectStoreNames.contains(STORE)) db.createObjectStore(STORE);
          if (!db.objectStoreNames.contains(META)) db.createObjectStore(META);   // key → { size, used, mid }
        };
        r.onsuccess = () => { const db = r.result; db.onversionchange = () => { db.close(); dbp = null; }; res(db); };
        r.onerror = () => rej(r.error);
        r.onblocked = () => rej(new Error('storage blocked'));
      }).catch((e) => { backend = hasCaches ? 'cache' : 'memory'; dbp = null; throw e; });
      return dbp;
    }
    /** Run fn(stores…) in one transaction; resolves with fn's request result when committed. */
    const tx = (names, mode, fn) => idb().then((db) => new Promise((res, rej) => {
      const t = db.transaction(names, mode);
      const q = fn(...names.map((n) => t.objectStore(n)));
      t.oncomplete = () => res(q && q.result); t.onerror = () => rej(t.error); t.onabort = () => rej(t.error || new Error('aborted'));
    }));

    // ---- storage quota (shared by everything this site stores on the TV)
    async function quota() {
      try {
        if (navigator.storage && navigator.storage.estimate) { const q = await navigator.storage.estimate(); if (q && q.quota) return { usage: q.usage || 0, quota: q.quota }; }
      } catch (e) {}
      const w = navigator.webkitTemporaryStorage;                // older Chromium builds (webOS ≤ 5)
      if (w && w.queryUsageAndQuota) return new Promise((res) => w.queryUsageAndQuota((u, q) => res(q ? { usage: u, quota: q } : null), () => res(null)));
      return null;
    }
    let persisted = null;
    async function askPersist() {
      try {
        if (!navigator.storage || !navigator.storage.persist) return (persisted = false);
        persisted = (await navigator.storage.persisted()) || (await navigator.storage.persist());
      } catch (e) { persisted = false; }
      return persisted;
    }
    async function metas() {
      try {
        const [keys, vals] = await Promise.all([tx([META], 'readonly', (s) => s.getAllKeys()), tx([META], 'readonly', (s) => s.getAll())]);
        return (keys || []).map((k, i) => Object.assign({ k }, vals[i]));
      } catch (e) { return []; }
    }
    async function remove(k) {
      try { await tx([STORE, META], 'readwrite', (s, mt) => { s.delete(k); return mt.delete(k); }); } catch (e) {}
      where.delete(k);
    }
    /** Make room for `size` bytes: keep 10 % (min 15 MB) of the quota free for pages, images and the browser. */
    async function ensureRoom(size, k) {
      const q = await quota();
      if (!q) return true;                                       // unknown quota: just try (the write fails cleanly if full)
      const reserve = Math.max(15 * MB, q.quota * 0.1);
      let free = q.quota - q.usage - reserve;
      if (size <= free) return true;
      const old = (await metas()).filter((x) => x.k !== k && !keep.has(x.k)).sort((a, b) => (a.used || 0) - (b.used || 0));
      for (const x of old) { await remove(x.k); free += x.size || 0; if (size <= free) return true; }
      return size <= free;
    }

    // ---- read / write
    async function legacyRead(k) {                               // videos saved by the previous version (Cache Storage)
      if (!hasCaches) return null;
      try { const r = await (await caches.open(LEGACY_CACHE)).match(PREFIX + k); return r ? await r.blob() : null; } catch (e) { return null; }
    }
    async function readStored(k) {
      if (backend === 'indexeddb') {
        try {
          const b = await tx([STORE], 'readonly', (s) => s.get(k));
          if (b && b.size) { tx([META], 'readwrite', (mt) => mt.put({ size: b.size, used: Date.now() }, k)).catch(() => {}); return b; }
        } catch (e) {}
        const old = await legacyRead(k);
        if (old && old.size && (await writeStored(k, old))) {    // move it into IndexedDB once
          try { await (await caches.open(LEGACY_CACHE)).delete(PREFIX + k); } catch (e) {}
          return (await tx([STORE], 'readonly', (s) => s.get(k)).catch(() => null)) || old;
        }
        return old && old.size ? old : null;
      }
      return backend === 'cache' ? legacyRead(k) : null;
    }
    async function writeStored(k, blob) {
      if (persisted === null) askPersist();
      if (!(await ensureRoom(blob.size, k))) { where.set(k, 'nospace'); return false; }
      try {
        if (backend === 'indexeddb') await tx([STORE, META], 'readwrite', (s, mt) => { s.put(blob, k); return mt.put({ size: blob.size, used: Date.now() }, k); });
        else if (backend === 'cache') await (await caches.open(LEGACY_CACHE)).put(PREFIX + k, new Response(blob, { headers: { 'Content-Type': blob.type || 'video/mp4', 'Content-Length': String(blob.size) } }));
        else return false;
        where.set(k, 'saved');
        return true;
      } catch (e) {                                              // quota full or storage blocked: still plays from memory this session
        where.set(k, e && e.name === 'QuotaExceededError' ? 'nospace' : 'memory');
        return false;
      }
    }
    const emit = () => listeners.forEach((f) => { try { f(); } catch (e) {} });

    // ---- playback mode for this browser (remembered when a mode fails)
    const MODE_KEY = 'sg_video_mode';
    const mseOk = () => !!(window.MediaSource && window.MP4Box);
    let mode = IS_LG ? (mseOk() ? 'mse' : 'stream') : 'blob';
    try {
      const saved = localStorage.getItem(MODE_KEY);
      const rank = { blob: 0, mse: 1, stream: 2 };
      if (saved && rank[saved] > rank[mode]) mode = saved;
      if (localStorage.getItem('sg_no_blob_video') === '1' && mode === 'blob') mode = mseOk() ? 'mse' : 'stream';   // older flag
    } catch (e) {}
    if (mode === 'mse' && !mseOk()) mode = 'stream';
    function downgrade(from) {
      if (from !== mode) return mode;
      mode = from === 'blob' && mseOk() ? 'mse' : 'stream';
      try { localStorage.setItem(MODE_KEY, mode); } catch (e) {}
      console.warn('video playback mode →', mode);
      return mode;
    }
    // Media Source holds the whole video in the TV's memory (about twice the file size while it is
    // being attached): 100 MB on 1 GB TVs such as the LG 55NU700BPUA, 150 MB with more memory.
    const maxBytes = () => (mode === 'mse' ? (MEM_GB <= 1 ? 100 : 150) : IS_TV ? 250 : 800) * MB;
    const canCache = (m) => mode !== 'stream' && !(m.file_size && m.file_size > maxBytes());

    /** The stored video (Blob) if it is on this device, else null (never downloads). */
    const blobs = new Map();
    async function localBlob(m, id) {
      const k = key(m, id);
      if (blobs.has(k)) return blobs.get(k);
      const b = await readStored(k);
      if (!b || !b.size) return null;
      blobs.set(k, b); where.set(k, 'saved');
      return b;
    }
    /** Download the whole file once (shared by every widget using it) → Blob, or null. */
    function ensure(m, id, url) {
      const k = key(m, id);
      if (blobs.has(k)) return Promise.resolve(blobs.get(k));
      if (inflight.has(k)) return inflight.get(k);
      const p = (async () => {
        const have = await localBlob(m, id); if (have) return have;
        if (!url || !canCache(m)) return null;
        const r = await fetch(url, { cache: 'no-store' });
        if (!r.ok) throw new Error('HTTP ' + r.status);
        const total = Number(r.headers.get('Content-Length')) || m.file_size || 0;
        let blob;
        if (r.body && r.body.getReader) {
          const reader = r.body.getReader(); let parts = [], got = 0;
          for (;;) { const { done, value } = await reader.read(); if (done) break; parts.push(value); got += value.length; progress.set(k, total ? got / total : 0); emit(); }
          blob = new Blob(parts, { type: r.headers.get('Content-Type') || m.mime_type || 'video/mp4' });
          parts = null;
        } else blob = await r.blob();
        if (total && blob.size !== total) throw new Error('incomplete download');
        blobs.set(k, blob); where.set(k, 'memory');
        // Save for next time without delaying playback, then swap the in-memory copy for the stored
        // (disk-backed) one so the TV's RAM is freed.
        writeStored(k, blob).then((ok) => ok && tx([STORE], 'readonly', (s) => s.get(k)).then((b) => { if (b && b.size === blob.size && blobs.get(k) === blob) blobs.set(k, b); }).catch(() => {}));
        return blob;
      })().catch((e) => { console.warn('video cache', e); return null; }).finally(() => { inflight.delete(k); progress.delete(k); emit(); });
      inflight.set(k, p);
      return p;
    }
    function blobUrl(m, id, blob) {
      const k = key(m, id);
      const old = blobUrls.get(k);
      if (old && old.blob === blob) return old.url;
      if (old) URL.revokeObjectURL(old.url);
      const u = URL.createObjectURL(blob);
      blobUrls.set(k, { url: u, blob });
      return u;
    }
    /** Delete stored videos not in `keepMedia` (media rows of the current content); used by the TV player. */
    async function prune(keepMedia) {
      keep = new Set(keepMedia.map((m) => key(m, m.media_id)));
      if (backend === 'indexeddb') {
        try { for (const k of (await tx([STORE], 'readonly', (s) => s.getAllKeys())) || []) if (!keep.has(k)) await remove(k); } catch (e) {}
        try { for (const x of await metas()) if (!keep.has(x.k)) await remove(x.k); } catch (e) {}
      }
      if (hasCaches) {
        try { const c = await caches.open(LEGACY_CACHE); for (const req of await c.keys()) { const k = new URL(req.url).pathname.replace(PREFIX, ''); if (!keep.has(k)) await c.delete(req); } } catch (e) {}
      }
      for (const [k, u] of blobUrls) if (!keep.has(k)) { URL.revokeObjectURL(u.url); blobUrls.delete(k); }
      for (const k of [...blobs.keys()]) if (!keep.has(k)) blobs.delete(k);
    }
    function status() { let n = 0, sum = 0; progress.forEach((v) => { n++; sum += v; }); return { downloading: inflight.size, progress: n ? sum / n : 1 }; }
    /** Where one video is: 'saved' (on this TV), 'downloading', 'memory', 'nospace', 'toolarge', 'stream' or 'missing'. */
    function state(m) {
      const k = key(m, m.media_id);
      if (inflight.has(k)) return 'downloading';
      if (where.has(k)) return where.get(k);
      if (mode === 'stream') return 'stream';
      if (!canCache(m)) return 'toolarge';
      return 'missing';
    }
    /** Storage facts for the diagnostics screen. */
    async function storageInfo() {
      const q = await quota();
      const items = await metas();
      return { backend, quota: q && q.quota, usage: q && q.usage, persisted, videoBytes: items.reduce((s, x) => s + (x.size || 0), 0), videos: items.length, maxBytes: maxBytes() };
    }
    if (backend === 'indexeddb') idb().catch(() => {});
    return { localBlob, ensure, blobUrl, prune, status, state, storageInfo, askPersist, canCache, downgrade, mode: () => mode, isLG: IS_LG, maxBytes,
      blobPlayback: () => mode !== 'stream',   // kept for older callers
      onChange: (f) => (listeners.add(f), () => listeners.delete(f)), key };
  })();

  /**
   * Feed a stored MP4 to a <video> through Media Source Extensions (works where blob: file URLs do
   * not, e.g. LG webOS). mp4box.js repackages the file into fragments in the browser; everything is
   * appended from memory, then the stream is closed so the video loops without any network access.
   */
  function attachMse(v, blob) {
    return new Promise((resolve, reject) => {
      if (!window.MediaSource || !window.MP4Box) return reject(new Error('Media Source not available'));
      blob.arrayBuffer().then((buf) => {
        let file = window.MP4Box.createFile();
        let info = null, failed = null;
        file.onError = (e) => (failed = e);
        file.onReady = (i) => (info = i);
        buf.fileStart = 0;
        file.appendBuffer(buf);
        file.flush();
        if (!info) return reject(new Error('Cannot read this MP4 (' + (failed || 'no movie header') + ')'));
        const tracks = [...(info.videoTracks || []).map((t) => ['video', t]), ...(info.audioTracks || []).map((t) => ['audio', t])];
        if (!tracks.length) return reject(new Error('No video track'));
        const ms = new MediaSource();
        const msUrl = URL.createObjectURL(ms);
        ms.addEventListener('sourceopen', () => {
          try {
            ms.duration = info.duration / info.timescale;
            const queues = [];
            const pump = (q) => {
              if (q.sb.updating || ms.readyState !== 'open') return;
              const next = q.items.shift();
              if (next) { try { q.sb.appendBuffer(next); } catch (e) { file = null; buf = null; reject(e); } return; }
              if (q.last && !q.done) {
                q.done = true;
                if (queues.every((x) => x.done)) {
                  try { ms.endOfStream(); } catch (e) {}
                  if (file) { try { file.stop(); } catch (e) {} file.onSegment = null; file = null; buf = null; }   // free the repackaging copy (1 GB TVs)
                  resolve(msUrl);
                }
              }
            };
            for (const [kind, t] of tracks) {
              const mime = `${kind}/mp4; codecs="${t.codec}"`;
              if (!MediaSource.isTypeSupported(mime)) { if (kind === 'video') throw new Error('Unsupported codec ' + t.codec); continue; }
              const q = { sb: ms.addSourceBuffer(mime), items: [], last: false, done: false };
              q.sb.addEventListener('updateend', () => pump(q));
              q.sb.addEventListener('error', () => reject(new Error('Media Source append failed')));
              queues.push(q);
              file.setSegmentOptions(t.id, q, { nbSamples: 300 });
            }
            if (!queues.length) throw new Error('No playable track');
            file.onSegment = (tid, q, buffer, sampleNum, isLast) => { q.items.push(buffer); if (isLast) q.last = true; pump(q); };
            for (const seg of file.initializeSegmentation()) seg.user.items.unshift(seg.buffer);
            file.start();
            file.flush();
            queues.forEach((q) => { if (!q.items.length) q.last = true; pump(q); });
          } catch (e) { reject(e); }
        }, { once: true });
        v.src = msUrl;   // attaching fires 'sourceopen'
      }).catch(reject);
    });
  }

  /** play() that never leaves a black box: TV browsers block autoplay with sound until the remote is used. */
  function forceMuted(v) {
    if (v.muted) return;
    v.muted = true;                                          // start muted now…
    const evs = ['keydown', 'click', 'touchstart'];
    const unmute = () => { v.muted = false; evs.forEach((ev) => document.removeEventListener(ev, unmute, true)); };
    evs.forEach((ev) => document.addEventListener(ev, unmute, true));   // …and turn sound on at the first key press
  }
  function tryPlay(v) {
    const p = v.play();
    if (!p || !p.catch) return;
    p.catch((e) => { if (e && e.name === 'NotAllowedError' && !v.muted) { forceMuted(v); v.play().catch(() => {}); } });
  }

  /**
   * Play a video so it never stays black or stutters:
   *  - stored on this device → plays locally right away (blob: URL or Media Source, see VideoCache);
   *  - TV player ('live'): downloads the whole file first (poster + progress shown), then plays it
   *    locally — no stream competing with the download;
   *  - previews: stream at once; switch to the local copy when it is ready and the stream struggles;
   *  - recovery: autoplay silently blocked → muted; frozen local playback → nudged / re-attached;
   *    a stream is only restarted when it makes no download progress at all for 30 s.
   */
  function playVideo(v, ctx, id, { loop = true, startSec = 0, autoplay = true } = {}) {
    const m = (ctx.media || {})[id] || {};
    const url = mediaUrl(ctx, id);
    const st = v._sg || (v._sg = { gen: 0 });
    const gen = ++st.gen;                                    // a newer call (next video) supersedes this one
    const alive = () => st.gen === gen && !st.dead;
    if (!st.registered) { st.registered = true; ctx.timers.push(() => { st.dead = true; clearInterval(st.watch); }); }
    v.preload = 'auto';
    const poster = m.poster_url || (m.file_type === 'video' ? m.thumbnail_url : null);
    if (poster) v.poster = poster;
    v.dataset.mediaId = id;

    const begin = (kind) => {
      st.kind = kind; st.lastT = -1; st.since = Date.now(); st.bufAt = Date.now(); st.lastBuf = -1; st.recoveries = 0;
      st.cur = { stream, local, alive };
      v.loop = loop;
      if (startSec) { try { v.currentTime = startSec; } catch (e) {} }
      if (autoplay) tryPlay(v);
    };
    const stream = () => {
      if (!alive() || !url) return;
      v.src = url;
      begin('stream');
    };
    const local = (blob) => {
      if (!alive()) return;
      const mode = VideoCache.mode();
      if (mode === 'blob') { v.src = VideoCache.blobUrl(m, id, blob); begin('local'); return; }
      if (mode === 'mse') {
        begin('mse');
        attachMse(v, blob).then(() => { if (alive() && autoplay) tryPlay(v); }).catch((e) => {
          console.warn('Media Source playback failed:', e && e.message);
          if (!alive()) return;
          // Too big for the TV's media memory: stream just this video, keep Media Source for the rest.
          if (!(e && e.name === 'QuotaExceededError')) VideoCache.downgrade('mse');
          stream();
        });
        if (autoplay) tryPlay(v);
        return;
      }
      stream();
    };

    if (!st.onError) {
      st.onError = () => {
        if (!v.error || !st.cur || !st.cur.alive()) return;
        if (st.kind === 'local' || st.kind === 'mse') {     // this way of playing local copies fails here: step down
          const next = VideoCache.downgrade(st.kind === 'local' ? 'blob' : 'mse');
          VideoCache.localBlob(m, id).then((b) => (b && next !== 'stream' ? st.cur.local(b) : st.cur.stream()));
          return;
        }
        // Stream error: after 3 s use the local copy if it arrived meanwhile, else retry the stream —
        // but only if nothing else has taken over playback in the meantime.
        const cur = st.cur;
        setTimeout(() => {
          if (st.cur !== cur || !cur.alive() || st.kind !== 'stream') return;
          VideoCache.localBlob(m, id).then((b) => { if (st.cur === cur && st.kind === 'stream') (b && VideoCache.mode() !== 'stream' ? cur.local(b) : cur.stream()); });
        }, 3000);
      };
      v.addEventListener('error', st.onError);
    }

    clearInterval(st.watch);
    if (autoplay) st.watch = setInterval(() => {
      if (!alive() || !v.getAttribute('src') || v.ended) { st.since = Date.now(); return; }
      const t = v.currentTime;
      if (!v.paused && t !== st.lastT) { st.lastT = t; st.since = Date.now(); return; }   // playing fine
      if (v.paused) tryPlay(v);
      const stuck = Date.now() - st.since;
      // Fully loaded but the clock does not move: autoplay with sound was refused silently (LG). Go muted.
      if (v.readyState >= 3 && !v.muted && stuck > 4000) { forceMuted(v); tryPlay(v); return; }
      if (st.kind === 'stream') {
        // Never throw away a download in progress: only restart when nothing arrives for 30 s.
        const buf = v.buffered.length ? v.buffered.end(v.buffered.length - 1) : 0;
        if (buf > st.lastBuf) { st.lastBuf = buf; st.bufAt = Date.now(); }
        if (Date.now() - st.bufAt < 30000) return;
        st.bufAt = Date.now(); st.since = Date.now();
        const pos = v.currentTime; v.load(); try { v.currentTime = pos; } catch (e) {} tryPlay(v);
        return;
      }
      if (stuck < 8000) return;
      st.since = Date.now();
      if (++st.recoveries <= 2) { try { v.currentTime = Math.max(0, t + 0.05); } catch (e) {} tryPlay(v); return; }   // nudge past a glitch
      st.recoveries = 0;
      VideoCache.localBlob(m, id).then((b) => (b ? local(b) : stream()));   // re-attach the local copy
    }, 2000);

    if (!url && !Object.keys(m).length) return;
    VideoCache.localBlob(m, id).then((blob) => {
      if (!alive()) return;
      if (blob && VideoCache.mode() !== 'stream') return local(blob);
      if (!VideoCache.canCache(m)) return stream();
      if (ctx.mode === 'live') {                             // TV: download first, then play locally
        VideoCache.ensure(m, id, url).then((b) => (b ? local(b) : stream()));
        return;
      }
      stream();                                              // preview: stream now, local copy when ready
      VideoCache.ensure(m, id, url).then((b) => {
        if (!b || !alive() || st.kind !== 'stream') return;
        if (v.paused || v.readyState < 3) return local(b);   // the stream struggles: switch now
        if (loop) v.loop = false;                            // otherwise switch at the end of this loop ('ended')
      });
    });
  }

  // ---------------------------------------------------------------- widgets
  const R = {};

  R.image = (c, ctx, w) => {
    const logo = w.widget_type === 'logo';
    const url = mediaUrl(ctx, c.media_id, isThumb(ctx));
    if (!url) return placeholder(ctx, logo ? 'verified' : 'image', str(c.placeholder, logo ? 'Logo' : 'Image'));
    const radius = num(c.border_radius), bw = num(c.border_width);
    const img = h('img', { width: '100%', height: '100%', objectFit: fitOf(c.fit || (logo ? 'contain' : 'cover')), objectPosition: posOf(c.alignment), display: 'block', borderRadius: radius + 'px' });
    img.src = url; img.draggable = false; img.alt = '';
    const box = h('div', {
      position: 'absolute', inset: '0', background: color(c.background_color), borderRadius: radius + 'px', border: bw > 0 ? `${bw}px solid ${color(c.border_color, '#FFFFFF')}` : null,
      overflow: radius > 0 ? 'hidden' : 'visible', opacity: String(clamp(num(c.opacity, 1), 0, 1)), boxSizing: 'border-box',
    }, img);
    const sc = color(c.shadow_color);
    // Drop shadow follows the image's transparency (cut-out dish photos get a dish-shaped shadow).
    if (sc && !isThumb(ctx)) img.style.filter = `drop-shadow(${num(c.shadow_offset_x)}px ${num(c.shadow_offset_y, 18)}px ${num(c.shadow_blur, 30) / 2}px ${sc})`;
    return box;
  };
  R.logo = R.image;

  R.background_image = (c, ctx) => {
    const url = mediaUrl(ctx, c.media_id, isThumb(ctx));
    const box = h('div', { position: 'absolute', inset: '0', overflow: 'hidden' });
    if (!url) box.append(placeholder(ctx, 'wallpaper', 'Background image'));
    else { const i = h('img', { width: '100%', height: '100%', objectFit: fitOf(c.fit), filter: num(c.blur) ? `blur(${num(c.blur)}px)` : null, display: 'block' }); i.src = url; i.draggable = false; box.append(i); }
    box.append(h('div', { position: 'absolute', inset: '0', background: withAlpha(c.overlay_color || '#000000', clamp(num(c.overlay_opacity), 0, 1)) }));
    return box;
  };

  R.image_carousel = (c, ctx) => {
    const items = arr(c.items).filter((i) => i && i.media_id);
    if (!items.length) return placeholder(ctx, 'view_carousel', 'Add images');
    const box = h('div', { position: 'absolute', inset: '0', overflow: 'hidden', borderRadius: num(c.border_radius) + 'px', background: '#000' });
    const ms = clamp(num(c.transition_ms, 800), 0, 5000);
    let idx = 0;
    const show = () => {
      const it = items[idx % items.length];
      const img = h('img', { position: 'absolute', inset: '0', width: '100%', height: '100%', objectFit: fitOf(it.fit || c.fit), opacity: '0', transition: `opacity ${ms}ms ease, transform ${ms}ms ease` });
      img.src = mediaUrl(ctx, it.media_id, isThumb(ctx)) || ''; img.draggable = false;
      const tr = c.transition || 'fade';
      if (isLive(ctx) && box.childElementCount) img.style.transform = tr.startsWith('slide') ? 'translateX(30%)' : tr === 'zoom' ? 'scale(1.15)' : 'none';
      box.append(img);
      requestAnimationFrame(() => requestAnimationFrame(() => { img.style.opacity = '1'; img.style.transform = 'none'; }));
      while (box.childElementCount > 2) box.firstElementChild.remove();
      if (!isLive(ctx)) { img.style.transition = 'none'; img.style.opacity = '1'; }
    };
    show();
    if (isLive(ctx) && items.length > 1) {
      const next = () => {
        const d = clamp(num(items[idx % items.length].duration, num(c.default_duration, 5)), 1, 3600) * 1000 + num(c.pause_ms);
        const t = setTimeout(() => {
          if (!box.isConnected) return;
          if (!bool(c.loop, true) && idx >= items.length - 1) return;
          idx = (idx + 1) % items.length; show(); next();
        }, d);
        ctx.timers.push(() => clearTimeout(t));
      };
      next();
    }
    return box;
  };

  R.video = (c, ctx) => {
    const ids = arr(c.items).map((i) => i && i.media_id).filter(Boolean);
    if (c.media_id && !ids.includes(c.media_id)) ids.unshift(c.media_id);
    if (!ids.length) return placeholder(ctx, 'smart_display', 'Add a video');
    const box = h('div', { position: 'absolute', inset: '0', overflow: 'hidden', borderRadius: num(c.border_radius) + 'px', background: '#000' });
    const m0 = (ctx.media || {})[ids[0]] || {};
    if (!isLive(ctx)) {
      if (m0.thumbnail_url) { const i = h('img', { width: '100%', height: '100%', objectFit: fitOf(c.fit), display: 'block' }); i.src = m0.thumbnail_url; box.append(i); }
      box.append(h('div', { position: 'absolute', inset: '0', display: 'flex', alignItems: 'center', justifyContent: 'center' }, ico('play_circle', 140, 'rgba(255,255,255,.85)')));
      return box;
    }
    let i = 0;
    const v = h('video', { width: '100%', height: '100%', objectFit: fitOf(c.fit), display: 'block' });
    v.muted = bool(c.muted, true); v.playsInline = true; v.autoplay = bool(c.autoplay, true);
    const loopAll = bool(c.loop, true);
    const play = () => playVideo(v, ctx, ids[i % ids.length], { loop: ids.length === 1 && loopAll && !c.end_sec, startSec: num(c.start_sec), autoplay: bool(c.autoplay, true) });
    v.addEventListener('ended', () => { i++; if (i < ids.length || loopAll) play(); });
    v.addEventListener('timeupdate', () => { if (c.end_sec && v.currentTime >= num(c.end_sec)) { v.pause(); v.dispatchEvent(new Event('ended')); } });
    // Several videos in one widget: download all of them up front so switching never stalls.
    if (ids.length > 1) ids.forEach((id) => VideoCache.ensure((ctx.media || {})[id] || {}, id, mediaUrl(ctx, id)));
    play();
    box.append(v);
    ctx.timers.push(() => { v.pause(); v.removeAttribute('src'); v.load(); });
    return box;
  };

  function textWidget(c, ctx, heading) {
    const css = textCss(c, heading ? 96 : 40, heading ? 700 : 400);
    const align = c.align || (heading ? 'center' : 'left');
    const ta = { left: 'left', start: 'left', right: 'right', end: 'right', justify: 'justify' }[align] || 'center';
    const p = h('div', { ...css, whiteSpace: 'pre', textAlign: ta });
    if (c.text_direction === 'rtl') p.dir = 'rtl';
    const spans = arr(c.spans);
    if (spans.length) {
      for (const s of spans) p.append(h('span', { fontWeight: bool(s.bold) ? '700' : null, fontStyle: bool(s.italic) ? 'italic' : null, textDecoration: bool(s.underline) ? 'underline' : null, color: color(s.color) }, str(s.text)));
    } else p.textContent = str(c.text);
    const va = c.vertical_align || (heading ? 'center' : 'top');
    const box = panel(c, num(c.padding), { opacity: String(clamp(num(c.opacity, 1), 0, 1)), overflow: 'visible' });
    box.append(fit(p, { ax: ta === 'left' ? 0 : ta === 'right' ? 1 : 0.5, ay: va === 'top' ? 0 : va === 'bottom' ? 1 : 0.5 }));
    box.firstChild.style.overflow = 'visible';
    return box;
  }
  R.heading = (c, ctx) => textWidget(c, ctx, true);
  R.text = (c, ctx) => textWidget(c, ctx, false);

  R.ticker = (c, ctx) => {
    const css = textCss(c, 42, 600);
    const msgs = arr(c.messages).map(String).filter(Boolean);
    const sep = str(c.separator, '•');
    const text = msgs.join(`     ${sep}     `) || ' ';
    const box = h('div', { position: 'absolute', inset: '0', background: color(c.background_color), overflow: 'hidden', display: 'flex', alignItems: 'center' });
    const dir = c.direction || 'left';
    const speed = clamp(num(c.speed, 120), 5, 2000), gap = num(c.gap, 80);
    if (dir === 'up' || dir === 'down') {
      const col = h('div', { position: 'absolute', left: '0', right: '0', top: '0' });
      const list = msgs.length ? msgs : [' '];
      [...list, ...list].forEach((m) => col.append(h('div', { ...css, height: '100%', display: 'flex', alignItems: 'center', justifyContent: 'center', whiteSpace: 'nowrap', overflow: 'hidden' }, m)));
      box.append(col);
      requestAnimationFrame(() => {
        const H = box.clientHeight || 100;
        [...col.children].forEach((d) => (d.style.height = H + 'px'));
        if (isLive(ctx)) col.animate([{ transform: `translateY(${dir === 'down' ? -H * list.length : 0}px)` }, { transform: `translateY(${dir === 'down' ? 0 : -H * list.length}px)` }], { duration: (H * list.length / speed) * 1000, iterations: Infinity });
      });
      return box;
    }
    const row = h('div', { display: 'flex', whiteSpace: 'nowrap', willChange: 'transform' });
    const copy = () => h('span', { ...css, paddingRight: gap + 'px', flex: 'none' }, text);
    row.append(copy(), copy());
    box.append(row);
    if (isLive(ctx)) {
      requestAnimationFrame(() => {
        const one = row.firstElementChild.offsetWidth || 1000;
        const copies = Math.max(2, Math.ceil((box.clientWidth || 1920) / one) + 1);
        while (row.childElementCount < copies) row.append(copy());
        const kf = dir === 'right' ? [{ transform: `translateX(${-one}px)` }, { transform: 'translateX(0)' }] : [{ transform: 'translateX(0)' }, { transform: `translateX(${-one}px)` }];
        const anim = row.animate(kf, { duration: clamp((one / speed) * 1000, 500, 3600000), iterations: Infinity });
        ctx.timers.push(() => anim.cancel());
      });
    }
    return box;
  };

  R.announcement = (c) => {
    const accent = color(c.accent_color, TEAL), title = color(c.title_color, '#FFFFFF'), body = color(c.color, '#E5F5F3');
    const inner = h('div', { fontFamily: fam(c.font_family) },
      h('div', { display: 'flex', alignItems: 'center', gap: '16px', marginBottom: '24px' }, ico('campaign', 60, accent), h('div', { color: title, fontSize: '56px', fontWeight: '700' }, str(c.title, 'Announcements'))),
      arr(c.items).map((it) => h('div', { display: 'flex', gap: '20px', marginBottom: '22px' },
        h('div', { width: '8px', minHeight: '70px', background: accent, borderRadius: '4px', flex: 'none', marginTop: '4px' }),
        h('div', null, h('div', { color: title, fontSize: '40px', fontWeight: '700' }, str(obj(it).title)), obj(it).body ? h('div', { color: body, fontSize: '34px', lineHeight: '1.35' }, str(it.body)) : null))));
    const p = panel(c, 36); p.append(fit(inner, { width: 900, ax: 0, ay: 0 })); return p;
  };

  R.quote = (c, ctx) => {
    const quotes = arr(c.quotes).map(obj);
    if (!quotes.length) return placeholder(ctx, 'format_quote', 'Add quotes');
    const box = h('div', { position: 'absolute', inset: '0', padding: '24px', boxSizing: 'border-box' });
    const rotate = clamp(num(c.rotate_seconds, 15), 2, 86400);
    const css = textCss(c, 56, 500);
    every(ctx, box, rotate * 1000, () => {
      const day = Math.floor((Date.now() - new Date(new Date().getFullYear(), 0, 1)) / 864e5);
      const q = quotes[c.mode === 'daily' ? day % quotes.length : Math.floor(Date.now() / (rotate * 1000)) % quotes.length];
      const inner = h('div', { textAlign: 'center' }, ico('format_quote', 90, color(c.accent_color, TEAL)),
        h('div', { ...css, fontStyle: 'italic', textAlign: c.align || 'center' }, `“${str(q.text)}”`),
        q.author ? h('div', { ...css, fontSize: num(c.font_size, 56) * 0.55 + 'px', marginTop: '18px', opacity: '.75' }, '— ' + q.author) : null);
      box.replaceChildren(fit(inner, { width: 1400 })); refit(box);
    });
    return box;
  };

  R.daily_message = (c, ctx) => {
    const msgs = arr(c.messages).map(String);
    if (!msgs.length) return placeholder(ctx, 'self_improvement', 'Add messages');
    const day = Math.floor((Date.now() - new Date(2020, 0, 1)) / 864e5);
    const box = h('div', { position: 'absolute', inset: '0', padding: '16px', boxSizing: 'border-box' });
    box.append(fit(h('div', { ...textCss(c, 48, 600), textAlign: c.align || 'center' }, msgs[day % msgs.length]), { width: 1200 }));
    return box;
  };

  R.emergency = (c, ctx) => {
    const col = color(c.color, '#FFFFFF');
    const box = h('div', { position: 'absolute', inset: '0', background: color(c.background_color, '#B00020'), padding: '48px', boxSizing: 'border-box', animation: bool(c.flash, true) && isLive(ctx) ? 'sgFlash 1.8s ease-in-out infinite' : null });
    box.append(fit(h('div', { textAlign: 'center', color: col, fontFamily: fam(c.font_family) }, ico('warning', 160, col),
      h('div', { fontSize: '120px', fontWeight: '800', marginTop: '16px' }, str(c.title, 'Attention')),
      c.message ? h('div', { fontSize: '56px', lineHeight: '1.3', marginTop: '24px' }, str(c.message)) : null), { width: 1600 }));
    return box;
  };

  R.clock = (c, ctx) => {
    const box = h('div', { position: 'absolute', inset: '0' });
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL);
    const tz = !c.timezone || c.timezone === 'device' ? ctx.timezone : c.timezone;
    if (c.style === 'analog') {
      const NS = 'http://www.w3.org/2000/svg';
      const svg = document.createElementNS(NS, 'svg'); svg.setAttribute('viewBox', '-100 -100 200 200');
      Object.assign(svg.style, { position: 'absolute', inset: '0', width: '100%', height: '100%' });
      let ticks = `<circle r="97" fill="${withAlpha(col, 0.08)}" stroke="${withAlpha(col, 0.6)}" stroke-width="2.5"/>`;
      for (let i = 0; i < 60; i++) { const a = i * Math.PI / 30, big = i % 5 === 0, r1 = big ? 80 : 86; ticks += `<line x1="${Math.sin(a) * r1}" y1="${-Math.cos(a) * r1}" x2="${Math.sin(a) * 91}" y2="${-Math.cos(a) * 91}" stroke="${withAlpha(col, big ? 0.9 : 0.4)}" stroke-width="${big ? 2.5 : 1}" stroke-linecap="round"/>`; }
      const hand = (a, len, w, cc) => `<line x1="0" y1="0" x2="${Math.sin(a) * len}" y2="${-Math.cos(a) * len}" stroke="${cc}" stroke-width="${w}" stroke-linecap="round"/>`;
      box.append(svg);
      every(ctx, box, 1000, () => {
        const z = zoned(tz);
        svg.innerHTML = ticks + hand((z.h % 12 + z.m / 60) * Math.PI / 6, 50, 5, col) + hand((z.m + z.s / 60) * Math.PI / 30, 75, 3.5, col) +
          (bool(c.show_seconds, true) ? hand(z.s * Math.PI / 30, 82, 1.2, accent) : '') + `<circle r="4" fill="${accent}"/>`;
      });
      return box;
    }
    const css = textCss(c, 120, 600);
    const align = c.align || 'center';
    every(ctx, box, 1000, () => {
      const z = zoned(tz);
      const inner = h('div', { textAlign: align, whiteSpace: 'nowrap' }, h('div', css, fmt(z, timeFmt(c))),
        bool(c.show_date, true) ? h('div', { ...css, fontSize: num(c.font_size, 120) * 0.32 + 'px', fontWeight: '500', color: withAlpha(col, 0.8), textShadow: css.textShadow }, fmt(z, str(c.date_format, 'EEEE, d MMMM yyyy'))) : null);
      box.replaceChildren(fit(inner, { ax: align === 'left' ? 0 : align === 'right' ? 1 : 0.5 })); refit(box);
    });
    return box;
  };

  R.world_clock = (c, ctx) => {
    const box = h('div', { position: 'absolute', inset: '0' });
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL);
    every(ctx, box, 15000, () => {
      const inner = h('div', { display: 'flex', fontFamily: fam(c.font_family) }, arr(c.zones).map(obj).map((z) => h('div', { padding: '0 40px', textAlign: 'center' },
        h('div', { color: accent, fontSize: '30px', fontWeight: '700', letterSpacing: '3px' }, str(z.label).toUpperCase()),
        h('div', { color: col, fontSize: '72px', fontWeight: '600' }, fmt(zoned(z.timezone), timeFmt(c))))));
      box.replaceChildren(fit(inner)); refit(box);
    });
    return box;
  };

  R.countdown = (c, ctx) => {
    const box = h('div', { position: 'absolute', inset: '0' });
    const target = new Date(str(c.target));
    if (isNaN(target)) return placeholder(ctx, 'hourglass_bottom', 'Set a target date');
    const css = textCss(c, 96, 700), accent = color(c.accent_color, TEAL), fs = num(c.font_size, 96);
    every(ctx, box, 1000, () => {
      const diff = Math.floor((target - Date.now()) / 1000);
      let inner;
      if (diff < 0) inner = h('div', css, str(c.finished_text, "It's time!"));
      else {
        const days = bool(c.show_days, true);
        const parts = [days ? ['DAYS', Math.floor(diff / 86400)] : null, ['HOURS', days ? Math.floor(diff / 3600) % 24 : Math.floor(diff / 3600)], ['MIN', Math.floor(diff / 60) % 60], bool(c.show_seconds, true) ? ['SEC', diff % 60] : null].filter(Boolean);
        inner = h('div', { textAlign: 'center' }, c.label ? h('div', { ...css, fontSize: fs * 0.4 + 'px', fontWeight: '500' }, str(c.label)) : null,
          h('div', { display: 'flex' }, parts.map(([l, v]) => h('div', { margin: '0 14px', padding: '16px 28px', background: withAlpha(accent, 0.18), borderRadius: '24px', textAlign: 'center' },
            h('div', css, pad2(v)), h('div', { ...css, fontSize: fs * 0.25 + 'px', letterSpacing: '4px', color: accent }, l)))));
      }
      box.replaceChildren(fit(inner)); refit(box);
    });
    return box;
  };

  R.countup = (c, ctx) => {
    const start = new Date(str(c.start));
    if (isNaN(start)) return placeholder(ctx, 'timer', 'Set a start date');
    const box = h('div', { position: 'absolute', inset: '0' });
    const css = textCss(c, 96, 700);
    every(ctx, box, 1000, () => {
      const s = Math.max(0, Math.floor((Date.now() - start) / 1000));
      const v = { hours: Math.floor(s / 3600), minutes: Math.floor(s / 60), hms: `${Math.floor(s / 3600)}:${pad2(Math.floor(s / 60) % 60)}:${pad2(s % 60)}` }[c.unit] ?? Math.floor(s / 86400);
      box.replaceChildren(fit(h('div', { textAlign: 'center' }, h('div', css, v), c.label ? h('div', { ...css, fontSize: num(c.font_size, 96) * 0.35 + 'px', fontWeight: '500' }, str(c.label)) : null))); refit(box);
    });
    return box;
  };

  R.calendar = (c) => {
    const now = new Date(), y = now.getFullYear(), m = now.getMonth();
    const startDow = clamp(num(c.first_day_of_week, 1), 1, 7);
    const firstWd = ((new Date(y, m, 1).getDay() + 6) % 7) + 1;
    const offset = (firstWd - startDow + 7) % 7, days = new Date(y, m + 1, 0).getDate();
    const col = color(c.color, '#FFFFFF'), hi = color(c.highlight_color, TEAL);
    const evDays = new Set(arr(c.events).map((e) => new Date(str(obj(e).date))).filter((d) => !isNaN(d) && d.getMonth() === m && d.getFullYear() === y).map((d) => d.getDate()));
    const grid = h('div', { display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)' });
    for (let i = 0; i < 7; i++) grid.append(h('div', { textAlign: 'center', color: withAlpha(col, 0.6), fontSize: '26px', paddingBottom: '8px' }, DAYS[(startDow - 1 + i) % 7].slice(0, 2)));
    for (let i = 0; i < offset; i++) grid.append(h('div'));
    for (let d = 1; d <= days; d++) {
      const today = d === now.getDate();
      grid.append(h('div', { height: '80px', margin: '3px', borderRadius: '16px', background: today ? hi : null, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', fontSize: '30px', fontWeight: today ? '700' : '400' },
        String(d), evDays.has(d) ? h('div', { width: '8px', height: '8px', borderRadius: '50%', background: today ? '#fff' : hi }) : null));
    }
    const inner = h('div', { color: col, fontFamily: fam(c.font_family) }, h('div', { textAlign: 'center', fontSize: '44px', fontWeight: '700', marginBottom: '18px' }, `${MONTHS[m]} ${y}`), grid);
    const p = panel(c, 28); p.append(fit(inner, { width: 700 })); return p;
  };

  R.daily_schedule = (c, ctx) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL);
    const p = panel(c, 32);
    every(ctx, p, 30000, () => {
      const z = zoned(ctx.timezone), hm = `${pad2(z.h)}:${pad2(z.m)}`;
      const inner = h('div', { color: col, fontFamily: fam(c.font_family), fontSize: '34px' },
        c.title ? h('div', { fontSize: '50px', fontWeight: '700', marginBottom: '22px' }, str(c.title)) : null,
        arr(c.items).map(obj).map((it) => {
          const cur = bool(c.highlight_current, true) && hm >= str(it.start) && hm < str(it.end, '99:99');
          return h('div', { display: 'flex', alignItems: 'center', marginBottom: '14px', padding: '18px 24px', borderRadius: '20px', background: cur ? accent : withAlpha(col, 0.06) },
            h('div', { width: '230px', flex: 'none', fontWeight: '700', color: cur ? '#fff' : accent }, str(it.start) + (it.end ? ' – ' + it.end : '')),
            h('div', { flex: '1' }, h('div', { fontWeight: '600', color: cur ? '#fff' : col }, str(it.title)), it.subtitle ? h('div', { fontSize: '26px', opacity: '.75', color: cur ? '#fff' : col }, str(it.subtitle)) : null),
            cur ? h('div', { fontSize: '24px', fontWeight: '800', color: '#fff', letterSpacing: '2px' }, 'NOW') : null);
        }));
      p.replaceChildren(fit(inner, { width: 900, ay: 0 })); refit(p);
    });
    return p;
  };

  // ---------- network widgets
  const cache = {};
  async function cachedFetch(url, maxAgeMs, text = false) {
    const k = url + text; const hit = cache[k];
    if (hit && Date.now() - hit.t < maxAgeMs) return hit.v;
    const r = await fetch(url); if (!r.ok) throw new Error('HTTP ' + r.status);
    const v = text ? await r.text() : await r.json(); cache[k] = { t: Date.now(), v }; return v;
  }
  const W_ICON = (code) => (code === 0 ? 'sunny' : code <= 2 ? 'partly_cloudy_day' : code === 3 ? 'cloud' : code <= 48 ? 'foggy' : code <= 67 ? 'rainy' : code <= 77 ? 'weather_snowy' : code <= 82 ? 'rainy' : 'thunderstorm');
  const W_LABEL = (code) => (code === 0 ? 'Clear sky' : code <= 2 ? 'Partly cloudy' : code === 3 ? 'Overcast' : code <= 48 ? 'Fog' : code <= 57 ? 'Drizzle' : code <= 67 ? 'Rain' : code <= 77 ? 'Snow' : code <= 82 ? 'Showers' : 'Thunderstorm');
  function netBox(c, ctx, pad, icon, refreshMs, load, draw) {
    const p = panel(c, pad);
    const msg = (t) => { p.replaceChildren(fit(h('div', { color: color(c.color, '#FFFFFF'), fontSize: '34px', textAlign: 'center', fontFamily: fam(c.font_family) }, ico(icon, 70, color(c.accent_color, TEAL)), h('div', null, t)))); refit(p); };
    if (isThumb(ctx)) { msg(''); return p; }
    msg('Loading…');
    const run = () => load().then((d) => { if (p.isConnected || !ctx.attached) { p.replaceChildren(draw(d)); refit(p); } }).catch((e) => msg(ctx.mode === 'live' ? '' : 'Could not load: ' + e.message));
    setTimeout(run, 0);
    if (isLive(ctx)) { const t = setInterval(() => (p.isConnected ? run() : clearInterval(t)), refreshMs); ctx.timers.push(() => clearInterval(t)); }
    return p;
  }

  R.weather = (c, ctx) => {
    const imperial = c.units === 'imperial', days = clamp(num(c.forecast_days, 3), 1, 7), unit = imperial ? '°F' : '°C';
    const url = `https://api.open-meteo.com/v1/forecast?latitude=${num(c.latitude)}&longitude=${num(c.longitude)}&current=temperature_2m,relative_humidity_2m,wind_speed_10m,weather_code&daily=weather_code,temperature_2m_max,temperature_2m_min&timezone=auto&forecast_days=${days + 1}${imperial ? '&temperature_unit=fahrenheit&wind_speed_unit=mph' : ''}`;
    const refresh = clamp(num(c.refresh_minutes, 30), 5, 1440) * 60000;
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL);
    return netBox(c, ctx, 28, 'partly_cloudy_day', refresh, () => cachedFetch(url, refresh), (d) => {
      const cur = obj(d.current), daily = obj(d.daily);
      const fc = [];
      for (let i = 1; i <= days && i < arr(daily.time).length; i++) {
        const dt = new Date(daily.time[i] + 'T12:00');
        fc.push(h('div', { textAlign: 'center', padding: '0 18px' }, h('div', { fontSize: '28px', opacity: '.8' }, DAYS[(dt.getDay() + 6) % 7].slice(0, 3)), ico(W_ICON(daily.weather_code[i]), 56, accent),
          h('div', { fontSize: '28px', fontWeight: '600' }, `${Math.round(daily.temperature_2m_max[i])}° / ${Math.round(daily.temperature_2m_min[i])}°`)));
      }
      const inner = h('div', { color: col, fontFamily: fam(c.font_family), fontSize: '34px' },
        h('div', { fontSize: '36px', fontWeight: '600', opacity: '.9' }, str(c.location_name)),
        h('div', { display: 'flex', alignItems: 'center', gap: '20px' }, ico(W_ICON(cur.weather_code), 140, accent), h('div', null, h('div', { fontSize: '110px', fontWeight: '700', lineHeight: '1' }, Math.round(num(cur.temperature_2m)) + unit), h('div', null, W_LABEL(num(cur.weather_code))))),
        h('div', { display: 'flex', gap: '30px', fontSize: '28px', opacity: '.85', margin: '10px 0' }, bool(c.show_humidity, true) ? h('span', null, ico('humidity_percentage', 30), ' ', Math.round(num(cur.relative_humidity_2m)) + '%') : null,
          bool(c.show_wind, true) ? h('span', null, ico('air', 30), ' ', Math.round(num(cur.wind_speed_10m)) + (imperial ? ' mph' : ' km/h')) : null),
        bool(c.show_forecast, true) ? h('div', { display: 'flex', marginTop: '10px' }, fc) : null);
      return fit(inner);
    });
  };

  function parseFeed(xml) {
    const doc = new DOMParser().parseFromString(xml, 'text/xml');
    const items = [...doc.querySelectorAll('item, entry')];
    const src = doc.querySelector('channel > title, feed > title');
    return items.map((n) => {
      const media = n.querySelector('enclosure[url], content[url], thumbnail[url]');
      return { title: n.querySelector('title')?.textContent?.trim() || '', image: media?.getAttribute('url') || '', source: src?.textContent?.trim() || '' };
    }).filter((i) => i.title);
  }
  R.rss_feed = (c, ctx) => {
    if (!c.url) return placeholder(ctx, 'rss_feed', 'Enter a feed URL');
    const refresh = clamp(num(c.refresh_minutes, 15), 1, 1440) * 60000, rotate = clamp(num(c.rotate_seconds, 8), 2, 3600) * 1000;
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL);
    return netBox(c, ctx, 30, 'rss_feed', refresh, () => cachedFetch(c.url, refresh, true).then(parseFeed), (items) => {
      items = items.slice(0, clamp(num(c.max_items, 10), 1, 50));
      const box = h('div', { position: 'relative', width: '100%', height: '100%' });
      every(ctx, box, rotate, () => {
        const it = items[Math.floor(Date.now() / rotate) % Math.max(1, items.length)] || { title: 'No headlines' };
        box.replaceChildren(h('div', { display: 'flex', gap: '28px', height: '100%', alignItems: 'center', color: col, fontFamily: fam(c.font_family) },
          bool(c.show_image, true) && it.image ? h('img', { height: '100%', maxWidth: '40%', objectFit: 'cover', borderRadius: '16px' }) : null,
          h('div', { flex: '1', minWidth: '0' }, bool(c.show_source, true) && it.source ? h('div', { color: accent, fontWeight: '700', fontSize: '26px', letterSpacing: '2px' }, it.source.toUpperCase()) : null,
            h('div', { fontSize: '44px', fontWeight: '700', lineHeight: '1.25' }, it.title))));
        const img = box.querySelector('img'); if (img) img.src = it.image;
      });
      return box;
    });
  };


  // ---------- The Hashir: masjid widgets (live data from api/hashir/feed.php)
  const MPRAYERS = [['fajr', 'Fajr', 'الفجر'], ['sunrise', 'Sunrise', 'الشروق'], ['dhuhr', 'Dhuhr', 'الظهر'], ['asr', 'Asr', 'العصر'], ['maghrib', 'Maghrib', 'المغرب'], ['isha', 'Isha', 'العشاء']];
  // Shown in the editor and template thumbnails until a mosque is chosen (never on a TV).
  const MSAMPLE = (() => {
    const t = { fajr: { adhan: '05:45', iqamah: '06:15' }, sunrise: '07:10', dhuhr: { adhan: '12:30', iqamah: '13:15' }, asr: { adhan: '15:45', iqamah: '16:15' }, maghrib: { adhan: '18:05', iqamah: '18:10' }, isha: { adhan: '19:30', iqamah: '20:00' }, sunset: '18:05' };
    const d = new Date(), iso = (x) => `${x.getFullYear()}-${pad2(x.getMonth() + 1)}-${pad2(x.getDate())}`;
    const days = [0, 1, 2].map((i) => { const x = new Date(d.getTime() + i * 864e5); return { date: iso(x), times: t, islamic_date: '' }; });
    return { sample: true, venue: { name: 'Your Masjid', address: '123 Main Street', city: 'Your City', state: '', phone: '+1 555 0100', website: 'www.yourmasjid.org', logo: '', timezone: null }, today: days[0].date, hijri_date: '15 Rajab 1448',
      prayer_days: days, jummah: { sessions: [{ khutbah: '13:00', salah: '13:30', imam: 'Imam name', place: '' }, { khutbah: '14:00', salah: '14:30', imam: '', place: 'Basement hall' }], stale: false },
      announcements: [{ title: 'Weekend Quran classes', body: 'Registration is open for children aged 6–14. Speak to the office after Jumu\'ah.', image: '', date: days[0].date }],
      events: [{ title: 'Family night', when: 'Sat · 7:00 PM', category: 'Community Events', summary: 'Dinner and a short talk for the whole family.', image: '' }], programs: [] };
  })();
  const mfeedUrl = (id) => str((window.SIGNAGE || {}).api, '../api/') + 'hashir/feed.php?venue_id=' + encodeURIComponent(id);
  async function mfeed(id, maxAgeMs) {
    const key = 'sg_hashir_' + id;
    try {
      const j = await cachedFetch(mfeedUrl(id), maxAgeMs);
      if (!j || !j.status) throw new Error((j && j.message) || 'No data');
      try { localStorage.setItem(key, JSON.stringify(j.data)); } catch (e) { /* storage full / private mode */ }
      return j.data;
    } catch (e) {
      try { const s = localStorage.getItem(key); if (s) return JSON.parse(s); } catch (e2) { /* ignore */ }   // offline: last good copy
      throw e;
    }
  }
  const mmin = (hm) => { const m = /^(\d{1,2}):(\d{2})/.exec(str(hm)); return m ? +m[1] * 60 + +m[2] : null; };
  function mtime(hm, format) {
    const m = mmin(hm); if (m === null) return '—';
    const hh = Math.floor(m / 60), mm = m % 60;
    return format === '24h' ? `${pad2(hh)}:${pad2(mm)}` : `${hh % 12 || 12}:${pad2(mm)} ${hh < 12 ? 'AM' : 'PM'}`;
  }
  const mtoday = (z) => `${z.Y}-${pad2(z.M)}-${pad2(z.D)}`;
  function mday(feed, z, offset = 0) {
    const days = arr(feed.prayer_days);
    const want = new Date(Date.UTC(z.Y, z.M - 1, z.D + offset)).toISOString().slice(0, 10);
    return days.find((d) => d.date === want) || null;
  }
  const mtz = (feed, ctx) => (feed.venue && feed.venue.timezone) || ctx.timezone || null;
  /** Next adhan/iqamah from now (today, then tomorrow's Fajr). mode: auto | adhan | iqamah */
  function mnext(feed, z, mode = 'auto') {
    const nowS = z.h * 3600 + z.m * 60 + z.s;
    for (let off = 0; off <= 1; off++) {
      const d = mday(feed, z, off); if (!d) continue;
      const evs = [];
      for (const [k, name] of MPRAYERS) {
        if (k === 'sunrise') continue;
        const t = obj(obj(d.times)[k]); const fri = (z.wd + off) % 7 === 5 && k === 'dhuhr' && arr(obj(feed.jummah).sessions).length;
        const label = fri ? 'Jumu\'ah' : name;
        if (fri) { const s = obj(arr(feed.jummah.sessions)[0]); if (mmin(s.khutbah) !== null) evs.push({ k, name: label, kind: 'Khutbah', hm: s.khutbah }); if (mmin(s.salah) !== null) evs.push({ k, name: label, kind: 'Salah', hm: s.salah }); continue; }
        if (mode !== 'iqamah' && mmin(t.adhan) !== null) evs.push({ k, name: label, kind: 'Adhan', hm: t.adhan });
        if (mode !== 'adhan' && mmin(t.iqamah) !== null) evs.push({ k, name: label, kind: 'Iqamah', hm: t.iqamah });
        if (mode === 'iqamah' && mmin(t.iqamah) === null && mmin(t.adhan) !== null) evs.push({ k, name: label, kind: 'Adhan', hm: t.adhan });
      }
      evs.sort((a, b) => mmin(a.hm) - mmin(b.hm));
      for (const e of evs) { const s = mmin(e.hm) * 60 + off * 86400; if (s > nowS) return { ...e, left: s - nowS, tomorrow: off === 1 }; }
    }
    return null;
  }
  const mleft = (s, secs) => { const hh = Math.floor(s / 3600), mm = Math.floor((s % 3600) / 60), ss = s % 60; return secs ? `${hh ? hh + ':' : ''}${hh ? pad2(mm) : mm}:${pad2(ss)}` : (hh ? `${hh} h ${mm} min` : `${Math.max(1, mm)} min`); };

  /** Panel that loads the feed (or sample data in the editor) and redraws every tickMs. */
  function masjidBox(c, ctx, pad, tickMs, draw) {
    const p = panel(c, pad);
    const col = color(c.color, '#FFFFFF');
    const msg = (t, icon = 'mosque') => { p.replaceChildren(fit(h('div', { color: col, fontSize: '34px', textAlign: 'center', fontFamily: fam(c.font_family), opacity: '.8' }, ico(icon, 70, color(c.accent_color, TEAL)), h('div', null, t)))); refit(p); };
    const vid = parseInt(c.venue_id, 10);
    const start = (feed) => {
      every(ctx, p, tickMs, () => {
        if (!p.isConnected && ctx.attached) return;
        try { p.replaceChildren(draw(feed)); refit(p); } catch (e) { console.warn('masjid widget', e); }
      });
    };
    if (!vid) {
      if (ctx.mode === 'live') return p;
      start(MSAMPLE);
      return p;
    }
    if (isThumb(ctx)) { start(MSAMPLE); return p; }
    msg('Loading…');
    let started = false, latest = null;
    const load = () => mfeed(vid, 5 * 60000).then((f) => { latest = f; if (!started) { started = true; start({ get: () => latest, ...f, __live: () => latest }); } }).catch((e) => { if (!started) msg(ctx.mode === 'live' ? '' : 'Could not load masjid data: ' + e.message, 'cloud_off'); });
    setTimeout(load, 0);
    if (isLive(ctx)) { const t = setInterval(() => (p.isConnected ? load() : clearInterval(t)), 5 * 60000); ctx.timers.push(() => clearInterval(t)); }
    return p;
  }
  const mcur = (feed) => (feed && feed.__live ? feed.__live() : feed);

  R.masjid_prayer_times = (c, ctx) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL), nextCol = color(c.next_color, '#F5A524');
    const horizontal = c.display_style === 'horizontal';
    return masjidBox(c, ctx, horizontal ? 24 : 34, 30000, (f) => {
      f = mcur(f);
      const z = zoned(mtz(f, ctx));
      const d = mday(f, z) || arr(f.prayer_days)[0];
      const base = { color: col, fontFamily: fam(c.font_family) };
      if (!d) return fit(h('div', { ...base, fontSize: '40px', textAlign: 'center', opacity: '.8' }, ico('schedule', 80, accent), h('div', null, 'Prayer times not published yet')));
      const nx = bool(c.highlight_next, true) ? mnext(f, z, 'adhan') : null;
      const isFri = z.wd === 5 && bool(c.friday_jummah, true) && arr(obj(f.jummah).sessions).length;
      const rows = MPRAYERS.filter(([k]) => k !== 'sunrise' || bool(c.show_sunrise, true)).map(([k, name, ar]) => {
        const t = k === 'sunrise' ? { adhan: obj(d.times).sunrise, iqamah: '' } : obj(obj(d.times)[k]);
        let label = name, arl = ar, iq = t.iqamah;
        if (k === 'dhuhr' && isFri) { label = 'Jumu\'ah'; arl = 'الجمعة'; iq = obj(f.jummah.sessions[0]).salah; }
        return { k, label, ar: arl, adhan: t.adhan, iqamah: iq, next: nx && !nx.tomorrow && nx.k === k };
      });
      const showIq = bool(c.show_iqamah, true), showAr = bool(c.show_arabic, true);
      const head = [];
      if (str(c.title)) head.push(h('div', { fontSize: horizontal ? '40px' : '52px', fontWeight: '700', marginBottom: '6px' }, str(c.title)));
      const sub = [bool(c.show_date, true) ? fmt(z, 'EEEE, d MMMM yyyy') : null, bool(c.show_hijri, true) && f.hijri_date ? f.hijri_date : null].filter(Boolean).join('  •  ');
      if (sub) head.push(h('div', { fontSize: '28px', opacity: '.8', marginBottom: '18px' }, sub));
      if (horizontal) {
        const cols = rows.map((r) => h('div', { flex: '1 1 0', textAlign: 'center', padding: '18px 12px', borderRadius: '22px', background: r.next ? nextCol : withAlpha(col, 0.07), color: r.next ? '#1D1D1D' : col, whiteSpace: 'nowrap' },
          h('div', { fontSize: '34px', fontWeight: '700' }, r.label), showAr ? h('div', { fontSize: '28px', opacity: '.8', fontFamily: "'Cairo', 'Noto Sans', sans-serif" }, r.ar) : null,
          h('div', { fontSize: '58px', fontWeight: '800', lineHeight: '1.15', marginTop: '6px' }, mtime(r.adhan, c.format)),
          showIq && r.k !== 'sunrise' ? h('div', { fontSize: '30px', fontWeight: '600', opacity: '.85' }, str(c.iqamah_label, 'Iqamah') + ' ' + mtime(r.iqamah, c.format)) : (showIq ? h('div', { fontSize: '30px', opacity: '0' }, '·') : null)));
        return fit(h('div', base, ...head, h('div', { display: 'flex', gap: '16px' }, cols)), { width: rows.length * 290, ay: 0.5, grow: true });
      }
      const grid = (a, b, cc, style = {}) => h('div', { display: 'grid', gridTemplateColumns: showIq ? '1.4fr 1fr 1fr' : '1.4fr 1fr', alignItems: 'center', gap: '10px', ...style }, a, b, showIq ? cc : null);
      const list = rows.map((r) => grid(
        h('div', null, h('span', { fontWeight: '700' }, r.label), showAr ? h('span', { opacity: '.75', marginLeft: '14px', fontSize: '0.85em', fontFamily: "'Cairo', 'Noto Sans', sans-serif" }, r.ar) : null),
        h('div', { textAlign: 'right', fontWeight: '700' }, mtime(r.adhan, c.format)),
        h('div', { textAlign: 'right', fontWeight: '700', color: r.next ? '#1D1D1D' : accent }, r.k === 'sunrise' ? '' : mtime(r.iqamah, c.format)),
        { padding: '16px 24px', borderRadius: '18px', marginBottom: '10px', background: r.next ? nextCol : withAlpha(col, 0.06), color: r.next ? '#1D1D1D' : col }));
      const header = grid(h('div', null, ''), h('div', { textAlign: 'right' }, str(c.adhan_label, 'Adhan')), h('div', { textAlign: 'right' }, str(c.iqamah_label, 'Iqamah')), { padding: '0 24px 8px', fontSize: '26px', opacity: '.7', textTransform: 'uppercase', letterSpacing: '2px' });
      return fit(h('div', { ...base, fontSize: '42px' }, ...head, header, ...list, f.sample && ctx.mode !== 'live' ? h('div', { fontSize: '22px', opacity: '.6', marginTop: '8px' }, 'Sample times — choose your mosque in the settings') : null), { width: 900, ay: 0 });
    });
  };

  R.masjid_next_prayer = (c, ctx) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, '#F5A524');
    return masjidBox(c, ctx, 26, bool(c.show_seconds, true) ? 1000 : 15000, (f) => {
      f = mcur(f);
      const z = zoned(mtz(f, ctx));
      const nx = mnext(f, z, c.next_target || 'auto');
      const base = { color: col, fontFamily: fam(c.font_family), textAlign: 'center' };
      if (!nx) return fit(h('div', { ...base, fontSize: '44px', opacity: '.8' }, 'Prayer times not published yet'));
      return fit(h('div', base,
        str(c.label) ? h('div', { fontSize: '40px', letterSpacing: '4px', textTransform: 'uppercase', opacity: '.8' }, str(c.label)) : null,
        h('div', { fontSize: '110px', fontWeight: '800', lineHeight: '1.05', color: accent }, nx.name),
        h('div', { fontSize: '46px', fontWeight: '600' }, nx.kind + (bool(c.show_time, true) ? ' · ' + mtime(nx.hm, c.format) : '') + (nx.tomorrow ? ' (tomorrow)' : '')),
        bool(c.show_countdown, true) ? h('div', { fontSize: '96px', fontWeight: '700', marginTop: '10px', fontVariantNumeric: 'tabular-nums' }, (bool(c.show_seconds, true) ? '' : 'in ') + mleft(nx.left, bool(c.show_seconds, true))) : null));
    });
  };

  R.masjid_jummah = (c, ctx, w) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, '#F5A524');
    const wide = w ? (num(w.width) * ctx.width) / Math.max(1, num(w.height) * ctx.height) > 2.2 : false;   // short, wide box → sessions side by side
    return masjidBox(c, ctx, 32, 60000, (f) => {
      f = mcur(f);
      const ss = arr(obj(f.jummah).sessions);
      const base = { color: col, fontFamily: fam(c.font_family), fontSize: '40px' };
      const items = ss.map((s, i) => h('div', { display: 'flex', alignItems: 'center', gap: '24px', padding: '18px 22px', borderRadius: '18px', background: withAlpha(col, 0.08), marginBottom: wide ? '0' : '12px', flex: wide ? '1 1 0' : null },
        ss.length > 1 ? h('div', { fontSize: '34px', fontWeight: '800', color: accent, width: '60px' }, `${i + 1}`) : null,
        h('div', { flex: '1' },
          h('div', { display: 'flex', gap: '40px' },
            bool(c.show_khutbah, true) && mmin(s.khutbah) !== null ? h('div', null, h('div', { fontSize: '24px', opacity: '.7', letterSpacing: '2px' }, 'KHUTBAH'), h('div', { fontWeight: '700' }, mtime(s.khutbah, c.format))) : null,
            mmin(s.salah) !== null ? h('div', null, h('div', { fontSize: '24px', opacity: '.7', letterSpacing: '2px' }, 'SALAH'), h('div', { fontWeight: '800', fontSize: '52px', color: accent }, mtime(s.salah, c.format))) : null),
          [bool(c.show_imam, true) && s.imam ? 'Khateeb: ' + s.imam : '', bool(c.show_place, true) && s.place ? s.place : ''].filter(Boolean).length
            ? h('div', { fontSize: '28px', opacity: '.8', marginTop: '6px' }, [bool(c.show_imam, true) && s.imam ? 'Khateeb: ' + s.imam : '', bool(c.show_place, true) && s.place ? s.place : ''].filter(Boolean).join(' · ')) : null)));
      return fit(h('div', base, str(c.title) ? h('div', { fontSize: '52px', fontWeight: '700', marginBottom: '16px' }, ico('groups', 52, accent), ' ', str(c.title)) : null,
        items.length ? (wide ? h('div', { display: 'flex', gap: '16px' }, items) : items) : h('div', { opacity: '.8' }, 'Jumu\'ah times not published yet'),
        obj(f.jummah).stale ? h('div', { fontSize: '24px', opacity: '.7', marginTop: '6px' }, 'Last published schedule — times may have changed') : null), { width: wide ? Math.max(820, ss.length * 420) : 820, ay: wide ? 0.5 : 0, grow: wide });
    });
  };

  R.masjid_profile = (c, ctx) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, '#9FE3DC');
    const align = c.align === 'center' ? 'center' : c.align === 'right' ? 'flex-end' : 'flex-start';
    return masjidBox(c, ctx, 0, 300000, (f) => {
      f = mcur(f); const v = obj(f.venue);
      const logo = bool(c.show_logo, true) && v.logo ? h('img', { height: Math.round(num(c.name_size, 64) * 2) + 'px', width: Math.round(num(c.name_size, 64) * 2) + 'px', objectFit: 'contain', borderRadius: '20px', background: '#fff', padding: '8px', boxSizing: 'border-box' }) : null;
      if (logo) { logo.onerror = () => logo.remove(); logo.src = v.logo; }
      const lines = [];
      if (bool(c.show_address, true)) lines.push([v.address, v.city, v.state].filter(Boolean).join(', '));
      if (bool(c.show_contact, false) && v.phone) lines.push(v.phone);
      if (bool(c.show_website, false) && v.website) lines.push(String(v.website).replace(/^https?:\/\//, '').replace(/\/$/, ''));
      return fit(h('div', { display: 'flex', alignItems: 'center', justifyContent: align, gap: '28px', color: col, fontFamily: fam(c.font_family), textAlign: c.align === 'center' ? 'center' : c.align === 'right' ? 'right' : 'left' },
        logo, h('div', null, bool(c.show_name, true) ? h('div', { fontSize: num(c.name_size, 64) + 'px', fontWeight: '800', lineHeight: '1.1' }, str(v.name)) : null, ...lines.filter(Boolean).map((l) => h('div', { fontSize: Math.round(num(c.name_size, 64) * 0.45) + 'px', color: accent, marginTop: '6px' }, l)))),
        { ax: c.align === 'center' ? 0.5 : c.align === 'right' ? 1 : 0 });
    });
  };

  R.masjid_date = (c, ctx) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, '#9FE3DC');
    return masjidBox(c, ctx, 0, bool(c.show_seconds, false) ? 1000 : 15000, (f) => {
      f = mcur(f);
      const z = zoned(mtz(f, ctx));
      const fmtT = c.format === '24h' ? (bool(c.show_seconds, false) ? 'HH:mm:ss' : 'HH:mm') : (bool(c.show_seconds, false) ? 'h:mm:ss a' : 'h:mm a');
      const ta = c.align === 'center' ? 'center' : c.align === 'left' ? 'left' : 'right';
      return fit(h('div', { color: col, fontFamily: fam(c.font_family), textAlign: ta },
        bool(c.show_time, true) ? h('div', { fontSize: '96px', fontWeight: '700', lineHeight: '1', fontVariantNumeric: 'tabular-nums' }, fmt(z, fmtT)) : null,
        bool(c.show_gregorian, true) ? h('div', { fontSize: '36px', marginTop: '8px' }, fmt(z, 'EEEE, d MMMM yyyy')) : null,
        bool(c.show_hijri, true) && f.hijri_date ? h('div', { fontSize: '36px', color: accent, fontWeight: '600' }, f.hijri_date) : null), { ax: ta === 'left' ? 0 : ta === 'center' ? 0.5 : 1 });
    });
  };

  function masjidRotator(c, ctx, listOf, icon, emptyText) {
    const col = color(c.color, '#E5F5F3'), accent = color(c.accent_color, '#F5A524'), titleCol = color(c.title_color, '#FFFFFF');
    const rot = clamp(num(c.rotate_seconds, 10), 3, 600) * 1000;
    return masjidBox(c, ctx, 34, rot, (f) => {
      f = mcur(f);
      const items = listOf(f).slice(0, clamp(num(c.max_items, 6), 1, 30));
      const head = str(c.title) ? h('div', { fontSize: '50px', fontWeight: '700', color: titleCol, marginBottom: '18px', display: 'flex', alignItems: 'center', gap: '14px' }, ico(icon, 50, accent), str(c.title),
        items.length > 1 ? h('span', { marginLeft: 'auto', fontSize: '26px', opacity: '.7' }, `${(Math.floor(Date.now() / rot) % items.length) + 1} / ${items.length}`) : null) : null;
      if (!items.length) return fit(h('div', { color: col, fontFamily: fam(c.font_family), fontSize: '38px' }, head, h('div', { opacity: '.75' }, str(c.empty_text) || emptyText)), { width: 900, ay: 0 });
      const it = items[Math.floor(Date.now() / rot) % items.length];
      const img = bool(c.show_image, true) && it.image ? h('img', { width: '100%', maxHeight: '420px', objectFit: 'cover', borderRadius: '20px', marginBottom: '18px', display: 'block' }) : null;
      if (img) img.src = it.image;
      return fit(h('div', { color: col, fontFamily: fam(c.font_family), fontSize: '36px', lineHeight: '1.35' }, head, img,
        it.meta ? h('div', { color: accent, fontWeight: '700', fontSize: '28px', letterSpacing: '1px', marginBottom: '6px' }, it.meta) : null,
        h('div', { fontSize: '48px', fontWeight: '700', color: titleCol, lineHeight: '1.2', marginBottom: '10px' }, it.title),
        it.body ? h('div', { opacity: '.9' }, it.body) : null), { width: 900, ay: 0 });
    });
  }
  R.masjid_announcements = (c, ctx) => masjidRotator(c, ctx, (f) => arr(f.announcements).map((a) => ({ title: str(a.title), body: str(a.body), image: str(a.image), meta: bool(c.show_date, true) && a.date ? fmt({ ...zoned(null), Y: +a.date.slice(0, 4), M: +a.date.slice(5, 7), D: +a.date.slice(8, 10) }, 'd MMMM yyyy') : '' })), 'campaign', 'No announcements right now.');
  R.masjid_events = (c, ctx) => masjidRotator(c, ctx, (f) => [...(c.kinds !== 'programs' ? arr(f.events) : []), ...(c.kinds !== 'events' ? arr(f.programs) : [])]
    .map((e) => ({ title: str(e.title), body: str(e.summary), image: str(e.image), meta: [e.category, e.when].filter(Boolean).join(' · ') })), 'event', 'No upcoming events.');

  function jsonPath(data, path) {
    let cur = data;
    for (const part of String(path || '$').replace(/^\$\.?/, '').split('.').filter(Boolean)) {
      const m = part.match(/^([^[]*)((\[\d+\])*)$/); if (!m) return null;
      if (m[1]) cur = cur?.[m[1]];
      for (const ix of (m[2].match(/\d+/g) || [])) cur = cur?.[+ix];
    }
    return cur;
  }
  R.live_data = (c, ctx) => {
    if (!c.url) return placeholder(ctx, 'monitoring', 'Enter a data URL');
    const every2 = clamp(num(c.refresh_seconds, 60), 5, 86400) * 1000;
    const css = textCss(c, 96, 700);
    return netBox(c, ctx, 0, 'monitoring', every2, () => cachedFetch(c.url, every2).then((d) => jsonPath(d, c.json_path || '$.value')), (v) => fit(h('div', { textAlign: 'center' },
      h('div', css, str(c.prefix) + str(v ?? '—') + str(c.suffix)), c.label ? h('div', { ...css, fontSize: num(c.font_size, 96) * 0.35 + 'px', fontWeight: '500' }, str(c.label)) : null)));
  };

  R.qr_code = (c) => {
    const data = str(c.data), label = str(c.label);
    const box = h('div', { position: 'absolute', inset: '0', display: 'flex', flexDirection: 'column' });
    const area = h('div', { flex: '1', minHeight: '0', display: 'flex', alignItems: 'center', justifyContent: 'center' });
    const sq = h('div', { height: '100%', aspectRatio: '1', maxWidth: '100%', background: color(c.background, '#FFFFFF'), borderRadius: num(c.border_radius, 16) + 'px', padding: num(c.padding, 16) + 'px', boxSizing: 'border-box' });
    const fg = color(c.foreground, '#202124');
    if (data && window.qrcode) {
      try {
        const q = window.qrcode(0, ['L', 'M', 'Q', 'H'].includes(c.error_correction) ? c.error_correction : 'M'); q.addData(data); q.make();
        const n = q.getModuleCount(); let path = '';
        for (let r = 0; r < n; r++) for (let col = 0; col < n; col++) if (q.isDark(r, col)) path += `M${col} ${r}h1v1h-1z`;
        sq.innerHTML = `<svg viewBox="0 0 ${n} ${n}" width="100%" height="100%" shape-rendering="crispEdges"><path d="${path}" fill="${fg}"/></svg>`;
      } catch (e) { sq.append(ico('qr_code_2', 100, fg)); }
    } else sq.append(h('div', { width: '100%', height: '100%', display: 'flex', alignItems: 'center', justifyContent: 'center' }, ico('qr_code_2', 100, fg)));
    area.append(sq); box.append(area);
    if (label) { const l = h('div', { height: '50px', flex: 'none', marginTop: '10px' }); l.append(fit(h('div', { color: color(c.label_color, '#FFFFFF'), fontSize: '30px', fontWeight: '600' }, label), { grow: false })); box.append(l); }
    return box;
  };

  R.menu_board = (c) => {
    const cols = clamp(num(c.columns, 1), 1, 3), cur = str(c.currency, '$'), f = fam(c.font_family);
    const secC = color(c.section_color, TEAL), itemC = color(c.item_color, '#FFFFFF'), descC = color(c.description_color, '#B8BEC6'), priceC = color(c.price_color, '#FFFFFF');
    const sections = arr(c.sections).map(obj), per = Math.ceil(sections.length / cols) || 1;
    const sec = (s) => h('div', null, s.name ? h('div', { color: secC, fontSize: '40px', fontWeight: '700', letterSpacing: '2px', margin: '8px 0 14px' }, str(s.name).toUpperCase()) : null,
      arr(s.items).map(obj).map((it) => h('div', { display: 'flex', alignItems: 'flex-start', gap: '20px', marginBottom: '18px' },
        h('div', { flex: '1', minWidth: '0' }, h('div', { display: 'flex', alignItems: 'center', flexWrap: 'wrap', gap: '10px' }, h('span', { color: itemC, fontSize: '36px', fontWeight: '600' }, str(it.name)),
          arr(it.tags).map((t) => h('span', { border: `1px solid ${secC}`, color: secC, borderRadius: '8px', padding: '2px 10px', fontSize: '20px', fontWeight: '700' }, String(t)))),
          it.description ? h('div', { color: descC, fontSize: '26px' }, str(it.description)) : null),
        h('div', { color: priceC, fontSize: '36px', fontWeight: '700', whiteSpace: 'nowrap' }, it.price === '' || it.price === null || it.price === undefined ? '' : cur + it.price))));
    const colsEl = h('div', { display: 'flex', gap: '40px', alignItems: 'flex-start' });
    for (let i = 0; i < cols; i++) colsEl.append(h('div', { flex: '1', minWidth: '0' }, sections.slice(i * per, i * per + per).map(sec)));
    const inner = h('div', { fontFamily: f }, c.title ? h('div', { color: color(c.title_color, '#FFFFFF'), fontSize: '64px', fontWeight: '800', marginBottom: '18px' }, str(c.title)) : null, colsEl);
    const p = panel(c, 28); p.append(fit(inner, { width: 760 * cols, ax: 0, ay: 0 })); return p;
  };

  R.price_list = (c) => {
    const cur = str(c.currency, '$'), itemC = color(c.item_color, '#FFFFFF'), priceC = color(c.price_color, TEAL);
    const inner = h('div', { fontFamily: fam(c.font_family) },
      c.title ? h('div', { color: color(c.title_color, '#FFFFFF'), fontSize: '60px', fontWeight: '800', marginBottom: '22px' }, str(c.title)) : null,
      arr(c.items).map(obj).map((it) => h('div', { display: 'flex', alignItems: 'flex-end', padding: '20px 0', borderBottom: `2px solid ${withAlpha(itemC, 0.15)}` },
        h('div', { flex: '1' }, h('div', { color: itemC, fontSize: '40px', fontWeight: '600' }, str(it.name)), it.note ? h('div', { color: withAlpha(itemC, 0.65), fontSize: '26px' }, str(it.note)) : null),
        h('div', { color: priceC, fontSize: '44px', fontWeight: '800' }, cur + str(it.price)))));
    const p = panel(c, 36); p.append(fit(inner, { width: 900, ay: 0 })); return p;
  };

  R.product_showcase = (c, ctx) => {
    const items = arr(c.items).map(obj);
    if (!items.length) return placeholder(ctx, 'shopping_bag', 'Add products');
    const rotate = clamp(num(c.rotate_seconds, 8), 2, 3600) * 1000;
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL), f = fam(c.font_family);
    const p = panel(c, 0, { display: 'flex', flexDirection: 'column' });
    every(ctx, p, isLive(ctx) ? rotate : 3600000, () => {
      const it = items[isLive(ctx) ? Math.floor(Date.now() / rotate) % items.length : 0];
      const url = mediaUrl(ctx, it.media_id, isThumb(ctx));
      const top = h('div', { flex: '3', position: 'relative', minHeight: '0' });
      if (url) { const i = h('img', { position: 'absolute', inset: '0', width: '100%', height: '100%', objectFit: 'cover' }); i.src = url; top.append(i); } else top.append(placeholder(ctx, 'image', 'Product photo'));
      if (it.badge) top.append(h('div', { position: 'absolute', top: '24px', left: '24px', background: accent, color: '#fff', borderRadius: '12px', padding: '8px 18px', fontFamily: f, fontSize: '28px', fontWeight: '800' }, str(it.badge)));
      const bottom = h('div', { flex: '2', minHeight: '0', padding: '32px', boxSizing: 'border-box' });
      bottom.append(fit(h('div', { color: col, fontFamily: f, fontSize: '40px' }, h('div', { fontSize: '60px', fontWeight: '800' }, str(it.name)), it.description ? h('div', { opacity: '.75' }, str(it.description)) : null,
        h('div', { color: accent, fontSize: '72px', fontWeight: '800', marginTop: '12px' }, str(c.currency, '$') + str(it.price))), { width: 800, ax: 0, ay: 0 }));
      p.replaceChildren(top, bottom);
      if (isLive(ctx)) p.animate([{ opacity: 0 }, { opacity: 1 }], 700);
      requestAnimationFrame(() => refit(p));
    });
    return p;
  };

  R.contact_info = (c) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL);
    const rows = [['call', c.phone], ['mail', c.email], ['language', c.website], ['location_on', c.address]].filter((r) => r[1]);
    const inner = h('div', { color: col, fontFamily: fam(c.font_family), fontSize: '38px' },
      c.title ? h('div', { fontSize: '50px', fontWeight: '700', marginBottom: '18px' }, str(c.title)) : null,
      rows.map(([i, t]) => h('div', { display: 'flex', alignItems: 'center', gap: '18px', marginBottom: '16px' },
        bool(c.show_icons, true) ? h('div', { background: withAlpha(accent, 0.2), borderRadius: '50%', padding: '12px', display: 'flex' }, ico(i, 36, accent)) : null, h('span', { whiteSpace: 'nowrap' }, str(t)))));
    const p = panel(c, 24); p.append(fit(inner, { ax: 0, ay: 0 })); return p;
  };

  R.opening_hours = (c) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL), today = ((new Date().getDay() + 6) % 7) + 1;
    const inner = h('div', { color: col, fontFamily: fam(c.font_family), fontSize: '36px' },
      h('div', { fontSize: '48px', fontWeight: '700', marginBottom: '18px' }, str(c.title, 'Opening Hours')),
      arr(c.days).map(obj).map((d) => {
        const day = clamp(num(d.day, 1), 1, 7), isToday = bool(c.highlight_today, true) && day === today, closed = bool(d.closed);
        return h('div', { display: 'flex', padding: '10px 18px', marginBottom: '4px', borderRadius: '14px', background: isToday ? accent : null },
          h('div', { flex: '1', fontWeight: isToday ? '700' : '400' }, DAYS[day - 1]),
          h('div', { fontWeight: '600', opacity: closed && !isToday ? '.5' : '1' }, closed ? str(c.closed_text, 'Closed') : `${str(d.open)} – ${str(d.close)}`));
      }));
    const p = panel(c, 30); p.append(fit(inner, { width: 640, ay: 0 })); return p;
  };

  R.location_info = (c) => {
    const col = color(c.color, '#FFFFFF'), accent = color(c.accent_color, TEAL);
    const box = h('div', { position: 'absolute', inset: '0' });
    box.append(fit(h('div', { display: 'flex', alignItems: 'center', gap: '18px', color: col, fontFamily: fam(c.font_family), fontSize: '38px' }, ico('location_on', 90, accent),
      h('div', null, c.title ? h('div', { fontSize: '46px', fontWeight: '700' }, str(c.title)) : null, h('div', null, str(c.address)), c.directions ? h('div', { fontSize: '28px', opacity: '.7' }, str(c.directions)) : null)), { ax: 0 }));
    return box;
  };

  R.shape = (c) => {
    const shape = c.shape || 'rectangle', bw = num(c.border_width);
    if (shape === 'line') return h('div', { position: 'absolute', left: '0', right: '0', top: '50%', height: Math.max(2, bw) + 'px', transform: 'translateY(-50%)', background: color(c.fill_color, '#FFFFFF') });
    const g = obj(c.gradient), cols = arr(g.colors).map((x) => color(x)).filter(Boolean);
    return h('div', {
      position: 'absolute', inset: '0', boxSizing: 'border-box', opacity: String(clamp(num(c.opacity, 1), 0, 1)),
      background: cols.length >= 2 ? `linear-gradient(${num(g.angle, 135) + 90}deg, ${cols.join(',')})` : color(c.fill_color),
      borderRadius: shape === 'circle' ? '50%' : num(c.border_radius) + 'px', border: bw > 0 ? `${bw}px solid ${color(c.border_color, '#FFFFFF')}` : null,
      boxShadow: bool(c.shadow) ? `${num(c.shadow_offset_x)}px ${num(c.shadow_offset_y, 12)}px ${num(c.shadow_blur, 30)}px ${color(c.shadow_color, '#00000055')}` : null,
    });
  };

  R.webpage = (c, ctx) => {
    if (!c.url) return placeholder(ctx, 'language', 'Enter a URL');
    if (!isLive(ctx)) return placeholder(ctx, 'language', str(c.url));
    const f = h('iframe', { position: 'absolute', inset: '0', width: '100%', height: '100%', border: '0', background: '#fff', pointerEvents: bool(c.allow_interaction) ? 'auto' : 'none' });
    f.src = c.url; f.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-forms'); f.referrerPolicy = 'no-referrer';
    const r = num(c.refresh_minutes); if (r > 0) { const t = setInterval(() => (f.isConnected ? (f.src = c.url) : clearInterval(t)), r * 60000); ctx.timers.push(() => clearInterval(t)); }
    return f;
  };
  R.custom_html = (c, ctx) => {
    if (isThumb(ctx)) return placeholder(ctx, 'code', 'Custom HTML');
    const f = h('iframe', { position: 'absolute', inset: '0', width: '100%', height: '100%', border: '0', background: 'transparent', pointerEvents: 'none' });
    f.setAttribute('sandbox', bool(c.allow_scripts) && isLive(ctx) ? 'allow-scripts' : '');
    f.srcdoc = `<!doctype html><html><head><meta charset="utf-8"><style>html,body{margin:0;background:transparent;overflow:hidden}${str(c.css)}</style></head><body>${str(c.html)}</body></html>`;
    return f;
  };


  // ---------------------------------------------------------------- animations
  // Same contract and maths as flutter_app/lib/features/widgets_library/widget_animation.dart.
  const ENTRANCES = { none: 'None', fade_in: 'Fade in', slide_up: 'Slide up', slide_down: 'Slide down', slide_left: 'Slide in from right', slide_right: 'Slide in from left',
    zoom_in: 'Zoom in', zoom_out: 'Zoom out', pop: 'Pop', bounce_in: 'Drop & bounce', flip_x: 'Flip (vertical)', flip_y: 'Flip (horizontal)', rotate_in: 'Spin in',
    blur_in: 'Blur in', wipe_right: 'Wipe right', wipe_up: 'Wipe up', typewriter: 'Typewriter' };
  const LOOPS = { none: 'None', pulse: 'Pulse', breathe: 'Breathe', float: 'Float', bounce: 'Bounce', shake: 'Shake', wobble: 'Wobble', swing: 'Swing (hanging)',
    sway: 'Sway (plant)', spin: 'Spin', heartbeat: 'Heartbeat', flash: 'Flash', tada: 'Tada', jello: 'Jello', rubber_band: 'Rubber band', ken_burns: 'Slow zoom (Ken Burns)',
    glow: 'Glow', shine: 'Shine sweep', color_cycle: 'Colour cycle' };
  const LOOP_MS = { pulse: 1600, breathe: 4000, float: 3000, bounce: 1400, shake: 2500, wobble: 2000, swing: 2400, sway: 3500, spin: 6000, heartbeat: 1500, flash: 1600,
    tada: 3000, jello: 2500, rubber_band: 2500, ken_burns: 16000, glow: 2400, shine: 3500, color_cycle: 8000 };
  const frame0 = () => ({ opacity: 1, tx: 0, ty: 0, scale: 1, sx: 1, sy: 1, rotate: 0, rotX: 0, rotY: 0, skewX: 0, blur: 0, clipX: 1, clipY: 1, brightness: 1, hue: 0, origin: 'center' });
  const easeOut = (p) => 1 - Math.pow(1 - p, 3);
  const backOut = (p) => { const c1 = 1.70158, c3 = c1 + 1; return 1 + c3 * Math.pow(p - 1, 3) + c1 * Math.pow(p - 1, 2); };
  function bounceOut(x) { const n1 = 7.5625, d1 = 2.75; if (x < 1 / d1) return n1 * x * x; if (x < 2 / d1) { x -= 1.5 / d1; return n1 * x * x + 0.75; } if (x < 2.5 / d1) { x -= 2.25 / d1; return n1 * x * x + 0.9375; } x -= 2.625 / d1; return n1 * x * x + 0.984375; }
  const wave = (t) => 0.5 - 0.5 * Math.cos(2 * Math.PI * t);
  const gauss = (t, c, w) => Math.exp(-Math.pow((t - c) / w, 2));
  function entranceFrame(name, p, chars = 20) {
    const f = frame0(); p = clamp(p, 0, 1); const e = easeOut(p), ff = Math.min(1, p * 2.5);
    switch (name) {
      case 'fade_in': f.opacity = e; break;
      case 'slide_up': f.ty = 0.6 * (1 - e); f.opacity = ff; break;
      case 'slide_down': f.ty = -0.6 * (1 - e); f.opacity = ff; break;
      case 'slide_left': f.tx = 0.6 * (1 - e); f.opacity = ff; break;
      case 'slide_right': f.tx = -0.6 * (1 - e); f.opacity = ff; break;
      case 'zoom_in': f.scale = 0.4 + 0.6 * e; f.opacity = e; break;
      case 'zoom_out': f.scale = 1.6 - 0.6 * e; f.opacity = e; break;
      case 'pop': f.scale = 0.2 + 0.8 * backOut(p); f.opacity = Math.min(1, p * 3); break;
      case 'bounce_in': f.ty = -1.2 * (1 - bounceOut(p)); f.opacity = Math.min(1, p * 4); break;
      case 'flip_x': f.rotX = 90 * (1 - e); f.opacity = ff; break;
      case 'flip_y': f.rotY = 90 * (1 - e); f.opacity = ff; break;
      case 'rotate_in': f.rotate = -180 * (1 - e); f.scale = 0.3 + 0.7 * e; f.opacity = e; break;
      case 'blur_in': f.blur = 20 * (1 - e); f.opacity = e; break;
      case 'wipe_right': f.clipX = e; break;
      case 'wipe_up': f.clipY = e; break;
      case 'typewriter': { const n = clamp(chars, 1, 200); f.clipX = Math.floor(p * n) / n; break; }
    }
    return f;
  }
  function loopFrame(name, t, k) {
    const f = frame0(); t = t - Math.floor(t); const s2 = Math.sin(2 * Math.PI * t);
    switch (name) {
      case 'pulse': f.scale = 1 + 0.06 * k * wave(t); break;
      case 'breathe': f.scale = 1 + 0.04 * k * wave(t); f.opacity = clamp(1 - 0.25 * k * wave(t), 0.1, 1); break;
      case 'float': f.ty = -0.04 * k * wave(t); break;
      case 'bounce': { const hh = t < 0.6 ? 4 * (t / 0.6) * (1 - t / 0.6) : 0; f.ty = -0.12 * k * hh; const land = gauss(t, 0.62, 0.04); f.sx = 1 + 0.06 * k * land; f.sy = 1 - 0.06 * k * land; f.origin = 'center bottom'; break; }
      case 'shake': f.tx = t < 0.4 ? 0.03 * k * Math.sin(2 * Math.PI * t * 10) : 0; break;
      case 'wobble': f.rotate = 6 * k * s2; break;
      case 'swing': f.rotate = 10 * k * s2; f.origin = 'center top'; break;
      case 'sway': f.rotate = 4 * k * s2; f.origin = 'center bottom'; break;
      case 'spin': f.rotate = 360 * t; break;
      case 'heartbeat': f.scale = 1 + 0.1 * k * (gauss(t, 0.12, 0.05) + 0.7 * gauss(t, 0.32, 0.05)); break;
      case 'flash': f.opacity = 1 - Math.min(0.9, 0.7 * k) * wave(t); break;
      case 'tada': if (t < 0.4) { const u = t / 0.4; f.scale = 1 + 0.08 * k * Math.sin(Math.PI * u); f.rotate = 3 * k * Math.sin(2 * Math.PI * u * 3) * Math.sin(Math.PI * u); } break;
      case 'jello': f.skewX = t < 0.5 ? 8 * k * Math.sin(2 * Math.PI * t * 4) * (1 - t * 2) : 0; break;
      case 'rubber_band': if (t < 0.5) { const d = 0.15 * k * Math.sin(2 * Math.PI * t * 3) * (1 - t * 2); f.sx = 1 + d; f.sy = 1 - d; } break;
      case 'ken_burns': f.scale = 1 + 0.12 * k * wave(t); f.tx = 0.03 * k * s2; break;
      case 'glow': f.brightness = 1 + 0.35 * k * wave(t); break;
      case 'color_cycle': f.hue = 360 * t; break;
    }
    return f;
  }
  function frameCss(f) {
    const persp = f.rotX || f.rotY ? 'perspective(833px) ' : '';
    const filt = [f.blur > 0.01 ? `blur(${f.blur.toFixed(2)}px)` : '', f.brightness !== 1 ? `brightness(${f.brightness.toFixed(3)})` : '', f.hue ? `hue-rotate(${f.hue.toFixed(1)}deg)` : ''].filter(Boolean).join(' ');
    return {
      transform: `translate(${(f.tx * 100).toFixed(3)}%, ${(f.ty * 100).toFixed(3)}%) ${persp}rotate(${f.rotate.toFixed(2)}deg) rotateX(${f.rotX.toFixed(2)}deg) rotateY(${f.rotY.toFixed(2)}deg) skewX(${f.skewX.toFixed(2)}deg) scale(${(f.scale * f.sx).toFixed(4)}, ${(f.scale * f.sy).toFixed(4)})`,
      opacity: String(clamp(f.opacity, 0, 1).toFixed(3)), filter: filt || 'none',
      clipPath: `inset(${((1 - f.clipY) * 100).toFixed(2)}% ${((1 - f.clipX) * 100).toFixed(2)}% 0 0)`,
    };
  }
  /** Same timeline as the app: hidden until delay → enter → hold → (replay) exit at the end of the period. */
  function entranceProgressAt(ms, delay, dur, period = 0) {
    if (ms < delay) return 0; if (ms < delay + dur) return (ms - delay) / dur;
    if (period <= 0 || ms < period - dur) return 1;
    return clamp(1 - (ms - (period - dur)) / dur, 0, 1);
  }
  const replayPeriodMs = (replay, delay, dur) => Math.max(replay * 1000, delay + dur * 2 + 500);
  function animSpec(c) {
    const loop = LOOPS[c.loop_animation] && c.loop_animation !== 'none' ? c.loop_animation : null;
    const entrance = ENTRANCES[c.animation] && c.animation !== 'none' ? c.animation : null;
    return { entrance, loop, dur: clamp(num(c.animation_duration_ms, 800), 100, 10000), delay: clamp(num(c.animation_delay_ms), 0, 60000), replay: clamp(num(c.animation_replay_seconds), 0, 3600),
      loopMs: clamp(num(c.loop_duration_ms) > 0 ? num(c.loop_duration_ms) : (LOOP_MS[loop] || 2000), 200, 120000), k: clamp(num(c.loop_intensity, 1), 0.1, 3) };
  }
  function textLength(c) {
    const spans = arr(c.spans);
    if (spans.length) return spans.reduce((a, s) => a + str(obj(s).text).length, 0) || 1;
    return clamp(str(c.text ?? c.title ?? c.message).length, 1, 200);
  }
  /** Wrap a widget's content in entrance + loop layers (Web Animations API, GPU-friendly transforms). */
  function animate(content, w, ctx) {
    const c = obj(w.configuration), sp = animSpec(c);
    if (!sp.entrance && !sp.loop) return content;
    const outer = h('div', { position: 'absolute', inset: '0' });
    const inner = h('div', { position: 'absolute', inset: '0', overflow: sp.loop === 'ken_burns' ? 'hidden' : null });
    inner.append(content); outer.append(inner);
    const anims = [];
    if (sp.entrance) {
      const chars = textLength(c), steps = sp.entrance === 'typewriter' ? Math.min(120, chars) : 24;
      const clips = ['wipe_right', 'wipe_up', 'typewriter'].includes(sp.entrance);
      const fr = (p) => { const css = frameCss(entranceFrame(sp.entrance, p, chars)); if (!clips) delete css.clipPath; return css; };
      const stepEase = sp.entrance === 'typewriter' ? 'step-end' : 'linear';
      if (sp.replay > 0) {
        const P = replayPeriodMs(sp.replay, sp.delay, sp.dur), kf = [];
        const push = (ms, p) => kf.push({ ...fr(p), offset: Math.min(1, ms / P), easing: stepEase });
        push(0, 0); if (sp.delay > 0) push(sp.delay, 0);
        for (let i = 1; i <= steps; i++) push(sp.delay + sp.dur * i / steps, i / steps);
        push(P - sp.dur, 1);
        for (let i = 1; i <= steps; i++) push(P - sp.dur + sp.dur * i / steps, 1 - i / steps);
        anims.push(outer.animate(kf, { duration: P, iterations: Infinity }));
      } else {
        const kf = []; for (let i = 0; i <= steps; i++) kf.push({ ...fr(i / steps), easing: stepEase });
        anims.push(outer.animate(kf, { duration: sp.dur, delay: sp.delay, fill: 'both' }));
      }
    }
    if (sp.loop) {
      const wait = sp.entrance ? sp.delay + sp.dur : 0;
      if (sp.loop === 'shine') {
        const wrap = h('div', { position: 'absolute', inset: '0', overflow: 'hidden', pointerEvents: 'none', borderRadius: w.widget_type === 'shape' ? (c.shape === 'circle' ? '50%' : num(c.border_radius) + 'px') : num(c.border_radius) + 'px' });
        const url = ['image', 'logo'].includes(w.widget_type) ? mediaUrl(ctx, c.media_id) : null;
        if (url) Object.assign(wrap.style, { maskImage: `url("${url}")`, webkitMaskImage: `url("${url}")`, maskSize: c.fit === 'cover' ? 'cover' : 'contain', webkitMaskSize: c.fit === 'cover' ? 'cover' : 'contain', maskRepeat: 'no-repeat', webkitMaskRepeat: 'no-repeat', maskPosition: 'center', webkitMaskPosition: 'center' });
        const band = h('div', { position: 'absolute', top: '-50%', left: '-50%', width: '200%', height: '200%', background: 'linear-gradient(115deg, rgba(255,255,255,0) 42%, rgba(255,255,255,.6) 50%, rgba(255,255,255,0) 58%)' });
        wrap.append(band); inner.append(wrap);
        anims.push(band.animate([{ transform: 'translateX(-100%)', offset: 0 }, { transform: 'translateX(100%)', offset: 0.45 }, { transform: 'translateX(100%)', offset: 1 }], { duration: sp.loopMs, delay: wait, iterations: Infinity }));
      } else {
        const kf = []; const N = 40;
        for (let i = 0; i <= N; i++) { const f = loopFrame(sp.loop, i / N, sp.k); const css = frameCss(f); kf.push({ transform: css.transform, opacity: css.opacity, filter: css.filter }); }
        inner.style.transformOrigin = loopFrame(sp.loop, 0, sp.k).origin;
        anims.push(inner.animate(kf, { duration: sp.loopMs, delay: wait, iterations: Infinity }));
      }
    }
    ctx.timers.push(() => anims.forEach((a) => a.cancel()));
    return outer;
  }
  /** "Animate whole screen" presets (same rules as the app). */
  const SCREEN_STYLES = { smooth: 'Smooth', energetic: 'Energetic', elegant: 'Elegant', none: 'Remove all animations' };
  const ANIM_KEYS = ['animation', 'animation_duration_ms', 'animation_delay_ms', 'animation_replay_seconds', 'loop_animation', 'loop_duration_ms', 'loop_intensity'];
  function applyScreenAnimation(widgets, style, replay) {
    if (style === 'none') { widgets.forEach((w) => ANIM_KEYS.forEach((k) => delete obj(w.configuration)[k])); return; }
    const [dur, stagger] = style === 'energetic' ? [700, 180] : style === 'elegant' ? [1200, 400] : [850, 260];
    const order = widgets.filter((w) => w.is_visible !== false).sort((a, b) => { const dy = a.position_y - b.position_y; return Math.abs(dy) > 0.05 ? Math.sign(dy) : Math.sign(a.position_x - b.position_x); });
    let i = 0;
    for (const w of order) {
      const c = w.configuration = w.configuration || {}; const type = w.widget_type;
      const full = w.width >= 0.95 && w.height >= 0.95, isText = type === 'heading' || type === 'text', isImage = ['image', 'logo', 'background_image'].includes(type);
      const isRound = type === 'shape' && c.shape === 'circle', small = w.width * w.height < 0.03;
      let entrance, loop = 'none';
      if (full) { entrance = 'fade_in'; if (isImage) loop = 'ken_burns'; }
      else {
        entrance = style === 'energetic' ? (type === 'heading' ? 'bounce_in' : isText ? 'slide_left' : (isImage || isRound || type === 'shape') ? 'pop' : 'zoom_in')
          : style === 'elegant' ? (type === 'heading' ? 'wipe_right' : isImage ? 'blur_in' : 'fade_in')
          : (isText ? 'slide_up' : isImage ? 'zoom_in' : (isRound || type === 'shape') ? 'pop' : 'fade_in');
        if (isRound) loop = style === 'energetic' ? 'heartbeat' : style === 'elegant' ? 'breathe' : 'pulse';
        else if (isImage && small) loop = 'sway';
        else if (isImage) loop = style === 'energetic' ? 'bounce' : 'float';
      }
      Object.assign(c, { animation: entrance, animation_duration_ms: full ? 1000 : dur, animation_delay_ms: full ? 0 : 150 + stagger * i++, animation_replay_seconds: replay, loop_animation: loop, loop_duration_ms: 0, loop_intensity: 1 });
    }
  }

  // ---------------------------------------------------------------- composition
  function widgetContent(w, ctx) {
    const fn = R[w.widget_type];
    const c = obj(w.configuration);
    let el;
    try { el = fn ? fn(c, ctx, w) : placeholder(ctx, 'extension', `${w.widget_type} (not supported here)`); }
    catch (e) { console.warn('widget', w.widget_type, e); el = placeholder(ctx, 'error', 'Widget error'); }
    if (isLive(ctx) && el.animate) el = animate(el, w, ctx);
    return el;
  }

  /** Absolutely positioned widget box in design px. */
  function widgetBox(w, ctx) {
    const cw = ctx.width, ch = ctx.height;
    const box = document.createElement('div');
    box.className = 'sg-w';
    box.dataset.uid = w.widget_uid;
    Object.assign(box.style, {
      left: num(w.position_x) * cw + 'px', top: num(w.position_y) * ch + 'px', width: Math.max(1, num(w.width) * cw) + 'px', height: Math.max(1, num(w.height) * ch) + 'px',
      transform: num(w.rotation) ? `rotate(${num(w.rotation)}deg)` : '', zIndex: String(num(w.z_index)),
    });
    box.append(widgetContent(w, ctx));
    return box;
  }

  function backgroundEl(bg, ctx) {
    bg = obj(bg); const c = obj(bg.config);
    const outer = h('div', { position: 'absolute', inset: '0', background: '#000', overflow: 'hidden' });
    const base = h('div', { position: 'absolute', inset: '0', opacity: String(clamp(num(c.opacity, 1), 0, 1)), filter: num(c.blur) > 0 ? `blur(${num(c.blur)}px)` : null });
    const type = bg.type || 'color';
    if (type === 'gradient' || type === 'preset') {
      const g = obj(c.gradient);
      let cols = arr(g.colors).map((x) => color(x)).filter(Boolean);
      if (type === 'preset') cols = PRESETS[bg.value] || PRESETS.teal_night;
      if (cols.length < 2) cols = [...cols, '#006B66', '#17191C'].slice(0, 2);
      const stops = arr(g.stops).map((s) => num(s));
      const list = cols.map((x, i) => (stops.length === cols.length ? `${x} ${stops[i] * 100}%` : x)).join(',');
      base.style.background = g.type === 'radial' ? `radial-gradient(circle ${Math.min(ctx.width, ctx.height)}px at 50% 50%, ${list})` : `linear-gradient(${num(g.angle, 135) + 90}deg, ${list})`;
    } else if (type === 'image') {
      const url = mediaUrl(ctx, bg.media_id ?? bg.value, isThumb(ctx));
      base.style.background = '#17191C';
      if (url) { const i = h('img', { width: '100%', height: '100%', objectFit: fitOf(c.fit), objectPosition: { top: 'center top', bottom: 'center bottom', left: 'left center', right: 'right center' }[c.position] || 'center', display: 'block' }); i.src = url; i.draggable = false; base.append(i); }
    } else if (type === 'video') {
      const id = bg.media_id ?? bg.value;
      if (isLive(ctx) && mediaUrl(ctx, id)) {
        const v = h('video', { width: '100%', height: '100%', objectFit: fitOf(c.fit), display: 'block' });
        v.muted = true; v.autoplay = true; v.playsInline = true;
        v.addEventListener('ended', () => playVideo(v, ctx, id, { loop: true }));   // fires once, when switching to the cached copy
        playVideo(v, ctx, id, { loop: true });
        base.append(v); ctx.timers.push(() => { v.pause(); v.removeAttribute('src'); v.load(); });
      } else { const m = (ctx.media || {})[id]; if (m && m.thumbnail_url) { const i = h('img', { width: '100%', height: '100%', objectFit: 'cover' }); i.src = m.thumbnail_url; base.append(i); } else base.append(h('div', { position: 'absolute', inset: '0', display: 'flex', alignItems: 'center', justifyContent: 'center' }, ico('movie', 160, 'rgba(255,255,255,.3)'))); }
    } else base.style.background = color(bg.value, '#17191C');
    outer.append(base);
    const oo = clamp(num(c.overlay_opacity), 0, 1);
    if (oo > 0) outer.append(h('div', { position: 'absolute', inset: '0', background: withAlpha(c.overlay_color || '#000000', oo) }));
    return outer;
  }

  function newCtx(layout, opts) {
    const canvas = obj(layout.canvas);
    return { media: opts.media || {}, mode: opts.mode || 'preview', timezone: opts.timezone || null, width: num(canvas.width, 1920), height: num(canvas.height, 1080), timers: [], attached: false };
  }

  /** Unscaled stage element. Returns {stage, ctx, destroy}. */
  function buildStage(layout, opts = {}) {
    const ctx = newCtx(layout, opts);
    const stage = document.createElement('div');
    stage.className = 'sg-stage';
    Object.assign(stage.style, { width: ctx.width + 'px', height: ctx.height + 'px' });
    const bg = backgroundEl(layout.background, ctx); bg.dataset.role = 'bg';
    stage.append(bg);
    arr(layout.widgets).filter((w) => w && w.is_visible !== false && w.is_visible !== 0).sort((a, b) => num(a.z_index) - num(b.z_index)).forEach((w) => stage.append(widgetBox(w, ctx)));
    const destroy = () => { ctx.timers.splice(0).forEach((f) => { try { f(); } catch (e) {} }); };
    return { stage, ctx, destroy };
  }

  /** Render a layout scaled to fit (letter-boxed) inside host. */
  function mount(host, layout, opts = {}) {
    host.classList.add('sg-host');
    if (opts.letterbox) host.style.background = opts.letterbox;
    let built = buildStage(layout, opts);
    host.replaceChildren(built.stage);
    built.ctx.attached = true;
    const scale = () => {
      const W = host.clientWidth, H = host.clientHeight; if (!W || !H) return;
      const s = Math.min(W / built.ctx.width, H / built.ctx.height);
      built.stage.style.transform = `translate(${(W - built.ctx.width * s) / 2}px, ${(H - built.ctx.height * s) / 2}px) scale(${s})`;
    };
    scale(); refit(built.stage); requestAnimationFrame(() => { scale(); refit(built.stage); });
    const ro = window.ResizeObserver ? new ResizeObserver(scale) : null; ro && ro.observe(host);
    return {
      get stage() { return built.stage; },
      update(newLayout, newOpts = {}) { built.destroy(); built = buildStage(newLayout, { ...opts, ...newOpts }); host.replaceChildren(built.stage); built.ctx.attached = true; scale(); refit(built.stage); },
      destroy() { built.destroy(); ro && ro.disconnect(); host.replaceChildren(); },
    };
  }

  /** Lightweight thumbnail (used in grids). */
  function thumb(host, layout, media) {
    if (!layout || !layout.canvas) { host.innerHTML = ''; return null; }
    return mount(host, layout, { media, mode: 'thumb', letterbox: '#101214' });
  }

  window.SignRender = { mount, thumb, buildStage, widgetBox, widgetContent, backgroundEl, refit, color, fmt, zoned, PRESETS,
    ENTRANCES, LOOPS, LOOP_MS, SCREEN_STYLES, ANIM_KEYS, VideoCache, entranceFrame, loopFrame, entranceProgressAt, replayPeriodMs, applyScreenAnimation };
})();
