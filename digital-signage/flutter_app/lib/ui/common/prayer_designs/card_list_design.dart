import 'package:flutter/material.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/prayer.dart';
import '../prayer_countdown.dart';

/// Design 1 — "Card List": a row per prayer (icon, Adhan, Iqama), the next
/// one tinted and bordered, with a slim countdown strip above it. The
/// original/default look — closest to a plain timetable.
class CardListDesign extends StatelessWidget {
  final PrayerDay day;
  final Duration? remaining;
  final String? mosqueName;
  const CardListDesign({super.key, required this.day, required this.remaining, this.mosqueName});

  @override
  Widget build(BuildContext context) {
    final next = day.nextPrayerByIqama();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (next != null && remaining != null) ...[
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            decoration: BoxDecoration(color: AppColors.primaryLight, borderRadius: BorderRadius.circular(12)),
            child: Row(
              children: [
                const Icon(Icons.timer_outlined, size: 16, color: AppColors.primary),
                const SizedBox(width: 8),
                Expanded(child: Text('${next.label} in ${formatCountdown(remaining!)}', style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primaryDark, fontSize: 13))),
              ],
            ),
          ),
          const SizedBox(height: 12),
        ],
        ...day.visiblePrayersForDisplay.map((p) {
          final isNext = p.key == next?.key;
          return Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
              decoration: BoxDecoration(
                color: isNext ? AppColors.primaryLight : AppColors.surface,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: isNext ? AppColors.primary : AppColors.border, width: isNext ? 1.5 : 1),
              ),
              child: Row(
                children: [
                  Icon(prayerIconFor(p.key), size: 18, color: isNext ? AppColors.primary : AppColors.textMuted),
                  const SizedBox(width: 12),
                  Expanded(flex: 2, child: Text(p.label.toUpperCase(), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13, letterSpacing: 0.5, color: isNext ? AppColors.primary : AppColors.textPrimary))),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('ADHAN', style: TextStyle(fontSize: 9, color: AppColors.textMuted, fontWeight: FontWeight.w700)),
                        Text(formatPrayerTime12h(p.azan), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                      ],
                    ),
                  ),
                  if (prayerTimeIsSet(p.iqama))
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('IQAMAH', style: TextStyle(fontSize: 9, color: AppColors.textMuted, fontWeight: FontWeight.w700)),
                          Text(formatPrayerTime12h(p.iqama!), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                        ],
                      ),
                    ),
                ],
              ),
            ),
          );
        }),
      ],
    );
  }
}
