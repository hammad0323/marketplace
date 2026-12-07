/// One row from GET /mosques/prayers.php — mirrors the shape built in
/// helpers-free prayers.php directly (key/label/azan/iqama per prayer).
class PrayerSlot {
  final String key;
  final String label;
  final String azan;
  final String? iqama;

  PrayerSlot({required this.key, required this.label, required this.azan, this.iqama});

  factory PrayerSlot.fromJson(Map<String, dynamic> json) =>
      PrayerSlot(key: json['key'], label: json['label'], azan: json['azan'], iqama: json['iqama']);
}

/// True when a time string is a real, populated prayer time rather than an
/// unset "00:00"/empty placeholder some venues leave in the database.
bool prayerTimeIsSet(String? time) {
  if (time == null) return false;
  final t = time.trim();
  if (t.isEmpty) return false;
  return t != '00:00' && t != '00:00:00' && t != '0:00' && t != '0:0';
}

/// Parses a prayer time stored as either 24-hour ("HH:mm", "HH:mm:ss") or
/// 12-hour with AM/PM ("6:03 AM", "5:15 PM", "05:15:00 PM") — the admin
/// panel saves these as 12-hour AM/PM strings, which the countdown logic
/// used to assume was always 24-hour digits and so silently skipped every
/// single prayer (the real cause of "next prayer never shows"); display
/// formatting only ever *looked* fine because it fell back to the raw
/// string on a failed parse. Returns null if the string isn't recognizable
/// as either format.
({int hour, int minute})? parseTimeOfDay(String raw) {
  final t = raw.trim();
  if (t.isEmpty) return null;
  final ampm = RegExp(r'^(\d{1,2}):(\d{2})(?::\d{2})?\s*([AaPp][Mm])$').firstMatch(t);
  if (ampm != null) {
    var h = int.parse(ampm.group(1)!);
    final m = int.parse(ampm.group(2)!);
    final period = ampm.group(3)!.toUpperCase();
    if (h < 1 || h > 12 || m > 59) return null;
    if (period == 'PM' && h != 12) h += 12;
    if (period == 'AM' && h == 12) h = 0;
    return (hour: h, minute: m);
  }
  final parts = t.split(':');
  if (parts.length < 2) return null;
  final h = int.tryParse(parts[0].trim());
  final m = int.tryParse(parts[1].trim());
  if (h == null || m == null || h > 23 || m > 59) return null;
  return (hour: h, minute: m);
}

/// Formats any recognizable stored time (24-hour or 12-hour AM/PM) as
/// 12-hour with AM/PM for display. Returns the original string unchanged
/// if it isn't a recognizable time (defensive — display should never crash
/// on bad data).
String formatPrayerTime12h(String time) {
  final parsed = parseTimeOfDay(time);
  if (parsed == null) return time;
  final period = parsed.hour >= 12 ? 'PM' : 'AM';
  final h12 = parsed.hour % 12 == 0 ? 12 : parsed.hour % 12;
  return '$h12:${parsed.minute.toString().padLeft(2, '0')} $period';
}

/// A mosque reference attached to a nearby-fallback PrayerDay — the venue
/// whose times are actually being shown (see GET /mosques/prayers_nearby.php).
class PrayerMosqueRef {
  final int venueId;
  final String name;
  final String? profileImage;
  final String? city;
  final String? state;

  PrayerMosqueRef({required this.venueId, required this.name, this.profileImage, this.city, this.state});

  factory PrayerMosqueRef.fromJson(Map<String, dynamic> json) => PrayerMosqueRef(
        venueId: json['venue_id'],
        name: json['name'] ?? '',
        profileImage: json['profile_image'],
        city: json['city'],
        state: json['state'],
      );

  String get locationLine => [city, state].where((e) => e != null && e.isNotEmpty).join(', ');
}

class PrayerDay {
  final String date;
  final String? islamicDate;
  final bool available;
  final List<PrayerSlot> prayers;
  final PrayerMosqueRef? mosque;
  // Only present from GET /mosques/prayers_nearby.php — 'city' means this
  // really is a mosque in the caller's own city; 'state'/'country'/'global'
  // means it had to widen, so the app can say so rather than implying local.
  final String? matchLevel;

  PrayerDay({required this.date, this.islamicDate, required this.available, required this.prayers, this.mosque, this.matchLevel});

  factory PrayerDay.fromJson(Map<String, dynamic> json) => PrayerDay(
        date: json['date'],
        islamicDate: json['islamic_date'],
        available: json['available'] ?? false,
        prayers: ((json['prayers'] as List?) ?? []).map((p) => PrayerSlot.fromJson(Map<String, dynamic>.from(p))).toList(),
        mosque: json['mosque'] is Map ? PrayerMosqueRef.fromJson(Map<String, dynamic>.from(json['mosque'] as Map)) : null,
        matchLevel: json['match_level'],
      );

  /// Only the prayers with a real, populated azan time — hides any slot
  /// left as "00:00" or empty rather than showing a bogus time.
  List<PrayerSlot> get visiblePrayers => prayers.where((p) => prayerTimeIsSet(p.azan)).toList();

  /// Display order for the home screen: the 5 daily (fard) prayers first,
  /// Sunrise/Sunset last — rather than their natural chronological order
  /// (which interleaves Sunrise between Fajr/Dhuhr and Sunset between
  /// Asr/Maghrib), per the user's own request. Any key not in this list
  /// (shouldn't normally happen) is appended at the end, unsorted, rather
  /// than silently dropped.
  static const _displayOrder = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha', 'sunrise', 'sunset'];

  /// Only the 5 fard prayers count as a "next prayer" candidate — Sunrise
  /// and Sunset are informational and have no Iqama, so they're excluded
  /// from both the countdown and the highlighted tile.
  static const _fardKeys = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'];

  List<PrayerSlot> get visiblePrayersForDisplay {
    final list = [...visiblePrayers];
    list.sort((a, b) => _displayOrder.indexOf(a.key).compareTo(_displayOrder.indexOf(b.key)));
    return list;
  }

  /// The next FARD prayer by IQAMA time (falling back to its Azan time if
  /// Iqama isn't set for that slot), compared against the device's own
  /// current time. Used for the home screen's countdown banner and to
  /// highlight that prayer's tile — Sunrise/Sunset never qualify.
  PrayerSlot? nextPrayerByIqama() {
    final at = _nextPrayerDateTime();
    return at?.slot;
  }

  /// The exact DateTime (today) the next fard prayer's Iqama falls at, for
  /// driving a live countdown. Null once every fard prayer's Iqama has
  /// already passed for today.
  DateTime? nextPrayerIqamaAt() => _nextPrayerDateTime()?.time;

  ({PrayerSlot slot, DateTime time})? _nextPrayerDateTime() {
    final now = DateTime.now();
    ({PrayerSlot slot, DateTime time})? best;
    for (final p in visiblePrayers) {
      if (!_fardKeys.contains(p.key)) continue;
      final timeStr = prayerTimeIsSet(p.iqama) ? p.iqama! : p.azan;
      final parsed = parseTimeOfDay(timeStr);
      if (parsed == null) continue;
      final at = DateTime(now.year, now.month, now.day, parsed.hour, parsed.minute);
      if (at.isAfter(now) && (best == null || at.isBefore(best!.time))) {
        best = (slot: p, time: at);
      }
    }
    return best;
  }
}

class JummahSession {
  final int session;
  final String label;
  final String khutbahTime;
  final String iqamaTime;
  final String? place;
  final String? imamName;

  JummahSession({required this.session, required this.label, required this.khutbahTime, required this.iqamaTime, this.place, this.imamName});

  factory JummahSession.fromJson(Map<String, dynamic> json) => JummahSession(
        session: json['session'],
        label: json['label'],
        khutbahTime: json['khutbah_time'],
        iqamaTime: json['iqama_time'],
        place: json['place'],
        imamName: json['imam_name'],
      );
}
