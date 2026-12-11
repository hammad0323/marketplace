import 'package:flutter/material.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/prayer.dart';
import '../prayer_countdown.dart';

/// Design 2 — "Pill Rows": a dark card holding one full-width rounded pill
/// per prayer (icon circle + label + time), the next one filled solid with
/// the countdown printed right on its pill, everything else a translucent
/// outline on the same dark surface.
class PillRowsDesign extends StatelessWidget {
  final PrayerDay day;
  final Duration? remaining;
  final String? mosqueName;
  const PillRowsDesign({super.key, required this.day, required this.remaining, this.mosqueName});

  @override
  Widget build(BuildContext context) {
    final next = day.nextPrayerByIqama();
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: AppColors.primaryDark, borderRadius: BorderRadius.circular(22)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (mosqueName != null && mosqueName!.isNotEmpty) ...[
            Text(mosqueName!, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withOpacity(0.7), fontSize: 12, fontWeight: FontWeight.w600)),
            const SizedBox(height: 10),
          ],
          ...day.visiblePrayersForDisplay.map((p) {
            final isNext = p.key == next?.key;
            return Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                decoration: BoxDecoration(
                  color: isNext ? AppColors.primary : Colors.white.withOpacity(0.06),
                  borderRadius: BorderRadius.circular(30),
                  border: isNext ? null : Border.all(color: Colors.white.withOpacity(0.12)),
                ),
                child: Row(
                  children: [
                    Container(
                      width: 30,
                      height: 30,
                      decoration: BoxDecoration(color: Colors.white.withOpacity(isNext ? 0.25 : 0.08), shape: BoxShape.circle),
                      child: Icon(prayerIconFor(p.key), size: 15, color: Colors.white),
                    ),
                    const SizedBox(width: 12),
                    Expanded(child: Text(p.label, style: TextStyle(color: Colors.white, fontWeight: isNext ? FontWeight.w800 : FontWeight.w600, fontSize: 14))),
                    if (isNext && remaining != null)
                      Text(formatCountdown(remaining!), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 13, fontFeatures: [FontFeature.tabularFigures()]))
                    else
                      Text(formatPrayerTime12h(p.azan), style: TextStyle(color: Colors.white.withOpacity(0.85), fontWeight: FontWeight.w600, fontSize: 13)),
                  ],
                ),
              ),
            );
          }),
        ],
      ),
    );
  }
}
