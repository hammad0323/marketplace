import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/catalog_models.dart';
import '../../models/prayer_models.dart';
import '../../models/screen_models.dart';
import '../../models/venue_models.dart';
import '../../models/venue_bundle.dart';
import '../../state/editor_provider.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import '../display/display_mode_screen.dart';
import 'canvas/canvas_view.dart';
import 'canvas/render_context.dart';
import 'grid_settings_sheet.dart';
import 'properties_panel.dart';
import 'widgets_panel.dart';

/// The landscape editor (spec §14): left widget palette, center live canvas,
/// right properties panel. Forces landscape while open, restores whatever
/// orientation the app normally allows on exit.
class ScreenEditorScreen extends StatefulWidget {
  final int screenId;
  const ScreenEditorScreen({super.key, required this.screenId});

  @override
  State<ScreenEditorScreen> createState() => _ScreenEditorScreenState();
}

class _ScreenEditorScreenState extends State<ScreenEditorScreen> {
  late EditorProvider _editor;
  List<WidgetDefinition> _widgetDefs = [];
  PrayerTimes? _prayerTimes;
  List<JummahSlot>? _jummah;
  VenueProfile? _profile;
  VenueBundle? _venue;
  Map<String, Map<String, Map<String, dynamic>>> _designDefaults = {};
  bool _loading = true;
  String? _error;

  /// Which grid area a NEW widget from the palette should land in. Without
  /// this, every new widget defaulted to the currently-selected widget's
  /// area (or the grid's first area if nothing was selected) — so on a
  /// multi-area grid with nothing placed in the second area yet, there was
  /// no way to ever add anything there. Tapping empty canvas space inside
  /// any area now targets it directly.
  String? _selectedAreaKey;

  @override
  void initState() {
    super.initState();
    SystemChrome.setPreferredOrientations([DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]);
    _editor = EditorProvider(context.read<DisplayAppServices>());
    _load();
  }

  Future<void> _load() async {
    final services = context.read<DisplayAppServices>();
    try {
      final results = await Future.wait([
        services.screens.get(widget.screenId),
        services.catalog.widgets(),
        services.prayer.today(),
        services.prayer.jummah(),
        services.profile.get(),
        services.catalog.allDesigns(),
      ]);
      _editor.load(results[0] as ScreenDetail);
      _widgetDefs = results[1] as List<WidgetDefinition>;
      _prayerTimes = results[2] as PrayerTimes;
      _jummah = results[3] as List<JummahSlot>;
      _profile = results[4] as VenueProfile;
      _designDefaults = WidgetRenderContext.buildDesignDefaults(results[5] as List<WidgetDesignOption>);
      // Events, programs, services, announcements and multi-day prayer times
      // for the new mosque widgets. Optional: older servers don't have it.
      try {
        _venue = await services.prayer.bundle();
      } catch (_) {}
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  void dispose() {
    SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp, DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight]);
    _editor.dispose();
    super.dispose();
  }

  Future<bool> _confirmExitIfDirty() async {
    if (!_editor.isDirty) return true;
    await _editor.save();
    return true;
  }

  WidgetDefinition? _findWidgetDefinition(String widgetKey) {
    for (final def in _widgetDefs) {
      if (def.widgetKey == widgetKey) return def;
    }
    return null;
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Scaffold(body: LoadingView(message: 'Loading editor…'));
    if (_error != null) {
      return Scaffold(body: Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(_error!))));
    }

    return ChangeNotifierProvider<EditorProvider>.value(
      value: _editor,
      child: PopScope(
        canPop: false,
        onPopInvoked: (didPop) async {
          if (didPop) return;
          if (await _confirmExitIfDirty() && mounted) Navigator.of(context).pop();
        },
        child: Scaffold(
          appBar: _EditorAppBar(
            onExit: () async {
              if (await _confirmExitIfDirty() && mounted) Navigator.of(context).pop();
            },
            onPreview: () {
              // This editor is landscape-only (SystemChrome.setPreferredOrientations
              // in initState above) — Preview must restore exactly that on
              // exit, not the app's general "allow portrait too" default,
              // or backing out flips the editor straight into portrait.
              Navigator.of(context).push(MaterialPageRoute(
                builder: (_) => DisplayModeScreen(
                  screenId: widget.screenId,
                  restoreOrientations: const [DeviceOrientation.landscapeLeft, DeviceOrientation.landscapeRight],
                ),
              ));
            },
          ),
          body: Consumer<EditorProvider>(
            builder: (context, editor, _) {
              final configuration = editor.configuration!;
              final renderContext = WidgetRenderContext(
                prayerTimes: _prayerTimes,
                jummah: _jummah,
                profile: _profile,
                venueLogoUrl: _profile?.profileImage,
                venueName: _profile?.venueTitle,
                isEditorPreview: true,
                designDefaults: _designDefaults,
                venue: _venue,
              );
              final selected = editor.selectedWidget;
              final selectedDef = selected == null ? null : _findWidgetDefinition(selected.type);
              final firstAreaKey = configuration.grid.areas.isEmpty ? null : configuration.grid.areas.first.key;
              // Target area for a newly-added widget, in priority order: the
              // currently-selected widget's area, an area the user explicitly
              // tapped on the canvas, then the grid's first area as a last resort.
              final targetAreaKey = selected?.areaKey ?? _selectedAreaKey ?? firstAreaKey;

              return Row(
                children: [
                  WidgetsPanel(
                    widgets: _widgetDefs,
                    currentAreaKey: targetAreaKey,
                    onAdd: (definition) {
                      // First design this widget type actually has (in the
                      // same order admin sorted them) — not every type has
                      // one named "default" (spec: prayer_times uses
                      // classic/card/minimal/bold/split, etc).
                      final typeDesigns = _designDefaults[definition.widgetKey];
                      final firstDesignKey = (typeDesigns != null && typeDesigns.isNotEmpty) ? typeDesigns.keys.first : null;
                      final newWidget = buildDefaultWidgetInstance(definition, targetAreaKey, firstDesignKey);
                      if (firstDesignKey != null) {
                        // Design properties must win here, not the other way
                        // around: buildDefaultWidgetInstance() already filled
                        // newWidget.properties with generic scaffolding
                        // (background_color: 'transparent', font_color:
                        // '#FFFFFF', ...). Spreading those last was
                        // overwriting whatever background/font color the
                        // chosen design actually specified — every newly
                        // added widget looked identical regardless of design,
                        // which is exactly "background/text color not
                        // working". Generic values now only fill in keys the
                        // design doesn't set.
                        newWidget.properties = {...newWidget.properties, ...typeDesigns![firstDesignKey]!};
                      }
                      editor.addWidget(newWidget);
                    },
                  ),
                  Expanded(
                    child: GestureDetector(
                      onTap: () => editor.selectWidget(null),
                      child: Container(
                        color: const Color(0xFF1A1A1A),
                        padding: const EdgeInsets.all(24),
                        alignment: Alignment.center,
                        child: CanvasView(
                          configuration: configuration,
                          renderContext: renderContext,
                          editable: true,
                          selectedWidgetId: editor.selectedWidgetId,
                          onSelect: editor.selectWidget,
                          onGeometryChange: editor.updateWidgetGeometry,
                          selectedAreaKey: targetAreaKey,
                          onSelectArea: (areaKey) => setState(() => _selectedAreaKey = areaKey),
                        ),
                      ),
                    ),
                  ),
                  if (selected != null && selectedDef != null)
                    PropertiesPanel(selected: selected, definition: selectedDef)
                  else
                    Container(
                      width: 260,
                      color: DisplayColors.surface,
                      alignment: Alignment.topCenter,
                      padding: const EdgeInsets.all(20),
                      child: const Text('Select a widget on the canvas to edit its properties, or add one from the left panel.', style: TextStyle(color: DisplayColors.textMuted, fontSize: 13)),
                    ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}

class _EditorAppBar extends StatelessWidget implements PreferredSizeWidget {
  final VoidCallback onExit;
  final VoidCallback onPreview;
  const _EditorAppBar({required this.onExit, required this.onPreview});

  @override
  Size get preferredSize => const Size.fromHeight(56);

  Future<void> _saveAndReport(BuildContext context, EditorProvider editor, String status) async {
    final ok = await editor.save(asStatus: status);
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(ok ? (status == 'published' ? 'Published.' : 'Draft saved.') : (editor.error ?? 'Could not save.'))),
    );
  }

  @override
  Widget build(BuildContext context) {
    final editor = context.watch<EditorProvider>();
    return AppBar(
      leading: IconButton(icon: const Icon(Icons.close), onPressed: onExit),
      title: Row(
        children: [
          Flexible(child: Text(editor.screenName, overflow: TextOverflow.ellipsis)),
          const SizedBox(width: 10),
          if (editor.isSaving)
            const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2))
          else if (editor.isDirty)
            const Icon(Icons.circle, size: 8, color: DisplayColors.warning)
          else
            const Icon(Icons.cloud_done_outlined, size: 16, color: DisplayColors.primary),
        ],
      ),
      actions: [
        IconButton(icon: const Icon(Icons.grid_view_outlined), tooltip: 'Grid Settings', onPressed: () => GridSettingsSheet.show(context)),
        TextButton(onPressed: onPreview, child: const Text('Preview')),
        TextButton(onPressed: () => _saveAndReport(context, editor, 'draft'), child: const Text('Save Draft')),
        Padding(
          padding: const EdgeInsets.only(right: 12),
          child: FilledButton(onPressed: () => _saveAndReport(context, editor, 'published'), child: const Text('Publish')),
        ),
      ],
    );
  }
}
