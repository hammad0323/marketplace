import 'package:flutter/material.dart';
import 'package:flutter_colorpicker/flutter_colorpicker.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/catalog_models.dart';
import '../../models/screen_models.dart';
import '../../state/editor_provider.dart';
import 'canvas/prop_helpers.dart';

/// Right sidebar of the landscape editor (spec §14/§17). Fully schema-driven:
/// the widget-specific fields come from `WidgetDefinition.fields` (fetched
/// from widgets.php), so admin can add a new configurable property to a
/// widget type without an app release (spec §46).
class PropertiesPanel extends StatefulWidget {
  final WidgetInstance selected;
  final WidgetDefinition definition;

  const PropertiesPanel({super.key, required this.selected, required this.definition});

  @override
  State<PropertiesPanel> createState() => _PropertiesPanelState();
}

class _PropertiesPanelState extends State<PropertiesPanel> {
  List<WidgetDesignOption>? _designs;
  bool _uploading = false;

  @override
  void initState() {
    super.initState();
    _loadDesigns();
  }

  @override
  void didUpdateWidget(covariant PropertiesPanel oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.selected.type != widget.selected.type) _loadDesigns();
  }

  Future<void> _loadDesigns() async {
    setState(() => _designs = null);
    try {
      final designs = await context.read<DisplayAppServices>().catalog.designsFor(widget.selected.type);
      if (!mounted) return;
      setState(() => _designs = designs);
      // Correct an invalid stored designKey (e.g. a widget added before this
      // fix, still carrying the old hard-coded "default") once we actually
      // know what designs this widget type has — not just in the dropdown
      // display, but in the saved configuration itself.
      if (designs.isNotEmpty && !designs.any((d) => d.designKey == widget.selected.designKey)) {
        context.read<EditorProvider>().updateWidgetDesign(widget.selected.id, designs.first.designKey, designs.first.defaultProperties);
      }
    } catch (_) {
      if (mounted) setState(() => _designs = []);
    }
  }

  /// Every image/video field in the widget schema stores its value under the
  /// same two keys ('media_id' + 'media_url'), so this needs no per-field key.
  Future<void> _pickAndUploadImage({String urlKey = 'media_url', String idKey = 'media_id'}) async {
    final picker = ImagePicker();
    final file = await picker.pickImage(source: ImageSource.gallery, imageQuality: 90);
    if (file == null) return;
    setState(() => _uploading = true);
    try {
      final media = await context.read<DisplayAppServices>().media.upload(file.path);
      final editor = context.read<EditorProvider>();
      editor.updateWidgetProperty(widget.selected.id, urlKey, media.url);
      editor.updateWidgetProperty(widget.selected.id, idKey, media.id);
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Upload failed: $e')));
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _pickColor(String propertyKey, Color current) async {
    Color picked = current;
    final result = await showDialog<Color>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Choose color'),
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
      final hex = '#${result.value.toRadixString(16).substring(2).toUpperCase()}';
      context.read<EditorProvider>().updateWidgetProperty(widget.selected.id, propertyKey, hex);
    }
  }

  Future<void> _applyNow(BuildContext context, EditorProvider editor) async {
    final ok = await editor.save();
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(ok ? 'Changes applied.' : (editor.error ?? 'Could not apply changes.')), duration: const Duration(seconds: 2)),
    );
  }

  @override
  Widget build(BuildContext context) {
    final editor = context.watch<EditorProvider>();
    final props = widget.selected.properties;

    return Container(
      // Narrower than before (was 300) to give the canvas more room in the
      // landscape editor.
      width: 260,
      color: DisplayColors.surface,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              children: [
                Expanded(child: Text(widget.definition.name, style: const TextStyle(fontWeight: FontWeight.w700))),
                IconButton(icon: const Icon(Icons.content_copy, size: 18), tooltip: 'Duplicate', onPressed: () => editor.duplicateWidget(widget.selected.id)),
                IconButton(icon: const Icon(Icons.delete_outline, size: 18, color: DisplayColors.danger), tooltip: 'Delete', onPressed: () => editor.removeWidget(widget.selected.id)),
              ],
            ),
          ),
          // Always visible (outside the scrollable list below) — every
          // change in this panel already applies live to the canvas as you
          // make it, but this gives an explicit, unmissable way to push it
          // to the server right away instead of waiting for the 2s autosave.
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: editor.isSaving ? null : () => _applyNow(context, editor),
                icon: editor.isSaving
                    ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Icon(Icons.check, size: 18),
                label: Text(editor.isSaving ? 'Applying…' : 'Apply'),
              ),
            ),
          ),
          const Divider(height: 1),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_uploading) const LinearProgressIndicator(),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  dense: true,
                  title: const Text('Visible'),
                  value: widget.selected.visible,
                  onChanged: (_) => editor.toggleWidgetVisible(widget.selected.id),
                ),
                if (_designs != null && _designs!.length > 1) ...[
                  const _SectionLabel('Design'),
                  DropdownButtonFormField<String>(
                    // DropdownButtonFormField crashes (an assertion, not a
                    // graceful ignore) if `value` doesn't match exactly one
                    // item — which happens whenever the saved designKey isn't
                    // one this widget type actually has (e.g. every widget
                    // used to default to designKey "default", but
                    // prayer_times/jummah/clock/announcement don't have a
                    // design named that). Fall back to the first real design
                    // instead of trusting the stored value blindly.
                    value: _designs!.any((d) => d.designKey == widget.selected.designKey)
                        ? widget.selected.designKey
                        : _designs!.first.designKey,
                    items: [for (final d in _designs!) DropdownMenuItem(value: d.designKey, child: Text(d.name))],
                    onChanged: (value) {
                      if (value == null) return;
                      final design = _designs!.firstWhere((d) => d.designKey == value);
                      editor.updateWidgetDesign(widget.selected.id, value, design.defaultProperties);
                    },
                  ),
                  const SizedBox(height: 16),
                ],

                // --- widget-specific fields (schema-driven) ---
                for (final field in widget.definition.fields) ...[
                  _SectionLabel(field.label),
                  _buildFieldControl(context, editor, field, props),
                  const SizedBox(height: 12),
                ],

                const Divider(height: 32),
                ..._playbackSection(context, editor, props),

                const Divider(height: 32),
                const _SectionLabel('Position (% of area)'),
                _numberRow('X', widget.selected.x, (v) => editor.updateWidgetGeometry(widget.selected.id, x: v)),
                _numberRow('Y', widget.selected.y, (v) => editor.updateWidgetGeometry(widget.selected.id, y: v)),
                _numberRow('Width', widget.selected.w, (v) => editor.updateWidgetGeometry(widget.selected.id, w: v)),
                _numberRow('Height', widget.selected.h, (v) => editor.updateWidgetGeometry(widget.selected.id, h: v)),

                const Divider(height: 32),
                const _SectionLabel('Style'),
                _sliderRow('Font size', propDouble(props, 'font_size', 22), 8, 120, (v) => editor.updateWidgetProperty(widget.selected.id, 'font_size', v)),
                _colorRow(context, 'Font color', propColor(props, 'font_color', Colors.white), (c) => _pickColor('font_color', c)),
                DropdownButtonFormField<String>(
                  // A design's saved font_weight (e.g. "500" on the clock's
                  // "Elegant Serif" design) can be a value this fixed list
                  // doesn't offer — snap to the closest option instead of
                  // crashing (same class of bug as the widget-design picker).
                  value: _nearestFontWeight(propString(props, 'font_weight', '400')),
                  decoration: const InputDecoration(labelText: 'Font weight'),
                  items: const [
                    DropdownMenuItem(value: '300', child: Text('Light')),
                    DropdownMenuItem(value: '400', child: Text('Regular')),
                    DropdownMenuItem(value: '600', child: Text('Semi-bold')),
                    DropdownMenuItem(value: '700', child: Text('Bold')),
                    DropdownMenuItem(value: '800', child: Text('Extra bold')),
                  ],
                  onChanged: (v) => editor.updateWidgetProperty(widget.selected.id, 'font_weight', v),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  value: const ['left', 'center', 'right'].contains(props['align']) ? props['align'] as String : 'center',
                  decoration: const InputDecoration(labelText: 'Alignment'),
                  items: const [
                    DropdownMenuItem(value: 'left', child: Text('Left')),
                    DropdownMenuItem(value: 'center', child: Text('Center')),
                    DropdownMenuItem(value: 'right', child: Text('Right')),
                  ],
                  onChanged: (v) => editor.updateWidgetProperty(widget.selected.id, 'align', v),
                ),
                const SizedBox(height: 12),
                _colorRow(context, 'Background', propColor(props, 'background_color', Colors.transparent), (c) => _pickColor('background_color', c)),
                _sliderRow('Border radius', propDouble(props, 'border_radius', 0), 0, 60, (v) => editor.updateWidgetProperty(widget.selected.id, 'border_radius', v)),
                _sliderRow('Opacity', propDouble(props, 'opacity', 1), 0, 1, (v) => editor.updateWidgetProperty(widget.selected.id, 'opacity', v)),
                _sliderRow('Padding', propDouble(props, 'padding', 0), 0, 60, (v) => editor.updateWidgetProperty(widget.selected.id, 'padding', v)),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildFieldControl(BuildContext context, EditorProvider editor, WidgetFieldSchema field, Map<String, dynamic> props) {
    void set(dynamic value) => editor.updateWidgetProperty(widget.selected.id, field.key, value);

    switch (field.type) {
      case 'text':
        return TextFormField(
          initialValue: propString(props, field.key, ''),
          onChanged: set,
          decoration: const InputDecoration(isDense: true),
        );
      case 'textarea':
        return TextFormField(
          initialValue: propString(props, field.key, ''),
          onChanged: set,
          maxLines: 4,
          decoration: const InputDecoration(isDense: true),
        );
      case 'rich_text':
        return TextFormField(
          initialValue: propString(props, field.key, ''),
          onChanged: set,
          maxLines: 6,
          decoration: const InputDecoration(
            isDense: true,
            helperText: 'Basic formatting: <b>bold</b>, <i>italic</i>, <br> for a new line',
            helperMaxLines: 2,
          ),
        );
      case 'number':
        return TextFormField(
          initialValue: propDouble(props, field.key, 0).toString(),
          keyboardType: TextInputType.number,
          onChanged: (v) => set(double.tryParse(v) ?? 0),
          decoration: const InputDecoration(isDense: true),
        );
      case 'boolean':
        return SwitchListTile(
          contentPadding: EdgeInsets.zero,
          dense: true,
          value: propBool(props, field.key, field.defaultValue == true),
          onChanged: set,
          title: Text(field.label, style: const TextStyle(fontSize: 13)),
        );
      case 'slider':
        return _sliderRow('', propDouble(props, field.key, (field.defaultValue ?? 0).toDouble()), (field.min ?? 0).toDouble(), (field.max ?? 100).toDouble(), set);
      case 'select':
        final options = field.options ?? [];
        final currentValue = propString(props, field.key, options.isNotEmpty ? options.first : '');
        return DropdownButtonFormField<String>(
          // Same defensive fallback as the other dropdowns above — a saved
          // value that isn't (or is no longer) one of this field's options
          // must not be passed straight to `value`, or the dropdown crashes.
          value: options.contains(currentValue) ? currentValue : (options.isNotEmpty ? options.first : null),
          items: [for (final o in options) DropdownMenuItem(value: o, child: Text(o))],
          onChanged: set,
        );
      case 'multiselect':
        final options = field.options ?? [];
        final selected = propStringList(props, field.key, (field.defaultValue as List?)?.map((e) => e.toString()).toList() ?? []);
        return Wrap(
          spacing: 6,
          children: [
            for (final o in options)
              FilterChip(
                label: Text(o, style: const TextStyle(fontSize: 11)),
                selected: selected.contains(o),
                onSelected: (isSelected) {
                  final next = [...selected];
                  isSelected ? next.add(o) : next.remove(o);
                  set(next);
                },
              ),
          ],
        );
      case 'color':
        return _colorRow(context, '', propColor(props, field.key, Colors.white), (c) => _pickColor(field.key, c));
      case 'image':
        final url = propString(props, 'media_url', '');
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (url.isNotEmpty)
              ClipRRect(
                borderRadius: BorderRadius.circular(8),
                child: Image.network(DisplayAppConfig.resolveMediaUrl(url), height: 80, width: double.infinity, fit: BoxFit.cover),
              ),
            const SizedBox(height: 6),
            OutlinedButton.icon(onPressed: _pickAndUploadImage, icon: const Icon(Icons.upload, size: 16), label: const Text('Choose image')),
          ],
        );
      case 'date':
        final current = props[field.key] as String?;
        return OutlinedButton(
          onPressed: () async {
            final picked = await showDatePicker(context: context, initialDate: DateTime.now(), firstDate: DateTime(2020), lastDate: DateTime(2100));
            if (picked != null) set(picked.toIso8601String().split('T').first);
          },
          child: Text(current ?? 'Set date'),
        );
      case 'slides':
        final slides = (props[field.key] as List?) ?? [];
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (int i = 0; i < slides.length; i++)
              ListTile(
                dense: true,
                contentPadding: EdgeInsets.zero,
                leading: ClipRRect(
                  borderRadius: BorderRadius.circular(4),
                  child: Image.network(DisplayAppConfig.resolveMediaUrl(slides[i]['media_url']), width: 40, height: 40, fit: BoxFit.cover),
                ),
                title: Text('Slide ${i + 1}', style: const TextStyle(fontSize: 12)),
                trailing: IconButton(
                  icon: const Icon(Icons.close, size: 16),
                  onPressed: () {
                    final next = [...slides]..removeAt(i);
                    set(next);
                  },
                ),
              ),
            OutlinedButton.icon(
              onPressed: () async {
                final picker = ImagePicker();
                final file = await picker.pickImage(source: ImageSource.gallery, imageQuality: 90);
                if (file == null) return;
                setState(() => _uploading = true);
                try {
                  final media = await context.read<DisplayAppServices>().media.upload(file.path);
                  final next = [...slides, {'media_id': media.id, 'media_url': media.url}];
                  set(next);
                } finally {
                  if (mounted) setState(() => _uploading = false);
                }
              },
              icon: const Icon(Icons.add_photo_alternate_outlined, size: 16),
              label: const Text('Add slide'),
            ),
          ],
        );
      case 'text_slides':
        final slides = (props[field.key] as List?) ?? [];
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (int i = 0; i < slides.length; i++)
              Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: Row(
                  children: [
                    Expanded(
                      child: TextFormField(
                        initialValue: (slides[i] is Map ? slides[i]['text'] : slides[i])?.toString() ?? '',
                        decoration: InputDecoration(isDense: true, hintText: 'Slide ${i + 1}'),
                        onChanged: (v) {
                          final next = [...slides];
                          next[i] = {'text': v};
                          set(next);
                        },
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.close, size: 16),
                      onPressed: () {
                        final next = [...slides]..removeAt(i);
                        set(next);
                      },
                    ),
                  ],
                ),
              ),
            OutlinedButton.icon(
              onPressed: () {
                final next = [...slides, {'text': ''}];
                set(next);
              },
              icon: const Icon(Icons.add, size: 16),
              label: const Text('Add slide'),
            ),
          ],
        );
      default:
        return const SizedBox.shrink();
    }
  }

  static const _timeFormatTypes = {'clock', 'date_time', 'prayer_times', 'next_prayer', 'jummah'};
  static const _dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

  /// Same playback options as the web Display Manager: how long the widget
  /// shows when it shares its zone with others, how it appears, and on which
  /// days / hours it is shown at all.
  List<Widget> _playbackSection(BuildContext context, EditorProvider editor, Map<String, dynamic> props) {
    final id = widget.selected.id;
    final type = widget.selected.type;
    final animation = propString(props, 'animation', 'fade');
    final days = ((props['schedule_days'] as List?) ?? const []).map((e) => int.tryParse(e.toString()) ?? -1).where((d) => d >= 0 && d <= 6).toSet();
    final start = propString(props, 'schedule_start', '');
    final end = propString(props, 'schedule_end', '');

    Future<void> pickTime(String key, String current) async {
      final parts = current.split(':');
      final initial = parts.length == 2
          ? TimeOfDay(hour: int.tryParse(parts[0]) ?? 0, minute: int.tryParse(parts[1]) ?? 0)
          : const TimeOfDay(hour: 9, minute: 0);
      final picked = await showTimePicker(context: context, initialTime: initial);
      if (picked == null) return;
      final hh = picked.hour.toString().padLeft(2, '0');
      final mm = picked.minute.toString().padLeft(2, '0');
      editor.updateWidgetProperty(id, key, '$hh:$mm');
    }

    return [
      const _SectionLabel('Playback'),
      _sliderRow('Show for (s)', propDouble(props, 'duration_seconds', 10), 3, 120,
          (v) => editor.updateWidgetProperty(id, 'duration_seconds', v.roundToDouble())),
      const Text('Used when several widgets share one zone: they take turns.',
          style: TextStyle(fontSize: 11, color: DisplayColors.textMuted)),
      const SizedBox(height: 8),
      DropdownButtonFormField<String>(
        value: const ['fade', 'slide_up', 'slide_left', 'zoom', 'none'].contains(animation) ? animation : 'fade',
        decoration: const InputDecoration(labelText: 'Animation'),
        items: const [
          DropdownMenuItem(value: 'fade', child: Text('Fade')),
          DropdownMenuItem(value: 'slide_up', child: Text('Slide up')),
          DropdownMenuItem(value: 'slide_left', child: Text('Slide left')),
          DropdownMenuItem(value: 'zoom', child: Text('Zoom')),
          DropdownMenuItem(value: 'none', child: Text('None')),
        ],
        onChanged: (v) => editor.updateWidgetProperty(id, 'animation', v),
      ),
      const SizedBox(height: 12),
      const Text('Show on (none selected = every day)', style: TextStyle(fontSize: 12)),
      Wrap(
        spacing: 4,
        children: [
          for (int d = 0; d < 7; d++)
            FilterChip(
              label: Text(_dayNames[d], style: const TextStyle(fontSize: 11)),
              selected: days.contains(d),
              onSelected: (on) {
                final next = {...days};
                on ? next.add(d) : next.remove(d);
                editor.updateWidgetProperty(id, 'schedule_days', (next.toList()..sort()));
              },
            ),
        ],
      ),
      Row(
        children: [
          Expanded(child: OutlinedButton(onPressed: () => pickTime('schedule_start', start), child: Text(start.isEmpty ? 'From' : 'From $start'))),
          const SizedBox(width: 6),
          Expanded(child: OutlinedButton(onPressed: () => pickTime('schedule_end', end), child: Text(end.isEmpty ? 'Until' : 'Until $end'))),
          if (start.isNotEmpty || end.isNotEmpty)
            IconButton(
              tooltip: 'All day',
              icon: const Icon(Icons.close, size: 16),
              onPressed: () {
                editor.updateWidgetProperty(id, 'schedule_start', '');
                editor.updateWidgetProperty(id, 'schedule_end', '');
              },
            ),
        ],
      ),
      if (_timeFormatTypes.contains(type)) ...[
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          value: const ['12', '12ampm', '24'].contains(propString(props, 'time_format', '12')) ? propString(props, 'time_format', '12') : '12',
          decoration: const InputDecoration(labelText: 'Time format'),
          items: const [
            DropdownMenuItem(value: '12', child: Text('12-hour (5:30)')),
            DropdownMenuItem(value: '12ampm', child: Text('12-hour with AM/PM')),
            DropdownMenuItem(value: '24', child: Text('24-hour (17:30)')),
          ],
          onChanged: (v) => editor.updateWidgetProperty(id, 'time_format', v),
        ),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          dense: true,
          title: const Text('Grow text to fill the box'),
          value: propBool(props, 'auto_fit', true),
          onChanged: (v) => editor.updateWidgetProperty(id, 'auto_fit', v),
        ),
      ],
    ];
  }

  Widget _numberRow(String label, double value, void Function(double) onChanged) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          SizedBox(width: 60, child: Text(label, style: const TextStyle(fontSize: 12, color: DisplayColors.textMuted))),
          Expanded(
            child: Slider(value: value.clamp(0, 100), min: 0, max: 100, onChanged: onChanged),
          ),
          SizedBox(width: 40, child: Text(value.round().toString(), textAlign: TextAlign.end)),
        ],
      ),
    );
  }

  Widget _sliderRow(String label, double value, double min, double max, void Function(double) onChanged) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          if (label.isNotEmpty) SizedBox(width: 90, child: Text(label, style: const TextStyle(fontSize: 12, color: DisplayColors.textMuted))),
          Expanded(child: Slider(value: value.clamp(min, max), min: min, max: max, onChanged: onChanged)),
          SizedBox(width: 40, child: Text(value.toStringAsFixed(max <= 1 ? 2 : 0), textAlign: TextAlign.end)),
        ],
      ),
    );
  }

  Widget _colorRow(BuildContext context, String label, Color value, void Function(Color) onTap) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          if (label.isNotEmpty) Expanded(child: Text(label, style: const TextStyle(fontSize: 13))),
          GestureDetector(
            onTap: () => onTap(value),
            child: Container(
              width: 28, height: 28,
              decoration: BoxDecoration(color: value, border: Border.all(color: DisplayColors.border), borderRadius: BorderRadius.circular(6)),
            ),
          ),
        ],
      ),
    );
  }
}

class _SectionLabel extends StatelessWidget {
  final String text;
  const _SectionLabel(this.text);
  @override
  Widget build(BuildContext context) {
    if (text.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Text(text, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: DisplayColors.textMuted)),
    );
  }
}

const _kFontWeightSteps = [300, 400, 600, 700, 800];

/// Snaps an arbitrary stored font_weight (e.g. a design default of "500",
/// which this app's fixed weight picker doesn't offer) to the closest step
/// the dropdown actually has, instead of passing an unmatched value straight
/// to DropdownButtonFormField — which asserts and crashes in that case.
String _nearestFontWeight(String raw) {
  final parsed = int.tryParse(raw);
  if (parsed == null) return '400';
  var closest = _kFontWeightSteps.first;
  for (final step in _kFontWeightSteps) {
    if ((step - parsed).abs() < (closest - parsed).abs()) closest = step;
  }
  return closest.toString();
}
