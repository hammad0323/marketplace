import '../core/api_client.dart';
import '../models/listing.dart';

class ListingService {
  final ApiClient api;
  ListingService(this.api);

  Future<ApiPage<Listing>> list({
    String? type,
    int? categoryId,
    int? grandCategoryId,
    int? cityId,
    // Widening tiers above city, mirroring GET /mosques/nearby's own
    // city -> state -> country hierarchy — requires the matching backend
    // patch to api/details/list.php (see helpers/listing.php's
    // HASHIR_LISTING_JOIN) to actually filter on these; harmless no-ops
    // server-side until that's applied.
    int? stateId,
    int? countryId,
    int? preferCityId,
    int? venueId,
    String? q,
    int? genderId,
    int? ageGroupId,
    String? day,
    String? date,
    String? dateFrom,
    String? dateTo,
    int page = 1,
  }) {
    return api.getPage('details/list.php', Listing.fromJson, query: {
      'type': type, 'category_id': categoryId, 'grand_category_id': grandCategoryId,
      'city_id': cityId, 'state_id': stateId, 'country_id': countryId,
      'prefer_city_id': preferCityId, 'venue_id': venueId, 'q': q,
      'gender_id': genderId, 'age_group_id': ageGroupId, 'day': day,
      'date': date, 'date_from': dateFrom, 'date_to': dateTo, 'page': page,
    });
  }

  Future<Listing> detail(int id) async {
    final data = await api.get('details/detail.php', query: {'id': id});
    return Listing.fromJson(data);
  }
}
