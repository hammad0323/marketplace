import 'package:flutter/material.dart';
import 'package:flutter_colorpicker/flutter_colorpicker.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../state/editor_provider.dart';
import 'canvas/prop_helpers.dart';

/// Screen-level styling: grid line width/color, the whole screen's
/// background color, and any single grid area's own background color —
/// separate from PropertiesPanel, which only ever edits the
/// currently-selected *widget*. Opened from the editor app bar.
class GridSettingsSheet extends StatefulWidget {
  const GridSettingsSheet({super.key});

  static Future<void> show(BuildContext context) {
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (_) => ChangeNotifierProvider.value(
        value: context.read<EditorProvider>(),
        child: const GridSettingsSheet(),
      ),
    );
  }

  @override
  State<GridSettingsSheet> createState() => _GridSettingsSheetState();
}

class _GridSettingsSheetState extends State<GridSettingsSheet> {
  // Which area's background the "single grid" section below is currently
  // editing — purely local UI state, not persisted itself (the color picked
  // for it is).
  String? _selectedAreaKey;

  Future<void> _pickColor(BuildContext context, String title, Color current, void Function(String hex) onPicked) async {
    Color picked = current;
    final result = await showDialog<Color>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: SingleChildScrollView(
          child: ColorPicker(pickerColor: current, onColorChanged: (c) => picked = c, enableAlpha: false),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, picked), child: const Text('Select')),
        ],
      ),
    );
    if (result != null) {
      onPicked('#${result.value.toRadixString(16).substring(2).toUpperCase()}');
    }
  }

  @override
  Widget build(BuildContext context) {
    final editor = context.watch<EditorProvider>();
    final config = editor.configuration;
    if (config == null) return const SizedBox.shrink();

    final borderColor = propColor({'c': config.gridBorderColor}, 'c', Colors.white);
    final bgColor = propColor({'c': config.background.color ?? '#000000'}, 'c', DisplayColors.canvasDark);
    final areas = config.grid.areas;
    // Keep pointing at a real area even if the grid changed since this sheet
    // was last opened; default to the first one.
    final currentAreaKey = areas.any((a) => a.key == _selectedAreaKey) ? _selectedAreaKey : (areas.isNotEmpty ? areas.first.key : null);
    final currentArea = currentAreaKey == null ? null : config.grid.areaByKey(currentAreaKey);
    final areaBgColor = currentArea?.backgroundColor == null ? null : propColor({'c': currentArea!.backgroundColor}, 'c', DisplayColors.canvasDark);

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(left: 20, right: 20, top: 20, bottom: 20 + MediaQuery.of(context).viewInsets.bottom),
        child: SingleChildScrollView(
          child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Grid Settings', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
            const SizedBox(height: 4),
            const Text('Separates columns and rows in the grid — applies to the whole screen.', style: TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
            const SizedBox(height: 20),

            Row(
              children: [
                const SizedBox(width: 110, child: Text('Border width')),
                Expanded(
                  child: Slider(
                    value: config.gridBorderWidth.clamp(0, 20),
                    min: 0,
                    max: 20,
                    divisions: 20,
                    label: config.gridBorderWidth.round().toString(),
                    onChanged: (v) => editor.setGridBorderWidth(v),
                  ),
                ),
                SizedBox(width: 30, child: Text(config.gridBorderWidth.round().toString(), textAlign: TextAlign.end)),
              ],
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                const SizedBox(width: 110, child: Text('Border color')),
                GestureDetector(
                  onTap: () => _pickColor(context, 'Border color', borderColor, editor.setGridBorderColor),
                  child: Container(
                    width: 32,
                    height: 32,
                    decoration: BoxDecoration(color: borderColor, border: Border.all(color: DisplayColors.border), borderRadius: BorderRadius.circular(6)),
                  ),
                ),
              ],
            ),
            const Divider(height: 32),
            Row(
              children: [
                const SizedBox(width: 110, child: Text('Screen background')),
                GestureDetector(
                  onTap: () => _pickColor(context, 'Screen background', bgColor, editor.setBackgroundColor),
                  child: Container(
                    width: 32,
                    height: 32,
                    decoration: BoxDecoration(color: bgColor, border: Border.all(color: DisplayColors.border), borderRadius: BorderRadius.circular(6)),
                  ),
                ),
              ],
            ),
            const Divider(height: 32),
            const Text('Single grid background', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
            const SizedBox(height: 4),
            const Text('Overrides the screen background for just one column/row.', style: TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
            const SizedBox(height: 12),
            if (areas.isEmpty)
              const Text('This grid has no areas.', style: TextStyle(color: DisplayColors.textMuted, fontSize: 12))
            else ...[
              DropdownButtonFormField<String>(
                value: currentAreaKey,
                decoration: const InputDecoration(isDense: true, labelText: 'Grid area'),
                items: [for (final a in areas) DropdownMenuItem(value: a.key, child: Text(a.label))],
                onChanged: (v) => setState(() => _selectedAreaKey = v),
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  const SizedBox(width: 110, child: Text('Background')),
                  GestureDetector(
                    onTap: () => _pickColor(
                      context,
                      'Area background',
                      areaBgColor ?? bgColor,
                      (hex) => editor.setAreaBackgroundColor(currentAreaKey!, hex),
                    ),
                    child: Container(
                      width: 32,
                      height: 32,
                      decoration: BoxDecoration(
                        color: areaBgColor ?? Colors.transparent,
                        border: Border.all(color: DisplayColors.border),
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: areaBgColor == null ? const Icon(Icons.block, size: 16, color: DisplayColors.textMuted) : null,
                    ),
                  ),
                  if (areaBgColor != null) ...[
                    const SizedBox(width: 10),
                    TextButton(
                      onPressed: () => editor.setAreaBackgroundColor(currentAreaKey!, null),
                      child: const Text('Reset'),
                    ),
                  ],
                ],
              ),
            ],
            const SizedBox(height: 20),
            SizedBox(
              width: double.infinity,
              child: FilledButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Done')),
            ),
          ],
          ),
        ),
      ),
    );
  }
}
