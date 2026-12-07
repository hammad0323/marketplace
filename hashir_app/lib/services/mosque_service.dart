import '../core/api_client.dart';
import '../models/listing.dart';
import '../models/mosque.dart';
import '../models/prayer.dart';

class MosqueService {
  final ApiClient api;
  MosqueService(this.api);

  Future<ApiPage<Mosque>> list({String? q, int? countryId, int? stateId, int? cityId, int? preferCityId, String sort = 'alphabetical', int page = 1}) {
    return api.getPage('mosques/list.php', Mosque.fromJson, query: {
      'q': q, 'country_id': countryId, 'state_id': stateId, 'city_id': cityId, 'prefer_city_id': preferCityId, 'sort': sort, 'page': page,
    });
  }

  Future<({List<Mosque> mosques, String? matchLevel})> nearby({int? cityId, String? cityName, int? stateId, int? countryId, int limit = 10}) async {
    final data = await api.get('mosques/nearby.php', query: {
      'city_id': cityId, 'city_name': cityName, 'state_id': stateId, 'country_id': countryId, 'limit': limit,
    });
    final mosques = ((data['mosques'] as List?) ?? []).map((m) => Mosque.fromJson(Map<String, dynamic>.from(m))).toList();
    return (mosques: mosques, matchLevel: data['match_level'] as String?);
  }

  Future<Mosque> detail(int venueId) async {
    final data = await api.get('mosques/detail.php', query: {'id': venueId});
    return Mosque.fromJson(data);
  }

  Future<List<MosquePerson>> people(int venueId) async {
    final data = await api.get('mosques/detail.php', query: {'id': venueId});
    return ((data['people'] as List?) ?? []).map((p) => MosquePerson.fromJson(Map<String, dynamic>.from(p))).toList();
  }

  Future<PrayerDay> prayers(int venueId, {String? date}) async {
    final data = await api.get('mosques/prayers.php', query: {'id': venueId, 'date': date});
    return PrayerDay.fromJson(data);
  }

  /// First mosque nearby (city, then state, then country) that actually has
  /// real prayer times published today — used on the home screen so a
  /// nearest mosque with no prayer_timings rows doesn't just hide the section.
  Future<PrayerDay> prayersNearby({int? cityId, int? stateId, int? countryId, String? date}) async {
    final data = await api.get('mosques/prayers_nearby.php', query: {
      'city_id': cityId, 'state_id': stateId, 'country_id': countryId, 'date': date,
    });
    return PrayerDay.fromJson(data);
  }

  Future<List<JummahSession>> jummah(int venueId) async {
    final data = await api.get('mosques/jummah.php', query: {'id': venueId});
    return ((data['sessions'] as List?) ?? []).map((s) => JummahSession.fromJson(Map<String, dynamic>.from(s))).toList();
  }

  Future<ApiPage<Listing>> programs(int venueId, {int page = 1}) => api.getPage('mosques/programs.php', Listing.fromJson, query: {'id': venueId, 'page': page});
  Future<ApiPage<Listing>> services(int venueId, {int page = 1}) => api.getPage('mosques/services.php', Listing.fromJson, query: {'id': venueId, 'page': page});
  Future<ApiPage<Listing>> events(int venueId, {int page = 1}) => api.getPage('mosques/events.php', Listing.fromJson, query: {'id': venueId, 'page': page});

  Future<ApiPage<Map<String, dynamic>>> announcements(int venueId, {int page = 1}) =>
      api.getPage('mosques/announcements.php', (j) => j, query: {'id': venueId, 'page': page});

  Future<({int followersCount, bool isFollowing})> follow(int venueId) async {
    final data = await api.post('mosques/follow.php', query: {'id': venueId});
    return (followersCount: data['followers_count'] as int, isFollowing: data['is_following'] as bool);
  }

  Future<ApiPage<Mosque>> followed({int page = 1}) => api.getPage('mosques/followed.php', Mosque.fromJson, query: {'page': page});

  Future<({int followersCount, bool isFollowing})> unfollow(int venueId) async {
    final data = await api.delete('mosques/follow.php', query: {'id': venueId});
    return (followersCount: data['followers_count'] as int, isFollowing: data['is_following'] as bool);
  }
}
