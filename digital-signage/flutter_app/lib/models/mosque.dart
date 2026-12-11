/// Mirrors thehashirapi's hashir_mosque_card()/hashir_mosque_detail() JSON
/// shape (helpers/mosque.php) — one class covers both the card and the full
/// profile since the card fields are a strict subset.
class Mosque {
  final int venueId;
  final String name;
  final String? aka;
  final String? city;
  final String? state;
  final String? country;
  final String? profileImage;
  final String? coverImage;
  final int? followersCount;
  final bool? isFollowing;

  // Detail-only fields (null when constructed from a card response).
  final String? address;
  final String? postalCode;
  final String? phone;
  final String? email;
  final String? website;
  final String? about;
  final Map<String, dynamic>? social;

  Mosque({
    required this.venueId,
    required this.name,
    this.aka,
    this.city,
    this.state,
    this.country,
    this.profileImage,
    this.coverImage,
    this.followersCount,
    this.isFollowing,
    this.address,
    this.postalCode,
    this.phone,
    this.email,
    this.website,
    this.about,
    this.social,
  });

  factory Mosque.fromJson(Map<String, dynamic> json) => Mosque(
        venueId: json['venue_id'],
        name: json['name'] ?? '',
        aka: json['aka'],
        city: json['city'],
        state: json['state'],
        country: json['country'],
        profileImage: json['profile_image'],
        coverImage: json['cover_image'],
        followersCount: json['followers_count'],
        isFollowing: json['is_following'],
        address: json['address'],
        postalCode: json['postal_code'],
        phone: json['phone'],
        email: json['email'],
        website: json['website'],
        about: json['about'],
        // A backend that ever encodes an empty object as a bare JSON array
        // (a common PHP json_encode quirk) would otherwise crash this cast.
        social: json['social'] is Map ? Map<String, dynamic>.from(json['social'] as Map) : null,
      );

  String get locationLine => [city, state].where((e) => e != null && e!.isNotEmpty).join(', ');

  Mosque copyWith({int? followersCount, bool? isFollowing}) => Mosque(
        venueId: venueId,
        name: name,
        aka: aka,
        city: city,
        state: state,
        country: country,
        profileImage: profileImage,
        coverImage: coverImage,
        followersCount: followersCount ?? this.followersCount,
        isFollowing: isFollowing ?? this.isFollowing,
        address: address,
        postalCode: postalCode,
        phone: phone,
        email: email,
        website: website,
        about: about,
        social: social,
      );
}

class MosquePerson {
  final String name;
  final String? designation;
  final String? description;
  final String? image;

  MosquePerson({required this.name, this.designation, this.description, this.image});

  factory MosquePerson.fromJson(Map<String, dynamic> json) =>
      MosquePerson(name: json['name'] ?? '', designation: json['designation'], description: json['description'], image: json['image']);
}
