import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/screen_models.dart';

class ScreenCard extends StatelessWidget {
  final ScreenSummary screen;
  final VoidCallback onEdit;
  final VoidCallback onPreview;
  final VoidCallback onDuplicate;
  final VoidCallback onDelete;
  final VoidCallback onRename;
  final VoidCallback onToggleActive;
  final VoidCallback? onConnect;
  final VoidCallback? onScanTv;
  final VoidCallback? onPublish;
  final VoidCallback? onChooseDesign;

  const ScreenCard({
    super.key,
    required this.screen,
    required this.onEdit,
    required this.onPreview,
    required this.onDuplicate,
    required this.onDelete,
    required this.onRename,
    required this.onToggleActive,
    this.onConnect,
    this.onScanTv,
    this.onPublish,
    this.onChooseDesign,
  });

  Color get _statusColor {
    switch (screen.status) {
      case 'published':
        return DisplayColors.primary;
      case 'draft':
        return DisplayColors.warning;
      default:
        return DisplayColors.textMuted;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onEdit,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AspectRatio(
              aspectRatio: 16 / 9,
              child: Container(
                color: DisplayColors.canvasDark,
                child: screen.thumbnail != null && screen.thumbnail!.isNotEmpty
                    ? Image.network(DisplayAppConfig.resolveMediaUrl(screen.thumbnail), fit: BoxFit.cover, errorBuilder: (_, __, ___) => const _PlaceholderThumb())
                    : const _PlaceholderThumb(),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 12, 8, 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(screen.name, style: const TextStyle(fontWeight: FontWeight.w700), maxLines: 1, overflow: TextOverflow.ellipsis),
                      ),
                      PopupMenuButton<String>(
                        onSelected: (value) {
                          switch (value) {
                            case 'preview': onPreview(); break;
                            case 'duplicate': onDuplicate(); break;
                            case 'rename': onRename(); break;
                            case 'toggle': onToggleActive(); break;
                            case 'delete': onDelete(); break;
                            case 'connect': onConnect?.call(); break;
                            case 'scan': onScanTv?.call(); break;
                            case 'publish': onPublish?.call(); break;
                            case 'design': onChooseDesign?.call(); break;
                          }
                        },
                        itemBuilder: (_) => [
                          if (onScanTv != null) const PopupMenuItem(value: 'scan', child: Text('Scan TV QR')),
                          if (onConnect != null) const PopupMenuItem(value: 'connect', child: Text('How to connect a TV')),
                          if (onChooseDesign != null) PopupMenuItem(value: 'design', child: Text(screen.usesDesign ? 'Change design' : 'Show a design')),
                          if (onPublish != null && screen.hasUnpublishedChanges)
                            const PopupMenuItem(value: 'publish', child: Text('Publish changes')),
                          const PopupMenuItem(value: 'preview', child: Text('Preview / View')),
                          const PopupMenuItem(value: 'rename', child: Text('Rename')),
                          const PopupMenuItem(value: 'duplicate', child: Text('Duplicate')),
                          PopupMenuItem(value: 'toggle', child: Text(screen.status == 'published' ? 'Deactivate' : 'Activate')),
                          const PopupMenuItem(value: 'delete', child: Text('Delete', style: TextStyle(color: DisplayColors.danger))),
                        ],
                      ),
                    ],
                  ),
                  Row(
                    children: [
                      Container(
                        width: 8, height: 8,
                        decoration: BoxDecoration(color: _statusColor, shape: BoxShape.circle),
                      ),
                      const SizedBox(width: 6),
                      Text(screen.status, style: TextStyle(color: _statusColor, fontSize: 12, fontWeight: FontWeight.w600)),
                      if (screen.hasUnpublishedChanges)
                        const Padding(
                          padding: EdgeInsets.only(left: 6),
                          child: Text('• unpublished edits', style: TextStyle(color: DisplayColors.warning, fontSize: 11)),
                        ),
                      const Spacer(),
                      if (screen.playlistName != null || screen.designName != null || screen.templateName != null)
                        Flexible(child: Text(screen.playlistName != null ? 'Playlist: ${screen.playlistName}' : (screen.designName ?? screen.templateName!), style: const TextStyle(color: DisplayColors.textMuted, fontSize: 12), overflow: TextOverflow.ellipsis)),
                    ],
                  ),
                  if (screen.connection.publicUrl != null || onScanTv != null)
                    _PutOnTv(screen: screen, onScanTv: onScanTv),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _PlaceholderThumb extends StatelessWidget {
  const _PlaceholderThumb();
  @override
  Widget build(BuildContext context) {
    return const Center(child: Icon(Icons.tv_rounded, color: Colors.white24, size: 40));
  }
}


/// "Put it on a TV": the screen's own link and QR code, and Scan TV QR.
class _PutOnTv extends StatelessWidget {
  final ScreenSummary screen;
  final VoidCallback? onScanTv;
  const _PutOnTv({required this.screen, this.onScanTv});

  void _showQr(BuildContext context, String url) {
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('"${screen.name}" on a TV'),
        content: SizedBox(
          width: 280,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            QrImageView(data: url, size: 240, backgroundColor: Colors.white),
            const SizedBox(height: 10),
            SelectableText(url, textAlign: TextAlign.center, style: const TextStyle(fontFamily: 'monospace', fontSize: 12)),
            const SizedBox(height: 8),
            const Text('Open this link in the TV\'s browser and the screen plays straight away.', textAlign: TextAlign.center, style: TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Close')),
          if (onScanTv != null)
            FilledButton.icon(
              onPressed: () { Navigator.pop(ctx); onScanTv!(); },
              icon: const Icon(Icons.qr_code_scanner, size: 18),
              label: const Text('Scan TV QR'),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final url = screen.connection.publicUrl;
    final online = screen.connection.onlineDevices;
    return Container(
      margin: const EdgeInsets.only(top: 10, right: 6, bottom: 4),
      padding: const EdgeInsets.all(8),
      decoration: BoxDecoration(color: const Color(0xFFF2F5F5), borderRadius: BorderRadius.circular(12)),
      child: Row(children: [
        if (url != null)
          GestureDetector(
            onTap: () => _showQr(context, url),
            child: Container(
              padding: const EdgeInsets.all(3),
              decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(6)),
              child: QrImageView(data: url, size: 68, padding: EdgeInsets.zero),
            ),
          ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (url != null)
              Row(children: [
                Expanded(
                  child: Text('Link: …/display/${screen.connection.screenCode ?? ''}',
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600), overflow: TextOverflow.ellipsis),
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  tooltip: 'Copy link',
                  icon: const Icon(Icons.copy, size: 18),
                  onPressed: () async {
                    await Clipboard.setData(ClipboardData(text: url));
                    if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Link copied')));
                  },
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  tooltip: 'Open link',
                  icon: const Icon(Icons.open_in_new, size: 18),
                  onPressed: () => launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication),
                ),
              ]),
            if (onScanTv != null)
              FilledButton.icon(
                onPressed: onScanTv,
                icon: const Icon(Icons.qr_code_scanner, size: 18),
                label: const Text('Scan TV QR'),
              ),
            if (screen.connection.devicesCount > 0)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text('$online of ${screen.connection.devicesCount} TV${screen.connection.devicesCount == 1 ? '' : 's'} online',
                    style: TextStyle(fontSize: 11, color: online > 0 ? DisplayColors.primary : DisplayColors.textMuted)),
              ),
          ]),
        ),
      ]),
    );
  }
}
