import 'package:flutter/material.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/prayer.dart';
import '../prayer_countdown.dart';

/// Design 3 — "Dark Hero": a big centered countdown is the whole point —
/// the current/next prayer's name and a large ticking timer dominate a
/// dark gradient card, with the rest of the day's times reduced to a
/// compact horizontal strip underneath.
class DarkHeroDesign extends StatelessWidget {
  final PrayerDay day;
  final Duration? remaining;
  final String? mosqueName;
  const DarkHeroDesign({super.key, required this.day, required this.remaining, this.mosqueName});

  @override
  Widget build(BuildContext context) {
    final next = day.nextPrayerByIqama();
    final prayers = day.visiblePrayersForDisplay;
    return Container(
      padding: const EdgeInsets.fromLTRB(20, 24, 20, 18),
      decoration: BoxDecoration(
        gradient: const LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [AppColors.primaryDark, AppColors.primary]),
        borderRadius: BorderRadius.circular(24),
      ),
      child: Column(
        children: [
          if (mosqueName != null && mosqueName!.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Text(mosqueName!, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withOpacity(0.75), fontSize: 12, fontWeight: FontWeight.w600)),
            ),
          if (next != null) ...[
            Text(next.label, style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w800)),
            const SizedBox(height: 4),
            Text(
              prayerTimeIsSet(next.iqama) ? 'Iqama at ${formatPrayerTime12h(next.iqama!)}' : 'Adhan at ${formatPrayerTime12h(next.azan)}',
              style: TextStyle(color: Colors.white.withOpacity(0.7), fontSize: 12),
            ),
            const SizedBox(height: 14),
            if (remaining != null)
              Text(
                formatCountdown(remaining!),
                style: const TextStyle(color: Colors.white, fontSize: 40, fontWeight: FontWeight.w800, fontFeatures: [FontFeature.tabularFigures()], letterSpacing: 1),
              ),
            const SizedBox(height: 18),
          ] else
            const Padding(padding: EdgeInsets.symmetric(vertical: 10), child: Text('No more prayers today', style: TextStyle(color: Colors.white70))),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                for (final p in prayers)
                  Container(
                    margin: const EdgeInsets.only(right: 10),
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                    decoration: BoxDecoration(
                      color: p.key == next?.key ? Colors.white : Colors.white.withOpacity(0.1),
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Column(
                      children: [
                        Icon(prayerIconFor(p.key), size: 14, color: p.key == next?.key ? AppColors.primaryDark : Colors.white),
                        const SizedBox(height: 4),
                        Text(p.label.substring(0, 3), style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: p.key == next?.key ? AppColors.primaryDark : Colors.white)),
                        Text(formatPrayerTime12h(p.azan), style: TextStyle(fontSize: 10, color: p.key == next?.key ? AppColors.primaryDark : Colors.white70)),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
