import 'package:intl/intl.dart';
import '../core/api_client.dart';
import '../core/constants.dart';
import 'package:hashir_app/core/local_cache.dart';
import '../models/prayer_models.dart';
import '../models/venue_bundle.dart';

/// Live prayer/jummah data (spec §15.7/§15.8, §31 — never baked into a
/// screen's saved configuration). Falls back to the last-known cache when
/// offline so the display never goes blank.
class PrayerService {
  final DisplayApiClient api;
  PrayerService(this.api);

  Future<PrayerTimes> today({DateTime? date}) async {
    final dateStr = DateFormat('yyyy-MM-dd').format(date ?? DateTime.now());
    try {
      final data = await api.get('prayer_times.php', query: {'date': dateStr});
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedPrayerTimes(dateStr), data);
      return PrayerTimes.fromJson(data);
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedPrayerTimes(dateStr));
      if (cached != null) return PrayerTimes.fromJson(Map<String, dynamic>.from(cached));
      rethrow;
    }
  }

  Future<List<JummahSlot>> jummah() async {
    try {
      final data = await api.get('jummah.php');
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedJummah, data['jummah']);
      return (data['jummah'] as List).map((r) => JummahSlot.fromJson(r)).toList();
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedJummah);
      if (cached != null) return (cached as List).map((r) => JummahSlot.fromJson(Map<String, dynamic>.from(r))).toList();
      rethrow;
    }
  }

  /// Profile, prayer times for the next few days, Jummah, announcements,
  /// events, programs and services in one request (venue_data.php). Cached
  /// so mosque widgets keep showing data offline.
  Future<VenueBundle> bundle({int days = 3}) async {
    const key = 'cache_venue_bundle';
    try {
      final data = await api.get('venue_data.php', query: {'days': days});
      await LocalCache.instance.setJson(key, data);
      return VenueBundle.fromJson(data);
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(key);
      if (cached != null) return VenueBundle.fromJson(Map<String, dynamic>.from(cached));
      rethrow;
    }
  }
}
