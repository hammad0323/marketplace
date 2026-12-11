import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:wakelock_plus/wakelock_plus.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/catalog_models.dart';
import '../../models/prayer_models.dart';
import '../../models/screen_models.dart';
import '../../models/venue_models.dart';
import '../../models/venue_bundle.dart';
import 'playback_canvas.dart';
import '../editor/canvas/render_context.dart';

/// The actual mosque signage — true full-screen landscape, no chrome (spec
/// §30/§33). Dynamic widgets (clock/prayer/jummah/mosque info) refresh on a
/// timer; everything else (images, text, video) is exactly what was saved.
/// Falls back to cached data automatically if the network drops (spec §32 —
/// the underlying services already do this, this screen just doesn't need
/// to know the difference).
class DisplayModeScreen extends StatefulWidget {
  final int screenId;

  /// The orientation set to restore on exit — must match whatever the
  /// screen UNDERNEATH this one (on the Navigator stack) actually needs.
  /// Defaults to "any" (portrait + landscape) for callers like the Screens
  /// list; the landscape-only ScreenEditorScreen passes landscape-only
  /// explicitly. Getting this wrong is exactly what used to flip the editor
  /// into portrait the moment you backed out of Preview: this screen's own
  /// dispose() used to always restore the app's general default (which
  /// includes portrait), overriding the editor's own landscape-only
  /// restriction that it had set once in its initState and never got to
  /// re-assert on return.
  final List<DeviceOrientation> restoreOrientations;

  const DisplayModeScreen({
    super.key,
    required this.screenId,
    this.restoreOrientations = const [DeviceOrientation.portraitUp, DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight],
  });

  @override
  State<DisplayModeScreen> createState() => _DisplayModeScreenState();
}

class _DisplayModeScreenState extends State<DisplayModeScreen> {
  ScreenDetail? _screen;
  PrayerTimes? _prayerTimes;
  List<JummahSlot>? _jummah;
  VenueProfile? _profile;
  VenueBundle? _venue;
  Map<String, Map<String, Map<String, dynamic>>> _designDefaults = {};
  String? _error;
  Timer? _refreshTimer;
  bool _showExitOverlay = false;
  Timer? _overlayHideTimer;

  @override
  void initState() {
    super.initState();
    SystemChrome.setPreferredOrientations([DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]);
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
    WakelockPlus.enable();
    _loadAll();
    _refreshTimer = Timer.periodic(const Duration(minutes: 5), (_) => _refreshDynamicData());
    // Shown automatically for the first few seconds so it's obvious how to
    // get back out — it used to only ever appear after a long-press, which
    // nobody opening Preview for the first time would think to try. Set
    // directly rather than via setState — this runs before the first
    // build, which will already pick up the field's value.
    _showExitOverlay = true;
    _overlayHideTimer = Timer(const Duration(seconds: 4), () {
      if (mounted) setState(() => _showExitOverlay = false);
    });
  }

  Future<void> _loadAll() async {
    final services = context.read<DisplayAppServices>();
    try {
      final results = await Future.wait([
        services.screens.get(widget.screenId),
        services.prayer.today(),
        services.prayer.jummah(),
        services.profile.get(),
        services.catalog.allDesigns(),
      ]);
      // Events, programs, services, announcements and the next days' prayer
      // times for the new mosque widgets. Optional: older servers lack it.
      VenueBundle? venue;
      try {
        venue = await services.prayer.bundle();
      } catch (_) {}
      if (!mounted) return;
      setState(() {
        _venue = venue ?? _venue;
        _screen = results[0] as ScreenDetail;
        _prayerTimes = results[1] as PrayerTimes;
        _jummah = results[2] as List<JummahSlot>;
        _profile = results[3] as VenueProfile;
        _designDefaults = WidgetRenderContext.buildDesignDefaults(results[4] as List<WidgetDesignOption>);
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  Future<void> _refreshDynamicData() async {
    final services = context.read<DisplayAppServices>();
    try {
      final prayerTimes = await services.prayer.today();
      final jummah = await services.prayer.jummah();
      VenueBundle? venue;
      try {
        venue = await services.prayer.bundle();
      } catch (_) {}
      if (mounted) setState(() { _prayerTimes = prayerTimes; _jummah = jummah; _venue = venue ?? _venue; });
    } catch (_) {
      // Silent — keep showing the last-known (cached) values rather than
      // interrupting the display with an error (spec §32).
    }
  }

  void _revealExitOverlay() {
    setState(() => _showExitOverlay = true);
    _overlayHideTimer?.cancel();
    _overlayHideTimer = Timer(const Duration(seconds: 4), () {
      if (mounted) setState(() => _showExitOverlay = false);
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    _overlayHideTimer?.cancel();
    WakelockPlus.disable();
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
    // Whatever the screen underneath actually needs (see the field's own
    // doc comment) — not a hardcoded "allow everything", which used to
    // override the landscape-only editor's own restriction and flip it
    // into portrait the moment you backed out of Preview.
    SystemChrome.setPreferredOrientations(widget.restoreOrientations);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      body: GestureDetector(
        onLongPress: _revealExitOverlay,
        child: Stack(
          children: [
            Positioned.fill(child: _buildBody()),
            if (_showExitOverlay)
              Positioned(
                top: 16,
                left: 16,
                child: SafeArea(
                  child: Material(
                    color: Colors.black54,
                    borderRadius: BorderRadius.circular(24),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(24),
                      onTap: () => Navigator.of(context).maybePop(),
                      child: const Padding(
                        padding: EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.arrow_back, color: Colors.white, size: 20),
                            SizedBox(width: 8),
                            Text('Back', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildBody() {
    if (_error != null && _screen == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.wifi_off_rounded, color: Colors.white38, size: 48),
              const SizedBox(height: 16),
              Text(_error!, style: const TextStyle(color: Colors.white70), textAlign: TextAlign.center),
              const SizedBox(height: 16),
              ElevatedButton(onPressed: _loadAll, child: const Text('Retry')),
            ],
          ),
        ),
      );
    }
    if (_screen == null) {
      return const Center(child: CircularProgressIndicator(color: DisplayColors.primary));
    }

    final renderContext = WidgetRenderContext(
      prayerTimes: _venue?.prayerFor(DateTime.now()) ?? _prayerTimes,
      venue: _venue,
      jummah: _jummah,
      profile: _profile,
      venueLogoUrl: _profile?.profileImage,
      venueName: _profile?.venueTitle,
      designDefaults: _designDefaults,
    );

    return Center(
      child: PlaybackCanvas(
        configuration: _screen!.configuration,
        renderContext: renderContext,
      ),
    );
  }
}
