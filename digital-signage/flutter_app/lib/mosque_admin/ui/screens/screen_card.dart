import 'package:flutter/material.dart';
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
                  if (onScanTv != null)
                    Align(
                      alignment: Alignment.centerLeft,
                      child: Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: FilledButton.tonalIcon(
                          onPressed: onScanTv,
                          icon: const Icon(Icons.qr_code_scanner, size: 18),
                          label: const Text('Scan TV QR'),
                        ),
                      ),
                    ),
                  if (screen.connection.hasCode)
                    InkWell(
                      onTap: onConnect,
                      child: Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Row(
                          children: [
                            Icon(Icons.tv, size: 14, color: screen.connection.onlineDevices > 0 ? DisplayColors.primary : DisplayColors.textMuted),
                            const SizedBox(width: 4),
                            Expanded(
                              child: Text(
                                '${screen.connection.screenCode} · ${screen.connection.onlineDevices}/${screen.connection.devicesCount} online',
                                style: const TextStyle(color: DisplayColors.textMuted, fontSize: 12),
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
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
