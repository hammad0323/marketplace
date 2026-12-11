import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../state/prayer_design_provider.dart';

/// Lets the user pick which of the 6 prayer-time designs is their default —
/// applies immediately and persists (PrayerDesignProvider), used by both
/// the home page and the mosque profile's Prayers tab.
Future<void> showPrayerDesignPicker(BuildContext context) {
  return showModalBottomSheet(
    context: context,
    isScrollControlled: true,
    builder: (_) => const _PrayerDesignPickerSheet(),
  );
}

class _PrayerDesignPickerSheet extends StatelessWidget {
  const _PrayerDesignPickerSheet();

  static const _options = [
    (design: PrayerDesign.masjidApp, icon: Icons.table_rows_outlined, desc: 'Masjid-signage style: dark hero banner + Starts/Iqamah table + Sunrise/Sunset tiles.'),
    (design: PrayerDesign.cardList, icon: Icons.view_agenda_outlined, desc: 'Classic row-by-row timetable with Adhan & Iqama columns.'),
    (design: PrayerDesign.pillRows, icon: Icons.view_list_rounded, desc: 'Dark card, rounded pill per prayer, countdown on the active pill.'),
    (design: PrayerDesign.darkHero, icon: Icons.nights_stay, desc: 'Big centered countdown timer with a compact strip of times below.'),
    (design: PrayerDesign.gridTiles, icon: Icons.grid_view_rounded, desc: 'Every prayer as an equal tile in a grid; the next one lights up.'),
    (design: PrayerDesign.timeline, icon: Icons.timeline, desc: 'Vertical timeline — checkmarks for passed prayers, live countdown on the next.'),
  ];

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<PrayerDesignProvider>();
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Prayer Times Design', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
            const SizedBox(height: 4),
            const Text('Pick how prayer times look on the home page and here — applies everywhere.', style: TextStyle(fontSize: 12, color: AppColors.textMuted)),
            const SizedBox(height: 16),
            for (final o in _options) _tile(context, provider, o),
          ],
        ),
      ),
    );
  }

  Widget _tile(BuildContext context, PrayerDesignProvider provider, ({PrayerDesign design, IconData icon, String desc}) o) {
    final selected = provider.design == o.design;
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: selected ? AppColors.primaryLight : AppColors.surface,
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: () => provider.setDesign(o.design),
          child: Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(borderRadius: BorderRadius.circular(16), border: Border.all(color: selected ? AppColors.primary : AppColors.border)),
            child: Row(
              children: [
                Container(
                  width: 42,
                  height: 42,
                  decoration: BoxDecoration(color: selected ? AppColors.primary : AppColors.primaryLight, shape: BoxShape.circle),
                  child: Icon(o.icon, color: selected ? Colors.white : AppColors.primary, size: 20),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(prayerDesignLabel(o.design), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                      const SizedBox(height: 2),
                      Text(o.desc, style: const TextStyle(fontSize: 11.5, color: AppColors.textMuted, height: 1.3)),
                    ],
                  ),
                ),
                if (selected) const Icon(Icons.check_circle, color: AppColors.primary, size: 20),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
