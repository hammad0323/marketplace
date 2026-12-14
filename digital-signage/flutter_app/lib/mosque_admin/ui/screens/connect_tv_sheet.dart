import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/screen_models.dart';
import 'scan_tv_screen.dart';

/// "Connect a TV": every TV opens the same address and shows a big QR code;
/// this phone scans it and the TV starts playing this screen. Nothing is
/// typed on the TV.
Future<void> showConnectTvSheet(BuildContext context, ScreenSummary screen) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _ConnectTvSheet(screen: screen),
  );
}

class _ConnectTvSheet extends StatelessWidget {
  final ScreenSummary screen;
  const _ConnectTvSheet({required this.screen});

  Future<void> _copy(BuildContext context, String text, String what) async {
    await Clipboard.setData(ClipboardData(text: text));
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$what copied')));
  }

  @override
  Widget build(BuildContext context) {
    final conn = screen.connection;
    const tvAddress = DisplayAppConfig.playerBaseUrl;
    final shortAddress = tvAddress.replaceFirst(RegExp(r'^https?://'), '');
    return SafeArea(
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Connect a TV to "${screen.name}"', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            const SizedBox(height: 4),
            Text(
              conn.onlineDevices > 0
                  ? '${conn.onlineDevices} of ${conn.devicesCount} TV(s) online'
                  : conn.devicesCount > 0
                      ? '${conn.devicesCount} TV(s) connected, none online right now'
                      : 'No TV connected yet',
              style: const TextStyle(color: DisplayColors.textMuted),
            ),
            const SizedBox(height: 20),
            const Text('Step 1 · On the TV, open this address', style: TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 6),
            Row(
              children: [
                Expanded(
                  child: SelectableText(shortAddress,
                      style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700, color: DisplayColors.primary)),
                ),
                IconButton(tooltip: 'Copy address', onPressed: () => _copy(context, tvAddress, 'Address'), icon: const Icon(Icons.copy)),
              ],
            ),
            const Text('The same address for every TV. The TV then shows a big QR code.',
                style: TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
            const SizedBox(height: 20),
            const Text('Step 2 · Scan the TV\'s QR code with this phone', style: TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 10),
            FilledButton.icon(
              onPressed: () async {
                final ok = await scanTvForScreen(context, screen);
                if (ok && context.mounted) Navigator.of(context).pop();
              },
              icon: const Icon(Icons.qr_code_scanner),
              label: const Text('Scan TV QR'),
            ),
            const SizedBox(height: 6),
            const Text('The TV starts this screen within a few seconds and remembers it after a restart.',
                style: TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
            if (conn.publicUrl != null) ...[
              const Divider(height: 32),
              const Text('Other way: this screen\'s own address', style: TextStyle(fontWeight: FontWeight.w600)),
              const SizedBox(height: 2),
              const Text('Opening it on a TV shows this screen straight away, without scanning.',
                  style: TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
              Row(
                children: [
                  Expanded(child: SelectableText(conn.publicUrl!, style: const TextStyle(color: DisplayColors.textMuted))),
                  IconButton(tooltip: 'Copy link', onPressed: () => _copy(context, conn.publicUrl!, 'Link'), icon: const Icon(Icons.link)),
                  IconButton(
                    tooltip: 'Open',
                    onPressed: () => launchUrl(Uri.parse(conn.publicUrl!), mode: LaunchMode.externalApplication),
                    icon: const Icon(Icons.open_in_new),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}
