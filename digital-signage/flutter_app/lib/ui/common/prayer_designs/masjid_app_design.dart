import 'package:flutter/material.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/prayer.dart';
import '../prayer_countdown.dart';

/// Design 6 — "Masjid App": modeled on the classic mosque-signage app
/// layout the user referenced — a dark hero banner (date + Hijri date + a
/// plain-language "2 hr 53 min till Asr Iqamah" countdown), then a
/// Starts/Iqamah table with the next prayer's row highlighted, then
/// Sunrise/Sunset as two footer tiles. Reads as a dedicated prayer-times
/// screen rather than a dashboard widget — the point, since this is meant
/// to be the first thing a user sees after following a mosque.
class MasjidAppDesign extends StatelessWidget {
  final PrayerDay day;
  final Duration? remaining;
  final String? mosqueName;
  const MasjidAppDesign({super.key, required this.day, required this.remaining, this.mosqueName});

  @override
  Widget build(BuildContext context) {
    final next = day.nextPrayerByIqama();
    final fard = day.visiblePrayersForDisplay.where((p) => p.key != 'sunrise' && p.key != 'sunset').toList();
    final sunrise = day.visiblePrayersForDisplay.where((p) => p.key == 'sunrise').toList();
    final sunset = day.visiblePrayersForDisplay.where((p) => p.key == 'sunset').toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(18),
          child: Container(
            decoration: BoxDecoration(border: Border.all(color: AppColors.border)),
            child: Column(
              children: [
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.fromLTRB(18, 16, 18, 16),
                  decoration: const BoxDecoration(gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [AppColors.primaryDark, AppColors.primary])),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (mosqueName != null && mosqueName!.isNotEmpty) ...[
                        Text(mosqueName!, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withOpacity(0.85), fontSize: 12, fontWeight: FontWeight.w700)),
                        const SizedBox(height: 6),
                      ],
                      Text(_weekdayDate(day.date), style: const TextStyle(color: Colors.white70, fontSize: 13, fontWeight: FontWeight.w600)),
                      if ((day.islamicDate ?? '').isNotEmpty) ...[
                        const SizedBox(height: 2),
                        Text(day.islamicDate!, style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w800)),
                      ],
                      const SizedBox(height: 14),
                      if (next != null && remaining != null)
                        Align(
                          alignment: Alignment.centerRight,
                          child: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                            decoration: BoxDecoration(color: Colors.black.withOpacity(0.22), borderRadius: BorderRadius.circular(10)),
                            child: Text(
                              '${formatCountdownWords(remaining!)} till ${next.label} Iqamah',
                              style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w800),
                            ),
                          ),
                        )
                      else
                        const Text('No more prayers today', style: TextStyle(color: Colors.white70, fontSize: 13)),
                    ],
                  ),
                ),
                Container(
                  width: double.infinity,
                  color: AppColors.primaryDark,
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                  child: const Row(
                    children: [
                      Expanded(flex: 2, child: SizedBox()),
                      Expanded(child: Text('Starts', textAlign: TextAlign.center, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 11))),
                      Expanded(child: Text('Iqamah', textAlign: TextAlign.center, style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 11))),
                    ],
                  ),
                ),
                for (final p in fard) _prayerRow(p, isNext: p.key == next?.key),
              ],
            ),
          ),
        ),
        if (sunrise.isNotEmpty || sunset.isNotEmpty) ...[
          const SizedBox(height: 12),
          Row(
            children: [
              if (sunrise.isNotEmpty) Expanded(child: _sunTile(icon: Icons.landscape_outlined, label: 'Sunrise', time: sunrise.first.azan)),
              if (sunrise.isNotEmpty && sunset.isNotEmpty) const SizedBox(width: 10),
              if (sunset.isNotEmpty) Expanded(child: _sunTile(icon: Icons.wb_twilight, label: 'Sunset', time: sunset.first.azan)),
            ],
          ),
        ],
      ],
    );
  }

  Widget _prayerRow(PrayerSlot p, {required bool isNext}) {
    final bg = isNext ? AppColors.primary : AppColors.surface;
    final fg = isNext ? Colors.white : AppColors.textPrimary;
    final fgMuted = isNext ? Colors.white70 : AppColors.textMuted;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      color: bg,
      child: Row(
        children: [
          Expanded(
            flex: 2,
            child: Row(
              children: [
                Icon(prayerIconFor(p.key), size: 17, color: isNext ? Colors.white : AppColors.primary),
                const SizedBox(width: 10),
                Text(p.label, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14, color: fg)),
              ],
            ),
          ),
          Expanded(child: Text(formatPrayerTime12h(p.azan), textAlign: TextAlign.center, style: TextStyle(fontSize: 13, color: fgMuted, fontWeight: FontWeight.w600))),
          Expanded(
            child: Text(
              prayerTimeIsSet(p.iqama) ? formatPrayerTime12h(p.iqama!) : '—',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 14, color: fg, fontWeight: FontWeight.w800),
            ),
          ),
        ],
      ),
    );
  }

  Widget _sunTile({required IconData icon, required String label, required String time}) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 14),
      decoration: BoxDecoration(color: AppColors.primaryDark, borderRadius: BorderRadius.circular(14)),
      child: Column(
        children: [
          Icon(icon, color: Colors.white70, size: 20),
          const SizedBox(height: 6),
          Text(label, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)),
          Text(formatPrayerTime12h(time), style: const TextStyle(color: Colors.white70, fontSize: 12)),
        ],
      ),
    );
  }

  static const _weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
  static const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  String _weekdayDate(String isoDate) {
    try {
      final d = DateTime.parse(isoDate);
      return '${_weekdays[d.weekday - 1]}, ${_months[d.month - 1]} ${d.day}';
    } catch (_) {
      return isoDate;
    }
  }
}
