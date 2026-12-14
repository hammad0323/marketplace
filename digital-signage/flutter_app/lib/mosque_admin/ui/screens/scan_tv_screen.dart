import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../models/screen_models.dart';

/// Reads the TV code from the QR an unpaired TV shows
/// (".../signage/#/claim/SBRY3L") or from a typed code.
String? tvCodeFrom(String? text) {
  final t = text ?? '';
  final m = RegExp(r'#/claim/([A-Za-z0-9]{4,12})').firstMatch(t) ??
      RegExp(r'^([A-Za-z0-9]{4,12})$').firstMatch(t.replaceAll(RegExp(r'\s+'), ''));
  return m?.group(1)?.toUpperCase();
}

/// Opens the camera, scans the QR code on a TV and connects that TV to
/// [screen]. Returns true when the TV was connected.
Future<bool> scanTvForScreen(BuildContext context, ScreenSummary screen) async {
  final ok = await Navigator.of(context).push<bool>(
    MaterialPageRoute(builder: (_) => ScanTvScreen(screen: screen), fullscreenDialog: true),
  );
  if (ok == true && context.mounted) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text('TV connected. "${screen.name}" starts on it in a few seconds.')),
    );
  }
  return ok == true;
}

class ScanTvScreen extends StatefulWidget {
  final ScreenSummary screen;
  const ScanTvScreen({super.key, required this.screen});

  @override
  State<ScanTvScreen> createState() => _ScanTvScreenState();
}

class _ScanTvScreenState extends State<ScanTvScreen> {
  final _controller = MobileScannerController(
    detectionSpeed: DetectionSpeed.noDuplicates,
    formats: const [BarcodeFormat.qrCode],
  );
  bool _busy = false;
  String? _message;
  bool _error = false;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _connect(String? raw) async {
    if (_busy) return;
    final code = tvCodeFrom(raw);
    if (code == null) {
      setState(() {
        _error = true;
        _message = 'That is not a TV code. Scan the QR code shown on the TV.';
      });
      return;
    }
    setState(() {
      _busy = true;
      _error = false;
      _message = 'Connecting the TV…';
    });
    try {
      await context.read<DisplayAppServices>().screens.claimDevice(code: code, screenId: widget.screen.id);
      if (mounted) Navigator.of(context).pop(true);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = true;
        _message = '$e';
      });
    }
  }

  Future<void> _typeCode() async {
    final input = TextEditingController();
    final code = await showDialog<String>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Type the TV code'),
        content: TextField(
          controller: input,
          autofocus: true,
          textCapitalization: TextCapitalization.characters,
          decoration: const InputDecoration(hintText: 'The small "TV code" under the QR'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, input.text), child: const Text('Connect')),
        ],
      ),
    );
    if (code != null && code.trim().isNotEmpty) await _connect(code);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        title: Text('Scan the TV for "${widget.screen.name}"'),
        actions: [
          IconButton(tooltip: 'Torch', onPressed: () => _controller.toggleTorch(), icon: const Icon(Icons.flashlight_on_outlined)),
        ],
      ),
      body: Stack(
        children: [
          MobileScanner(
            controller: _controller,
            onDetect: (capture) {
              for (final b in capture.barcodes) {
                if (b.rawValue != null) {
                  _connect(b.rawValue);
                  break;
                }
              }
            },
            errorBuilder: (context, error) => Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(
                  'The camera could not start. Allow camera access for this app in your phone settings, or type the TV code.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Colors.white),
                ),
              ),
            ),
          ),
          Center(
            child: Container(
              width: 250,
              height: 250,
              decoration: BoxDecoration(
                border: Border.all(color: Colors.white, width: 3),
                borderRadius: BorderRadius.circular(18),
              ),
            ),
          ),
          Positioned(
            left: 16,
            right: 16,
            bottom: 24,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                  decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.7), borderRadius: BorderRadius.circular(12)),
                  child: Row(
                    children: [
                      if (_busy) const Padding(
                        padding: EdgeInsets.only(right: 12),
                        child: SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)),
                      ),
                      Expanded(
                        child: Text(
                          _message ?? 'On the TV, open the TV address. Point this phone at the big QR code it shows.',
                          style: TextStyle(color: _error ? const Color(0xFFFF8A80) : Colors.white),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Colors.white54)),
                  onPressed: _busy ? null : _typeCode,
                  icon: const Icon(Icons.keyboard),
                  label: const Text('Camera not working? Type the TV code'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
