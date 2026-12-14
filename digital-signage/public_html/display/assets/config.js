/* Player settings. The API is found automatically next to this folder
 * (".../display/" -> ".../display_api"), so nothing needs editing. */
window.SIGNAGE_CONFIG = {
  apiBase: location.pathname.replace(/\/display(\/.*)?$/, '') + '/display_api',
  // Fallback sync interval if the screen has none (seconds).
  syncSeconds: 60,
  // Reload the page once a day at this local hour (keeps long-running TV browsers healthy). null to disable.
  dailyReloadHour: 3
};

window.SIGNAGE_VERSION = '2026.12.14';
