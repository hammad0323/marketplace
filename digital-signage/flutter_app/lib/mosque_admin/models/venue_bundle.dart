import 'prayer_models.dart';
import 'venue_models.dart';

/// Everything the mosque widgets show, from venue_data.php (or the player
/// manifest's `venue` block): profile, several days of prayer times, Jummah,
/// announcements, events, programs and services — all read live from The
/// Hashir database, never typed into a screen.
class VenueBundle {
  final VenueProfile? profile;
  final String? logoUrl;
  final List<PrayerTimes> prayerDays;
  final List<JummahSlot> jummah;
  final List<FeedItem> announcements;
  final List<FeedItem> events;
  final List<FeedItem> programs;
  final List<FeedItem> services;

  const VenueBundle({
    this.profile,
    this.logoUrl,
    this.prayerDays = const [],
    this.jummah = const [],
    this.announcements = const [],
    this.events = const [],
    this.programs = const [],
    this.services = const [],
  });

  /// Parses each entry on its own: one malformed row is skipped instead of
  /// losing the whole bundle (and with it every mosque widget).
  static List<T> _safe<T>(dynamic list, T Function(Map<String, dynamic>) parse) {
    final out = <T>[];
    for (final m in (list is List ? list : const []).whereType<Map>()) {
      try {
        out.add(parse(Map<String, dynamic>.from(m)));
      } catch (_) {}
    }
    return out;
  }

  static List<FeedItem> _items(dynamic list) =>
      (list is List ? list : const []).whereType<Map>().map((m) => FeedItem.fromJson(Map<String, dynamic>.from(m))).toList();

  factory VenueBundle.fromJson(Map<String, dynamic> json) {
    final profileJson = json['profile'] is Map ? Map<String, dynamic>.from(json['profile'] as Map) : null;
    return VenueBundle(
      profile: profileJson == null ? null : VenueProfile.fromJson({'read_only': profileJson}),
      logoUrl: profileJson?['profile_image_url']?.toString() ?? profileJson?['profile_image']?.toString(),
      prayerDays: _safe(json['prayer_days'], PrayerTimes.fromJson),
      jummah: _safe(json['jummah'], JummahSlot.fromJson),
      announcements: _items(json['announcements']),
      events: _items(json['events']),
      programs: _items(json['programs']),
      services: _items(json['services']),
    );
  }

  /// Today's prayer times, or the latest day we have (keeps a TV that has
  /// been offline for a while showing sensible times rather than nothing).
  PrayerTimes? prayerFor(DateTime now) {
    if (prayerDays.isEmpty) return null;
    final key = '${now.year.toString().padLeft(4, '0')}-${now.month.toString().padLeft(2, '0')}-${now.day.toString().padLeft(2, '0')}';
    for (final d in prayerDays) {
      if (d.date == key) return d;
    }
    PrayerTimes? latestPast;
    for (final d in prayerDays) {
      if (d.date.compareTo(key) < 0) latestPast = d;
    }
    return latestPast ?? prayerDays.first;
  }

  /// Prayer times for the day after `now` (for "next prayer" after Isha).
  PrayerTimes? prayerAfter(DateTime now) => prayerFor(now.add(const Duration(days: 1)));

  List<FeedItem> feed(String widgetType) {
    switch (widgetType) {
      case 'mosque_announcements':
        return announcements;
      case 'events':
        return events;
      case 'programs':
        return programs;
      case 'services':
        return services;
      default:
        return const [];
    }
  }
}

/// One announcement / event / program / service.
class FeedItem {
  final String title;
  final String? description;
  final String? imageUrl;
  final String? date;
  final String? startDate;
  final String? endDate;
  final String? day;
  final String? time;
  final String? location;
  final String? category;

  const FeedItem({
    required this.title,
    this.description,
    this.imageUrl,
    this.date,
    this.startDate,
    this.endDate,
    this.day,
    this.time,
    this.location,
    this.category,
  });

  static String? _s(dynamic v) => v == null || v.toString().isEmpty ? null : v.toString();

  factory FeedItem.fromJson(Map<String, dynamic> json) => FeedItem(
        title: _s(json['title']) ?? '',
        description: _s(json['description']),
        imageUrl: _s(json['image']),
        date: _s(json['date']),
        startDate: _s(json['start_date']),
        endDate: _s(json['end_date']),
        day: _s(json['day']),
        time: _s(json['time']),
        location: _s(json['location']),
        category: _s(json['category']),
      );
}
