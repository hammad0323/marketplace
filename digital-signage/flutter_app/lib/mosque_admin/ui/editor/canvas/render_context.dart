import '../../../models/catalog_models.dart';
import '../../../models/prayer_models.dart';
import '../../../models/venue_models.dart';
import '../../../models/venue_bundle.dart';

/// Everything a widget might need to render its *dynamic* content (spec §31
/// — clock/prayer/jummah/mosque data always comes from here, never from the
/// widget's own saved `properties`). Both the editor canvas and the
/// full-screen DisplayModeScreen build one of these and pass it down.
class WidgetRenderContext {
  final PrayerTimes? prayerTimes;
  final List<JummahSlot>? jummah;
  final VenueProfile? profile;
  final String? venueLogoUrl;
  final String? venueName;
  final bool isEditorPreview;

  /// Announcements, events, programs, services and several days of prayer
  /// times (venue_data.php / the player manifest). Optional: widgets that
  /// need it show a placeholder when it is missing.
  final VenueBundle? venue;

  /// widgetType -> designKey -> that design's default `properties` overrides,
  /// built from CatalogService.allDesigns(). Applied beneath a widget
  /// instance's own saved `properties` (see database/JSON_SCHEMAS.md §4) so
  /// e.g. the "digital" clock design's larger font actually takes effect
  /// instead of every widget silently falling back to the same generic size.
  final Map<String, Map<String, Map<String, dynamic>>> designDefaults;

  /// Actual rendered canvas width ÷ the screen's reference design width
  /// (ScreenConfiguration.canvas.width, e.g. 1920). Every font_size is
  /// stored as a pixel value against that reference resolution — multiplying
  /// by this scale is what makes a small editor canvas (laid out on a phone/
  /// tablet at a few hundred logical pixels wide) show text in the exact
  /// same PROPORTION as the real signage screen rendering the same
  /// configuration at its full, much larger physical resolution. Set by
  /// CanvasView itself (the only place that actually knows the rendered
  /// pixel size), not by callers — defaults to 1.0 so anything that builds
  /// a WidgetRenderContext without it still renders at face value.
  final double canvasScale;

  const WidgetRenderContext({
    this.prayerTimes,
    this.jummah,
    this.profile,
    this.venueLogoUrl,
    this.venueName,
    this.isEditorPreview = false,
    this.designDefaults = const {},
    this.canvasScale = 1.0,
    this.venue,
  });

  WidgetRenderContext withCanvasScale(double scale) => WidgetRenderContext(
        prayerTimes: prayerTimes,
        jummah: jummah,
        profile: profile,
        venueLogoUrl: venueLogoUrl,
        venueName: venueName,
        isEditorPreview: isEditorPreview,
        designDefaults: designDefaults,
        canvasScale: scale,
        venue: venue,
      );

  Map<String, dynamic> designDefaultsFor(String widgetType, String designKey) {
    return designDefaults[widgetType]?[designKey] ?? const {};
  }

  static Map<String, Map<String, Map<String, dynamic>>> buildDesignDefaults(List<WidgetDesignOption> designs) {
    final map = <String, Map<String, Map<String, dynamic>>>{};
    for (final design in designs) {
      final widgetType = design.widgetKey;
      if (widgetType == null) continue;
      map.putIfAbsent(widgetType, () => {})[design.designKey] = design.defaultProperties;
    }
    return map;
  }
}
