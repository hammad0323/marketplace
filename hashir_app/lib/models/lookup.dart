/// Programs demographic filters — mirrors GET /lookups/genders.php and
/// /lookups/age_groups.php (th_gender / th_age_group).
class Gender {
  final int id;
  final String name;
  Gender({required this.id, required this.name});
  factory Gender.fromJson(Map<String, dynamic> json) => Gender(id: json['gender_id'], name: json['name'] ?? '');
}

class AgeGroup {
  final int id;
  final String name;
  AgeGroup({required this.id, required this.name});
  factory AgeGroup.fromJson(Map<String, dynamic> json) => AgeGroup(id: json['age_group_id'], name: json['name'] ?? '');
}
