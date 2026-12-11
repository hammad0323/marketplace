import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:wakelock_plus/wakelock_plus.dart';
import 'package:webview_flutter/webview_flutter.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/screen_models.dart';
import '../../models/venue_bundle.dart';
import '../display/playback_canvas.dart';
import '../editor/canvas/render_context.dart';
import 'media_cache.dart';
import 'player_store.dart';

/// Turns this phone / tablet / Android TV into a signage display.
///
/// Opens straight into playback when the device is already paired, otherwise
/// asks for the 6-digit code shown in the Display Manager. Works like the web
/// player: the last manifest and all its media are stored on the device, so
/// the screen starts and keeps playing without internet, and only changed
/// content is downloaded when the connection returns.
class SignagePlayerScreen extends StatefulWidget {
  const SignagePlayerScreen({super.key});

  @override
  State<SignagePlayerScreen> createState() => _SignagePlayerScreenState();
}

enum _Mode { loading, pairing, playing }

class _SignagePlayerScreenState extends State<SignagePlayerScreen> {
  final _store = PlayerStore.instance;
  _Mode _mode = _Mode.loading;

  // pairing
  final _codeController = TextEditingController();
  bool _pairing = false;
  String? _pairError;

  // playback
  String? _code;
  String? _token;
  Map<String, dynamic>? _manifest;
  ScreenConfiguration? _config;
  VenueBundle? _venue;
  Map<String, Map<String, Map<String, dynamic>>> _defaults = {};
  bool _offline = false;
  String? _notice;
  Timer? _syncTimer;
  Timer? _minuteTimer;
  int _syncSeconds = 60;
  bool _syncing = false;
  int _mediaTotal = 0;
  int _mediaCached = 0;
  bool _showControls = false;
  Timer? _controlsTimer;

  /// Screens that play a design (template designer) run in the same web
  /// player as Smart TVs, so they look exactly like the editor preview. That
  /// player keeps its own offline copy (service worker + browser storage)
  /// and syncs by itself; this device stays the same paired device.
  WebViewController? _web;
  bool _designMode = false;

  WebViewController _designPlayer() {
    final q = _token != null ? '?device_token=${Uri.encodeComponent(_token!)}' : '';
    return WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(Colors.black)
      ..loadRequest(Uri.parse('${DisplayAppConfig.playerBaseUrl}${Uri.encodeComponent(_code ?? '')}$q'));
  }

  @override
  void initState() {
    super.initState();
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
    WakelockPlus.enable();
    _start();
  }

  @override
  void dispose() {
    _syncTimer?.cancel();
    _minuteTimer?.cancel();
    _controlsTimer?.cancel();
    _codeController.dispose();
    WakelockPlus.disable();
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
    SystemChrome.setPreferredOrientations(const [DeviceOrientation.portraitUp, DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]);
    super.dispose();
  }

  Future<void> _start() async {
    _code = await _store.screenCode();
    _token = await _store.deviceToken();
    if (_code == null) {
      if (mounted) setState(() => _mode = _Mode.pairing);
      return;
    }
    final cached = await _store.cachedManifest();
    if (cached != null) _apply(cached, fromCache: true);
    if (mounted) setState(() => _mode = _Mode.playing);
    _beginSync();
  }

  // ---- pairing ---------------------------------------------------------------

  Future<void> _pair() async {
    final digits = _codeController.text.replaceAll(RegExp(r'\D'), '');
    if (digits.length != 6) {
      setState(() => _pairError = 'Enter the 6-digit code from the Display Manager.');
      return;
    }
    setState(() {
      _pairing = true;
      _pairError = null;
    });
    try {
      await _store.pair(digits);
      _codeController.clear();
      _manifest = null;
      _config = null;
      await _start();
    } on PlayerOfflineException {
      setState(() => _pairError = 'No internet connection. Connect this device and try again.');
    } catch (e) {
      setState(() => _pairError = e.toString());
    } finally {
      if (mounted) setState(() => _pairing = false);
    }
  }

  Future<void> _disconnect() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Disconnect this display?'),
        content: const Text('It stops playing this screen and asks for a pairing code again.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Disconnect')),
        ],
      ),
    );
    if (ok != true) return;
    await _unpairLocally(null);
  }

  Future<void> _unpairLocally(String? message) async {
    _syncTimer?.cancel();
    _minuteTimer?.cancel();
    await _store.forget();
    if (!mounted) return;
    setState(() {
      _mode = _Mode.pairing;
      _code = null;
      _token = null;
      _manifest = null;
      _config = null;
      _designMode = false;
      _web = null;
      _pairError = message;
    });
  }

  // ---- sync ------------------------------------------------------------------

  void _beginSync() {
    _syncTimer?.cancel();
    _sync();
    _syncTimer = Timer.periodic(Duration(seconds: _syncSeconds), (_) => _sync());
    // Re-render once a minute so the day's prayer times roll over at midnight.
    _minuteTimer ??= Timer.periodic(const Duration(minutes: 1), (_) {
      if (mounted && _mode == _Mode.playing) setState(() {});
    });
  }

  Future<void> _sync() async {
    final code = _code;
    if (code == null || _syncing) return;
    _syncing = true;
    try {
      final data = await _store.manifest(
        code,
        token: _token,
        since: _manifest?['content_hash']?.toString(),
        cacheStatus: {
          'cached': _mediaCached,
          'total': _mediaTotal,
          'sw': true,
          'offline_ready': _manifest != null && _mediaCached >= _mediaTotal,
        },
      );
      final device = data['device'];
      if (device is Map && device['revoked'] == true) {
        await _unpairLocally('This display was disconnected from the Display Manager. Enter a new code to pair it again.');
        return;
      }
      if (device is Map && device['redirect_code'] is String && device['redirect_code'] != code) {
        // The Display Manager moved this device to another screen.
        _code = device['redirect_code'] as String;
        await _store.setScreenCode(_code!);
        _manifest = null;
        _syncing = false;
        await _sync();
        return;
      }
      if (mounted) setState(() => _offline = false);
      if (data['unchanged'] == true) return;
      await _store.saveManifest(data);
      _apply(data, fromCache: false);
    } on PlayerOfflineException {
      if (mounted) setState(() => _offline = true);
    } on PlayerApiException catch (e) {
      if (e.status == 404) {
        if (mounted) setState(() => _notice = 'This screen was not found. It may have been deleted.');
      }
    } catch (_) {
      // Anything unexpected: keep playing the last good content.
    } finally {
      _syncing = false;
    }
  }

  void _apply(Map<String, dynamic> m, {required bool fromCache}) {
    final state = m['state']?.toString() ?? 'playing';
    final screen = m['screen'] is Map ? Map<String, dynamic>.from(m['screen'] as Map) : const <String, dynamic>{};
    final settings = screen['settings'] is Map ? Map<String, dynamic>.from(screen['settings'] as Map) : const <String, dynamic>{};
    final interval = int.tryParse('${settings['sync_interval_seconds'] ?? 60}') ?? 60;
    final raw = m['configuration'];
    if (state == 'playing' && raw is Map && '${raw['version']}' == '2') {
      // A design: hand playback to the web player (see _designPlayer).
      _syncTimer?.cancel();
      setState(() {
        _manifest = m;
        _notice = null;
        _designMode = true;
        _web ??= _designPlayer();
      });
      return;
    }

    ScreenConfiguration? cfg;
    if (m['configuration'] is Map) {
      try {
        cfg = ScreenConfiguration.fromJson(Map<String, dynamic>.from(m['configuration'] as Map));
      } catch (_) {}
    }
    VenueBundle? venue;
    if (m['venue'] is Map) {
      try {
        venue = VenueBundle.fromJson(Map<String, dynamic>.from(m['venue'] as Map));
      } catch (_) {}
    }
    final defaults = <String, Map<String, Map<String, dynamic>>>{};
    final dd = m['design_defaults'];
    if (dd is Map) {
      dd.forEach((type, designs) {
        if (designs is Map) {
          designs.forEach((key, props) {
            if (props is Map) defaults.putIfAbsent('$type', () => {})['$key'] = Map<String, dynamic>.from(props);
          });
        }
      });
    }

    setState(() {
      _manifest = m;
      _notice = switch (state) {
        'playing' => null,
        'not_published' => 'This screen has not been published yet.',
        'inactive' => 'This screen is switched off in the Display Manager.',
        'deleted' => 'This screen was deleted.',
        _ => null,
      };
      // A screen that is off/unpublished keeps showing nothing rather than
      // stale content; a sync hiccup never clears what is playing.
      if (state == 'playing' && cfg != null) {
        _config = cfg;
        _defaults = defaults;
        _venue = venue ?? _venue;
      } else if (state != 'playing') {
        _config = null;
      }
    });

    final orientation = settings['orientation']?.toString();
    SystemChrome.setPreferredOrientations(orientation == 'portrait'
        ? const [DeviceOrientation.portraitUp]
        : orientation == 'landscape'
            ? const [DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]
            : const [DeviceOrientation.portraitUp, DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]);

    if (!fromCache && interval != _syncSeconds && interval >= 15) {
      _syncSeconds = interval;
      _beginSync();
    }
    if (cfg != null) _prefetch(m, cfg);
  }

  /// Downloads every image and video this screen uses (skipping files that
  /// are already on the device) so it keeps playing offline.
  void _prefetch(Map<String, dynamic> m, ScreenConfiguration cfg) {
    final images = <String>{};
    final videos = <String>{};
    void walk(dynamic node, bool video) {
      if (node is Map) {
        node.forEach((k, v) {
          if (v is String && v.isNotEmpty && (k == 'media_url' || k == 'image_url')) {
            (video ? videos : images).add(DisplayAppConfig.resolveMediaUrl(v));
          } else {
            walk(v, video);
          }
        });
      } else if (node is List) {
        for (final v in node) {
          walk(v, video);
        }
      }
    }

    final raw = m['configuration'];
    if (raw is Map) {
      walk(raw['background'], false);
      for (final w in (raw['widgets'] as List? ?? const [])) {
        if (w is Map) walk(w['properties'], w['type'] == 'video');
      }
    }
    for (final u in (m['media'] as List? ?? const [])) {
      final url = u.toString();
      if (!videos.contains(url)) images.add(url);
    }
    // Same URL the logo widget asks for, so it is served from the cache.
    final logo = _venue?.profile?.profileImage;
    if (logo != null && logo.isNotEmpty) images.add(DisplayAppConfig.resolveVenueImageUrl(logo));
    _mediaTotal = images.length + videos.length;
    SignageMediaCache.instance.prefetch(images: images, videoUrls: videos).then((n) => _mediaCached = n);
  }

  // ---- UI --------------------------------------------------------------------

  void _revealControls() {
    setState(() => _showControls = true);
    _controlsTimer?.cancel();
    _controlsTimer = Timer(const Duration(seconds: 6), () {
      if (mounted) setState(() => _showControls = false);
    });
  }

  @override
  Widget build(BuildContext context) {
    switch (_mode) {
      case _Mode.loading:
        return const Scaffold(backgroundColor: Colors.black, body: Center(child: CircularProgressIndicator(color: DisplayColors.primary)));
      case _Mode.pairing:
        return _buildPairing(context);
      case _Mode.playing:
        return _buildPlayer(context);
    }
  }

  Widget _buildPairing(BuildContext context) {
    return Scaffold(
      backgroundColor: DisplayColors.canvasDark,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        foregroundColor: Colors.white,
        title: const Text('Use as a display'),
      ),
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 420),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Icon(Icons.tv_rounded, color: Color(0xFFC9962B), size: 56),
                const SizedBox(height: 16),
                const Text('Connect this device to a screen',
                    textAlign: TextAlign.center, style: TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                const Text(
                  'In the Display Manager (web or app), open the screen and choose "Connect a TV". Type the 6-digit code shown there.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: Colors.white70),
                ),
                const SizedBox(height: 24),
                TextField(
                  controller: _codeController,
                  keyboardType: TextInputType.number,
                  textAlign: TextAlign.center,
                  maxLength: 7,
                  autofocus: true,
                  style: const TextStyle(color: Colors.white, fontSize: 34, letterSpacing: 8, fontWeight: FontWeight.w800),
                  decoration: InputDecoration(
                    counterText: '',
                    hintText: '000000',
                    hintStyle: const TextStyle(color: Colors.white24),
                    filled: true,
                    fillColor: Colors.white10,
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: BorderSide.none),
                  ),
                  inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9 ]'))],
                  onSubmitted: (_) => _pair(),
                ),
                if (_pairError != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Text(_pairError!, textAlign: TextAlign.center, style: const TextStyle(color: Color(0xFFFCA5A5))),
                  ),
                const SizedBox(height: 20),
                FilledButton(
                  onPressed: _pairing ? null : _pair,
                  style: FilledButton.styleFrom(backgroundColor: DisplayColors.primary, padding: const EdgeInsets.symmetric(vertical: 16)),
                  child: _pairing
                      ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Text('Connect'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildPlayer(BuildContext context) {
    final cfg = _config;
    final venue = _venue;
    Widget body;
    if (_designMode && _web != null) {
      body = WebViewWidget(controller: _web!);
    } else if (cfg != null) {
      final renderContext = WidgetRenderContext(
        prayerTimes: venue?.prayerFor(DateTime.now()),
        venue: venue,
        jummah: venue?.jummah,
        profile: venue?.profile,
        venueLogoUrl: venue?.profile?.profileImage,
        venueName: venue?.profile?.venueTitle,
        designDefaults: _defaults,
      );
      body = Center(child: PlaybackCanvas(configuration: cfg, renderContext: renderContext));
    } else {
      body = Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.tv_rounded, color: Colors.white24, size: 56),
              const SizedBox(height: 16),
              Text(
                _notice ?? (_offline ? 'Waiting for a connection to download this screen…' : 'Loading screen…'),
                textAlign: TextAlign.center,
                style: const TextStyle(color: Colors.white70, fontSize: 18),
              ),
              if (_code != null)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text('Screen $_code', style: const TextStyle(color: Colors.white38)),
                ),
            ],
          ),
        ),
      );
    }

    return Scaffold(
      backgroundColor: Colors.black,
      body: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onLongPress: _revealControls,
        onDoubleTap: _revealControls,
        child: Stack(
          children: [
            Positioned.fill(child: body),
            if (_offline && cfg != null)
              const Positioned(
                right: 12,
                bottom: 12,
                child: Icon(Icons.cloud_off, color: Colors.white38, size: 18),
              ),
            if (_showControls)
              Positioned(
                top: 16,
                left: 16,
                child: SafeArea(
                  child: Material(
                    color: Colors.black87,
                    borderRadius: BorderRadius.circular(14),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          TextButton.icon(
                            onPressed: () => Navigator.of(context).maybePop(),
                            icon: const Icon(Icons.arrow_back, color: Colors.white),
                            label: const Text('Exit', style: TextStyle(color: Colors.white)),
                          ),
                          TextButton.icon(
                            onPressed: () {
                              _sync();
                              _revealControls();
                            },
                            icon: const Icon(Icons.sync, color: Colors.white),
                            label: const Text('Sync now', style: TextStyle(color: Colors.white)),
                          ),
                          TextButton.icon(
                            onPressed: _disconnect,
                            icon: const Icon(Icons.link_off, color: Color(0xFFFCA5A5)),
                            label: const Text('Disconnect', style: TextStyle(color: Color(0xFFFCA5A5))),
                          ),
                          if (_code != null)
                            Padding(
                              padding: const EdgeInsets.symmetric(horizontal: 8),
                              child: Text('$_code${_offline ? ' · offline' : ''}', style: const TextStyle(color: Colors.white54)),
                            ),
                        ],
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
}
