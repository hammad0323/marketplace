import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../models/prayer.dart';
import '../../state/prayer_design_provider.dart';
import 'prayer_countdown.dart';
import 'prayer_designs/card_list_design.dart';
import 'prayer_designs/dark_hero_design.dart';
import 'prayer_designs/grid_tiles_design.dart';
import 'prayer_designs/masjid_app_design.dart';
import 'prayer_designs/pill_rows_design.dart';
import 'prayer_designs/timeline_design.dart';

/// Renders whichever of the 5 prayer-time designs is currently selected
/// (PrayerDesignProvider) — the single place both the home page banner and
/// the mosque profile's Prayers tab go through, so picking a design in one
/// place changes it everywhere.
///
/// Owns its own live countdown ticker (PrayerCountdownMixin) rather than
/// receiving a `remaining` Duration from the caller — the earlier design
/// had the home screen and the Prayers tab each responsible for calling
/// `startPrayerCountdown()` at the right moment after their own data
/// finished loading, and that ordering proved too easy to get wrong
/// silently (the ticker just never starts, with no error). Starting it
/// from this widget's own initState — directly tied to when a PrayerDay
/// actually appears on screen — removes that whole failure mode.
class PrayerDesignView extends StatefulWidget {
  final PrayerDay day;
  final String? mosqueName;
  const PrayerDesignView({super.key, required this.day, this.mosqueName});

  @override
  State<PrayerDesignView> createState() => _PrayerDesignViewState();
}

class _PrayerDesignViewState extends State<PrayerDesignView> with PrayerCountdownMixin<PrayerDesignView> {
  @override
  void initState() {
    super.initState();
    startPrayerCountdown(widget.day);
  }

  @override
  void didUpdateWidget(covariant PrayerDesignView oldWidget) {
    super.didUpdateWidget(oldWidget);
    // Restart whenever a different/refreshed PrayerDay comes in (new
    // mosque followed, pull-to-refresh, midnight rollover) — callers always
    // pass a freshly-fetched PrayerDay rather than mutating one in place,
    // so a reference check is enough to detect that.
    if (!identical(oldWidget.day, widget.day)) {
      startPrayerCountdown(widget.day);
    }
  }

  @override
  Widget build(BuildContext context) {
    final design = context.watch<PrayerDesignProvider>().design;
    final day = widget.day;
    final remaining = prayerCountdownRemaining;
    switch (design) {
      case PrayerDesign.masjidApp:
        return MasjidAppDesign(day: day, remaining: remaining, mosqueName: widget.mosqueName);
      case PrayerDesign.cardList:
        return CardListDesign(day: day, remaining: remaining, mosqueName: widget.mosqueName);
      case PrayerDesign.pillRows:
        return PillRowsDesign(day: day, remaining: remaining, mosqueName: widget.mosqueName);
      case PrayerDesign.darkHero:
        return DarkHeroDesign(day: day, remaining: remaining, mosqueName: widget.mosqueName);
      case PrayerDesign.gridTiles:
        return GridTilesDesign(day: day, remaining: remaining, mosqueName: widget.mosqueName);
      case PrayerDesign.timeline:
        return TimelineDesign(day: day, remaining: remaining, mosqueName: widget.mosqueName);
    }
  }
}
