import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/screen_models.dart';
import '../../state/screens_provider.dart';
import '../editor/screen_editor_screen.dart';

/// Create Custom Grid (spec §10). Uses a 100x100 unit canvas (cols=100,
/// rows=100) so x/y/w/h map directly to percentages — splitting is just
/// "cut this area at N%". Quick layout presets below cover the common cases
/// in one tap; manual splitting (select an area, then split it) is still
/// there for anything a preset doesn't cover. Every change — a preset, a
/// split, or Reset — can be undone with the Undo button in the app bar.
class CustomGridBuilderScreen extends StatefulWidget {
  const CustomGridBuilderScreen({super.key});

  @override
  State<CustomGridBuilderScreen> createState() => _CustomGridBuilderScreenState();
}

typedef _GridSnapshot = ({List<GridArea> areas, int selectedIndex, int counter});

class _CustomGridBuilderScreenState extends State<CustomGridBuilderScreen> {
  List<GridArea> _areas = [const GridArea(key: 'area_1', label: 'Area 1', x: 0, y: 0, w: 100, h: 100)];
  int _selectedIndex = 0;
  int _counter = 1;
  bool _saving = false;

  // Every mutation below pushes the state it's about to replace here first,
  // so Undo can step back through presets/splits/resets one at a time —
  // there used to be no way back except starting over from scratch.
  final List<_GridSnapshot> _history = [];

  void _pushHistory() {
    _history.add((areas: _areas, selectedIndex: _selectedIndex, counter: _counter));
  }

  void _undo() {
    if (_history.isEmpty) return;
    final last = _history.removeLast();
    setState(() {
      _areas = last.areas;
      _selectedIndex = last.selectedIndex;
      _counter = last.counter;
    });
  }

  void _split(Axis axis) async {
    final area = _areas[_selectedIndex];
    double ratio = 0.5;
    final confirmed = await showDialog<double>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(axis == Axis.horizontal ? 'Split into left / right' : 'Split into top / bottom'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text('${(ratio * 100).round()}% / ${(100 - ratio * 100).round()}%'),
              Slider(
                value: ratio,
                min: 0.1,
                max: 0.9,
                divisions: 16,
                onChanged: (v) => setDialogState(() => ratio = v),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
            FilledButton(onPressed: () => Navigator.pop(context, ratio), child: const Text('Split')),
          ],
        ),
      ),
    );
    if (confirmed == null) return;

    _pushHistory();
    setState(() {
      _counter += 2;
      final aKey = 'area_${_counter - 1}';
      final bKey = 'area_$_counter';
      List<GridArea> newAreas;
      if (axis == Axis.horizontal) {
        final aw = (area.w * confirmed).round();
        newAreas = [
          GridArea(key: aKey, label: aKey, x: area.x, y: area.y, w: aw, h: area.h),
          GridArea(key: bKey, label: bKey, x: area.x + aw, y: area.y, w: area.w - aw, h: area.h),
        ];
      } else {
        final ah = (area.h * confirmed).round();
        newAreas = [
          GridArea(key: aKey, label: aKey, x: area.x, y: area.y, w: area.w, h: ah),
          GridArea(key: bKey, label: bKey, x: area.x, y: area.y + ah, w: area.w, h: area.h - ah),
        ];
      }
      _areas = [..._areas]..removeAt(_selectedIndex);
      _areas.addAll(newAreas);
      _selectedIndex = _areas.length - 2;
    });
  }

  /// Ready-made layouts covering the common cases — most mosques never need
  /// to touch manual splitting at all if one of these fits.
  static final Map<String, List<GridArea>> _presets = {
    '2 Columns': [
      const GridArea(key: 'area_1', label: 'Left', x: 0, y: 0, w: 50, h: 100),
      const GridArea(key: 'area_2', label: 'Right', x: 50, y: 0, w: 50, h: 100),
    ],
    '3 Columns': [
      const GridArea(key: 'area_1', label: 'Left', x: 0, y: 0, w: 34, h: 100),
      const GridArea(key: 'area_2', label: 'Middle', x: 34, y: 0, w: 33, h: 100),
      const GridArea(key: 'area_3', label: 'Right', x: 67, y: 0, w: 33, h: 100),
    ],
    '2 Rows': [
      const GridArea(key: 'area_1', label: 'Top', x: 0, y: 0, w: 100, h: 50),
      const GridArea(key: 'area_2', label: 'Bottom', x: 0, y: 50, w: 100, h: 50),
    ],
    'Sidebar + Main': [
      const GridArea(key: 'area_1', label: 'Sidebar', x: 0, y: 0, w: 25, h: 100),
      const GridArea(key: 'area_2', label: 'Main', x: 25, y: 0, w: 75, h: 100),
    ],
    '2×2 Grid': [
      const GridArea(key: 'area_1', label: 'Top Left', x: 0, y: 0, w: 50, h: 50),
      const GridArea(key: 'area_2', label: 'Top Right', x: 50, y: 0, w: 50, h: 50),
      const GridArea(key: 'area_3', label: 'Bottom Left', x: 0, y: 50, w: 50, h: 50),
      const GridArea(key: 'area_4', label: 'Bottom Right', x: 50, y: 50, w: 50, h: 50),
    ],
  };

  void _applyPreset(List<GridArea> preset) {
    _pushHistory();
    setState(() {
      _areas = preset;
      _selectedIndex = 0;
      _counter = preset.length;
    });
  }

  void _reset() {
    _pushHistory();
    setState(() {
      _areas = [const GridArea(key: 'area_1', label: 'Area 1', x: 0, y: 0, w: 100, h: 100)];
      _selectedIndex = 0;
      _counter = 1;
    });
  }

  Future<void> _saveAndCreateScreen() async {
    final nameController = TextEditingController(text: 'My Custom Grid');
    final gridName = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Name this grid'),
        content: TextField(controller: nameController, autofocus: true, decoration: const InputDecoration(labelText: 'Grid name')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, nameController.text.trim()), child: const Text('Next')),
        ],
      ),
    );
    if (gridName == null || gridName.isEmpty || !mounted) return;

    final screenNameController = TextEditingController(text: gridName);
    final screenName = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Name your screen'),
        content: TextField(controller: screenNameController, autofocus: true, decoration: const InputDecoration(labelText: 'Screen name')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, screenNameController.text.trim()), child: const Text('Create')),
        ],
      ),
    );
    if (screenName == null || screenName.isEmpty || !mounted) return;

    setState(() => _saving = true);
    try {
      final services = context.read<DisplayAppServices>();
      final gridConfig = GridConfig(cols: 100, rows: 100, areas: _areas);
      final gridId = await services.catalog.createCustomGrid(name: gridName, config: gridConfig);
      final screenId = await services.screens.create(name: screenName, gridId: gridId);
      if (!mounted) return;
      context.read<ScreensProvider>().loadAll();
      Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => ScreenEditorScreen(screenId: screenId)));
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Widget _buildPresets() {
    return SizedBox(
      height: 40,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        itemCount: _presets.length,
        separatorBuilder: (_, __) => const SizedBox(width: 8),
        itemBuilder: (context, index) {
          final entry = _presets.entries.elementAt(index);
          return OutlinedButton(onPressed: () => _applyPreset(entry.value), child: Text(entry.key));
        },
      ),
    );
  }

  Widget _buildCanvas() {
    return AspectRatio(
      aspectRatio: 16 / 9,
      child: Container(
        decoration: BoxDecoration(border: Border.all(color: DisplayColors.border), borderRadius: BorderRadius.circular(12)),
        child: LayoutBuilder(
          builder: (context, constraints) {
            return Stack(
              children: [
                for (int i = 0; i < _areas.length; i++)
                  Positioned(
                    left: _areas[i].x / 100 * constraints.maxWidth,
                    top: _areas[i].y / 100 * constraints.maxHeight,
                    width: _areas[i].w / 100 * constraints.maxWidth,
                    height: _areas[i].h / 100 * constraints.maxHeight,
                    child: GestureDetector(
                      onTap: () => setState(() => _selectedIndex = i),
                      child: Container(
                        margin: const EdgeInsets.all(2),
                        decoration: BoxDecoration(
                          color: i == _selectedIndex ? DisplayColors.primary.withOpacity(0.25) : DisplayColors.canvasDark.withOpacity(0.6),
                          border: Border.all(color: i == _selectedIndex ? DisplayColors.primary : DisplayColors.border, width: i == _selectedIndex ? 2 : 1),
                          borderRadius: BorderRadius.circular(6),
                        ),
                        alignment: Alignment.center,
                        child: Text(
                          _areas[i].label,
                          style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: i == _selectedIndex ? FontWeight.w700 : FontWeight.w400),
                          textAlign: TextAlign.center,
                        ),
                      ),
                    ),
                  ),
              ],
            );
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Custom Grid Builder'),
        actions: [
          IconButton(
            icon: const Icon(Icons.undo),
            tooltip: 'Undo last change',
            onPressed: _history.isEmpty ? null : _undo,
          ),
          TextButton(onPressed: _reset, child: const Text('Reset')),
        ],
      ),
      body: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            const Text(
              'Tap a quick layout below, or tap an area on the grid and split it yourself. Each area becomes a drop-zone for widgets.',
              style: TextStyle(color: DisplayColors.textMuted),
            ),
            const SizedBox(height: 12),
            _buildPresets(),
            const SizedBox(height: 16),
            Expanded(child: _buildCanvas()),
            const SizedBox(height: 8),
            Text(
              'Selected: ${_areas[_selectedIndex].label}',
              style: const TextStyle(fontSize: 12, color: DisplayColors.textMuted, fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => _split(Axis.horizontal),
                    icon: const Icon(Icons.view_column_outlined),
                    label: const Text('Split Left / Right'),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => _split(Axis.vertical),
                    icon: const Icon(Icons.view_agenda_outlined),
                    label: const Text('Split Top / Bottom'),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                onPressed: _saving ? null : _saveAndCreateScreen,
                child: _saving
                    ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Text('Use this grid'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
