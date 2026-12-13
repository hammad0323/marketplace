/// Central place for anything environment-specific. Plain constants, not a
/// `.env` file — same reasoning as the consumer app's own AppConfig: a
/// `.env` asset declared in pubspec.yaml but missing on disk fails the
/// Flutter build outright, and dotfiles routinely go missing across zip/git/
/// IDE round-trips. Edit the values below directly instead.
class DisplayAppConfig {
  DisplayAppConfig._();

  /// Where the display_api/, signage/ and display/ folders were uploaded
  /// (inside public_html/thehashirapi/). Change only this line if you move them.
  static const _folderUrl = 'https://www.thehashir.com/thehashirapi';

  static const apiBaseUrl = '$_folderUrl/display_api';

  static const mediaBaseUrl = 'https://www.thehashir.com';

  /// The web Display Management app (template gallery + visual editor).
  /// The mobile app opens the same editor in an embedded browser, so a
  /// design looks and edits exactly the same on the web and on the phone.
  static const signageWebUrl = '$_folderUrl/signage/';

  /// Public TV player: {playerBaseUrl}{SCREEN_CODE}.
  static const playerBaseUrl = '$_folderUrl/display/';

  /// Resolves a relative media path (as returned by the API, e.g.
  /// "display_api/uploads/display/12/abc.jpg" — the API computes this prefix
  /// from where it's actually deployed, see display_deployed_url_path() in
  /// the PHP lib/db.php) into an absolute URL for Image.network /
  /// CachedNetworkImage / VideoPlayerController.
  static String resolveMediaUrl(String? path) {
    if (path == null || path.isEmpty) return '';
    if (path.startsWith('http://') || path.startsWith('https://')) return path;
    return '$mediaBaseUrl/${path.startsWith('/') ? path.substring(1) : path}';
  }

  /// `th_venue.profile_image`/`back_image` (the EXISTING Hashir directory
  /// data, e.g. "jame-masjid.png") store a bare filename with no folder —
  /// unlike this project's own uploads, which already carry their full path.
  /// Those live on the server at /images/venue-images/, so they need this
  /// separate resolver rather than resolveMediaUrl's site-root join.
  static String resolveVenueImageUrl(String? filename) {
    if (filename == null || filename.isEmpty) return '';
    if (filename.startsWith('http://') || filename.startsWith('https://')) return filename;
    // Defensive: if a value already includes a path (e.g. it was already
    // "images/venue-images/x.png", or a future admin change starts storing
    // a fuller path), don't double up the folder prefix.
    final cleaned = filename.startsWith('/') ? filename.substring(1) : filename;
    if (cleaned.startsWith('images/venue-images/')) return '$mediaBaseUrl/$cleaned';
    return '$mediaBaseUrl/images/venue-images/$cleaned';
  }
}

class DisplayStorageKeys {
  DisplayStorageKeys._();

  static const authToken = 'auth_token';
  static const venueId = 'venue_id';
  static const venueTitle = 'venue_title';
  static const venueLogo = 'venue_logo';

  /// Cached JSON blobs, keyed per-entity, used for offline fallback (spec §32).
  static String cachedScreen(int screenId) => 'cache_screen_$screenId';
  static const cachedScreensList = 'cache_screens_list';
  static const cachedTemplates = 'cache_templates';
  static const cachedGrids = 'cache_grids';
  static const cachedWidgets = 'cache_widgets';
  static const cachedWidgetDesigns = 'cache_widget_designs';
  static String cachedPrayerTimes(String date) => 'cache_prayer_$date';
  static const cachedJummah = 'cache_jummah';
  static const cachedProfile = 'cache_profile';
}
