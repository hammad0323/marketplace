import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:webview_flutter/webview_flutter.dart';
import '../../core/app_services.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';

/// Opens the visual editor (or a full-screen preview) of a design.
///
/// The editor is the same one the web Display Management uses, embedded with
/// the app's session (no second sign-in). It is touch-friendly on phones:
/// a bottom tab bar, bottom sheets, drag, pinch-free resize handles and
/// rotate, undo/redo, layers and live mosque data. Saving is automatic.
Future<void> openDesignEditor(BuildContext context, int designId) {
  return Navigator.of(context).push(MaterialPageRoute(builder: (_) => DesignWebScreen(route: 'editor/$designId')));
}

/// Opens any page of the web Display Management (for example 'playlists')
/// with the app's session.
Future<void> openSignageWeb(BuildContext context, String route) {
  return Navigator.of(context).push(MaterialPageRoute(builder: (_) => DesignWebScreen(route: route)));
}

Future<void> openDesignPreview(BuildContext context, int designId, {bool portrait = false}) {
  return Navigator.of(context).push(MaterialPageRoute(
    fullscreenDialog: true,
    builder: (_) => DesignWebScreen(route: 'preview/$designId', preview: true, portrait: portrait),
  ));
}

class DesignWebScreen extends StatefulWidget {
  final String route;
  final bool preview;
  final bool portrait;
  const DesignWebScreen({super.key, required this.route, this.preview = false, this.portrait = false});

  @override
  State<DesignWebScreen> createState() => _DesignWebScreenState();
}

class _DesignWebScreenState extends State<DesignWebScreen> {
  late final WebViewController _controller;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    if (widget.preview) {
      SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
      if (!widget.portrait) SystemChrome.setPreferredOrientations(const [DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]);
    }
    final token = context.read<DisplayAppServices>().api.token ?? '';
    // The token travels in the URL fragment, which browsers never send to a server.
    final url = '${DisplayAppConfig.signageWebUrl}#/handoff/${Uri.encodeComponent(token)}/${widget.route}';
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(widget.preview ? Colors.black : const Color(0xFFEBEEF0))
      ..addJavaScriptChannel('SignageApp', onMessageReceived: (m) {
        if (m.message == 'close' && mounted) Navigator.of(context).maybePop();
      })
      ..setNavigationDelegate(NavigationDelegate(
        onPageFinished: (_) {
          if (mounted) setState(() => _loading = false);
        },
        onWebResourceError: (e) {
          if (e.isForMainFrame == true && mounted) {
            setState(() {
              _loading = false;
              _error = 'Could not open the editor. Check your internet connection.';
            });
          }
        },
      ))
      ..loadRequest(Uri.parse(url));
  }

  @override
  void dispose() {
    if (widget.preview) {
      SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
      SystemChrome.setPreferredOrientations(DeviceOrientation.values);
    }
    super.dispose();
  }

  Future<bool> _onBack() async {
    if (widget.preview) return true;
    // Let the editor save first; it then asks the app to close.
    try {
      await _controller.runJavaScript("(window.SG && SG.onLeave) ? (SG.onLeave(), SG.onLeave = null) : 0;");
    } catch (_) {}
    return true;
  }

  @override
  Widget build(BuildContext context) {
    final body = Stack(
      children: [
        if (_error == null) WebViewWidget(controller: _controller),
        if (_loading) const Center(child: CircularProgressIndicator(color: DisplayColors.primary)),
        if (_error != null)
          Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                const Icon(Icons.wifi_off_rounded, size: 48, color: DisplayColors.textMuted),
                const SizedBox(height: 12),
                Text(_error!, textAlign: TextAlign.center),
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: () {
                    setState(() {
                      _error = null;
                      _loading = true;
                    });
                    _controller.reload();
                  },
                  child: const Text('Try again'),
                ),
              ]),
            ),
          ),
        if (widget.preview)
          Positioned(
            top: 12,
            right: 12,
            child: SafeArea(
              child: IconButton.filledTonal(
                onPressed: () => Navigator.of(context).pop(),
                icon: const Icon(Icons.close),
                tooltip: 'Close preview',
              ),
            ),
          ),
      ],
    );
    return PopScope(
      canPop: true,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) _onBack();
      },
      child: Scaffold(
        backgroundColor: widget.preview ? Colors.black : DisplayColors.surface,
        body: widget.preview ? body : SafeArea(child: body),
      ),
    );
  }
}
