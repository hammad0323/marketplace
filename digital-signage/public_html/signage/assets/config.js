/*
 * Display Management settings.
 * The folders signage/, display/ and display_api/ must sit side by side in the
 * same folder (for example inside public_html/thehashirapi/). Their location is
 * worked out automatically from this page's address, so nothing needs editing.
 */
(function () {
  // "/thehashirapi/signage/..." -> "/thehashirapi"   ("/signage/..." -> "")
  var root = location.pathname.replace(/\/signage(\/.*)?$/, '');
  window.SIGNAGE_CONFIG = {
    apiBase: root + '/display_api',   // the PHP API (same database and accounts as the app)
    playerBase: root + '/display/',   // public TV player: .../display/{CODE}
    siteBase: '/',                    // media paths ("display_api/uploads/...") start at the site root
    classicEditor: '../display_admin/' // the earlier widget-based manager (still works)
  };
})();
