/* The Hashir — Display Manager: shell, navigation and routing. */
(function () {
  'use strict';
  var DS = window.DS, h = DS.h, icon = DS.icon, btn = DS.btn;
  var root = document.getElementById('root');
  var cleanup = null;

  var NAV = [
    ['#/dashboard', 'space_dashboard', 'Dashboard'],
    ['#/screens', 'tv', 'Screens'],
    ['#/devices', 'connected_tv', 'Displays'],
    ['#/media', 'perm_media', 'Media library'],
    ['#/help', 'help', 'Help']
  ];

  function shell(active, render) {
    var shellEl = h('div', { class: 'shell' });
    var nav = h('nav', { class: 'nav', 'aria-label': 'Main' });
    NAV.forEach(function (n) {
      nav.appendChild(h('a', { href: n[0], class: active === n[0] ? 'on' : '', onclick: function () { shellEl.classList.remove('nav-open'); } }, icon(n[1], 'ic'), n[2]));
    });
    var S = DS.session;
    var venueName = (S.venue && S.venue.venue_title) || 'Your mosque';
    var pill = h('button', { type: 'button', class: 'venue-pill' + (DS.isAdmin() ? ' switch' : ''), title: DS.isAdmin() ? 'Switch mosque' : '',
      onclick: function () { if (DS.isAdmin()) location.hash = '#/venues'; } },
      h('small', null, DS.isAdmin() ? 'Managing (admin)' : 'Signed in as'), venueName);
    var side = h('aside', { class: 'side' },
      h('div', { class: 'brand' }, h('img', { src: '../display/assets/icon.svg', alt: '' }), h('div', null, 'The Hashir', h('small', null, 'Display Manager'))),
      nav,
      h('div', { class: 'side-foot' }, pill,
        btn('Sign out', { icon: 'logout', cls: 'sm', onclick: signOut })));
    var main = h('main', { class: 'main' },
      h('div', { class: 'topbar' }, btn('', { cls: 'icon', icon: 'menu', title: 'Menu', onclick: function () { shellEl.classList.toggle('nav-open'); } }), h('b', null, 'Display Manager')));
    var content = h('div');
    main.appendChild(content);
    shellEl.appendChild(side);
    shellEl.appendChild(main);
    shellEl.addEventListener('click', function (e) { if (e.target === shellEl) shellEl.classList.remove('nav-open'); });
    root.appendChild(shellEl);
    return render(content);
  }

  function signOut() {
    DS.api('logout.php', { body: {} }).catch(function () {}).then(function () {
      DS.clearSession();
      location.hash = '#/login';
    });
  }

  function route() {
    if (cleanup) { try { cleanup(); } catch (e) {} cleanup = null; }
    DS.destroyStages();
    var m = document.querySelector('.menu'); if (m) m.remove();
    root.innerHTML = '';
    window.scrollTo(0, 0);
    var hash = location.hash || '#/dashboard';
    var parts = hash.replace(/^#\/?/, '').split('/');

    if (!DS.signedIn()) {
      if (parts[0] === 'devices' && parts[1] === 'claim' && parts[2]) sessionStorage.setItem('dsa_after_login', hash);
      DS.pages.login(root);
      document.title = 'Sign in · Display Manager';
      return;
    }
    if (parts[0] === 'login') { location.replace('#/dashboard'); return; }
    var after = sessionStorage.getItem('dsa_after_login');
    if (after && DS.hasVenue()) { sessionStorage.removeItem('dsa_after_login'); location.replace(after); return; }

    if (DS.isAdmin() && (parts[0] === 'venues' || !DS.hasVenue())) {
      if (parts[0] !== 'venues') { location.replace('#/venues'); return; }
      root.appendChild(h('div', { class: 'shell' }, h('main', { class: 'main' }, (function () {
        var c = h('div');
        var top = h('div', { class: 'row', style: { padding: '14px 28px 0' } }, h('span', { class: 'spacer' }),
          DS.hasVenue() ? btn('Back', { cls: 'sm', icon: 'arrow_back', onclick: function () { location.hash = '#/dashboard'; } }) : null,
          btn('Sign out', { cls: 'sm', icon: 'logout', onclick: signOut }));
        DS.pages.venues(c);
        return [top, c];
      })())));
      document.title = 'Choose a mosque · Display Manager';
      return;
    }

    if (parts[0] === 'screens' && parts[1] && parts[2] === 'edit') {
      document.title = 'Editor · Display Manager';
      cleanup = DS.pages.editor(root, parts[1]);
      return;
    }
    var page = { dashboard: 'dashboard', screens: 'screens', devices: 'devices', media: 'media', help: 'help' }[parts[0]];
    if (!page) { location.replace('#/dashboard'); return; }
    var titles = { dashboard: 'Dashboard', screens: 'Screens', devices: 'Displays', media: 'Media library', help: 'Help' };
    document.title = titles[page] + ' · Display Manager';
    shell('#/' + page, function (content) {
      if (page === 'devices') return DS.pages.devices(content, parts[1] === 'claim' ? decodeURIComponent(parts[2] || '') : '');
      return DS.pages[page](content);
    });
  }

  // Leaving the editor with unsaved work: the editor saves itself on cleanup.
  window.addEventListener('hashchange', route);
  if (!window.fetch || !window.Promise) {
    root.innerHTML = '<div class="page"><div class="card empty"><h2>Please use a newer browser</h2><p>The Display Manager needs a current version of Chrome, Edge, Safari or Firefox.</p></div></div>';
    return;
  }
  route();
})();
