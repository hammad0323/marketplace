import '../core/api_client.dart';
import '../models/location.dart';

class LocationService {
  final ApiClient api;
  LocationService(this.api);

  Future<List<Country>> countries() => api.getList('locations/countries.php', Country.fromJson);
  Future<List<StateProvince>> states(int countryId) => api.getList('locations/states.php', StateProvince.fromJson, query: {'country_id': countryId});
  Future<List<City>> cities(int stateId) => api.getList('locations/cities.php', City.fromJson, query: {'state_id': stateId});
}
