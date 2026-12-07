class VenueSession {
  final int venueId;
  final String venueTitle;
  final String? profileImage;
  final int? cityId;

  VenueSession({required this.venueId, required this.venueTitle, this.profileImage, this.cityId});

  factory VenueSession.fromJson(Map<String, dynamic> json) => VenueSession(
        venueId: json['venue_id'],
        venueTitle: json['venue_title'] ?? '',
        profileImage: json['profile_image'],
        cityId: json['city_id'],
      );
}

/// Mirrors profile.php's `read_only` block (spec §6 — nothing here is
/// editable from the app; see README "Product decisions").
class VenueProfile {
  final int venueId;
  final String? venueTitle;
  final String? venueAka;
  final String? streetAddress;
  final String? city;
  final String? state;
  final String? country;
  final String? postalCode;
  final String? phoneNumber;
  final String? emailAddress;
  final String? websiteLink;
  final String? profileImage;
  final String? aboutDetails;

  VenueProfile({
    required this.venueId,
    this.venueTitle,
    this.venueAka,
    this.streetAddress,
    this.city,
    this.state,
    this.country,
    this.postalCode,
    this.phoneNumber,
    this.emailAddress,
    this.websiteLink,
    this.profileImage,
    this.aboutDetails,
  });

  factory VenueProfile.fromJson(Map<String, dynamic> json) {
    final ro = json['read_only'] as Map<String, dynamic>;
    return VenueProfile(
      venueId: ro['venue_id'],
      venueTitle: ro['venue_title'],
      venueAka: ro['venue_aka'],
      streetAddress: ro['street_address'],
      city: ro['city'],
      state: ro['state'],
      country: ro['country'],
      postalCode: ro['postal_code'],
      phoneNumber: ro['phone_number'],
      emailAddress: ro['email_address'],
      websiteLink: ro['website_link'],
      profileImage: ro['profile_image'],
      aboutDetails: ro['about_details'],
    );
  }
}

class DashboardStats {
  final String venueTitle;
  final String? profileImage;
  final int total;
  final int active;
  final int draft;
  final int limit;
  final bool unlimited;

  DashboardStats({
    required this.venueTitle,
    this.profileImage,
    required this.total,
    required this.active,
    required this.draft,
    required this.limit,
    required this.unlimited,
  });

  factory DashboardStats.fromJson(Map<String, dynamic> json) {
    final screens = json['screens'] as Map<String, dynamic>;
    return DashboardStats(
      venueTitle: json['venue_title'] ?? '',
      profileImage: json['profile_image'],
      total: screens['total'] ?? 0,
      active: screens['active'] ?? 0,
      draft: screens['draft'] ?? 0,
      limit: screens['limit'] ?? 5,
      unlimited: screens['unlimited'] ?? false,
    );
  }

  bool get atLimit => !unlimited && total >= limit;
}

class MediaItem {
  final int id;
  final String fileType; // image | video
  final String url;
  final String? fileName;
  final int? width;
  final int? height;

  MediaItem({required this.id, required this.fileType, required this.url, this.fileName, this.width, this.height});

  factory MediaItem.fromJson(Map<String, dynamic> json) => MediaItem(
        id: json['id'],
        fileType: json['file_type'],
        url: json['url'] ?? json['file_path'],
        fileName: json['file_name'],
        width: json['width'],
        height: json['height'],
      );
}
