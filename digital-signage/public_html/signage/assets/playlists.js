/*
 * The Hashir Signage: playlists. A playlist plays several designs one after
 * another on a screen, each for its own time and with its own effect.
 */
(function () {
  'use strict';
  var S = window.SG, h = S.h, btn = S.btn, icon = S.icon;
  var P = S.pages;
  var U = P._ui;

  var EFFECTS = (window.PlaylistStage && window.PlaylistStage.EFFECTS) || [['fade', 'Fade']];
  var SPEEDS = [[400, 'Fast'], [900, 'Normal'], [1600, 'Slow']];

  function fmtTime(sec) {
    sec = Math.max(0, Math.round(sec || 0));
    var m = Math.floor(sec / 60), s = sec % 60;
    return m ? m + ' min' + (s ? ' ' + s + ' s' : '') : s + ' s';
  }

  /** Builds what the TV plays from the items and the designs' documents. */
  function playlistConfig(items, designs) {
    var out = [];
    items.forEach(function (it) {
      var d = designs[it.design_id];
      var doc = d && (d.published_document || d.document);
      if (doc) out.push({ design_id: it.design_id, name: d.name, duration: it.duration, transition: it.transition, transition_ms: it.transition_ms, document: doc });
    });
    return out.length ? { kind: 'playlist', version: 2, canvas: out[0].document.canvas, items: out } : null;
  }

  function loadDesigns() {
    return S.api('designs.php').then(function (r) {
      var map = {};
      (r.designs || []).forEach(function (d) { map[d.id] = d; });
      return { list: r.designs || [], map: map };
    });
  }

  /* ------------------------------------------------------------ list page */

  P.playlists = function (root) {
    var grid = h('div', { class: 'design-grid' }, S.loading());
    root.appendChild(h('div', { class: 'page wide' }, U.head('Playlists', 'Play several designs one after another on a screen, each for its own time, with a smooth effect between them.', [
      btn('New playlist', { icon: 'plus', cls: 'primary', onclick: function () { S.go('#/playlist/new'); } })]), grid));
    Promise.all([S.api('playlists.php'), loadDesigns()]).then(function (r) {
      var lists = r[0].playlists || [], designs = r[1].map;
      S.clear(grid);
      if (!lists.length) {
        grid.appendChild(U.empty('playlist-play', 'No playlists yet', 'Make 2 or more designs, then put them in a playlist: for example prayer times for 30 seconds, then an announcement for 15 seconds.',
          btn('New playlist', { cls: 'primary', icon: 'plus', onclick: function () { S.go('#/playlist/new'); } })));
        return;
      }
      lists.forEach(function (pl) {
        var thumb = h('div', { class: 'thumb landscape' });
        var first = pl.items[0] && designs[pl.items[0].design_id];
        if (first) S.lazyDesign(thumb, function () { return first.published_document || first.document; });
        else thumb.appendChild(h('div', { class: 'thumb-empty' }, icon('playlist-play'), h('span', null, 'Empty playlist')));
        grid.appendChild(h('div', { class: 'design-card' },
          h('div', { class: 'thumb-wrap', onclick: function () { S.go('#/playlist/' + pl.id); } }, thumb,
            h('div', { class: 'pl-count' }, icon('playlist-play'), pl.items.length + ' design' + (pl.items.length === 1 ? '' : 's') + ' · ' + fmtTime(pl.total_seconds))),
          h('div', { class: 'tpl-meta' },
            h('div', { class: 'grow' }, h('div', { class: 'tpl-name' }, pl.name),
              h('div', { class: 'tpl-cat' }, pl.screens.length ? 'On ' + pl.screens.map(function (s) { return s.name; }).join(', ') : 'Not on a screen yet')),
            btn('Edit', { cls: 'sm', icon: 'pencil-outline', onclick: function () { S.go('#/playlist/' + pl.id); } }))));
      });
    }, function (e) { S.clear(grid); grid.appendChild(U.errorBox(e)); });
  };

  /* ---------------------------------------------------------- editor page */

  P.playlist = function (root, id) {
    var isNew = !id || id === 'new';
    var state = { id: isNew ? null : +id, name: 'My playlist', items: [], dirty: false };
    var designs = {}, designList = [];
    var name = h('input', { class: 'input lg', maxlength: 150, placeholder: 'Playlist name' });
    var list = h('div', { class: 'pls-items' }, S.loading());
    var total = h('span', { class: 'muted' });
    var saveBtn = btn('Save playlist', { cls: 'primary', icon: 'check', onclick: save });
    root.appendChild(h('div', { class: 'page' },
      U.head(isNew ? 'New playlist' : 'Edit playlist', 'Add designs, set how long each one shows and the effect when it appears. The playlist repeats on the TV.', [
        btn('Back', { icon: 'chevron-left', onclick: function () { S.go('#/playlists'); } }),
        btn('Preview', { icon: 'play', onclick: preview }),
        saveBtn]),
      h('label', { class: 'field' }, h('span', null, 'Playlist name'), name),
      h('div', { class: 'row-gap pls-bar' }, h('b', null, 'Designs in this playlist'), h('span', { class: 'grow' }), total,
        btn('Add design', { icon: 'plus', cls: 'primary sm', onclick: addDesigns })),
      list,
      h('div', { class: 'row-gap pls-foot' },
        btn('Show on a screen', { icon: 'monitor', onclick: assign }),
        isNew ? null : btn('Delete playlist', { icon: 'delete-outline', cls: 'ghost danger-text', onclick: remove }))));
    name.addEventListener('input', function () { state.name = name.value; state.dirty = true; });

    var load = loadDesigns().then(function (r) { designs = r.map; designList = r.list; });
    (isNew ? load : Promise.all([load, S.api('playlist.php', { query: { id: state.id } })]).then(function (r) {
      var pl = r[1];
      state.name = pl.name;
      state.items = pl.items.map(function (it) { return { design_id: it.design_id, duration: it.duration, transition: it.transition, transition_ms: it.transition_ms }; });
    })).then(function () { name.value = state.name; draw(); if (isNew && designList.length && document.body.contains(root)) addDesigns(); }, function (e) { S.clear(list); list.appendChild(U.errorBox(e)); });

    function draw() {
      S.clear(list);
      var sum = 0;
      if (!state.items.length) {
        list.appendChild(U.empty('playlist-play', 'No designs yet', designList.length ? 'Click “Add design” to choose the designs this playlist plays.' : 'You have no designs yet. Make one from a template first.',
          designList.length ? btn('Add design', { cls: 'primary', icon: 'plus', onclick: addDesigns }) : btn('Go to templates', { cls: 'primary', onclick: function () { S.go('#/templates'); } })));
      }
      state.items.forEach(function (it, i) {
        var d = designs[it.design_id];
        if (!d) return;
        sum += it.duration;
        var thumb = h('div', { class: 'thumb ' + d.orientation });
        S.lazyDesign(thumb, function () { return d.published_document || d.document; });
        var dur = h('input', { class: 'input sm', type: 'number', min: 3, max: 86400, value: it.duration });
        dur.addEventListener('input', function () { it.duration = Math.max(3, Math.min(86400, +dur.value || 15)); state.dirty = true; drawTotal(); });
        var eff = h('select', { class: 'input sm' }, EFFECTS.map(function (e) { return h('option', { value: e[0], selected: it.transition === e[0] }, e[1]); }));
        eff.addEventListener('change', function () { it.transition = eff.value; state.dirty = true; });
        var spd = h('select', { class: 'input sm' }, SPEEDS.map(function (e) { return h('option', { value: e[0], selected: Math.abs(it.transition_ms - e[0]) < 300 }, e[1]); }));
        spd.addEventListener('change', function () { it.transition_ms = +spd.value; state.dirty = true; });
        list.appendChild(h('div', { class: 'pls-item' },
          h('div', { class: 'pls-num' }, String(i + 1)),
          h('div', { class: 'pls-thumb', onclick: function () { S.preview(d.published_document || d.document, d.name); } }, thumb),
          h('div', { class: 'pls-main' },
            h('div', { class: 'tpl-name' }, d.name),
            h('div', { class: 'pls-controls' },
              h('label', null, h('span', null, 'Show for (seconds)'), dur),
              h('label', null, h('span', null, 'Effect when it appears'), eff),
              h('label', null, h('span', null, 'Effect speed'), spd))),
          h('div', { class: 'pls-actions' },
            btn('', { cls: 'ghost icon sm', icon: 'arrow-up', title: 'Move up', disabled: i === 0, onclick: function () { move(i, -1); } }),
            btn('', { cls: 'ghost icon sm', icon: 'arrow-down', title: 'Move down', disabled: i === state.items.length - 1, onclick: function () { move(i, 1); } }),
            btn('', { cls: 'ghost icon sm', icon: 'delete-outline', title: 'Remove from playlist', onclick: function () { state.items.splice(i, 1); state.dirty = true; draw(); } }))));
      });
      drawTotal();
    }
    function drawTotal() {
      var sum = 0;
      state.items.forEach(function (it) { sum += it.duration; });
      total.textContent = state.items.length ? state.items.length + ' design' + (state.items.length === 1 ? '' : 's') + ' · one round takes ' + fmtTime(sum) : '';
    }
    function move(i, dir) {
      var it = state.items.splice(i, 1)[0];
      state.items.splice(i + dir, 0, it);
      state.dirty = true;
      draw();
    }
    function addDesigns() {
      var grid = h('div', { class: 'design-grid small pick' });
      var md = S.modal({
        title: 'Add designs to the playlist', size: 'xl',
        body: h('div', null, h('p', { class: 'muted' }, 'Click designs to add them. You can add the same design more than once.'), grid),
        foot: [btn('Done', { cls: 'primary', onclick: function () { md.close(); } })]
      });
      designList.forEach(function (d) {
        var thumb = h('div', { class: 'thumb ' + d.orientation });
        S.lazyDesign(thumb, function () { return d.published_document || d.document; });
        var count = 0;
        var added = h('span', { class: 'pl-count', hidden: true });
        function add() {
          state.items.push({ design_id: d.id, duration: 15, transition: 'fade', transition_ms: 900 });
          state.dirty = true; count++; added.hidden = false; added.textContent = '✓ Added' + (count > 1 ? ' ×' + count : ''); draw();
        }
        grid.appendChild(h('div', { class: 'design-card' },
          h('div', { class: 'thumb-wrap', onclick: add }, thumb, added),
          h('div', { class: 'tpl-meta' }, h('div', { class: 'grow ellipsis' }, h('div', { class: 'tpl-name ellipsis' }, d.name)), btn('Add', { cls: 'primary sm', icon: 'plus', onclick: add }))));
      });
    }
    function preview() {
      var cfg = playlistConfig(state.items, designs);
      if (!cfg) { S.toast('Add at least one design first.', 'warn'); return; }
      S.preview(cfg, (state.name || 'Playlist') + ' · preview');
    }
    function save() {
      if (!state.items.length) { S.toast('Add at least one design first.', 'warn'); return Promise.reject(); }
      saveBtn.disabled = true;
      return S.api('save_playlist.php', { body: { id: state.id, name: (state.name || '').trim() || 'My playlist', items: state.items } }).then(function (pl) {
        saveBtn.disabled = false;
        state.dirty = false;
        S.toast('Playlist saved. Screens playing it update by themselves.', 'ok');
        if (!state.id) { state.id = pl.id; history.replaceState(null, '', '#/playlist/' + pl.id); }
        return pl;
      }, function (e) { saveBtn.disabled = false; S.fail(e); throw e; });
    }
    function assign() {
      (state.dirty || !state.id ? save() : Promise.resolve()).then(function () { P.assignPlaylist({ id: state.id, name: state.name }); });
    }
    function remove() {
      S.confirm('Delete “' + state.name + '”?', 'Screens playing it go back to showing their own design. The designs are not deleted.', { ok: 'Delete', danger: true }).then(function (ok) {
        if (ok) S.api('delete_playlist.php', { body: { id: state.id } }).then(function () { S.toast('Playlist deleted', 'ok'); S.go('#/playlists'); }, S.fail);
      });
    }
  };

  /** Choose the screens that play a playlist. */
  P.assignPlaylist = function (pl) {
    var list = h('div', { class: 'pick-list' }, S.loading());
    var md = S.modal({ title: 'Play “' + pl.name + '” on…', size: 'sm', body: list, foot: [btn('Close', { onclick: function () { md.close(); } })] });
    S.api('screens.php').then(function (r) {
      S.clear(list);
      if (!r.screens.length) { list.appendChild(U.empty('monitor', 'No screens yet', 'Create a screen first.')); return; }
      r.screens.forEach(function (s) {
        var on = s.playlist_id === pl.id;
        var b = btn(on ? 'Playing' : 'Play here', { cls: 'sm ' + (on ? '' : 'primary'), icon: on ? 'check' : 'play', disabled: on, onclick: function () {
          S.api('assign_playlist.php', { body: { screen_id: s.id, playlist_id: pl.id } }).then(function () {
            b.disabled = true; b.textContent = 'Playing';
            S.toast('“' + pl.name + '” is now playing on “' + s.name + '”', 'ok');
          }, S.fail);
        } });
        list.appendChild(h('div', { class: 'list-row' }, h('div', { class: 'grow' }, h('b', null, s.name),
          h('div', { class: 'muted small' }, s.playlist_name ? 'Playlist “' + s.playlist_name + '”' : s.design_name ? 'Design “' + s.design_name + '”' : 'Nothing yet')), b));
      });
    }, function (e) { S.clear(list); list.appendChild(U.errorBox(e)); });
  };

  /** Playlists section of the "what does this screen show" picker. */
  P.playlistChoices = function (s, md, done) {
    var box = h('div', { class: 'pick-list' }, S.loading());
    S.api('playlists.php').then(function (r) {
      S.clear(box);
      if (!r.playlists.length) {
        box.appendChild(h('p', { class: 'muted small' }, 'No playlists yet. ', h('a', { href: '#/playlist/new', onclick: function () { md.close(); } }, 'Create a playlist'), ' to rotate several designs on this screen.'));
        return;
      }
      r.playlists.forEach(function (pl) {
        var on = s.playlist_id === pl.id;
        box.appendChild(h('div', { class: 'list-row' },
          icon('playlist-play'),
          h('div', { class: 'grow' }, h('b', null, pl.name), h('div', { class: 'muted small' }, pl.items.length + ' designs · ' + fmtTime(pl.total_seconds) + ' per round')),
          on ? btn('Stop playlist', { cls: 'sm', onclick: function () {
            S.api('assign_playlist.php', { body: { screen_id: s.id, playlist_id: null } }).then(function () { md.close(); S.toast('Playlist stopped. The screen shows its design again.', 'ok'); if (done) done(); }, S.fail);
          } }) : btn('Play', { cls: 'primary sm', icon: 'play', onclick: function () {
            S.api('assign_playlist.php', { body: { screen_id: s.id, playlist_id: pl.id } }).then(function () { md.close(); S.toast('“' + pl.name + '” is now playing on “' + s.name + '”', 'ok'); if (done) done(); }, S.fail);
          } })));
      });
    }, function (e) { S.clear(box); box.appendChild(U.errorBox(e)); });
    return box;
  };

  P._playlistConfig = playlistConfig;
})();
