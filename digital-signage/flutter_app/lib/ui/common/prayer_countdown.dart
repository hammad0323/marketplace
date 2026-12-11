import 'dart:async';
import 'package:flutter/material.dart';
import '../../models/prayer.dart';

/// Ticks every second, recomputing the remaining Duration until the given
/// PrayerDay's next fard prayer's Iqama (device clock, via
/// PrayerDay.nextPrayerIqamaAt()). Mixed into any State that shows a live
/// prayer countdown — the home screen banner and every Prayers-tab design —
/// so the ticking logic lives in exactly one place instead of being
/// duplicated per screen/design.
mixin PrayerCountdownMixin<T extends StatefulWidget> on State<T> {
  Timer? _prayerTicker;
  Duration? prayerCountdownRemaining;

  /// (Re)starts the countdown against [day]. Safe to call again whenever
  /// fresh prayer data loads — cancels any previous ticker first.
  void startPrayerCountdown(PrayerDay? day) {
    _prayerTicker?.cancel();
    _updatePrayerCountdown(day);
    _prayerTicker = Timer.periodic(const Duration(seconds: 1), (_) => _updatePrayerCountdown(day));
  }

  void _updatePrayerCountdown(PrayerDay? day) {
    final at = day?.nextPrayerIqamaAt();
    final next = at == null ? null : at.difference(DateTime.now());
    if (!mounted) return;
    setState(() => prayerCountdownRemaining = (next == null || next.isNegative) ? null : next);
  }

  void stopPrayerCountdown() {
    _prayerTicker?.cancel();
    _prayerTicker = null;
  }

  @override
  void dispose() {
    _prayerTicker?.cancel();
    super.dispose();
  }
}

/// `H:MM:SS` once there's at least an hour left, `MM:SS` otherwise.
String formatCountdown(Duration d) {
  final h = d.inHours;
  final m = d.inMinutes % 60;
  final s = d.inSeconds % 60;
  String two(int v) => v.toString().padLeft(2, '0');
  return h > 0 ? '$h:${two(m)}:${two(s)}' : '${two(m)}:${two(s)}';
}

/// Plain-language countdown — "2 hr 53 min", "53 min", or "45 sec" — for
/// designs that read like a sentence ("2 hr 53 min till Asr Iqamah") rather
/// than a ticking digital clock.
String formatCountdownWords(Duration d) {
  final h = d.inHours;
  final m = d.inMinutes % 60;
  final s = d.inSeconds % 60;
  if (h > 0) return '$h hr ${m.toString().padLeft(2, '0')} min';
  if (m > 0) return '$m min';
  return '$s sec';
}

/// One icon per prayer key, shared by every design so they all agree on
/// what Fajr/Sunrise/etc. look like.
IconData prayerIconFor(String key) {
  switch (key) {
    case 'fajr':
      return Icons.nights_stay_outlined;
    case 'sunrise':
      return Icons.wb_twilight;
    case 'dhuhr':
      return Icons.wb_sunny_outlined;
    case 'asr':
      return Icons.brightness_5_outlined;
    case 'sunset':
      return Icons.brightness_4_outlined;
    case 'maghrib':
      return Icons.wb_twilight;
    case 'isha':
      return Icons.nightlight_round;
    default:
      return Icons.access_time;
  }
}
