class DisplayPrayerSlot {
  final String? azan;
  final String? iqama;
  const DisplayPrayerSlot({this.azan, this.iqama});

  factory DisplayPrayerSlot.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const DisplayPrayerSlot();
    return DisplayPrayerSlot(azan: json['azan'], iqama: json['iqama']);
  }
}

class PrayerTimes {
  final String date;
  final bool available;
  final String? islamicDate;
  final String? day;
  final Map<String, DisplayPrayerSlot> times;

  PrayerTimes({required this.date, required this.available, this.islamicDate, this.day, required this.times});

  factory PrayerTimes.fromJson(Map<String, dynamic> json) {
    final raw = json['prayer_times'] as Map<String, dynamic>?;
    final times = <String, DisplayPrayerSlot>{};
    raw?.forEach((key, value) => times[key] = DisplayPrayerSlot.fromJson(value));
    return PrayerTimes(
      date: json['date'],
      available: json['available'] ?? false,
      islamicDate: json['islamic_date'],
      day: json['day'],
      times: times,
    );
  }

  DisplayPrayerSlot? operator [](String key) => times[key];

  /// Returns the key of the next upcoming prayer relative to `now`, comparing
  /// each azan time (HH:mm) against the current local time. Falls back to
  /// 'fajr' (tomorrow) once every prayer today has passed.
  String? nextPrayerKey(DateTime now, List<String> order) {
    final nowMinutes = now.hour * 60 + now.minute;
    for (final key in order) {
      final azan = times[key]?.azan;
      if (azan == null || azan.isEmpty) continue;
      final parts = azan.split(':');
      if (parts.length < 2) continue;
      final h = int.tryParse(parts[0]) ?? 0;
      final m = int.tryParse(parts[1]) ?? 0;
      if (h * 60 + m > nowMinutes) return key;
    }
    return order.isNotEmpty ? order.first : null;
  }
}

class JummahSlot {
  final int id;
  final String azanTime;
  final String iqamaTime;
  final String? place;
  final String? imamName;

  JummahSlot({required this.id, required this.azanTime, required this.iqamaTime, this.place, this.imamName});

  factory JummahSlot.fromJson(Map<String, dynamic> json) => JummahSlot(
        id: json['id'],
        azanTime: json['azan_time'] ?? '',
        iqamaTime: json['iqama_time'] ?? '',
        place: json['place'],
        imamName: json['imam_name'],
      );
}
