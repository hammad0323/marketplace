import 'package:flutter/material.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../../../core/constants.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/screen_models.dart';
import 'render_context.dart';
import 'widget_renderer.dart';

/// Renders a ScreenConfiguration to pixels. Used in BOTH the editor (editable:
/// true — tap to select, drag to move, handle to resize, spec §19) and the
/// full-screen DisplayModeScreen (editable: false) so what's designed is
/// pixel-for-pixel what's displayed. Always keeps the canvas.width/height
/// aspect ratio and scales via grid *units* rather than raw pixels, so a
/// screen built for 1920x1080 still lays out correctly at 1280x720 (spec §33).
class CanvasView extends StatelessWidget {
  final ScreenConfiguration configuration;
  final WidgetRenderContext renderContext;
  final bool editable;
  final String? selectedWidgetId;
  final void Function(String? id)? onSelect;
  final void Function(String id, {double? x, double? y, double? w, double? h})? onGeometryChange;

  /// Which grid area newly-added widgets should land in. Tapping empty space
  /// inside an area sets this via [onSelectArea] — without it, every widget
  /// added from the palette defaults to the same first area, which is the
  /// "I can only add widgets in one column" problem: a 2+ area grid (sidebar,
  /// split, etc.) had no way to target the second area until something was
  /// already placed there.
  final String? selectedAreaKey;
  final void Function(String areaKey)? onSelectArea;

  /// Display mode only: widgets currently hidden by playback rotation or
  /// schedules (see PlaybackCanvas). They stay mounted and fade out, so
  /// videos and images don't reload every time their turn comes round.
  final Set<String> hiddenWidgetIds;

  const CanvasView({
    super.key,
    required this.configuration,
    required this.renderContext,
    this.editable = false,
    this.selectedWidgetId,
    this.onSelect,
    this.onGeometryChange,
    this.selectedAreaKey,
    this.onSelectArea,
    this.hiddenWidgetIds = const {},
  });

  @override
  Widget build(BuildContext context) {
    final bg = configuration.background;

    return AspectRatio(
      aspectRatio: configuration.canvas.width / configuration.canvas.height,
      child: Container(
        clipBehavior: Clip.hardEdge,
        decoration: BoxDecoration(color: bg.type == 'color' ? (_parseColor(bg.color) ?? DisplayColors.canvasDark) : Colors.black),
        child: Stack(
          fit: StackFit.expand,
          children: [
            if (bg.type == 'image' && (bg.imageUrl ?? '').isNotEmpty)
              Opacity(
                opacity: bg.opacity,
                child: CachedNetworkImage(imageUrl: DisplayAppConfig.resolveMediaUrl(bg.imageUrl), fit: bg.fit == 'contain' ? BoxFit.contain : BoxFit.cover),
              ),
            LayoutBuilder(
              builder: (context, constraints) {
                final grid = configuration.grid;
                final unitW = constraints.maxWidth / grid.cols;
                final unitH = constraints.maxHeight / grid.rows;

                // However big this canvas is actually rendering right now
                // (a cramped editor pane on a phone, a full tablet window,
                // the real signage display at its native resolution) versus
                // the reference resolution the screen was designed at — see
                // WidgetRenderContext.canvasScale. Recomputed on every
                // layout, so rotating the device or resizing the editor
                // window keeps text proportionally correct automatically.
                final scaledRenderContext = renderContext.withCanvasScale(constraints.maxWidth / configuration.canvas.width);

                final sorted = [...configuration.widgets]..sort((a, b) => a.zIndex.compareTo(b.zIndex));
                final realBorderWidth = configuration.gridBorderWidth;
                final realBorderColor = _parseColor(configuration.gridBorderColor) ?? Colors.white;

                return Stack(
                  children: [
                    // Per-area background color — independent of the whole
                    // screen's background set in Grid Settings. Rendered
                    // identically whether editable or not, and underneath
                    // everything else, so it never covers the border layer
                    // or the widgets themselves.
                    for (final area in grid.areas)
                      if (area.backgroundColor != null)
                        Positioned(
                          left: area.x * unitW,
                          top: area.y * unitH,
                          width: area.w * unitW,
                          height: area.h * unitH,
                          child: IgnorePointer(child: Container(color: _parseColor(area.backgroundColor) ?? Colors.transparent)),
                        ),
                    // The actual, saved grid border — rendered identically
                    // whether editable or not, so display mode always shows
                    // exactly what was set up in the editor.
                    if (realBorderWidth > 0)
                      for (final area in grid.areas)
                        Positioned(
                          left: area.x * unitW,
                          top: area.y * unitH,
                          width: area.w * unitW,
                          height: area.h * unitH,
                          child: IgnorePointer(
                            child: Container(decoration: BoxDecoration(border: Border.all(color: realBorderColor, width: realBorderWidth))),
                          ),
                        ),
                    if (editable)
                      for (final area in grid.areas)
                        Positioned(
                          left: area.x * unitW,
                          top: area.y * unitH,
                          width: area.w * unitW,
                          height: area.h * unitH,
                          child: GestureDetector(
                            behavior: HitTestBehavior.opaque,
                            onTap: () {
                              // Deselect whatever widget was active first —
                              // otherwise targetAreaKey upstream keeps
                              // preferring the (still-selected) widget's own
                              // area over this tap, and switching columns
                              // silently does nothing until you deselect by
                              // some other means first.
                              onSelect?.call(null);
                              onSelectArea?.call(area.key);
                            },
                            child: Container(
                              decoration: BoxDecoration(
                                border: Border.all(
                                  // A faint helper outline only when no real
                                  // border is configured yet — once one is,
                                  // the layer above already shows it, so
                                  // don't double it up here.
                                  color: area.key == selectedAreaKey ? DisplayColors.primary : (realBorderWidth == 0 ? Colors.white.withOpacity(0.15) : Colors.transparent),
                                  width: area.key == selectedAreaKey ? 2 : (realBorderWidth == 0 ? 1 : 0),
                                ),
                              ),
                            ),
                          ),
                        ),
                    for (final w in sorted)
                      _PositionedWidget(
                        widgetInstance: w,
                        area: grid.areaByKey(w.areaKey),
                        unitW: unitW,
                        unitH: unitH,
                        // Keeps a widget's own box inside the column border
                        // instead of sitting flush on top of it (which reads
                        // as the widget "cutting" the border line) — the
                        // border's stroke occupies this many pixels along
                        // each edge of the area, so that's exactly how much
                        // a widget's placeable area must shrink by.
                        borderInset: realBorderWidth,
                        editable: editable,
                        selected: editable && w.id == selectedWidgetId,
                        onSelect: (id) {
                          onSelect?.call(id);
                          if (w.areaKey != null) onSelectArea?.call(w.areaKey!);
                        },
                        onGeometryChange: onGeometryChange,
                        renderContext: scaledRenderContext,
                        hidden: !editable && hiddenWidgetIds.contains(w.id),
                      ),
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  Color? _parseColor(String? hex) {
    if (hex == null || hex.isEmpty) return null;
    try {
      var h = hex.replaceFirst('#', '');
      if (h.length == 6) h = 'FF$h';
      return Color(int.parse(h, radix: 16));
    } catch (_) {
      return null;
    }
  }
}

class _PositionedWidget extends StatefulWidget {
  final WidgetInstance widgetInstance;
  final GridArea? area;
  final double unitW;
  final double unitH;
  final double borderInset;
  final bool editable;
  final bool selected;
  final void Function(String id)? onSelect;
  final void Function(String id, {double? x, double? y, double? w, double? h})? onGeometryChange;
  final WidgetRenderContext renderContext;
  final bool hidden;

  const _PositionedWidget({
    required this.widgetInstance,
    required this.area,
    required this.unitW,
    required this.unitH,
    this.borderInset = 0,
    required this.editable,
    required this.selected,
    required this.onSelect,
    required this.onGeometryChange,
    required this.renderContext,
    this.hidden = false,
  });

  @override
  State<_PositionedWidget> createState() => _PositionedWidgetState();
}

class _PositionedWidgetState extends State<_PositionedWidget> {
  // True for exactly as long as a finger is actively moving/resizing this
  // widget. While true we use a plain Positioned (tracks the touch 1:1, no
  // lag) — an AnimatedPositioned here would make the widget visibly trail
  // behind the finger by its animation duration, which reads as laggy, not
  // smooth. Once the gesture ends we switch to AnimatedPositioned so any
  // *other* cause of a position change (undo, another device, whatever)
  // eases in instead of snapping.
  bool _isDragging = false;

  // The TRUE (unrounded) position/size while a drag or resize is in
  // progress — accumulated from every pixel of finger movement so dragging
  // stays fully responsive, but what's actually sent to EditorProvider (and
  // so saved/displayed) is rounded to the nearest whole percent. Precise
  // pixel-level placement with bare fingers on a small canvas was exactly
  // "very difficult dragging and adjusting size" — snapping to a 1% grid
  // makes alignment predictable without losing any drag smoothness, since
  // the raw accumulator (not the rounded widgetInstance value) is what each
  // new delta adds onto.
  double? _rawX, _rawY, _rawW, _rawH;

  @override
  Widget build(BuildContext context) {
    final widgetInstance = widget.widgetInstance;
    final area = widget.area;
    final unitW = widget.unitW;
    final unitH = widget.unitH;
    final editable = widget.editable;
    final selected = widget.selected;
    final onSelect = widget.onSelect;
    final onGeometryChange = widget.onGeometryChange;

    // Fall back to the full canvas if the area was deleted from the grid
    // after this widget was placed (defensive — shouldn't normally happen).
    final rawLeft = (area?.x ?? 0) * unitW;
    final rawTop = (area?.y ?? 0) * unitH;
    final rawWidth = (area?.w ?? (unitW > 0 ? 100 : 1)) * unitW;
    final rawHeight = (area?.h ?? (unitH > 0 ? 100 : 1)) * unitH;

    // Shrink the placeable area by the grid border's own stroke width so a
    // widget filling its column sits inside the border instead of covering
    // it (never more than 40% of the area, so a huge border width on a tiny
    // column can't invert the usable space).
    final inset = widget.borderInset.clamp(0, (rawWidth < rawHeight ? rawWidth : rawHeight) * 0.4);
    final areaLeft = rawLeft + inset;
    final areaTop = rawTop + inset;
    final areaWidth = (rawWidth - inset * 2).clamp(0, double.infinity);
    final areaHeight = (rawHeight - inset * 2).clamp(0, double.infinity);

    final left = areaLeft + widgetInstance.x / 100 * areaWidth;
    final top = areaTop + widgetInstance.y / 100 * areaHeight;
    final width = widgetInstance.w / 100 * areaWidth;
    final height = widgetInstance.h / 100 * areaHeight;

    // ClipRect: a widget's own geometry is already clamped to stay inside
    // its area (EditorProvider.updateWidgetGeometry), but that only bounds
    // the *box* — a rotated image or an oversized child could still paint
    // past its edges. This guarantees nothing ever renders outside a
    // widget's own box, and therefore never outside its column either.
    Widget content = ClipRect(child: WidgetRenderer(instance: widgetInstance, context_: widget.renderContext));

    if (!editable) {
      final anim = '${widgetInstance.properties['animation'] ?? 'fade'}';
      final hidden = widget.hidden;
      final d = anim == 'none' ? Duration.zero : const Duration(milliseconds: 600);
      content = IgnorePointer(
        ignoring: hidden,
        child: AnimatedOpacity(
          opacity: hidden ? 0 : 1,
          duration: d,
          curve: Curves.easeInOut,
          child: AnimatedSlide(
            offset: !hidden
                ? Offset.zero
                : anim == 'slide_up'
                    ? const Offset(0, 0.06)
                    : anim == 'slide_left'
                        ? const Offset(0.06, 0)
                        : Offset.zero,
            duration: d,
            curve: Curves.easeOut,
            child: AnimatedScale(scale: hidden && anim == 'zoom' ? 0.94 : 1, duration: d, curve: Curves.easeOut, child: content),
          ),
        ),
      );
      return AnimatedPositioned(
        duration: const Duration(milliseconds: 120),
        curve: Curves.easeOut,
        left: left,
        top: top,
        width: width,
        height: height,
        child: content,
      );
    }

    final child = GestureDetector(
      onTap: () => onSelect?.call(widgetInstance.id),
      onPanStart: (_) => setState(() {
        _isDragging = true;
        _rawX = widgetInstance.x;
        _rawY = widgetInstance.y;
      }),
      onPanEnd: (_) => setState(() {
        _isDragging = false;
        _rawX = null;
        _rawY = null;
      }),
      onPanCancel: () => setState(() {
        _isDragging = false;
        _rawX = null;
        _rawY = null;
      }),
      onPanUpdate: (details) {
        _rawX = (_rawX ?? widgetInstance.x) + details.delta.dx / areaWidth * 100;
        _rawY = (_rawY ?? widgetInstance.y) + details.delta.dy / areaHeight * 100;
        onGeometryChange?.call(widgetInstance.id, x: _rawX!.roundToDouble(), y: _rawY!.roundToDouble());
      },
      child: Container(
        decoration: selected ? BoxDecoration(border: Border.all(color: DisplayColors.primary, width: 2)) : null,
        // Extra margin so the resize handle (anchored just outside the
        // bottom-right corner) has room to sit without being clipped by
        // this widget's own Positioned bounds.
        margin: selected ? const EdgeInsets.only(right: 18, bottom: 18) : EdgeInsets.zero,
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            Positioned.fill(child: content),
            if (selected)
              Positioned(
                right: -16,
                bottom: -16,
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onPanStart: (_) {
                    _rawW = widgetInstance.w;
                    _rawH = widgetInstance.h;
                  },
                  onPanUpdate: (details) {
                    _rawW = (_rawW ?? widgetInstance.w) + details.delta.dx / areaWidth * 100;
                    _rawH = (_rawH ?? widgetInstance.h) + details.delta.dy / areaHeight * 100;
                    onGeometryChange?.call(widgetInstance.id, w: _rawW!.roundToDouble(), h: _rawH!.roundToDouble());
                  },
                  onPanEnd: (_) {
                    _rawW = null;
                    _rawH = null;
                  },
                  onPanCancel: () {
                    _rawW = null;
                    _rawH = null;
                  },
                  // 36px physical handle plus generous invisible padding
                  // makes it easy to grab with a fingertip — the old 26px
                  // circle inside a 40px pad was still frequently missed on
                  // a cramped editor canvas.
                  child: Container(
                    width: 48,
                    height: 48,
                    alignment: Alignment.center,
                    color: Colors.transparent,
                    child: Container(
                      width: 36,
                      height: 36,
                      decoration: BoxDecoration(
                        color: DisplayColors.primary,
                        shape: BoxShape.circle,
                        border: Border.all(color: Colors.white, width: 2),
                        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.3), blurRadius: 4)],
                      ),
                      child: const Icon(Icons.open_in_full, size: 18, color: Colors.white),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );

    // Plain Positioned while actively dragging so the widget tracks the
    // finger exactly with no animation lag; AnimatedPositioned otherwise so
    // any other cause of a position change (e.g. a resize from the handle,
    // or a design switch) eases in smoothly instead of snapping.
    if (_isDragging) {
      return Positioned(left: left, top: top, width: width, height: height, child: child);
    }
    return AnimatedPositioned(
      duration: const Duration(milliseconds: 120),
      curve: Curves.easeOut,
      left: left,
      top: top,
      width: width,
      height: height,
      child: child,
    );
  }
}
