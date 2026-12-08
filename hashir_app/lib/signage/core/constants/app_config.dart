/// Build-time configuration. Override with --dart-define, e.g.
///   flutter run --dart-define=API_BASE_URL=https://signage.example.com
class AppConfig {
  AppConfig._();

  /// Base URL of the signage server: The Hashir website's /signage folder (the folder that contains /api).
  /// While the new Hashir website runs at /beta this is …/beta/signage; once it is live in the web root,
  /// build with --dart-define=API_BASE_URL=https://www.thehashir.com/signage
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://www.thehashir.com/beta/signage',
  );

  static const String appName = String.fromEnvironment(
    'APP_NAME',
    defaultValue: 'The Hashir Screens',
  );
  static const String playerVersion = '1.0.0';
  static const Duration connectTimeout = Duration(seconds: 15);
  static const Duration receiveTimeout = Duration(seconds: 60);
  static const Duration autosaveDelay = Duration(seconds: 4);
}
