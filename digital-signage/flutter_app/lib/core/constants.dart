/// App configuration. Plain constants, not a `.env` file — a `.env` asset
/// declared in pubspec.yaml but missing on disk fails the Flutter build
/// outright ("No file or variants found for asset"), and dotfiles routinely
/// go missing across zip/git/IDE round-trips (most .gitignore templates
/// exclude `.env` by convention). A single URL isn't worth that fragility;
/// edit the values below directly instead.
class AppConfig {
  AppConfig._();

  static const apiBaseUrl = 'https://www.thehashir.com/thehashirapi/api';
  static const siteBaseUrl = 'https://www.thehashir.com';

  /// A stored image path/URL from the API into something Image.network can
  /// load directly — the API already returns absolute URLs (helpers/db.php
  /// hashir_image_url()), so this only has to handle the case where a field
  /// is null/empty (returns '' so callers can check isEmpty and show a
  /// placeholder instead of asking CachedNetworkImage to load nothing).
  static String resolveImageUrl(String? url) {
    if (url == null || url.isEmpty) return '';
    if (url.startsWith('http://') || url.startsWith('https://')) return url;
    final cleaned = url.startsWith('/') ? url.substring(1) : url;
    return '$siteBaseUrl/$cleaned';
  }
}

class StorageKeys {
  StorageKeys._();
  static const authToken = 'hashir_auth_token';
  static const user = 'hashir_user';
  static const lastLocation = 'hashir_last_location';
  static const hasPromptedLocation = 'hashir_has_prompted_location';
}
