import 'package:flutter/material.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/prayer.dart';
import '../prayer_countdown.dart';

/// Design 4 — "Grid Tiles": every prayer as an equal square-ish tile in a
/// grid rather than a list of rows — the next prayer's tile is the only
/// filled/colored one and carries the countdown; the rest are plain.
class GridTilesDesign extends StatelessWidget {
  final PrayerDay day;
  final Duration? remaining;
  final String? mosqueName;
  const GridTilesDesign({super.key, required this.day, required this.remaining, this.mosqueName});

  @override
  Widget build(BuildContext context) {
    final next = day.nextPrayerByIqama();
    final prayers = day.visiblePrayersForDisplay;
    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.zero,
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 3, mainAxisSpacing: 10, crossAxisSpacing: 10, childAspectRatio: 0.95),
      itemCount: prayers.length,
      itemBuilder: (context, i) {
        final p = prayers[i];
        final isNext = p.key == next?.key;
        return Container(
          padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 6),
          decoration: BoxDecoration(
            color: isNext ? AppColors.primary : AppColors.surface,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: isNext ? AppColors.primary : AppColors.border),
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(prayerIconFor(p.key), size: 20, color: isNext ? Colors.white : AppColors.primary),
              const SizedBox(height: 6),
              Text(p.label, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: isNext ? Colors.white : AppColors.textPrimary)),
              const SizedBox(height: 2),
              if (isNext && remaining != null)
                Text(formatCountdown(remaining!), style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Colors.white, fontFeatures: [FontFeature.tabularFigures()]))
              else
                Text(formatPrayerTime12h(p.azan), style: TextStyle(fontSize: 11, color: isNext ? Colors.white70 : AppColors.textMuted)),
            ],
          ),
        );
      },
    );
  }
}
