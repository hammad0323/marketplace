import 'dart:async';
import 'package:flutter/material.dart';
import '../../models/screen_models.dart';
import '../editor/canvas/canvas_view.dart';
import '../editor/canvas/render_context.dart';

/// Plays a screen the way the TV player does (signage-renderer.js):
///  * widgets with `duration_seconds` > 0 in the same zone take turns, like
///    a playlist, each shown for its own duration;
///  * `schedule_days` (0 = Sunday … 6 = Saturday) and `schedule_start` /
///    `schedule_end` ("HH:MM", may cross midnight) hide a widget outside
///    its time window;
///  * changes cross-fade (or slide/zoom, per the widget's `animation`).
class PlaybackCanvas extends StatefulWidget {
  final ScreenConfiguration configuration;
  final WidgetRenderContext renderContext;
  const PlaybackCanvas({super.key, required this.configuration, required this.renderContext});

  @override
  State<PlaybackCanvas> createState() => _PlaybackCanvasState();
}

class _Zone {
  String? currentId;
  DateTime shownAt = DateTime.now();
}

class _PlaybackCanvasState extends State<PlaybackCanvas> {
  Timer? _timer;
  final Map<String, _Zone> _zones = {};
  Set<String> _hidden = {};

  @override
  void initState() {
    super.initState();
    _hidden = _compute(DateTime.now());
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      final next = _compute(DateTime.now());
      if (!_sameSet(next, _hidden) && mounted) setState(() => _hidden = next);
    });
  }

  @override
  void didUpdateWidget(covariant PlaybackCanvas oldWidget) {
    super.didUpdateWidget(oldWidget);
    _hidden = _compute(DateTime.now());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  static bool _sameSet(Set<String> a, Set<String> b) => a.length == b.length && a.containsAll(b);

  Map<String, dynamic> _props(WidgetInstance w) => {
        ...widget.renderContext.designDefaultsFor(w.type, w.designKey),
        ...w.properties,
      };

  static int _duration(Map<String, dynamic> p) {
    final v = p['duration_seconds'];
    final n = v is num ? v.toInt() : int.tryParse('${v ?? ''}') ?? 0;
    return n < 0 ? 0 : n;
  }

  static int? _minutes(dynamic v) {
    final m = RegExp(r'^(\d{1,2}):(\d{2})').firstMatch('${v ?? ''}');
    if (m == null) return null;
    return int.parse(m.group(1)!) * 60 + int.parse(m.group(2)!);
  }

  static bool scheduleAllows(Map<String, dynamic> p, DateTime now) {
    final days = p['schedule_days'];
    if (days is List && days.isNotEmpty) {
      final today = now.weekday % 7; // Dart: Monday = 1 … Sunday = 7
      if (!days.map((d) => d is num ? d.toInt() : int.tryParse('$d')).contains(today)) return false;
    }
    final start = _minutes(p['schedule_start']);
    final end = _minutes(p['schedule_end']);
    if (start == null && end == null) return true;
    final cur = now.hour * 60 + now.minute;
    final s = start ?? 0, e = end ?? 24 * 60;
    return s <= e ? (cur >= s && cur < e) : (cur >= s || cur < e);
  }

  Set<String> _compute(DateTime now) {
    final hidden = <String>{};
    final byZone = <String, List<WidgetInstance>>{};
    final widgets = [...widget.configuration.widgets]..sort((a, b) => a.zIndex.compareTo(b.zIndex));
    for (final w in widgets) {
      if (!w.visible) continue;
      final p = _props(w);
      final eligible = scheduleAllows(p, now);
      if (_duration(p) > 0) {
        if (eligible) {
          byZone.putIfAbsent(w.areaKey ?? '', () => []).add(w);
        } else {
          hidden.add(w.id);
        }
      } else if (!eligible) {
        hidden.add(w.id);
      }
    }
    _zones.removeWhere((k, _) => !byZone.containsKey(k));
    byZone.forEach((key, items) {
      final zone = _zones.putIfAbsent(key, () => _Zone());
      var idx = items.indexWhere((w) => w.id == zone.currentId);
      if (idx < 0) {
        idx = 0;
        zone.currentId = items[0].id;
        zone.shownAt = now;
      } else if (items.length > 1 && now.difference(zone.shownAt).inSeconds >= _duration(_props(items[idx]))) {
        idx = (idx + 1) % items.length;
        zone.currentId = items[idx].id;
        zone.shownAt = now;
      }
      for (final w in items) {
        if (w.id != zone.currentId) hidden.add(w.id);
      }
    });
    return hidden;
  }

  @override
  Widget build(BuildContext context) {
    return CanvasView(
      configuration: widget.configuration,
      renderContext: widget.renderContext,
      editable: false,
      hiddenWidgetIds: _hidden,
    );
  }
}
