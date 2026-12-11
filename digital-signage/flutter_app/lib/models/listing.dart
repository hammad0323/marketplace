/// th_grand_category IDs, confirmed against the real data (see
/// helpers/listing.php's HASHIR_GRAND_CATEGORY_IDS on the API side — kept
/// in sync with that, not a guess). Used by the filter sheet to fetch the
/// right category dropdown (e.g. "Programs" categories) for the type
/// currently being browsed.
const kGrandCategoryIds = {'event': 1, 'program': 2, 'service': 3, 'halaqah': 4};

/// True when a stored date/time string is a real value rather than the
/// legacy "0000-00-00"/"00:00:00" sentinel some th_details rows (mainly
/// Programs/Services, which never had a real date set) are left with.
bool listingDateIsSet(String? value) {
  if (value == null) return false;
  final v = value.trim();
  if (v.isEmpty) return false;
  if (RegExp(r'^0{4}-0{2}-0{2}').hasMatch(v)) return false;
  if (RegExp(r'^0{1,2}:0{2}(:0{2})?$').hasMatch(v)) return false;
  return true;
}

/// Mirrors thehashirapi's hashir_listing_card()/hashir_listing_detail() JSON
/// (helpers/listing.php) — one class covers Programs, Services AND Events,
/// since th_details backs all three (see database/DB_MAPPING.md).
class ListingMosqueRef {
  final int venueId;
  final String name;
  ListingMosqueRef({required this.venueId, required this.name});
  factory ListingMosqueRef.fromJson(Map<String, dynamic> json) => ListingMosqueRef(venueId: json['venue_id'], name: json['name'] ?? '');
}

class Listing {
  final int id;
  final String title;
  final String? image;
  final String? category;
  final int? categoryId;
  final String? grandCategory;
  final ListingMosqueRef? mosque;
  final String? startDate;
  final String? endDate;
  final String? detailTime;
  final String? detailDay;
  final String? location;
  final String? city;

  // Detail-only
  final String? description;
  final String? url;
  final String? image2;
  final List<Listing> related;

  Listing({
    required this.id,
    required this.title,
    this.image,
    this.category,
    this.categoryId,
    this.grandCategory,
    this.mosque,
    this.startDate,
    this.endDate,
    this.detailTime,
    this.detailDay,
    this.location,
    this.city,
    this.description,
    this.url,
    this.image2,
    this.related = const [],
  });

  factory Listing.fromJson(Map<String, dynamic> json) => Listing(
        id: json['id'],
        title: json['title'] ?? '',
        image: json['image'],
        category: json['category'],
        categoryId: json['category_id'],
        grandCategory: json['grand_category'],
        mosque: json['mosque'] != null ? ListingMosqueRef.fromJson(Map<String, dynamic>.from(json['mosque'])) : null,
        startDate: json['start_date'],
        endDate: json['end_date'],
        detailTime: json['detail_time'],
        detailDay: json['detail_day'],
        location: json['location'],
        city: json['city'],
        description: json['description'],
        url: json['url'],
        image2: json['image_2'],
        related: ((json['related'] as List?) ?? []).map((r) => Listing.fromJson(Map<String, dynamic>.from(r))).toList(),
      );

  /// [startDate]/[detailTime] with the "0000-00-00"/"00:00:00" sentinel
  /// hidden — display code should use these instead of the raw fields.
  String? get displayStartDate => listingDateIsSet(startDate) ? startDate : null;
  String? get displayDetailTime => listingDateIsSet(detailTime) ? detailTime : null;
}

class GrandCategory {
  final int id;
  final String name;
  final String? description;
  final int categoryCount;

  GrandCategory({required this.id, required this.name, this.description, required this.categoryCount});

  factory GrandCategory.fromJson(Map<String, dynamic> json) =>
      GrandCategory(id: json['grand_category_id'], name: json['name'] ?? '', description: json['description'], categoryCount: json['category_count'] ?? 0);
}

class ListingCategory {
  final int id;
  final String name;
  final String? description;
  final String? image;
  final int listingCount;

  ListingCategory({required this.id, required this.name, this.description, this.image, required this.listingCount});

  factory ListingCategory.fromJson(Map<String, dynamic> json) =>
      ListingCategory(id: json['category_id'], name: json['name'] ?? '', description: json['description'], image: json['image'], listingCount: json['listing_count'] ?? 0);
}
