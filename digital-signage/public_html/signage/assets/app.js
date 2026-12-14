/*
 * The Hashir Signage — app shell: hash router, sidebar and sign-in guard.
 *   #/login  #/sso/{token}  #/venues  #/dashboard  #/templates[/{category}]
 *   #/designs  #/editor/{id}  #/screens  #/devices  #/media
 */
(function () {
  'use strict';
  var S = window.SG, h = S.h, icon = S.icon, P = S.pages;
  var app = document.getElementById('app');

  var NAV = [
    ['dashboard', 'Dashboard', 'view-dashboard-outline'],
    ['templates', 'Templates', 'view-grid-plus-outline'],
    ['designs', 'My designs', 'palette-outline'],
    ['playlists', 'Playlists', 'playlist-play'],
    ['screens', 'My screens', 'monitor'],
    ['devices', 'TVs & players', 'television'],
    ['media', 'Media library', 'image-multiple-outline']
  ];
  var PUBLIC = { login: 1, sso: 1, handoff: 1 };
  var FULL = { editor: 1, preview: 1 }; // pages without the sidebar
  S.embedded = S.lsGet('sg_embedded') === '1'; // inside the mobile app

  function parse() {
    var parts = (location.hash || '').replace(/^#\/?/, '').split('/').map(decodeURIComponent);
    return { route: parts[0] || '', arg: parts.slice(1).join('/') };
  }

  var shell = null, content = null, navLinks = {}, venueBox = null;

  function buildShell() {
    navLinks = {};
    var nav = h('nav', { class: 'side-nav' }, NAV.map(function (n) {
      var a = h('a', { href: '#/' + n[0], class: 'side-link' }, icon(n[2]), h('span', null, n[1]));
      navLinks[n[0]] = a;
      return a;
    }));
    venueBox = h('div', { class: 'side-venue' });
    var side = h('aside', { class: 'side' },
      h('a', { class: 'side-brand', href: '#/dashboard' }, h('img', { src: 'assets/logo.svg', alt: '' }), h('div', null, 'The Hashir', h('small', null, 'Display Management'))),
      h('button', { type: 'button', class: 'side-toggle', 'aria-label': 'Menu', onclick: function () { shell.classList.toggle('nav-open'); } }, icon('menu')),
      h('div', { class: 'side-scroll' },
        S.btn('New design', { cls: 'primary block', icon: 'plus', onclick: function () { S.go('#/templates'); } }),
        nav,
        h('div', { class: 'side-foot' },
          venueBox,
          h('div', { class: 'side-version' }, 'Version ' + (window.SIGNAGE_VERSION || '')))));
    content = h('main', { class: 'content' });
    shell = h('div', { class: 'shell' }, side, content);
    content.addEventListener('click', function () { shell.classList.remove('nav-open'); });
  }

  function drawVenue() {
    S.clear(venueBox);
    var v = S.session.venue || {};
    var name = v.venue_title || v.name || 'My mosque';
    venueBox.appendChild(h('div', { class: 'avatar' }, v.profile_image_url ? h('img', { src: v.profile_image_url, alt: '', onerror: function () { this.replaceWith(document.createTextNode(name.charAt(0) || 'M')); } }) : (name.charAt(0) || 'M')));
    venueBox.appendChild(h('div', { class: 'grow ellipsis' }, h('b', { class: 'ellipsis' }, name), h('small', null, S.isAdmin() ? 'Administrator' : 'Mosque account')));
    var more = S.btn('', { cls: 'ghost icon sm', icon: 'dots-vertical', title: 'Account' });
    more.addEventListener('click', function () {
      S.menu(more, [
        S.isAdmin() ? { label: 'Switch mosque', icon: 'swap-horizontal', onclick: function () { S.go('#/venues'); } } : null,
        { label: 'Sign out', icon: 'logout', onclick: signOut }
      ]);
    });
    venueBox.appendChild(more);
  }

  function signOut() {
    S.api('logout.php', { body: {} }).catch(function () {});
    S.clearSession();
    S.go('#/login');
  }

  function leave() {
    if (typeof S.onLeave === 'function') { try { S.onLeave(); } catch (e) { console.warn(e); } }
    S.onLeave = null;
    S.destroyStages();
    var m = document.querySelectorAll('.menu,.color-pop,.backdrop'); Array.prototype.forEach.call(m, function (x) { x.remove(); });
  }

  S.render = function () {
    var r = parse();
    var route = r.route;
    // Sign-in guard.
    if (!PUBLIC[route] && !S.signedIn()) {
      if (route) S.afterLogin = location.hash;
      location.replace('#/login');
      return;
    }
    if (route === 'login' && S.signedIn() && S.hasVenue()) { location.replace('#/dashboard'); return; }
    if (S.signedIn() && !S.hasVenue() && route !== 'venues' && !PUBLIC[route]) { location.replace('#/venues'); return; }
    if (!route) { location.replace('#/dashboard'); return; }
    if (route !== 'login' && !PUBLIC[route] && !P[route]) { location.replace('#/dashboard'); return; }

    leave();
    S.route = route;
    S.clear(app);
    window.scrollTo(0, 0);
    var titles = { login: 'Sign in', dashboard: 'Dashboard', templates: 'Templates', designs: 'My designs', editor: 'Editor', screens: 'My screens', devices: 'TVs & players', media: 'Media library', venues: 'Choose a mosque', claim: 'Connect a TV', playlists: 'Playlists', playlist: 'Playlist' };
    document.title = (titles[route] || 'Display Management') + ' · The Hashir';

    if (PUBLIC[route] || route === 'venues' || FULL[route]) {
      var root = h('div', { class: 'bare r-' + route });
      app.appendChild(root);
      P[route](root, r.arg);
      return;
    }
    if (!shell) buildShell();
    shell.classList.remove('nav-open');
    var navOn = route === 'playlist' ? 'playlists' : route === 'editor' ? 'designs' : route;
    Object.keys(navLinks).forEach(function (k) { navLinks[k].classList.toggle('on', k === navOn); });
    drawVenue();
    S.clear(content);
    app.appendChild(shell);
    var page = h('div', { class: 'route-' + route });
    content.appendChild(page);
    content.scrollTop = 0;
    P[route](page, r.arg);
  };

  window.addEventListener('hashchange', S.render);
  // Rendering of thumbnails/editor uses the bundled fonts; start once the core ones are ready.
  var ready = document.fonts && document.fonts.load ? Promise.all([document.fonts.load('400 16px Inter'), document.fonts.load('600 16px Inter')]).catch(function () {}) : Promise.resolve();
  Promise.race([ready, new Promise(function (r) { setTimeout(r, 1500); })]).then(S.render);
})();
