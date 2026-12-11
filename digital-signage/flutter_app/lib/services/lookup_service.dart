import '../core/api_client.dart';
import '../models/lookup.dart';

/// Small standalone dropdown data for filters — separate from
/// CategoryService since these aren't part of the Programs/Services/Events
/// taxonomy, just demographic tags on th_details rows.
class LookupService {
  final ApiClient api;
  LookupService(this.api);

  Future<List<Gender>> genders() => api.getList('lookups/genders.php', Gender.fromJson);
  Future<List<AgeGroup>> ageGroups() => api.getList('lookups/age_groups.php', AgeGroup.fromJson);
}
