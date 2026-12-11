/*
 * Display Management settings. Paths are relative to the website root.
 * Change them only if the folders are deployed somewhere else.
 */
window.SIGNAGE_CONFIG = {
  apiBase: '/display_api',        // the PHP API (same database and accounts as the app)
  playerBase: '/display/',        // public TV player: https://thehashir.com/display/{CODE}
  siteBase: '/',                  // where "display_api/uploads/..." media paths start
  classicEditor: '../display_admin/' // the earlier widget-based manager (still works)
};
