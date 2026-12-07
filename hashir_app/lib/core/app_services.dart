import 'api_client.dart';
import 'constants.dart';
import '../services/auth_service.dart';
import '../services/category_service.dart';
import '../services/device_location_service.dart';
import '../services/listing_service.dart';
import '../services/location_service.dart';
import '../services/lookup_service.dart';
import '../services/mosque_service.dart';
import '../services/notification_service.dart';
import '../services/push_service.dart';
import '../services/search_service.dart';

/// One place holding every service — injected once at the app root via
/// Provider, so any screen can do `context.read<AppServices>().mosques...`.
class AppServices {
  final ApiClient api;
  late final AuthService auth;
  late final MosqueService mosques;
  late final LocationService locations;
  late final CategoryService categories;
  late final ListingService listings;
  late final LookupService lookups;
  late final SearchService search;
  late final NotificationService notifications;
  late final PushService push;
  final DeviceLocationService deviceLocation = DeviceLocationService();

  AppServices() : api = ApiClient(baseUrl: AppConfig.apiBaseUrl) {
    auth = AuthService(api);
    mosques = MosqueService(api);
    locations = LocationService(api);
    categories = CategoryService(api);
    listings = ListingService(api);
    lookups = LookupService(api);
    search = SearchService(api);
    notifications = NotificationService(api);
    push = PushService(notifications);
  }
}
