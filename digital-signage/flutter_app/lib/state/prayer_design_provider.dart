import 'package:flutter/foundation.dart';
import '../core/local_cache.dart';

/// The 6 selectable prayer-time display designs (home page banner + the
/// mosque profile's Prayers tab both render whichever one the user picked).
enum PrayerDesign {
  masjidApp,
  cardList,
  pillRows,
  darkHero,
  gridTiles,
  timeline,
}

const _designLabels = {
  PrayerDesign.masjidApp: 'Masjid App',
  PrayerDesign.cardList: 'Card List',
  PrayerDesign.pillRows: 'Pill Rows',
  PrayerDesign.darkHero: 'Dark Hero',
  PrayerDesign.gridTiles: 'Grid Tiles',
  PrayerDesign.timeline: 'Timeline',
};

String prayerDesignLabel(PrayerDesign d) => _designLabels[d]!;

/// Persists which of the 5 prayer-time designs the user picked as their
/// default, so it's remembered across launches (SharedPreferences, same as
/// every other on-device preference in this app — no login needed).
class PrayerDesignProvider extends ChangeNotifier {
  static const _storageKey = 'hashir_prayer_design';

  PrayerDesign design = PrayerDesign.masjidApp;

  Future<void> restore() async {
    final saved = await LocalCache.instance.getString(_storageKey);
    if (saved != null) {
      design = PrayerDesign.values.firstWhere((d) => d.name == saved, orElse: () => PrayerDesign.masjidApp);
      notifyListeners();
    }
  }

  Future<void> setDesign(PrayerDesign d) async {
    if (design == d) return;
    design = d;
    await LocalCache.instance.setString(_storageKey, d.name);
    notifyListeners();
  }
}
