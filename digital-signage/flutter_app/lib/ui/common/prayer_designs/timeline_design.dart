import 'package:flutter/material.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/prayer.dart';
import '../prayer_countdown.dart';

/// Design 5 — "Timeline": a vertical connected line down the day — prayers
/// already passed get a filled checkmark, the current/next one gets a
/// pulsing accent dot plus an inline "Now · counting down" badge, and
/// everything still ahead is a plain hollow dot.
class TimelineDesign extends StatelessWidget {
  final PrayerDay day;
  final Duration? remaining;
  final String? mosqueName;
  const TimelineDesign({super.key, required this.day, required this.remaining, this.mosqueName});

  bool _hasPassed(PrayerSlot p, PrayerSlot? next, List<PrayerSlot> ordered) {
    if (next == null) return true; // everything today's fard list has passed
    final nextIndex = ordered.indexWhere((e) => e.key == next.key);
    final thisIndex = ordered.indexWhere((e) => e.key == p.key);
    return thisIndex < nextIndex;
  }

  @override
  Widget build(BuildContext context) {
    final next = day.nextPrayerByIqama();
    final prayers = day.visiblePrayersForDisplay;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (var i = 0; i < prayers.length; i++)
          _timelineRow(prayers[i], isLast: i == prayers.length - 1, isNext: prayers[i].key == next?.key, passed: _hasPassed(prayers[i], next, prayers)),
      ],
    );
  }

  Widget _timelineRow(PrayerSlot p, {required bool isLast, required bool isNext, required bool passed}) {
    final dotColor = isNext ? AppColors.primary : (passed ? AppColors.textMuted : AppColors.border);
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Column(
            children: [
              Container(
                width: 22,
                height: 22,
                decoration: BoxDecoration(
                  color: isNext ? AppColors.primary : (passed ? AppColors.textMuted : Colors.transparent),
                  shape: BoxShape.circle,
                  border: Border.all(color: dotColor, width: 2),
                ),
                child: passed && !isNext
                    ? const Icon(Icons.check, size: 13, color: Colors.white)
                    : isNext
                        ? const Icon(Icons.notifications_active, size: 12, color: Colors.white)
                        : null,
              ),
              if (!isLast) Expanded(child: Container(width: 2, color: AppColors.border)),
            ],
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.only(bottom: 18),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                decoration: BoxDecoration(
                  color: isNext ? AppColors.primaryLight : Colors.transparent,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Row(
                  children: [
                    Icon(prayerIconFor(p.key), size: 16, color: isNext ? AppColors.primary : AppColors.textMuted),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(p.label, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14, color: isNext ? AppColors.primary : (passed ? AppColors.textMuted : AppColors.textPrimary))),
                          if (isNext && remaining != null)
                            Text('Now · ${formatCountdown(remaining!)} left', style: const TextStyle(fontSize: 11, color: AppColors.primary, fontWeight: FontWeight.w700)),
                        ],
                      ),
                    ),
                    Text(formatPrayerTime12h(p.azan), style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13, color: passed && !isNext ? AppColors.textMuted : AppColors.textPrimary)),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
