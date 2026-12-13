/* Display Manager settings. Folders are found automatically next to this one. */
(function () {
  var root = location.pathname.replace(/\/display_admin(\/.*)?$/, '');
  window.DS_ADMIN_CONFIG = {
    apiBase: root + '/display_api',
    playerBase: root + '/display/',
    // Where media_url values ("display_api/uploads/...") are resolved from.
    siteBase: '/'
  };
})();
