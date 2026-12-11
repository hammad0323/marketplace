import 'dart:async';
import 'package:flutter/foundation.dart';
import '../core/app_services.dart';
import '../models/screen_models.dart';

/// Drives the landscape screen editor (spec §14/§21): holds the working
/// configuration, the current selection, and autosaves to the API a couple
/// of seconds after the user stops editing so work is never lost if the app
/// is closed mid-edit.
class EditorProvider extends ChangeNotifier {
  final DisplayAppServices services;
  EditorProvider(this.services);

  int? screenId;
  String screenName = '';
  ScreenConfiguration? configuration;
  String? selectedWidgetId;
  bool isDirty = false;
  bool isSaving = false;
  String? error;
  DateTime? lastSavedAt;

  Timer? _autosaveTimer;

  void load(ScreenDetail detail) {
    screenId = detail.id;
    screenName = detail.name;
    configuration = detail.configuration;
    selectedWidgetId = null;
    isDirty = false;
    notifyListeners();
  }

  /// Null-safe lookup — every geometry/property mutation below goes through
  /// this instead of `firstWhere` so a stale id (e.g. a slider's onChanged
  /// firing just after the widget was deleted) is a silent no-op, not a crash.
  WidgetInstance? _findWidget(String id) {
    if (configuration == null) return null;
    for (final w in configuration!.widgets) {
      if (w.id == id) return w;
    }
    return null;
  }

  WidgetInstance? get selectedWidget =>
      selectedWidgetId == null ? null : _findWidget(selectedWidgetId!);

  void selectWidget(String? id) {
    selectedWidgetId = id;
    notifyListeners();
  }

  void _markDirtyAndScheduleAutosave() {
    isDirty = true;
    notifyListeners();
    _autosaveTimer?.cancel();
    _autosaveTimer = Timer(const Duration(seconds: 2), () => save());
  }

  void addWidget(WidgetInstance widget) {
    configuration?.widgets.add(widget);
    selectedWidgetId = widget.id;
    _markDirtyAndScheduleAutosave();
  }

  void removeWidget(String id) {
    configuration?.widgets.removeWhere((w) => w.id == id);
    if (selectedWidgetId == id) selectedWidgetId = null;
    _markDirtyAndScheduleAutosave();
  }

  void duplicateWidget(String id) {
    final source = _findWidget(id);
    if (source == null) return;
    final copy = source.clone();
    final newId = 'w-${DateTime.now().microsecondsSinceEpoch}';
    // Clamp against this widget's own size, not a flat 90 — a full-size
    // (w/h: 100) widget offset by +5 would otherwise sit 5% past its
    // column's right/bottom edge instead of being nudged within it. The
    // outer clamp(0, 100) guards against a corrupt w/h > 100 making the
    // inner bound negative, which would make .clamp itself throw.
    final maxX = (100.0 - copy.w).clamp(0.0, 100.0);
    final maxY = (100.0 - copy.h).clamp(0.0, 100.0);
    final duplicated = WidgetInstance(
      id: newId,
      type: copy.type,
      designKey: copy.designKey,
      areaKey: copy.areaKey,
      x: (copy.x + 5.0).clamp(0.0, maxX),
      y: (copy.y + 5.0).clamp(0.0, maxY),
      w: copy.w,
      h: copy.h,
      zIndex: copy.zIndex + 1,
      visible: copy.visible,
      properties: copy.properties,
    );
    configuration?.widgets.add(duplicated);
    selectedWidgetId = newId;
    _markDirtyAndScheduleAutosave();
  }

  void updateWidgetGeometry(String id,
      {double? x, double? y, double? w, double? h}) {
    final widget = _findWidget(id);
    if (widget == null) return;
    if (x != null) widget.x = x.clamp(0.0, 100.0 - widget.w);
    if (y != null) widget.y = y.clamp(0.0, 100.0 - widget.h);
    if (w != null) widget.w = w.clamp(5.0, 100.0);
    if (h != null) widget.h = h.clamp(5.0, 100.0);
    _markDirtyAndScheduleAutosave();
  }

  void updateWidgetProperty(String id, String key, dynamic value) {
    final widget = _findWidget(id);
    if (widget == null) return;
    widget.properties[key] = value;
    _markDirtyAndScheduleAutosave();
  }

  /// Explicitly switching designs (this method) must make the new design's
  /// look win — the user just picked it specifically to change how the
  /// widget looks. Overlaying it under the widget's existing properties (as
  /// the normal render merge does — database/JSON_SCHEMAS.md §4 — for
  /// tweaks made *after* a design is chosen) meant a stale background_color/
  /// font_size/border_radius left over from the *previous* design always won,
  /// so picking a different prayer_times or clock design visibly did
  /// nothing. Any field the new design doesn't define (show_iqama,
  /// prayers_to_show, custom text, etc.) is left exactly as the user set it.
  void updateWidgetDesign(
      String id, String designKey, Map<String, dynamic> defaultProperties) {
    final index = configuration?.widgets.indexWhere((w) => w.id == id) ?? -1;
    if (index == -1) return;
    final widget = configuration!.widgets[index];
    final mergedProperties = {...widget.properties, ...defaultProperties};
    configuration!.widgets[index] = WidgetInstance(
      id: widget.id,
      type: widget.type,
      designKey: designKey,
      areaKey: widget.areaKey,
      x: widget.x,
      y: widget.y,
      w: widget.w,
      h: widget.h,
      zIndex: widget.zIndex,
      visible: widget.visible,
      properties: mergedProperties,
    );
    _markDirtyAndScheduleAutosave();
  }

  void toggleWidgetVisible(String id) {
    final widget = _findWidget(id);
    if (widget == null) return;
    widget.visible = !widget.visible;
    _markDirtyAndScheduleAutosave();
  }

  void setBackgroundColor(String color) {
    if (configuration == null) return;
    final bg = configuration!.background.copyWith(type: 'color', color: color);
    _replaceBackground(bg);
  }

  void setBackgroundImage(int mediaId, String url) {
    if (configuration == null) return;
    final bg = configuration!.background
        .copyWith(type: 'image', imageMediaId: mediaId, imageUrl: url);
    _replaceBackground(bg);
  }

  void setGridBorderWidth(double width) {
    if (configuration == null) return;
    configuration =
        configuration!.copyWith(gridBorderWidth: width.clamp(0.0, 20.0));
    _markDirtyAndScheduleAutosave();
  }

  void setGridBorderColor(String color) {
    if (configuration == null) return;
    configuration = configuration!.copyWith(gridBorderColor: color);
    _markDirtyAndScheduleAutosave();
  }

  /// Background color for one specific grid area (column/row), independent
  /// of the whole-screen background set via [setBackgroundColor] — e.g. a
  /// sidebar column can be a different color than the rest of the screen.
  /// Pass `null` to clear it back to inheriting the screen background.
  void setAreaBackgroundColor(String areaKey, String? color) {
    if (configuration == null) return;
    final grid = configuration!.grid;
    final areas = [
      for (final area in grid.areas)
        area.key == areaKey
            ? area.copyWith(
                backgroundColor: color, clearBackgroundColor: color == null)
            : area,
    ];
    configuration = configuration!.copyWith(
        grid: GridConfig(cols: grid.cols, rows: grid.rows, areas: areas));
    _markDirtyAndScheduleAutosave();
  }

  void _replaceBackground(BackgroundConfig bg) {
    // copyWith, not a bare constructor call — this configuration also
    // carries gridBorderWidth/gridBorderColor now, which a plain
    // `ScreenConfiguration(...)` call here would silently reset to their
    // defaults on every background change.
    configuration = configuration!.copyWith(background: bg);
    _markDirtyAndScheduleAutosave();
  }

  Future<bool> save({String? asStatus}) async {
    if (screenId == null || configuration == null) return false;
    _autosaveTimer?.cancel();
    isSaving = true;
    notifyListeners();
    try {
      // "Save Draft" stores the design without changing what TVs show (and
      // without taking a live screen off air). Autosave / "Apply" keep the
      // app's existing behaviour: a published screen updates live.
      final draft = asStatus == 'draft';
      await services.screens.update(
        screenId!,
        configuration: configuration,
        status: draft ? null : asStatus,
        saveAsDraft: draft,
      );
      isDirty = false;
      lastSavedAt = DateTime.now();
      return true;
    } catch (e) {
      error = e.toString();
      return false;
    } finally {
      isSaving = false;
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _autosaveTimer?.cancel();
    super.dispose();
  }
}
