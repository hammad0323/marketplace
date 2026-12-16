/*
 * The Hashir Signage — pages: sign-in, dashboard, templates, designs,
 * screens, TVs and media. The visual editor is in editor.js.
 */
(function () {
  'use strict';
  var S = window.SG, h = S.h, btn = S.btn, icon = S.icon;
  var P = S.pages = {};

  function head(title, sub, actions) {
    return h('div', { class: 'page-head' },
      h('div', null, h('h1', null, title), sub ? h('p', null, sub) : null),
      h('div', { class: 'actions' }, actions || []));
  }
  function empty(ic, title, text, action) {
    return h('div', { class: 'empty' }, h('div', { class: 'empty-ic' }, icon(ic)), h('h3', null, title), text ? h('p', null, text) : null, action || null);
  }
  function errorBox(e) { return empty('alert-circle-outline', 'Could not load this page', e.message); }
  S.go = function (hash) { location.hash = hash; };

  /* ============================================================ sign in */

  P.login = function (root) {
    var admin = false;
    var err = h('div', { class: 'form-err', role: 'alert' });
    var user = h('input', { class: 'input', autocomplete: 'username', required: true });
    var pass = h('input', { class: 'input', type: 'password', autocomplete: 'current-password', required: true });
    var submit = btn('Sign in', { cls: 'primary block lg', type: 'submit' });
    var title = h('h2'), sub = h('p', { class: 'muted' }), userLabel = h('span');
    var sw = h('a', { href: '#', onclick: function (e) { e.preventDefault(); admin = !admin; render(); } });
    function render() {
      title.textContent = admin ? 'Administrator sign in' : 'Sign in to your mosque';
      sub.textContent = admin ? 'Manage displays for any mosque on The Hashir.' : 'Use the same username and password as your Hashir mosque dashboard and mobile app.';
      userLabel.textContent = admin ? 'Admin username' : 'Username';
      sw.textContent = admin ? 'Sign in as a mosque' : 'Administrator sign in';
      err.textContent = '';
    }
    var form = h('form', {
      onsubmit: function (e) {
        e.preventDefault();
        err.textContent = ''; submit.disabled = true;
        S.api(admin ? 'admin_login.php' : 'login.php', { body: { username: user.value.trim(), password: pass.value, device_label: 'Signage web' } })
          .then(function (d) {
            S.setSession(d);
            S.embedded = false; S.lsSet('sg_embedded', null);
            S.go(admin ? '#/venues' : (S.afterLogin || '#/dashboard'));
          }, function (e2) { err.textContent = e2.message; submit.disabled = false; pass.select(); });
      }
    }, h('label', { class: 'field' }, userLabel, user), h('label', { class: 'field' }, h('span', null, 'Password'), pass), err, submit);
    render();
    root.appendChild(h('div', { class: 'login' },
      h('div', { class: 'login-art' },
        h('div', { class: 'login-brand' }, h('img', { src: 'assets/logo.svg', alt: '' }), h('div', null, 'The Hashir', h('small', null, 'Digital Signage'))),
        h('div', { class: 'login-pitch' },
          h('h1', null, 'Beautiful mosque screens in minutes'),
          h('p', null, 'Pick a ready-made design, make it yours and put it on any TV. Prayer times, Jumu\'ah and events update by themselves.')),
        h('img', { class: 'login-shot', src: 'assets/templates/classic-prayer-board.jpg', alt: '' })),
      h('div', { class: 'login-form' }, h('div', { class: 'login-card' }, title, sub, form, h('div', { class: 'login-switch' }, sw)))));
    setTimeout(function () { user.focus(); }, 40);
  };

  /** #/sso/{token}: arriving from the mosque dashboard, already signed in there. */
  P.sso = function (root, token) {
    root.appendChild(h('div', { class: 'center-screen' }, S.loading(), h('p', { class: 'muted' }, 'Opening Display Management…')));
    S.api('sso.php', { body: { token: token } }).then(function (d) {
      S.setSession(d);
      history.replaceState(null, '', location.pathname + '#/dashboard');
      S.go('#/dashboard');
    }, function (e) {
      S.clear(root);
      root.appendChild(h('div', { class: 'center-screen' }, empty('lock-outline', 'This link has expired', e.message + ' Please sign in.', btn('Sign in', { cls: 'primary', onclick: function () { S.go('#/login'); } }))));
    });
  };

  /**
   * #/handoff/{token}/{route...}: the mobile app opens the editor in an
   * embedded browser with the session it already has (no second sign-in).
   * The token stays in the URL fragment, which is never sent to the server.
   */
  P.handoff = function (root, arg) {
    var parts = String(arg || '').split('/');
    var token = parts.shift(), next = parts.join('/') || 'dashboard';
    root.appendChild(h('div', { class: 'center-screen' }, S.loading()));
    S.setSession({ token: token, role: 'venue' });
    S.embedded = true;
    S.lsSet('sg_embedded', '1');
    S.api('me.php').then(function (d) {
      S.setSession({ token: token, role: d.role, venue: d.venue, admin: d.admin });
      location.replace('#/' + next);
    }, function (e) {
      S.clear(root);
      root.appendChild(h('div', { class: 'center-screen' }, empty('lock-outline', 'Could not open the editor', e.message)));
    });
  };

  /** #/preview/{designId}: full-screen live preview of a design (used by the mobile app). */
  P.preview = function (root, id) {
    var host = h('div', { class: 'pv-stage' });
    root.appendChild(h('div', { class: 'preview-full' }, host));
    S.api('design.php', { query: { id: id } }).then(function (d) {
      S.renderDesign(host, d.document, { mode: 'preview' });
    }, function (e) { root.appendChild(h('div', { class: 'center-screen' }, h('p', { style: { color: '#fff' } }, e.message))); });
  };

  P.venues = function (root) {
    var list = h('div', null, S.loading());
    var q = h('input', { class: 'input search', placeholder: 'Search mosques by name or city…' });
    var t;
    q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(load, 250); });
    root.appendChild(h('div', { class: 'page' }, head('Choose a mosque', 'As an administrator you manage displays on behalf of a mosque.'), h('div', { class: 'toolbar' }, q), list));
    function load() {
      S.api('admin_venues.php', { query: { q: q.value.trim() } }).then(function (d) {
        S.clear(list);
        if (!d.venues.length) { list.appendChild(empty('magnify', 'No mosques match', '')); return; }
        list.appendChild(h('div', { class: 'list-card' }, d.venues.map(function (v) {
          return h('div', { class: 'list-row' },
            h('div', { class: 'avatar' }, v.profile_image_url ? h('img', { src: v.profile_image_url, alt: '', onerror: function () { this.remove(); } }) : icon('mosque')),
            h('div', { class: 'grow' }, h('b', null, v.venue_title), h('div', { class: 'muted small' }, (v.city || '') + ' · ' + v.screens + ' screens')),
            btn('Manage', { cls: 'primary sm', onclick: function () {
              S.selectVenue({ venue_id: v.venue_id, venue_title: v.venue_title, profile_image_url: v.profile_image_url });
              S.go('#/dashboard');
            } }));
        })));
      }, function (e) { S.clear(list); list.appendChild(errorBox(e)); });
    }
    load();
  };

  /* ============================================================ dashboard */

  P.dashboard = function (root) {
    var page = h('div', { class: 'page' }, S.loading());
    root.appendChild(page);
    Promise.all([S.api('dashboard.php'), S.api('screens.php'), S.api('designs.php'), S.templates()]).then(function (r) {
      var d = r[0], screens = r[1].screens || [], designs = r[2].designs || [], tpl = r[3];
      S.clear(page);
      var name = (S.session.venue && S.session.venue.venue_title) || d.venue_title || '';
      page.appendChild(head('Assalamu alaikum' + (name ? ', ' + name : ''), 'Your screens at a glance.', [
        btn('Create screen', { icon: 'plus', onclick: function () { P.createScreen(); } }),
        btn('Browse templates', { icon: 'palette-outline', cls: 'primary', onclick: function () { S.go('#/templates'); } })]));

      function stat(ic, n, label, sub, tone, href) {
        return h('a', { class: 'stat ' + (tone || ''), href: href },
          h('div', { class: 'stat-ic' }, icon(ic)), h('div', null, h('div', { class: 'stat-n' }, String(n)), h('div', { class: 'stat-l' }, label), sub ? h('div', { class: 'stat-s' }, sub) : null));
      }
      page.appendChild(h('div', { class: 'stats' },
        stat('monitor', d.screens.total, 'Total screens', d.screens.unlimited ? 'No limit' : d.screens.limit + ' allowed', '', '#/screens'),
        stat('wifi', d.screens.online, 'Active screens', 'Playing on a TV now', 'good', '#/screens'),
        stat('wifi-off', d.screens.offline, 'Offline screens', 'No TV seen lately', d.screens.offline ? 'warn' : '', '#/screens'),
        stat('palette-outline', d.designs.total, 'My designs', d.designs.published + ' published', '', '#/designs'),
        stat('view-grid-plus-outline', d.templates.total, 'Templates', d.templates.own ? d.templates.own + ' of your own' : 'Ready to use', '', '#/templates')));

      // Start from a template.
      var featured = (tpl.templates || []).filter(function (t) { return t.is_system; }).slice(0, 6);
      page.appendChild(h('section', { class: 'section' },
        h('div', { class: 'section-head' }, h('h2', null, 'Start from a template'), h('a', { href: '#/templates' }, 'See all ' + (tpl.templates || []).length + ' →')),
        h('div', { class: 'tpl-strip' }, featured.map(function (t) { return templateCard(t, { compact: true }); }))));

      var cols = h('div', { class: 'two-col' });
      // Recent designs.
      var recent = designs.slice(0, 4);
      cols.appendChild(h('section', { class: 'section' },
        h('div', { class: 'section-head' }, h('h2', null, 'Recent designs'), h('a', { href: '#/designs' }, 'All designs →')),
        recent.length ? h('div', { class: 'design-grid small' }, recent.map(function (x) { return designCard(x, function () { S.go('#/dashboard'); P.dashboard(S.clear(root)); }); }))
          : empty('palette-outline', 'No designs yet', 'Pick a template to create your first design.', btn('Browse templates', { cls: 'primary', onclick: function () { S.go('#/templates'); } }))));
      // Screens + activity.
      cols.appendChild(h('div', null,
        h('section', { class: 'section' }, h('div', { class: 'section-head' }, h('h2', null, 'Screens'), h('a', { href: '#/screens' }, 'Manage →')),
          screens.length ? h('div', { class: 'list-card' }, screens.slice(0, 6).map(screenRow)) : empty('monitor', 'No screens yet', 'Create a screen, then open its address on your TV.', btn('Create screen', { cls: 'primary', onclick: function () { P.createScreen(); } }))),
        h('section', { class: 'section' }, h('div', { class: 'section-head' }, h('h2', null, 'Recent activity')),
          (d.activity || []).length ? h('div', { class: 'list-card activity' }, d.activity.slice(0, 8).map(function (a) {
            return h('div', { class: 'list-row' }, h('div', { class: 'dot' }), h('div', { class: 'grow' }, h('span', null, a.label), a.subject ? h('b', null, ' ' + a.subject) : null), h('span', { class: 'muted small' }, S.ago(a.at)));
          })) : h('p', { class: 'muted' }, 'Nothing yet.'))));
      page.appendChild(cols);
    }, function (e) { S.clear(page); page.appendChild(errorBox(e)); });
  };

  function onlineBadge(s) {
    if (s.online_devices > 0) return h('span', { class: 'badge good' }, h('i'), 'Online');
    if (s.devices_count > 0) return h('span', { class: 'badge warn' }, h('i'), 'Offline');
    return h('span', { class: 'badge' }, h('i'), 'No TV yet');
  }
  function screenRow(s) {
    return h('div', { class: 'list-row clickable', onclick: function () { P.connect(s); } },
      h('div', { class: 'avatar' }, icon(s.design_orientation === 'portrait' ? 'cellphone' : 'monitor')),
      h('div', { class: 'grow' }, h('b', null, s.name), h('div', { class: 'muted small' }, s.playlist_name ? 'Playing playlist “' + s.playlist_name + '”' : s.design_name ? 'Showing “' + s.design_name + '”' : (s.layout === 'classic' ? 'Classic layout' : 'No design assigned'))),
      onlineBadge(s));
  }

  /* ============================================================ templates */

  function templateCard(t, o) {
    o = o || {};
    var thumb = h('div', { class: 'thumb ' + t.orientation });
    if (t.thumbnail_url) thumb.appendChild(h('img', { src: t.thumbnail_url, alt: '', loading: 'lazy', onerror: function () { this.remove(); live(); } }));
    else live();
    function live() { S.lazyDesign(thumb, function () { return S.api('design_template.php', { query: { id: t.id } }).then(function (x) { return x.document; }); }); }
    var card = h('div', { class: 'tpl-card ' + t.orientation + (o.compact ? ' compact' : '') },
      h('div', { class: 'thumb-wrap', onclick: function () { P.templatePreview(t); } }, thumb,
        h('div', { class: 'thumb-hover' }, btn('Preview', { icon: 'eye-outline', cls: 'sm light' }))),
      h('div', { class: 'tpl-meta' },
        h('div', { class: 'grow' }, h('div', { class: 'tpl-name' }, t.name), h('div', { class: 'tpl-cat' }, t.category_label + (t.is_dynamic ? ' · Live data' : ''))),
        o.compact ? null : btn('Use', { cls: 'primary sm', onclick: function () { useTemplate(t); } })));
    return card;
  }
  function useTemplate(t, edit) {
    S.api('create_design.php', { body: { template_id: t.id } }).then(function (d) {
      S.invalidate('templates');
      if (edit) S.toast('Make your changes, then choose Publish ▾ → Save as template → Update “' + t.name + '”.', 'ok');
      S.go('#/editor/' + d.id);
    }, S.fail);
  }

  P.templatePreview = function (t) {
    var host = h('div', { class: 'pv-host ' + t.orientation });
    var st = null;
    var md = S.modal({
      title: false, size: 'xl tpl-modal',
      body: h('div', { class: 'tpl-preview' },
        h('div', { class: 'tpl-preview-stage' }, host),
        h('div', { class: 'tpl-preview-side' },
          h('div', { class: 'eyebrow' }, t.category_label),
          h('h2', null, t.name),
          h('p', { class: 'muted' }, t.description || ''),
          h('div', { class: 'chips' }, h('span', { class: 'chip' }, icon(t.orientation === 'portrait' ? 'cellphone' : 'monitor'), t.orientation === 'portrait' ? 'Portrait' : 'Landscape'), h('span', { class: 'chip' }, t.width + ' × ' + t.height),
            t.is_dynamic ? h('span', { class: 'chip good' }, icon('database-outline'), 'Uses your mosque data') : null),
          t.is_dynamic ? h('p', { class: 'small muted' }, 'This preview shows your own prayer times, Jumu\'ah times and events from The Hashir. They stay up to date on the TV automatically.') : null,
          h('div', { class: 'stack' },
            btn('Use this template', { cls: 'primary lg block', icon: 'pencil-outline', onclick: function () { md.close(); useTemplate(t); } }),
            btn('Full screen preview', { cls: 'block', icon: 'fullscreen', onclick: function () { S.api('design_template.php', { query: { id: t.id } }).then(function (x) { S.preview(x.document, t.name); }); } }),
            S.isAdmin() && !t.is_own ? btn('Edit this template (admin)', { cls: 'block', icon: 'pencil-outline', onclick: function () { md.close(); useTemplate(t, true); } }) : null,
            t.is_own || S.isAdmin() ? btn(t.is_own ? 'Delete this template' : 'Delete for all mosques (admin)', { cls: 'block ghost danger-text', icon: 'delete-outline', onclick: function () {
              S.confirm('Delete “' + t.name + '”?', (t.is_own ? '' : 'It disappears from every mosque\'s gallery. ') + 'Designs made from it are not affected.', { ok: 'Delete', danger: true }).then(function (ok) {
                if (!ok) return;
                S.api('delete_design_template.php', { body: { id: t.id } }).then(function () { md.close(); S.invalidate('templates'); S.toast('Template deleted', 'ok'); if (S.route === 'templates') S.render(); }, S.fail);
              });
            } }) : null),
          h('button', { class: 'modal-x', 'aria-label': 'Close', onclick: function () { md.close(); } }, icon('close')))),
      onClose: function () { if (st) S.releaseStage(st); }
    });
    S.api('design_template.php', { query: { id: t.id } }).then(function (x) { st = S.renderDesign(host, x.document, { mode: 'preview' }); }, S.fail);
  };

  function adminBlank(o) {
    S.api('create_design.php', { body: { orientation: o, name: 'New template' } }).then(function (d) {
      S.go('#/editor/' + d.id);
      S.toast('Design it, then use ⋮ menu → “Save as template (all mosques)”.', 'ok', 8000);
    }, S.fail);
  }
  P.templates = function (root, cat) {
    var state = { cat: cat || 'all', q: '', orient: S.lsGet('sg_orient') || 'all' };
    var grid = h('div', { class: 'tpl-grid' }, S.loading());
    var cats = h('div', { class: 'cat-list' });
    var search = h('input', { class: 'input search', placeholder: 'Search templates…', type: 'search' });
    var orient = h('div', { class: 'seg' });
    var page = h('div', { class: 'page wide' },
      head('Templates', 'Ready-made designs. Pick one, then change anything you like.', S.isAdmin() ? [
        btn('Design a template for all mosques', { icon: 'pencil-ruler', cls: 'primary', onclick: function (e) {
          var b = e.currentTarget;
          S.menu(b, [
            { header: 'Start from' },
            { label: 'Blank landscape (1920 × 1080)', icon: 'monitor', onclick: function () { adminBlank('landscape'); } },
            { label: 'Blank portrait (1080 × 1920)', icon: 'cellphone', onclick: function () { adminBlank('portrait'); } },
            { label: 'An existing template: open it and click “Edit this template (admin)”', icon: 'view-grid-plus-outline', onclick: function () {} }
          ]);
        } })] : null),
      h('div', { class: 'tpl-layout' },
        h('aside', { class: 'tpl-aside' }, cats),
        h('div', { class: 'grow' }, h('div', { class: 'toolbar' }, search, orient), grid)));
    root.appendChild(page);
    var data = null;
    var t;
    search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { state.q = search.value.trim().toLowerCase(); draw(); }, 120); });
    [['all', 'All'], ['landscape', 'Landscape'], ['portrait', 'Portrait']].forEach(function (o) {
      orient.appendChild(h('button', { type: 'button', class: state.orient === o[0] ? 'on' : '', onclick: function () { state.orient = o[0]; S.lsSet('sg_orient', o[0]); drawOrient(); draw(); } }, o[1]));
    });
    function drawOrient() { Array.prototype.forEach.call(orient.children, function (b, i) { b.className = ['all', 'landscape', 'portrait'][i] === state.orient ? 'on' : ''; }); }
    S.templates(true).then(function (d) { data = d; drawCats(); draw(); }, function (e) { S.clear(grid); grid.appendChild(errorBox(e)); });
    function drawCats() {
      S.clear(cats);
      var all = [{ key: 'all', label: 'All templates', count: data.templates.length }].concat(data.categories);
      all.forEach(function (c) {
        cats.appendChild(h('button', { type: 'button', class: 'cat' + (state.cat === c.key ? ' on' : ''), onclick: function () { state.cat = c.key; history.replaceState(null, '', '#/templates/' + c.key); drawCats(); draw(); } },
          h('span', null, c.label), h('em', null, String(c.count))));
      });
    }
    function draw() {
      S.clear(grid);
      var list = data.templates.filter(function (x) {
        if (state.cat !== 'all' && x.category !== state.cat) return false;
        if (state.orient !== 'all' && x.orientation !== state.orient) return false;
        if (state.q && (x.name + ' ' + x.category_label + ' ' + (x.tags || []).join(' ') + ' ' + (x.description || '')).toLowerCase().indexOf(state.q) < 0) return false;
        return true;
      });
      if (!list.length) { grid.appendChild(empty('magnify', 'No templates found', 'Try another category or search.')); return; }
      list.forEach(function (x) { grid.appendChild(templateCard(x)); });
    }
  };

  /* ============================================================ designs */

  function statusBadge(d) {
    if (!d.is_published) return h('span', { class: 'badge' }, 'Not published');
    if (d.has_unpublished_changes) return h('span', { class: 'badge warn' }, 'Unpublished changes');
    return h('span', { class: 'badge good' }, 'Published');
  }
  function designCard(d, reload) {
    var thumb = h('div', { class: 'thumb ' + d.orientation });
    S.lazyDesign(thumb, function () { return d.document || S.api('design.php', { query: { id: d.id } }).then(function (x) { return x.document; }); });
    var more = btn('', { cls: 'ghost icon sm', icon: 'dots-vertical', title: 'More actions', onclick: function (e) { e.stopPropagation(); designMenu(more, d, reload); } });
    return h('div', { class: 'design-card' },
      h('div', { class: 'thumb-wrap', onclick: function () { S.go('#/editor/' + d.id); } }, thumb, h('div', { class: 'thumb-hover' }, btn('Edit', { icon: 'pencil-outline', cls: 'sm light' }))),
      h('div', { class: 'tpl-meta' },
        h('div', { class: 'grow' },
          h('div', { class: 'tpl-name' }, d.name),
          h('div', { class: 'row-gap' }, statusBadge(d), d.screens && d.screens.length ? h('span', { class: 'muted small' }, 'On ' + d.screens.length + ' screen' + (d.screens.length > 1 ? 's' : '')) : null)),
        more));
  }
  function designMenu(anchor, d, reload) {
    S.menu(anchor, [
      { label: 'Edit', icon: 'pencil-outline', onclick: function () { S.go('#/editor/' + d.id); } },
      { label: 'Preview', icon: 'eye-outline', onclick: function () { S.api('design.php', { query: { id: d.id } }).then(function (x) { S.preview(x.document, d.name); }, S.fail); } },
      { label: d.has_unpublished_changes || !d.is_published ? 'Publish' : 'Published', icon: 'publish', disabled: d.is_published && !d.has_unpublished_changes, onclick: function () {
        S.api('publish_design.php', { body: { id: d.id } }).then(function (r) { S.toast(d.screens && d.screens.length ? 'Published. Your screens update within a minute.' : 'Published.', 'ok'); reload(); }, S.fail);
      } },
      { label: 'Show on a screen…', icon: 'television-play', onclick: function () { P.assignDesign(d, reload); } },
      '-',
      { label: 'Rename', icon: 'format-text', onclick: function () { S.prompt('Rename design', 'Name', d.name).then(function (n) { if (n) S.api('update_design.php', { body: { id: d.id, name: n } }).then(reload, S.fail); }); } },
      { label: 'Duplicate', icon: 'content-copy', onclick: function () { S.api('duplicate_design.php', { body: { id: d.id } }).then(function () { S.toast('Copy created', 'ok'); reload(); }, S.fail); } },
      { label: S.isAdmin() ? 'Save as template' : 'Save as my template', icon: 'bookmark-outline', onclick: function () { P.saveAsTemplate(d); } },
      d.source_template_id ? { label: 'Reset to original template', icon: 'restore', onclick: function () {
        S.confirm('Reset “' + d.name + '”?', 'Your changes to this design are replaced by the original template. Screens keep showing the published version until you publish again.', { ok: 'Reset', danger: true }).then(function (ok) {
          if (ok) S.api('reset_design.php', { body: { id: d.id } }).then(function () { S.toast('Reset to the original template', 'ok'); reload(); }, S.fail);
        });
      } } : null,
      '-',
      { label: 'Delete', icon: 'delete-outline', danger: true, onclick: function () {
        S.confirm('Delete “' + d.name + '”?', 'This cannot be undone.', { ok: 'Delete', danger: true }).then(function (ok) {
          if (ok) S.api('delete_design.php', { body: { id: d.id } }).then(function () { S.toast('Design deleted', 'ok'); reload(); }, S.fail);
        });
      } }
    ]);
  }
  var TEMPLATE_CATEGORIES = [['mosque', 'Mosque Displays'], ['islamic_announcements', 'Islamic Announcements'], ['prayer_times', 'Daily Prayer Times'], ['jummah', 'Jummah Timings'],
    ['ramadan', 'Ramadan Displays'], ['ramadan_countdown', 'Ramadan Countdown'], ['islamic_events', 'Islamic Events'], ['programs', 'Mosque Programs'],
    ['announcements', 'General Announcements'], ['welcome', 'Welcome Screens'], ['information', 'Information Boards'], ['news', 'News and Updates'],
    ['media', 'Image and Video Displays'], ['clock', 'Clock and Date Displays']];

  /**
   * Save a design as a template. Mosques save to "My Templates". Administrators
   * can publish it for every mosque, or update the template it came from.
   */
  P.saveAsTemplate = function (d) {
    var admin = S.isAdmin();
    var name = h('input', { class: 'input', value: d.name, maxlength: 150 });
    var desc = h('input', { class: 'input', maxlength: 255, placeholder: 'Optional: shown under the template name' });
    var cat = h('select', { class: 'input' }, TEMPLATE_CATEGORIES.map(function (c) { return h('option', { value: c[0] }, c[1]); }));
    var scopeAll = h('input', { type: 'radio', name: 'tpl-scope', checked: admin });
    var scopeMine = h('input', { type: 'radio', name: 'tpl-scope', checked: !admin });
    var replace = h('input', { type: 'checkbox' });
    var replaceBox = h('div', { hidden: true });
    var err = h('div', { class: 'form-err' });
    var source = null;
    var md = S.modal({
      title: admin ? 'Save as template (administrator)' : 'Save as my template', size: 'sm',
      body: h('div', null,
        h('label', { class: 'field' }, h('span', null, 'Template name'), name),
        h('label', { class: 'field' }, h('span', null, 'Category'), cat),
        h('label', { class: 'field' }, h('span', null, 'Description'), desc),
        admin ? h('div', { class: 'field' }, h('span', null, 'Who can use it'),
          h('label', { class: 'check' }, scopeAll, h('span', null, 'All mosques: it appears in every mosque\'s template gallery')),
          h('label', { class: 'check' }, scopeMine, h('span', null, 'Only this mosque (My Templates)'))) : null,
        replaceBox, err),
      foot: [btn('Cancel', { onclick: function () { md.close(); } }), btn('Save template', { cls: 'primary', onclick: save })]
    });
    if (d.source_template_id) {
      S.api('design_template.php', { query: { id: d.source_template_id } }).then(function (t) {
        if (!(t.is_own || admin)) return;
        source = t;
        replaceBox.hidden = false;
        replaceBox.appendChild(h('label', { class: 'check' }, replace, h('span', null, 'Update “' + t.name + '” instead of adding a new template' + (t.is_own ? '' : ' (for all mosques)'))));
        TEMPLATE_CATEGORIES.forEach(function (c, i) { if (c[0] === t.base_category) cat.selectedIndex = i; });
      }, function () {});
    }
    function save() {
      var n = name.value.trim();
      if (!n) { err.textContent = 'Give the template a name.'; return; }
      var body = { design_id: d.id, name: n, category: cat.value, description: desc.value.trim() || null };
      if (replace.checked && source) body.template_id = source.id;
      else if (admin && scopeAll.checked) body.scope = 'system';
      S.api('save_design_template.php', { body: body }).then(function () {
        md.close();
        S.invalidate('templates');
        S.toast(body.template_id ? 'Template updated' : body.scope === 'system' ? 'Published as a template for all mosques' : 'Saved to My Templates', 'ok');
      }, function (e) { err.textContent = e.message; });
    }
  };
  P.assignDesign = function (d, done) {
    S.api('screens.php').then(function (r) {
      var screens = r.screens || [];
      var body = h('div');
      if (!screens.length) {
        body.appendChild(empty('monitor', 'No screens yet', 'Create a screen to show this design on a TV.'));
      } else {
        body.appendChild(h('p', { class: 'muted' }, 'Choose the screens that should show “' + d.name + '”.'));
        body.appendChild(h('div', { class: 'list-card' }, screens.map(function (s) {
          var on = s.design_id === d.id;
          return h('div', { class: 'list-row' },
            h('div', { class: 'avatar' }, icon('monitor')),
            h('div', { class: 'grow' }, h('b', null, s.name), h('div', { class: 'muted small' }, on ? 'Showing this design' : (s.design_name ? 'Showing “' + s.design_name + '”' : 'Nothing assigned'))),
            onlineBadge(s),
            on ? h('span', { class: 'badge good' }, icon('check'), 'Assigned') : btn('Show here', { cls: 'primary sm', onclick: function () {
              S.api('assign_design.php', { body: { screen_id: s.id, design_id: d.id } }).then(function () { S.toast('“' + d.name + '” is now on “' + s.name + '”', 'ok'); md.close(); if (done) done(); }, S.fail);
            } }));
        })));
      }
      var md = S.modal({ title: 'Show on a screen', body: body, foot: [btn('Create a new screen', { icon: 'plus', onclick: function () { md.close(); P.createScreen({ design: d }); } }), btn('Close', { onclick: function () { md.close(); } })] });
    }, S.fail);
  };

  P.designs = function (root) {
    var grid = h('div', { class: 'design-grid' }, S.loading());
    var newBtn = btn('New design', { icon: 'plus', cls: 'primary', onclick: function () {
      S.menu(newBtn, [
        { label: 'From a template', icon: 'view-grid-plus-outline', onclick: function () { S.go('#/templates'); } },
        { label: 'Blank landscape (1920 × 1080)', icon: 'monitor', onclick: function () { blank('landscape'); } },
        { label: 'Blank portrait (1080 × 1920)', icon: 'cellphone', onclick: function () { blank('portrait'); } }
      ]);
    } });
    root.appendChild(h('div', { class: 'page wide' }, head('My designs', 'Your customised designs. Publish a design and show it on any of your screens.', [newBtn]), grid));
    function blank(o) { S.api('create_design.php', { body: { orientation: o } }).then(function (d) { S.go('#/editor/' + d.id); }, S.fail); }
    function load() {
      S.api('designs.php').then(function (r) {
        S.clear(grid);
        if (!r.designs.length) {
          grid.appendChild(empty('palette-outline', 'No designs yet', 'Start from one of our templates; it only takes a minute.', btn('Browse templates', { cls: 'primary', onclick: function () { S.go('#/templates'); } })));
          return;
        }
        r.designs.forEach(function (d) { grid.appendChild(designCard(d, function () { S.destroyStages(); load(); })); });
      }, function (e) { S.clear(grid); grid.appendChild(errorBox(e)); });
    }
    load();
  };

  /* ============================================================ screens */

  var RESOLUTIONS = [
    ['1920x1080', 'Full HD 1920 × 1080'], ['3840x2160', '4K 3840 × 2160'], ['1280x720', 'HD 1280 × 720'], ['1366x768', '1366 × 768'],
    ['1080x1920', 'Full HD portrait 1080 × 1920'], ['2160x3840', '4K portrait 2160 × 3840'], ['720x1280', 'HD portrait 720 × 1280']
  ];
  P.createScreen = function (o) {
    o = o || {};
    var name = h('input', { class: 'input', maxlength: 150, placeholder: 'e.g. Main hall TV', value: '' });
    var orient = 'landscape';
    var res = h('select', { class: 'input' });
    var design = h('select', { class: 'input' }, h('option', { value: '' }, 'Choose later'));
    var seg = h('div', { class: 'seg block' });
    function fillRes() {
      S.clear(res);
      RESOLUTIONS.filter(function (r) { var p = r[0].split('x'); return (+p[0] > +p[1]) === (orient === 'landscape'); })
        .forEach(function (r) { res.appendChild(h('option', { value: r[0] }, r[1])); });
    }
    [['landscape', 'Landscape', 'monitor'], ['portrait', 'Portrait', 'cellphone']].forEach(function (x) {
      seg.appendChild(h('button', { type: 'button', class: x[0] === orient ? 'on' : '', onclick: function () {
        orient = x[0]; Array.prototype.forEach.call(seg.children, function (b) { b.className = b.dataset.v === orient ? 'on' : ''; }); fillRes();
      }, dataset: { v: x[0] } }, icon(x[2]), x[1]));
    });
    fillRes();
    S.api('designs.php', { query: { include: 'none' } }).then(function (r) {
      r.designs.forEach(function (d) { design.appendChild(h('option', { value: d.id, selected: o.design && o.design.id === d.id }, d.name + (d.orientation === 'portrait' ? ' (portrait)' : ''))); });
    });
    var err = h('div', { class: 'form-err' });
    var create = btn('Create screen', { cls: 'primary', onclick: submit });
    var md = S.modal({
      title: 'Create a screen', size: 'sm',
      body: h('div', null,
        h('label', { class: 'field' }, h('span', null, 'Screen name'), name),
        h('div', { class: 'field' }, h('span', null, 'Orientation'), seg),
        h('label', { class: 'field' }, h('span', null, 'Resolution'), res),
        h('label', { class: 'field' }, h('span', null, 'Design to show'), design),
        h('p', { class: 'small muted' }, 'You get a unique screen code, a QR code and a web address for your TV.'), err),
      foot: [btn('Cancel', { onclick: function () { md.close(); } }), create]
    });
    name.addEventListener('keydown', function (e) { if (e.key === 'Enter') submit(); });
    function submit() {
      if (!name.value.trim()) { name.focus(); err.textContent = 'Give the screen a name.'; return; }
      var wh = res.value.split('x');
      create.disabled = true;
      S.api('create_screen.php', { body: { name: name.value.trim(), orientation: orient, width: +wh[0], height: +wh[1], design_id: design.value ? +design.value : null } }).then(function (r) {
        md.close();
        S.toast('Screen created', 'ok');
        if (S.route === 'screens' || S.route === 'dashboard') S.render();
        P.connect(Object.assign({}, r.screen || {}, r), true);
      }, function (e) { create.disabled = false; err.textContent = e.message; });
    }
  };

  /** The address every TV opens (the same for all screens). */
  function tvAddress() {
    var pb = S.cfg.playerBase || '/display/';
    return /^https?:/.test(pb) ? pb : location.origin + pb;
  }

  /** How to connect a TV: one address for every TV, then scan its QR with the phone. */
  P.connect = function (s, fresh) {
    var addr = tvAddress();
    var direct = s.public_url || S.playerUrl(s.screen_code);
    var md = S.modal({ title: fresh ? 'Your screen is ready: connect a TV' : 'Connect a TV to “' + s.name + '”', size: 'lg', body: h('div', { class: 'connect' },
      h('div', { class: 'connect-qr' }, S.qrSvg(addr, 'big'), h('div', { class: 'small muted' }, 'The TV address')),
      h('div', { class: 'connect-info' },
        h('div', { class: 'eyebrow' }, 'Step 1 · On the TV, open this address'),
        h('div', { class: 'copy-line' }, h('span', { class: 'mono strong' }, addr.replace(/^https?:\/\//, '')),
          btn('', { cls: 'ghost icon sm', icon: 'content-copy', title: 'Copy address', onclick: function () { S.copy(addr); } })),
        h('p', { class: 'small muted' }, 'It is the same address for every TV. The TV shows a big QR code.'),
        h('div', { class: 'eyebrow' }, 'Step 2 · Scan the TV\'s QR code with this phone'),
        h('div', { class: 'row-gap' }, btn('Scan TV QR', { icon: 'qrcode-scan', cls: 'primary', onclick: function () { md.close(); P.scanTv(s); } })),
        h('p', { class: 'small muted' }, '“' + s.name + '” starts on the TV within a few seconds, and the TV remembers it after a restart.'),
        h('details', { class: 'more' }, h('summary', null, 'Other way: this screen\'s own address'),
          h('p', { class: 'small muted' }, 'Opening this address on a TV shows “' + s.name + '” straight away, without scanning.'),
          h('div', { class: 'copy-line' }, h('span', { class: 'mono' }, direct),
            btn('', { cls: 'ghost icon sm', icon: 'content-copy', title: 'Copy address', onclick: function () { S.copy(direct); } }),
            btn('', { cls: 'ghost icon sm', icon: 'open-in-new', title: 'Open', onclick: function () { window.open(direct, '_blank', 'noopener'); } }))))) });
  };

  /** Big QR code + link of one screen (open it on the TV, or scan it with a phone). */
  P.screenQr = function (s) {
    var link = s.public_url || S.playerUrl(s.screen_code);
    var md = S.modal({ title: '“' + s.name + '” on a TV', size: 'sm', body: h('div', { class: 'scr-qr-big' },
      S.qrSvg(link, 'big'),
      h('div', { class: 'copy-line' }, h('span', { class: 'mono strong grow' }, link.replace(/^https?:\/\//, '')),
        btn('', { cls: 'ghost icon sm', icon: 'content-copy', title: 'Copy link', onclick: function () { S.copy(link); } })),
      h('p', { class: 'small muted' }, 'Open this link in the TV\'s browser and “' + s.name + '” plays straight away. Or open the TV address and use “Scan TV QR”.')),
      foot: [btn('Scan TV QR', { icon: 'qrcode-scan', cls: 'primary', onclick: function () { md.close(); P.scanTv(s); } }), btn('Close', { onclick: function () { md.close(); } })] });
  };

  /** Reads the TV code from a scanned QR ("…/signage/#/claim/123456") or a typed code. */
  function tvCodeFrom(text) {
    var m = /#\/claim\/([A-Za-z0-9]{4,12})/.exec(text || '') || /^\s*([A-Za-z0-9]{4,12})\s*$/.exec((text || '').replace(/\s+/g, ''));
    return m ? m[1].toUpperCase() : null;
  }

  function claimTv(code, screen) {
    return S.api('devices.php', { body: { action: 'claim', code: code, screen_id: screen.id } });
  }

  var jsqrLoading = null;
  function loadJsQR() {
    if (window.jsQR) return Promise.resolve();
    if (!jsqrLoading) jsqrLoading = new Promise(function (res, rej) {
      var sc = document.createElement('script');
      sc.src = '../display/assets/vendor/jsQR.min.js';
      sc.onload = res; sc.onerror = rej;
      document.head.appendChild(sc);
    });
    return jsqrLoading;
  }

  /**
   * Opens the phone's camera and scans the QR code shown on a TV. With a
   * screen, the TV is connected to it at once; without one, the user picks
   * the screen next.
   */
  P.scanTv = function (screen) {
    var video = h('video', { playsinline: '', muted: '', autoplay: '' });
    video.muted = true;
    var status = h('div', { class: 'scan-status' }, 'Starting the camera…');
    var typed = h('input', { class: 'input code-input', maxlength: 10, placeholder: 'TV code', autocomplete: 'off', autocapitalize: 'characters' });
    var stream = null, done = false, timer = null;
    var md = S.modal({
      title: screen ? 'Scan the TV for “' + screen.name + '”' : 'Scan the QR code on the TV', size: 'sm',
      body: h('div', null,
        h('div', { class: 'scan-box' }, video, h('div', { class: 'scan-frame' })), status,
        h('details', { class: 'more' }, h('summary', null, 'Camera not working?'),
          h('p', { class: 'small muted' }, 'Type the small “TV code” printed under the QR code on the TV.'),
          h('div', { class: 'row-gap' }, typed, btn('Connect', { cls: 'primary sm', onclick: function () { found(typed.value); } })))),
      onClose: stop
    });
    function stop() {
      done = true;
      clearTimeout(timer);
      if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    }
    function found(text) {
      var code = tvCodeFrom(text);
      if (!code) { status.className = 'scan-status err'; status.textContent = 'That is not a TV code. Scan the QR code shown on the TV.'; return false; }
      stop();
      if (!screen) { md.close(); S.go('#/claim/' + code); return true; }
      status.className = 'scan-status'; status.textContent = 'Connecting the TV…';
      claimTv(code, screen).then(function () {
        md.close();
        S.toast('TV connected. “' + screen.name + '” starts on it in a few seconds.', 'ok');
        if (S.route === 'devices' || S.route === 'screens') S.render();
      }, function (e) { status.className = 'scan-status err'; status.textContent = e.message; done = false; start(); });
      return true;
    }
    function start() {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        status.className = 'scan-status err';
        status.textContent = location.protocol === 'https:' ? 'This browser cannot use the camera. Type the TV code below.' : 'The camera only works on https:// addresses. Type the TV code below.';
        return;
      }
      navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
        if (done) { s.getTracks().forEach(function (t) { t.stop(); }); return; }
        stream = s; video.srcObject = s;
        return video.play().catch(function () {});
      }).then(function () {
        if (done || !stream) return;
        status.textContent = 'Point the camera at the QR code on the TV.';
        var detector = null;
        try { if ('BarcodeDetector' in window) detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
        var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d');
        function tick() {
          if (done) return;
          if (detector) {
            detector.detect(video).then(function (codes) {
              if (codes && codes.length && found(codes[0].rawValue)) return;
              timer = setTimeout(tick, 200);
            }, function () { detector = null; timer = setTimeout(tick, 200); });
            return;
          }
          loadJsQR().then(function () {
            if (done) return;
            if (video.videoWidth) {
              var w = Math.min(800, video.videoWidth), hh = Math.round(video.videoHeight * w / video.videoWidth);
              canvas.width = w; canvas.height = hh;
              ctx.drawImage(video, 0, 0, w, hh);
              var r = window.jsQR(ctx.getImageData(0, 0, w, hh).data, w, hh);
              if (r && r.data && found(r.data)) return;
            }
            timer = setTimeout(tick, 250);
          }, function () { status.className = 'scan-status err'; status.textContent = 'Could not load the QR reader. Type the TV code below.'; });
        }
        tick();
      }).catch(function () {
        status.className = 'scan-status err';
        status.textContent = 'Camera permission was not given. Allow the camera for this site, or type the TV code below.';
      });
    }
    start();
  };

  /** Opened from a TV's QR code with the phone's own camera app: pick the screen for that TV. */
  P.claim = function (root, code) {
    code = tvCodeFrom(code || '');
    var list = h('div', { class: 'screen-grid' }, S.loading());
    root.appendChild(h('div', { class: 'page wide' }, head('Connect this TV', code ? 'Choose what the TV should show. It starts within a few seconds.' : 'This TV code is not valid. Scan the QR code on the TV again.', [
      btn('Scan again', { icon: 'qrcode-scan', onclick: function () { P.scanTv(); } })]), list));
    if (!code) { S.clear(list); return; }
    S.api('screens.php').then(function (r) {
      S.clear(list);
      var screens = r.screens || [];
      if (!screens.length) { list.appendChild(empty('monitor', 'No screens yet', 'Create a screen first, then scan the TV again.', btn('Create screen', { cls: 'primary', onclick: function () { P.createScreen(); } }))); return; }
      screens.forEach(function (s) {
        var b = btn('Show on this TV', { icon: 'television', cls: 'primary sm', onclick: function () {
          b.disabled = true;
          claimTv(code, s).then(function () {
            S.clear(list);
            list.appendChild(empty('check-circle-outline', 'TV connected', '“' + s.name + '” starts on the TV within a few seconds.', btn('Go to My screens', { cls: 'primary', onclick: function () { S.go('#/screens'); } })));
          }, function (e) { b.disabled = false; S.fail(e); });
        } });
        list.appendChild(h('div', { class: 'screen-card' }, h('div', { class: 'screen-body' },
          h('div', { class: 'row-gap' }, h('div', { class: 'tpl-name grow' }, s.name), onlineBadge(s)),
          h('div', { class: 'muted small' }, s.playlist_name ? 'Plays playlist “' + s.playlist_name + '”' : s.design_name ? 'Shows “' + s.design_name + '”' : 'No design chosen yet'),
          h('div', { class: 'row-gap' }, b))));
      });
    }, function (e) { S.clear(list); list.appendChild(errorBox(e)); });
  };

  P.screenSettings = function (s, done) {
    S.api('screen.php', { query: { id: s.id } }).then(function (full) {
      var settings = Object.assign({}, full.settings || (full.screen && full.screen.settings) || {});
      var name = h('input', { class: 'input', value: s.name, maxlength: 150 });
      var orient = h('select', { class: 'input' }, [['auto', 'Match the design'], ['landscape', 'Landscape'], ['portrait', 'Portrait']].map(function (o) { return h('option', { value: o[0], selected: (settings.orientation || 'auto') === o[0] }, o[1]); }));
      var cur = settings.width && settings.height ? settings.width + 'x' + settings.height : '';
      var res = h('select', { class: 'input' }, h('option', { value: '' }, 'Automatic (fit the TV)'), RESOLUTIONS.map(function (r) { return h('option', { value: r[0], selected: cur === r[0] }, r[1]); }));
      var badge = h('input', { type: 'checkbox', checked: settings.show_offline_badge !== false });
      var md = S.modal({
        title: 'Screen settings', size: 'sm',
        body: h('div', null,
          h('label', { class: 'field' }, h('span', null, 'Name'), name),
          h('label', { class: 'field' }, h('span', null, 'Orientation'), orient),
          h('label', { class: 'field' }, h('span', null, 'Resolution'), res),
          h('label', { class: 'check' }, badge, h('span', null, 'Show a small “offline” note on the TV when it loses internet'))),
        foot: [btn('Cancel', { onclick: function () { md.close(); } }), btn('Save', { cls: 'primary', onclick: function () {
          settings.orientation = orient.value;
          if (res.value) { var p = res.value.split('x'); settings.width = +p[0]; settings.height = +p[1]; } else { delete settings.width; delete settings.height; }
          settings.show_offline_badge = badge.checked;
          S.api('update_screen.php', { body: { id: s.id, name: name.value.trim() || s.name, settings: settings } }).then(function () { md.close(); S.toast('Saved', 'ok'); if (done) done(); }, S.fail);
        } })]
      });
    }, S.fail);
  };

  P.screens = function (root) {
    var grid = h('div', { class: 'screen-grid' }, S.loading());
    root.appendChild(h('div', { class: 'page wide' }, head('My screens', 'Choose what each screen shows, then put it on a TV: open its link on the TV, or tap “Scan TV QR” and point your phone at the TV.', [
      btn('Connected TVs', { icon: 'television', onclick: function () { S.go('#/devices'); } }),
      btn('Create screen', { icon: 'plus', cls: 'primary', onclick: function () { P.createScreen(); } })]), grid));
    function reload() { S.destroyStages(); load(); }
    function load() {
      Promise.all([S.api('screens.php'), S.api('designs.php'), S.api('playlists.php').catch(function () { return { playlists: [] }; })]).then(function (r) {
        var screens = r[0].screens || [], designs = {}, playlists = {};
        (r[1].designs || []).forEach(function (d) { designs[d.id] = d; });
        (r[2].playlists || []).forEach(function (p) { playlists[p.id] = p; });
        S.clear(grid);
        if (!screens.length) { grid.appendChild(empty('monitor', 'No screens yet', 'A screen is what a TV shows. Create one, choose a design and connect your TV with a QR code.', btn('Create screen', { cls: 'primary', onclick: function () { P.createScreen(); } }))); return; }
        screens.forEach(function (s) {
          var pl = s.playlist_id ? playlists[s.playlist_id] : null;
          var d = pl ? (pl.items[0] && designs[pl.items[0].design_id]) : designs[s.design_id];
          function plDoc() { return P._playlistConfig(pl.items, designs); }
          var thumb = h('div', { class: 'thumb ' + (d ? d.orientation : 'landscape') });
          if (d) S.lazyDesign(thumb, function () { return d.published_document || d.document; });
          else thumb.appendChild(h('div', { class: 'thumb-empty' }, icon(s.layout === 'classic' ? 'view-dashboard-outline' : 'palette-outline'), h('span', null, s.layout === 'classic' ? 'Classic layout' : 'No design yet')));
          var more = btn('', { cls: 'ghost icon sm', icon: 'dots-vertical', title: 'More actions', onclick: function () {
            S.menu(more, [
              pl ? { label: 'Edit playlist', icon: 'playlist-play', onclick: function () { S.go('#/playlist/' + pl.id); } } : null,
              d && !pl ? { label: 'Edit design', icon: 'pencil-outline', onclick: function () { S.go('#/editor/' + d.id); } } : null,
              { label: 'How to put it on a TV', icon: 'help-circle-outline', onclick: function () { P.connect(s); } },
              { label: 'Connected TVs', icon: 'television', onclick: function () { S.go('#/devices'); } },
              { label: 'Screen settings', icon: 'cog-outline', onclick: function () { P.screenSettings(s, reload); } },
              '-',
              { label: 'Delete screen', icon: 'delete-outline', danger: true, onclick: function () {
                S.confirm('Delete “' + s.name + '”?', 'TVs showing it go back to the pairing screen.', { ok: 'Delete', danger: true }).then(function (ok) {
                  if (ok) S.api('delete_screen.php', { body: { id: s.id } }).then(function () { S.toast('Screen deleted', 'ok'); reload(); }, S.fail);
                });
              } }
            ]);
          } });
          // "What this screen shows": one simple list of playlists and designs.
          var pick = h('select', { class: 'input sm grow', title: 'What this screen shows' },
            h('option', { value: '', selected: !s.playlist_id && !s.design_id }, s.layout === 'classic' ? 'Classic layout (choose to change)' : '— Choose what to show —'),
            r[2].playlists && r[2].playlists.length ? h('optgroup', { label: 'Playlists (designs in turn)' }, r[2].playlists.map(function (p) {
              return h('option', { value: 'p' + p.id, selected: s.playlist_id === p.id }, '▶ ' + p.name + ' (' + p.items.length + ' designs)');
            })) : null,
            h('optgroup', { label: 'Designs' }, (r[1].designs || []).map(function (x) {
              return h('option', { value: 'd' + x.id, selected: !s.playlist_id && s.design_id === x.id }, x.name);
            })));
          pick.addEventListener('change', function () {
            var v = pick.value;
            if (!v) return;
            var req = v.charAt(0) === 'p'
              ? S.api('assign_playlist.php', { body: { screen_id: s.id, playlist_id: +v.slice(1) } })
              : S.api('assign_design.php', { body: { screen_id: s.id, design_id: +v.slice(1) } });
            req.then(function () { S.toast('“' + s.name + '” updated. Its TVs change within a minute.', 'ok'); reload(); }, function (e) { S.fail(e); reload(); });
          });
          var link = s.public_url;
          grid.appendChild(h('div', { class: 'screen-card' },
            h('div', { class: 'thumb-wrap', title: 'Preview', onclick: function () { if (pl && plDoc()) S.preview(plDoc(), s.name); else if (d) S.preview(d.published_document || d.document, s.name); else pick.focus(); } }, thumb,
              pl ? h('div', { class: 'pl-count' }, icon('playlist-play'), 'Playlist · ' + pl.items.length + ' designs') : null),
            h('div', { class: 'screen-body' },
              h('div', { class: 'row-gap' }, h('div', { class: 'tpl-name grow' }, s.name), onlineBadge(s), more),
              h('div', { class: 'scr-label' }, 'Shows'),
              h('div', { class: 'row-gap' }, pick),
              h('div', { class: 'scr-label' }, 'Put it on a TV'),
              h('div', { class: 'scr-tv' },
                h('button', { type: 'button', class: 'scr-qr', title: 'Show this screen\'s QR code', onclick: function () { P.screenQr(s); } }, S.qrSvg(link)),
                h('div', { class: 'scr-tv-main' },
                  h('div', { class: 'copy-line' },
                    h('span', { class: 'small grow ellipsis', title: link }, 'Link: ', h('b', { class: 'mono' }, '…/display/' + s.screen_code)),
                    btn('', { cls: 'ghost icon sm', icon: 'content-copy', title: 'Copy link', onclick: function () { S.copy(link); } }),
                    btn('', { cls: 'ghost icon sm', icon: 'open-in-new', title: 'Open link', onclick: function () { window.open(link, '_blank', 'noopener'); } })),
                  btn('Scan TV QR', { icon: 'qrcode-scan', cls: 'primary block', onclick: function () { P.scanTv(s); } }))))));
        });
      }, function (e) { S.clear(grid); grid.appendChild(errorBox(e)); });
    }
    load();
  };

  function pickDesign(s, done) {
    S.api('designs.php').then(function (r) {
      var list = h('div', { class: 'design-grid small pick' });
      var md = S.modal({
        title: 'Choose what “' + s.name + '” shows', size: 'xl',
        body: h('div', null,
          h('h3', { class: 'pick-h' }, 'Play a playlist (several designs in turn)'),
          P.playlistChoices ? P.playlistChoices(s, { close: function () { md.close(); } }, done) : null,
          h('h3', { class: 'pick-h' }, 'Or show one design'),
          r.designs.length ? list : empty('palette-outline', 'No designs yet', 'Create a design from a template first.')),
        foot: [btn('Start from a template', { icon: 'view-grid-plus-outline', onclick: function () { md.close(); S.go('#/templates'); } }), btn('Close', { onclick: function () { md.close(); } })],
        onClose: function () { stages.forEach(S.releaseStage); }
      });
      var stages = [];
      r.designs.forEach(function (d) {
        var thumb = h('div', { class: 'thumb ' + d.orientation });
        stages.push(S.renderDesign(thumb, d.published_document || d.document));
        var on = s.design_id === d.id && !s.playlist_id;
        list.appendChild(h('div', { class: 'design-card' + (on ? ' selected' : '') },
          h('div', { class: 'thumb-wrap', onclick: choose }, thumb),
          h('div', { class: 'tpl-meta' }, h('div', { class: 'grow' }, h('div', { class: 'tpl-name' }, d.name), statusBadge(d)),
            on ? h('span', { class: 'badge good' }, icon('check'), 'Showing') : btn('Show', { cls: 'primary sm', onclick: choose }))));
        function choose() {
          if (on) { md.close(); return; }
          S.api('assign_design.php', { body: { screen_id: s.id, design_id: d.id } }).then(function () { md.close(); S.toast('“' + d.name + '” is now on “' + s.name + '”', 'ok'); if (done) done(); }, S.fail);
        }
      });
    }, S.fail);
  }

  /* ============================================================ TVs */

  P.devices = function (root) {
    var list = h('div', null, S.loading());
    root.appendChild(h('div', { class: 'page' }, head('TVs & players', 'Every TV, browser or Android box that has been paired with one of your screens.', [
      btn('Scan TV QR', { icon: 'qrcode-scan', cls: 'primary', onclick: function () { P.scanTv(); } })]), list));
    function load() {
      Promise.all([S.api('devices.php'), S.api('screens.php')]).then(function (r) {
        var devices = r[0].devices || [], screens = r[1].screens || [];
        S.clear(list);
        if (!devices.length) { list.appendChild(empty('television-play', 'No TVs paired yet', 'Open your screen\'s address on a TV, then scan its QR code or type the pairing code.')); return; }
        list.appendChild(h('div', { class: 'list-card' }, devices.map(function (d) {
          var more = btn('', { cls: 'ghost icon sm', icon: 'dots-vertical', title: 'More', onclick: function () {
            S.menu(more, [
              { header: 'Show screen' }].concat(screens.map(function (s) {
              return { label: s.name, icon: s.id === d.screen_id ? 'check' : 'monitor', onclick: function () { S.api('devices.php', { body: { action: 'assign', id: d.id, screen_id: s.id } }).then(function () { S.toast('TV switched to “' + s.name + '”', 'ok'); load(); }, S.fail); } };
            }), ['-',
              { label: 'Rename', icon: 'format-text', onclick: function () { S.prompt('Rename TV', 'Name', d.name).then(function (n) { if (n) S.api('devices.php', { body: { action: 'rename', id: d.id, name: n } }).then(load, S.fail); }); } },
              { label: 'Unpair', icon: 'link-variant', danger: true, onclick: function () { S.confirm('Unpair “' + d.name + '”?', 'It goes back to the pairing screen.', { ok: 'Unpair', danger: true }).then(function (ok) { if (ok) S.api('devices.php', { body: { action: 'unpair', id: d.id } }).then(load, S.fail); }); } }]));
          } });
          var cache = d.cache && d.cache.total ? (d.cache.offline_ready ? 'Ready for offline' : 'Downloading ' + d.cache.cached + ' of ' + d.cache.total + ' files') : '';
          return h('div', { class: 'list-row' },
            h('div', { class: 'avatar' }, icon('television-play')),
            h('div', { class: 'grow' }, h('b', null, d.name), h('div', { class: 'muted small' }, [d.screen_name ? 'Showing “' + d.screen_name + '”' : 'No screen', d.resolution, cache].filter(Boolean).join(' · '))),
            h('span', { class: 'muted small' }, d.online ? '' : 'Seen ' + S.ago(d.last_seen_at)),
            d.online ? h('span', { class: 'badge good' }, h('i'), 'Online') : h('span', { class: 'badge warn' }, h('i'), 'Offline'),
            more);
        })));
      }, function (e) { S.clear(list); list.appendChild(errorBox(e)); });
    }
    load();
  };

  /* ============================================================ media */

  /** Media library grid. o.pick(media) makes it a picker; o.filter = 'image'|'video'. */
  P.mediaLibrary = function (container, o) {
    o = o || {};
    var grid = h('div', { class: 'media-grid' }, S.loading());
    var input = h('input', { type: 'file', accept: o.filter === 'video' ? 'video/*' : o.filter === 'image' ? 'image/*' : 'image/*,video/*', multiple: true, style: { display: 'none' } });
    var bar = h('div', { class: 'upload-bar', hidden: true }, h('div'));
    var drop = h('div', { class: 'dropzone', onclick: function () { input.click(); } }, icon('cloud-upload-outline'), h('div', null, h('b', null, 'Upload images or videos'), h('div', { class: 'small muted' }, 'Click or drop files here · JPG, PNG, WebP, GIF, MP4, WebM')), bar);
    ['dragover', 'dragenter'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('over'); }); });
    drop.addEventListener('drop', function (e) { e.preventDefault(); upload(e.dataTransfer.files); });
    input.addEventListener('change', function () { upload(input.files); input.value = ''; });
    container.appendChild(h('div', { class: 'media-lib' }, drop, input, grid));
    function upload(files) {
      files = Array.prototype.slice.call(files || []);
      if (!files.length) return;
      bar.hidden = false;
      var i = 0, last = null;
      (function next() {
        if (i >= files.length) { bar.hidden = true; load(true); if (o.pick && last && files.length === 1) o.pick(last); return; }
        var f = files[i++];
        S.upload(f, function (p) { bar.firstChild.style.width = Math.round(((i - 1 + p) / files.length) * 100) + '%'; })
          .then(function (m) { last = m.media || m; next(); }, function (e) { S.fail(e); next(); });
      })();
    }
    function load(fresh) {
      S.mediaList(fresh).then(function (items) {
        S.clear(grid);
        items = items.filter(function (m) { return !o.filter || m.file_type === o.filter; });
        if (!items.length) { grid.appendChild(h('p', { class: 'muted small' }, 'Nothing uploaded yet.')); return; }
        items.forEach(function (m) {
          var url = S.mediaUrl(m.url || m.file_path);
          var tile = h('div', { class: 'media-tile', title: m.file_name, onclick: function () { if (o.pick) o.pick(m); } },
            m.file_type === 'video' ? h('video', { src: url + '#t=0.5', muted: true, preload: 'metadata' }) : h('img', { src: url, alt: m.file_name, loading: 'lazy' }),
            m.file_type === 'video' ? h('span', { class: 'media-kind' }, icon('video-outline')) : null,
            o.pick ? null : h('div', { class: 'media-info' }, h('span', { class: 'ellipsis' }, m.file_name), h('span', null, S.fmtBytes(m.file_size))),
            o.pick ? null : h('button', { class: 'media-del', title: 'Delete', onclick: function (e) {
              e.stopPropagation();
              S.confirm('Delete this file?', 'Designs using it will show an empty space instead.', { ok: 'Delete', danger: true }).then(function (ok) {
                if (ok) S.api('delete_media.php', { body: { id: m.id } }).then(function () { load(true); }, S.fail);
              });
            } }, icon('delete-outline')));
          grid.appendChild(tile);
        });
      }, function (e) { S.clear(grid); grid.appendChild(h('p', { class: 'muted' }, e.message)); });
    }
    load();
    return { reload: load };
  };

  P.media = function (root) {
    var box = h('div');
    root.appendChild(h('div', { class: 'page' }, head('Media library', 'Pictures and videos you can use in any design. TVs download them once and keep them for offline playback.'), box));
    P.mediaLibrary(box);
  };
  // Shared with playlists.js.
  P._ui = { head: head, empty: empty, errorBox: errorBox, onlineBadge: onlineBadge, statusBadge: statusBadge };
})();
