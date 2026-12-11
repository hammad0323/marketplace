import 'api_client.dart';
import 'constants.dart';
import '../services/auth_service.dart';
import '../services/screens_service.dart';
import '../services/catalog_service.dart';
import '../services/media_service.dart';
import '../services/prayer_service.dart';
import '../services/profile_service.dart';
import '../services/designs_service.dart';

/// Simple manual service locator — one DisplayApiClient shared by every service, so
/// setting the auth token in one place (MosqueAuthProvider) affects every request.
class DisplayAppServices {
  late final DisplayApiClient api;
  late final DisplayAuthService auth;
  late final ScreensService screens;
  late final CatalogService catalog;
  late final MediaService media;
  late final PrayerService prayer;
  late final ProfileService profile;
  late final DesignsService designs;

  DisplayAppServices() {
    api = DisplayApiClient(baseUrl: DisplayAppConfig.apiBaseUrl);
    auth = DisplayAuthService(api);
    screens = ScreensService(api);
    catalog = CatalogService(api);
    media = MediaService(api);
    prayer = PrayerService(api);
    profile = ProfileService(api);
    designs = DesignsService(api);
  }
}
