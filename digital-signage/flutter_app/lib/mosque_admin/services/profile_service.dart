import '../core/api_client.dart';
import '../core/constants.dart';
import 'package:hashir_app/core/local_cache.dart';
import '../models/venue_models.dart';

class ProfileService {
  final DisplayApiClient api;
  ProfileService(this.api);

  Future<VenueProfile> get() async {
    try {
      final data = await api.get('profile.php');
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedProfile, data);
      return VenueProfile.fromJson(data);
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedProfile);
      if (cached != null) return VenueProfile.fromJson(Map<String, dynamic>.from(cached));
      rethrow;
    }
  }
}
