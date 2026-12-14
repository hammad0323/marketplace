/*
 * The Hashir Display service worker (scope: /display/).
 *
 *  - Caches the player itself so a TV can start the page with no internet.
 *  - Serves any /display/{CODE} navigation from the cached shell when offline.
 *  - Serves media from the player's media cache (with Range support for video)
 *    and caches web fonts.
 * The manifest API is never cached here: the player keeps its own copy.
 */
var SHELL = 'ds-shell-v5';
var MEDIA = 'ds-media-v1';
var FONTS = 'ds-fonts-v1';
var SHELL_FILES = [
  './',
  'assets/player.css',
  'assets/player.js',
  'assets/config.js',
  'assets/signage-renderer.js',
  'assets/design-renderer.js',
  'assets/playlist-stage.js',
  'assets/design-icons.js',
  'assets/fonts/fonts.css',
  'assets/fonts/poppins-latin-400-normal.woff2',
  'assets/fonts/poppins-latin-600-normal.woff2',
  'assets/fonts/poppins-latin-700-normal.woff2',
  'assets/art/pattern-stars.svg',
  'assets/art/pattern-lattice.svg',
  'assets/art/pattern-diamonds.svg',
  'assets/art/pattern-arabesque.svg',
  'assets/vendor/qrcode.min.js',
  'assets/vendor/jsQR.min.js',
  'assets/icon.svg',
  'manifest.webmanifest'
];

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(SHELL).then(function (c) {
      return c.addAll(SHELL_FILES.map(function (u) { return new Request(u, { cache: 'reload' }); }));
    }).then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) {
        return /^ds-(shell|fonts)-/.test(k) && k !== SHELL && k !== FONTS;
      }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); })
  );
});

function timeout(ms) {
  return new Promise(function (_, reject) { setTimeout(function () { reject(new Error('timeout')); }, ms); });
}

/** Builds a 206 response from a cached full response (video seeking / looping). */
function rangeResponse(request, response) {
  var header = request.headers.get('range');
  var m = /bytes=(\d*)-(\d*)/.exec(header || '');
  if (!m) return response;
  return response.arrayBuffer().then(function (buf) {
    var size = buf.byteLength;
    var start = m[1] === '' ? Math.max(0, size - Number(m[2])) : Number(m[1]);
    var end = m[2] === '' || m[1] === '' ? size - 1 : Math.min(Number(m[2]), size - 1);
    if (start >= size || start > end) {
      return new Response(null, { status: 416, headers: { 'Content-Range': 'bytes */' + size } });
    }
    return new Response(buf.slice(start, end + 1), {
      status: 206,
      statusText: 'Partial Content',
      headers: {
        'Content-Type': response.headers.get('Content-Type') || 'application/octet-stream',
        'Content-Range': 'bytes ' + start + '-' + end + '/' + size,
        'Content-Length': String(end - start + 1),
        'Accept-Ranges': 'bytes'
      }
    });
  });
}

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  var scope = new URL(self.registration.scope);

  // Never intercept API calls (manifest, pairing): the page handles offline itself.
  if (url.pathname.indexOf('/display_api/') !== -1 && url.pathname.indexOf('/uploads/') === -1) return;

  // Page loads: network first (fresh player), cached shell when offline.
  if (req.mode === 'navigate' && url.origin === scope.origin && url.pathname.indexOf(scope.pathname) === 0) {
    event.respondWith(
      Promise.race([fetch(req), timeout(6000)]).then(function (res) {
        if (res && res.ok) {
          var copy = res.clone();
          caches.open(SHELL).then(function (c) { c.put('./', copy); });
        }
        return res;
      }).catch(function () {
        return caches.match('./', { cacheName: SHELL }).then(function (r) { return r || caches.match('./'); });
      })
    );
    return;
  }

  // Player files: serve cached copy, refresh in the background.
  if (url.origin === scope.origin && url.pathname.indexOf(scope.pathname) === 0) {
    event.respondWith(
      caches.open(SHELL).then(function (c) {
        // Exact match first: a new ?v= (new upload) always comes from the network.
        return c.match(req).then(function (hit) {
          var net = fetch(req).then(function (res) {
            if (res && res.ok) c.put(req, res.clone());
            return res;
          });
          if (hit) { net.catch(function () {}); return hit; }
          // Offline with an older version cached: use it rather than nothing.
          return net.catch(function () { return c.match(req, { ignoreSearch: true }); });
        });
      })
    );
    return;
  }

  // Web fonts: cache first.
  if (url.hostname === 'fonts.googleapis.com' || url.hostname === 'fonts.gstatic.com') {
    event.respondWith(
      caches.open(FONTS).then(function (c) {
        return c.match(req).then(function (hit) {
          return hit || fetch(req).then(function (res) {
            if (res && (res.ok || res.type === 'opaque')) c.put(req, res.clone());
            return res;
          });
        });
      }).catch(function () { return fetch(req); })
    );
    return;
  }

  // Media the player has cached (images, videos): serve from cache, with ranges.
  event.respondWith(
    caches.open(MEDIA).then(function (c) {
      return c.match(req.url).then(function (hit) {
        if (!hit) return fetch(req);
        return req.headers.has('range') ? rangeResponse(req, hit) : hit;
      });
    }).catch(function () { return fetch(req); })
  );
});
