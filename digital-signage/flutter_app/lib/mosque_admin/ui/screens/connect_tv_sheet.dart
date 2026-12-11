import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/screen_models.dart';

/// "Connect a TV" — the same pairing options the web Display Manager shows:
/// a QR code (opens this exact screen and pairs the TV), the 6-digit code to
/// type on the TV, and the screen's public link.
Future<void> showConnectTvSheet(BuildContext context, ScreenSummary screen) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _ConnectTvSheet(screen: screen),
  );
}

class _ConnectTvSheet extends StatefulWidget {
  final ScreenSummary screen;
  const _ConnectTvSheet({required this.screen});

  @override
  State<_ConnectTvSheet> createState() => _ConnectTvSheetState();
}

class _ConnectTvSheetState extends State<_ConnectTvSheet> {
  late ScreenConnection _conn = widget.screen.connection;
  bool _busy = false;

  String get _formattedCode {
    final c = _conn.pairingCode ?? '';
    return c.length == 6 ? '${c.substring(0, 3)} ${c.substring(3)}' : c;
  }

  Future<void> _copy(String text, String what) async {
    await Clipboard.setData(ClipboardData(text: text));
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$what copied')));
  }

  Future<void> _rotate() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('New pairing code?'),
        content: const Text('The current code and QR stop working. TVs that are already connected keep playing.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('New code')),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    setState(() => _busy = true);
    try {
      final fresh = await context.read<DisplayAppServices>().screens.rotatePairingCode(widget.screen.id);
      if (!mounted) return;
      setState(() => _conn = _conn.copyWith(pairingCode: fresh.pairingCode, pairingUrl: fresh.pairingUrl));
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e'), backgroundColor: Colors.red));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final screen = widget.screen;
    if (!_conn.hasCode) {
      return const Padding(
        padding: EdgeInsets.fromLTRB(24, 8, 24, 32),
        child: Text('This screen has no display code yet. Update the server (display_api) and pull to refresh.'),
      );
    }
    final qrData = _conn.pairingUrl ?? _conn.publicUrl ?? '';
    return SafeArea(
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Connect a TV to "${screen.name}"', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            const SizedBox(height: 4),
            Text(
              _conn.onlineDevices > 0
                  ? '${_conn.onlineDevices} of ${_conn.devicesCount} TV(s) online'
                  : _conn.devicesCount > 0
                      ? '${_conn.devicesCount} TV(s) connected, none online right now'
                      : 'No TV connected yet',
              style: const TextStyle(color: DisplayColors.textMuted),
            ),
            if (screen.status != 'published')
              const Padding(
                padding: EdgeInsets.only(top: 8),
                child: Text('Publish this screen so TVs have something to play.', style: TextStyle(color: DisplayColors.warning)),
              ),
            const SizedBox(height: 16),
            Center(
              child: Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12), border: Border.all(color: DisplayColors.border)),
                child: QrImageView(data: qrData, size: 200, backgroundColor: Colors.white),
              ),
            ),
            const SizedBox(height: 8),
            const Text(
              'Scan with the TV / phone camera, or open the link on the TV: it plays this screen and remembers it.',
              textAlign: TextAlign.center,
              style: TextStyle(color: DisplayColors.textMuted, fontSize: 12),
            ),
            const SizedBox(height: 20),
            const Text('No camera? Open the display page on the TV and type this code:', style: TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: SelectableText(_formattedCode,
                      style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w800, letterSpacing: 4, color: DisplayColors.primary)),
                ),
                IconButton(tooltip: 'Copy code', onPressed: () => _copy(_conn.pairingCode ?? '', 'Code'), icon: const Icon(Icons.copy)),
                IconButton(tooltip: 'New code', onPressed: _busy ? null : _rotate, icon: const Icon(Icons.refresh)),
              ],
            ),
            const SizedBox(height: 16),
            const Text('Screen link', style: TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 4),
            Row(
              children: [
                Expanded(child: SelectableText(_conn.publicUrl ?? '', style: const TextStyle(color: DisplayColors.textMuted))),
                IconButton(tooltip: 'Copy link', onPressed: () => _copy(_conn.publicUrl ?? '', 'Link'), icon: const Icon(Icons.link)),
                IconButton(
                  tooltip: 'Open',
                  onPressed: () => launchUrl(Uri.parse(_conn.publicUrl ?? ''), mode: LaunchMode.externalApplication),
                  icon: const Icon(Icons.open_in_new),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
