import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';
import '../../models/catalog_models.dart';
import '../../models/screen_models.dart';

const _iconMap = {
  'image': Icons.image_outlined,
  'text_fields': Icons.text_fields,
  'title': Icons.title,
  'view_carousel': Icons.view_carousel_outlined,
  'movie': Icons.movie_outlined,
  'schedule': Icons.access_time,
  'mosque': Icons.mosque_outlined,
  'groups': Icons.groups_outlined,
  'account_balance': Icons.account_balance_outlined,
  'info': Icons.info_outline,
  'campaign': Icons.campaign_outlined,
  'ticker': Icons.av_timer_outlined,
  'text_carousel': Icons.subtitles_outlined,
};

/// Left sidebar of the landscape editor (spec §14/§15). Tap a widget to add
/// it to the canvas — it lands inside the currently-selected widget's grid
/// area (or the grid's first area if nothing is selected) at a sensible
/// default size; drag it into place afterwards on the canvas.
class WidgetsPanel extends StatelessWidget {
  final List<WidgetDefinition> widgets;
  final String? currentAreaKey;
  final void Function(WidgetDefinition definition) onAdd;

  const WidgetsPanel({super.key, required this.widgets, required this.currentAreaKey, required this.onAdd});

  @override
  Widget build(BuildContext context) {
    return Container(
      // A bit wider than the 180 tried earlier — 2 columns at 180 left each
      // tile only ~72px of usable text width, tight enough for a long name
      // like "Announcement" or "Text Carousel" to feel cramped. 200 keeps the
      // canvas-space win over the original 220 while giving every label
      // comfortable room within its 2-line limit.
      width: 200,
      color: DisplayColors.surface,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Padding(
            padding: EdgeInsets.all(16),
            child: Text('Widgets', style: TextStyle(fontWeight: FontWeight.w700)),
          ),
          const Divider(height: 1),
          Expanded(
            // Icon on top, label below, in a 2-column grid — a horizontal
            // icon+label row (the old ListTile layout) left the label so
            // little width in this narrow panel that Flutter had nowhere to
            // wrap a word except mid-letter ("Im/ag/e"). Giving the whole
            // tile width to the label and letting it wrap across up to 2
            // lines fixes that regardless of panel width.
            child: GridView.builder(
              padding: const EdgeInsets.all(8),
              // A shorter aspect ratio (0.8, i.e. taller than wide) than
              // first tried (0.95) — the tightest tiles ("Text Carousel" +
              // its "Live data" line) were only a few pixels short of
              // overflowing at 0.95, which clips silently in release builds
              // instead of showing an obvious debug overflow banner. 0.8
              // gives every tile clear headroom.
              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 6, crossAxisSpacing: 6, childAspectRatio: 0.8),
              itemCount: widgets.length,
              itemBuilder: (context, index) {
                final w = widgets[index];
                return Material(
                  color: DisplayColors.background,
                  borderRadius: BorderRadius.circular(10),
                  child: InkWell(
                    borderRadius: BorderRadius.circular(10),
                    onTap: () => onAdd(w),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(_iconMap[w.icon] ?? Icons.widgets_outlined, color: DisplayColors.primary, size: 20),
                          const SizedBox(height: 6),
                          Text(
                            w.name,
                            textAlign: TextAlign.center,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 11, height: 1.2, fontWeight: FontWeight.w500),
                          ),
                          if (w.isDynamic) ...[
                            const SizedBox(height: 3),
                            const Text('Live data', style: TextStyle(fontSize: 9, color: DisplayColors.textMuted)),
                          ],
                        ],
                      ),
                    ),
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

/// `designKey` should be the widget type's first real available design (from
/// CatalogService.allDesigns()) when known — not every widget type actually
/// has a design literally named "default" (prayer_times/jummah/clock/
/// announcement don't), and PropertiesPanel's design dropdown crashes if the
/// stored designKey matches none of its items. Passing null falls back to
/// 'default', which PropertiesPanel will self-correct on first selection.
WidgetInstance buildDefaultWidgetInstance(WidgetDefinition definition, String? areaKey, [String? designKey]) {
  final properties = <String, dynamic>{
    'padding': 0.0,
    'margin': 0.0,
    'background_color': 'transparent',
    'border_radius': 0.0,
    'border_width': 0.0,
    'border_color': '#000000',
    'opacity': 1.0,
    'align': 'center',
    'font_family': 'Inter',
    'font_size': 22.0,
    'font_color': '#FFFFFF',
    'font_weight': '400',
  };
  for (final field in definition.fields) {
    properties[field.key] = field.defaultValue;
  }
  return WidgetInstance(
    id: 'w-${DateTime.now().microsecondsSinceEpoch}',
    type: definition.widgetKey,
    designKey: designKey ?? 'default',
    areaKey: areaKey,
    // Fill the whole column by default — the common case (one widget per
    // grid area) shouldn't require a manual resize every time. Drag the
    // corner handle down afterwards if the column needs to be shared.
    x: 0,
    y: 0,
    w: 100,
    h: 100,
    zIndex: 1,
    visible: true,
    properties: properties,
  );
}
