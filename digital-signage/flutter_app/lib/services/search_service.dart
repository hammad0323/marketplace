import '../core/api_client.dart';
import '../models/listing.dart';
import '../models/mosque.dart';

class SearchResults {
  final List<Mosque> mosques;
  final List<Listing> listings;
  final List<Map<String, dynamic>> categories;
  final List<Map<String, dynamic>> cities;

  SearchResults({required this.mosques, required this.listings, required this.categories, required this.cities});

  bool get isEmpty => mosques.isEmpty && listings.isEmpty && categories.isEmpty && cities.isEmpty;
}

class SearchService {
  final ApiClient api;
  SearchService(this.api);

  Future<SearchResults> search(String q) async {
    final data = await api.get('search/index.php', query: {'q': q});
    return SearchResults(
      mosques: ((data['mosques'] as List?) ?? []).map((m) => Mosque.fromJson(Map<String, dynamic>.from(m))).toList(),
      listings: ((data['listings'] as List?) ?? []).map((l) => Listing.fromJson(Map<String, dynamic>.from(l))).toList(),
      categories: ((data['categories'] as List?) ?? []).map((c) => Map<String, dynamic>.from(c)).toList(),
      cities: ((data['cities'] as List?) ?? []).map((c) => Map<String, dynamic>.from(c)).toList(),
    );
  }
}
