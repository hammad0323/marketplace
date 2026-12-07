import 'package:flutter/foundation.dart';
import '../core/app_services.dart';
import '../core/local_cache.dart';

/// A lightweight reference to a followed mosque, persisted locally so the
/// home screen can personalize without an extra API call on every launch.
class MyMosqueRef {
  final int venueId;
  final String name;
  final String? profileImage;
  final String? coverImage;

  const MyMosqueRef({required this.venueId, required this.name, this.profileImage, this.coverImage});

  Map<String, dynamic> toJson() => {'venue_id': venueId, 'name': name, 'profile_image': profileImage, 'cover_image': coverImage};

  factory MyMosqueRef.fromJson(Map<String, dynamic> json) => MyMosqueRef(
        venueId: json['venue_id'],
        name: json['name'] ?? '',
        profileImage: json['profile_image'],
        coverImage: json['cover_image'],
      );
}

/// The mosques the user follows, plus which ONE of them is the "default" —
/// the single mosque whose prayer/Jummah/programs/services/events the home
/// screen personalizes around. Following used to be capped at one mosque
/// at a time; the user can now follow as many as they like, but exactly one
/// (or none) is ever the default shown on the home page.
class MyMosqueProvider extends ChangeNotifier {
  final AppServices services;
  MyMosqueProvider(this.services);

  static const _followedKey = 'hashir_followed_mosques';
  static const _defaultKey = 'hashir_default_mosque_id';

  List<MyMosqueRef> followed = [];
  int? defaultVenueId;

  /// The mosque the home screen personalizes around, or null if either
  /// nothing is followed yet or the user explicitly has no default set.
  MyMosqueRef? get defaultMosque {
    if (defaultVenueId == null) return null;
    for (final m in followed) {
      if (m.venueId == defaultVenueId) return m;
    }
    return null;
  }

  bool isFollowing(int venueId) => followed.any((m) => m.venueId == venueId);
  bool isDefault(int venueId) => defaultVenueId == venueId;

  Future<void> restore() async {
    final savedList = await LocalCache.instance.getJson(_followedKey);
    if (savedList is List) {
      followed = savedList.map((e) => MyMosqueRef.fromJson(Map<String, dynamic>.from(e))).toList();
    }
    final savedDefault = await LocalCache.instance.getJson(_defaultKey);
    if (savedDefault is int) defaultVenueId = savedDefault;
    notifyListeners();
  }

  Future<void> _persist() async {
    await LocalCache.instance.setJson(_followedKey, followed.map((m) => m.toJson()).toList());
    if (defaultVenueId != null) {
      await LocalCache.instance.setJson(_defaultKey, defaultVenueId);
    } else {
      await LocalCache.instance.remove(_defaultKey);
    }
  }

  /// Adds [venueId] to the followed list if it isn't already there. The
  /// very first mosque ever followed automatically becomes the default —
  /// after that, following another mosque just adds it to the list without
  /// changing which one is the default (use [setDefault] for that).
  Future<void> follow({required int venueId, required String name, String? profileImage, String? coverImage}) async {
    if (isFollowing(venueId)) return;
    followed = [...followed, MyMosqueRef(venueId: venueId, name: name, profileImage: profileImage, coverImage: coverImage)];
    defaultVenueId ??= venueId;
    await _persist();
    notifyListeners();

    try {
      await services.mosques.follow(venueId);
    } catch (_) {
      // Best-effort server-side follower count bump — the local follow
      // already happened and is the source of truth for this app.
    }
  }

  /// Removes [venueId] from the followed list. If it was the default, the
  /// next remaining followed mosque (if any) is promoted to default so the
  /// home screen doesn't go blank just because the default was dropped.
  Future<void> unfollow(int venueId) async {
    if (!isFollowing(venueId)) return;
    followed = followed.where((m) => m.venueId != venueId).toList();
    if (defaultVenueId == venueId) {
      defaultVenueId = followed.isNotEmpty ? followed.first.venueId : null;
    }
    await _persist();
    notifyListeners();

    try {
      await services.mosques.unfollow(venueId);
    } catch (_) {
      // Best-effort — see follow() above.
    }
  }

  /// Marks an already-followed mosque as the default. No-ops if [venueId]
  /// isn't currently followed.
  Future<void> setDefault(int venueId) async {
    if (!isFollowing(venueId) || defaultVenueId == venueId) return;
    defaultVenueId = venueId;
    await _persist();
    notifyListeners();
  }
}
