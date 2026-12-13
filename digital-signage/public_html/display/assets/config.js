/* Player settings. Edit if display_api lives somewhere other than /display_api. */
window.SIGNAGE_CONFIG = {
  apiBase: '/display_api',
  // Fallback sync interval if the screen has none (seconds).
  syncSeconds: 60,
  // Reload the page once a day at this local hour (keeps long-running TV browsers healthy). null to disable.
  dailyReloadHour: 3
};
