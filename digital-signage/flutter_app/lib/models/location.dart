class Country {
  final int id;
  final String name;
  final int mosqueCount;
  Country({required this.id, required this.name, required this.mosqueCount});
  factory Country.fromJson(Map<String, dynamic> json) => Country(id: json['country_id'], name: json['name'] ?? '', mosqueCount: json['mosque_count'] ?? 0);
}

class StateProvince {
  final int id;
  final String name;
  final int mosqueCount;
  StateProvince({required this.id, required this.name, required this.mosqueCount});
  factory StateProvince.fromJson(Map<String, dynamic> json) => StateProvince(id: json['state_id'], name: json['name'] ?? '', mosqueCount: json['mosque_count'] ?? 0);
}

class City {
  final int id;
  final String name;
  final int mosqueCount;
  City({required this.id, required this.name, required this.mosqueCount});
  factory City.fromJson(Map<String, dynamic> json) => City(id: json['city_id'], name: json['name'] ?? '', mosqueCount: json['mosque_count'] ?? 0);
}

/// The user's resolved location — either from GPS reverse-geocoding or the
/// manual country/state/city picker (master prompt §6). `cityId` is what the
/// API actually filters on; `label` is just for display ("Mississauga, ON").
class ResolvedLocation {
  final int? cityId;
  final int? stateId;
  final int? countryId;
  final String label;

  ResolvedLocation({this.cityId, this.stateId, this.countryId, required this.label});

  Map<String, dynamic> toJson() => {'city_id': cityId, 'state_id': stateId, 'country_id': countryId, 'label': label};

  factory ResolvedLocation.fromJson(Map<String, dynamic> json) =>
      ResolvedLocation(cityId: json['city_id'], stateId: json['state_id'], countryId: json['country_id'], label: json['label'] ?? '');
}
