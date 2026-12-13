import 'dart:async';
import 'package:flutter/material.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:intl/intl.dart';
import '../../../models/prayer_models.dart';
import '../../../models/venue_bundle.dart';
import 'prop_helpers.dart';

/// Widgets added in the signage upgrade. They mirror the web/TV renderer
/// (public_html/display/assets/signage-renderer.js) so a screen looks the same
/// in the app, in the browser editor and on a TV.

const prayerOrder = ['fajr', 'sunrise', 'dhuhr', 'asr', 'sunset', 'maghrib', 'isha'];
const prayerLabels = {
  'fajr': 'Fajr',
  'sunrise': 'Sunrise',
  'dhuhr': 'Dhuhr',
  'asr': 'Asr',
  'sunset': 'Sunset',
  'maghrib': 'Maghrib',
  'isha': 'Isha',
};

/// Formats a stored time for display. The API sends 24-hour "HH:mm";
/// `format` is '12' (1:30), '12ampm' (1:30 PM) or '24' (13:30). Anything
/// that isn't HH:mm (older cached data) is shown as it is.
String fmtTime(String? value, [String format = '12']) {
  if (value == null) return '';
  final m = RegExp(r'^(\d{1,2}):(\d{2})').firstMatch(value.trim());
  if (m == null || RegExp(r'[AaPp][Mm]').hasMatch(value)) return value;
  final h = int.parse(m.group(1)!);
  final min = m.group(2)!;
  if (format == '24') return '${h.toString().padLeft(2, '0')}:$min';
  final h12 = h % 12 == 0 ? 12 : h % 12;
  return format == '12ampm' ? '$h12:$min ${h < 12 ? 'AM' : 'PM'}' : '$h12:$min';
}

DateTime? _at(DateTime day, String? hhmm) {
  if (hhmm == null || isBlankTime(hhmm)) return null;
  final m = RegExp(r'^(\d{1,2}):(\d{2})').firstMatch(hhmm.trim());
  if (m == null) return null;
  return DateTime(day.year, day.month, day.day, int.parse(m.group(1)!), int.parse(m.group(2)!));
}

class PrayerEvent {
  final String key;
  final String label;
  final bool isIqama;
  final DateTime at;
  final String? azan;
  final String? iqama;
  PrayerEvent(this.key, this.label, this.isIqama, this.at, this.azan, this.iqama);
}

/// The next azan (or iqama, when `countTo` is 'iqama') from `now`, looking
/// up to two days ahead so it works after Isha.
PrayerEvent? nextPrayerEvent(VenueBundle? venue, PrayerTimes? today, DateTime now, List<String> keys, String countTo) {
  for (var offset = 0; offset < 3; offset++) {
    final day = DateTime(now.year, now.month, now.day + offset);
    final pd = venue?.prayerFor(day) ?? (offset == 0 ? today : null);
    if (pd == null || !pd.available) continue;
    for (final k in prayerOrder) {
      if (!keys.contains(k)) continue;
      final slot = pd[k];
      final azan = _at(day, slot?.azan);
      if (azan == null) continue;
      final iqama = _at(day, slot?.iqama);
      if (azan.isAfter(now)) return PrayerEvent(k, prayerLabels[k] ?? k, false, azan, slot?.azan, slot?.iqama);
      if (countTo == 'iqama' && iqama != null && iqama.isAfter(now)) {
        return PrayerEvent(k, prayerLabels[k] ?? k, true, iqama, slot?.azan, slot?.iqama);
      }
    }
  }
  return null;
}

/// Re-builds once a second (or minute) — shared by clocks and countdowns.
class _Ticker extends StatefulWidget {
  final Duration every;
  final Widget Function(BuildContext context, DateTime now) builder;
  const _Ticker({required this.every, required this.builder});
  @override
  State<_Ticker> createState() => _TickerState();
}

class _TickerState extends State<_Ticker> {
  Timer? _timer;
  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(widget.every, (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.builder(context, DateTime.now());
}

/* ------------------------------------------------------------ date & time */

class DateTimeView extends StatelessWidget {
  final Map<String, dynamic> props;
  final TextStyle style;
  final VenueBundle? venue;
  final PrayerTimes? today;
  final bool inline;
  const DateTimeView({super.key, required this.props, required this.style, this.venue, this.today, this.inline = false});

  @override
  Widget build(BuildContext context) {
    return _Ticker(
      every: const Duration(seconds: 1),
      builder: (context, now) {
        final parts = <Widget>[];
        final base = style.fontSize ?? 36;
        final format = propString(props, 'format', '12');
        if (propBool(props, 'show_time', true)) {
          final t = format == '24' ? DateFormat('HH:mm').format(now) : DateFormat('h:mm a').format(now);
          parts.add(Text(t, style: style.copyWith(fontWeight: FontWeight.w700)));
        }
        if (propBool(props, 'show_day', true)) parts.add(Text(DateFormat('EEEE').format(now), style: style.copyWith(fontSize: base * 0.6)));
        if (propBool(props, 'show_gregorian', true)) {
          final f = propString(props, 'date_style', 'long') == 'short' ? DateFormat('d MMM yyyy') : DateFormat('d MMMM yyyy');
          parts.add(Text(f.format(now), style: style.copyWith(fontSize: base * 0.6)));
        }
        if (propBool(props, 'show_hijri', true)) {
          final hijri = (venue?.prayerFor(now) ?? today)?.islamicDate;
          if (hijri != null && hijri.isNotEmpty) {
            parts.add(Text(hijri, style: style.copyWith(fontSize: base * 0.55, color: style.color?.withValues(alpha: 0.75))));
          }
        }
        if (inline) {
          return Row(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.center, children: [
            for (var i = 0; i < parts.length; i++) ...[
              if (i > 0) Text('  •  ', style: style.copyWith(fontSize: base * 0.6)),
              parts[i],
            ]
          ]);
        }
        return Column(mainAxisSize: MainAxisSize.min, children: parts);
      },
    );
  }
}

/* ------------------------------------------------------------ next prayer */

class NextPrayerView extends StatelessWidget {
  final Map<String, dynamic> props;
  final TextStyle style;
  final VenueBundle? venue;
  final PrayerTimes? today;
  final String design;
  const NextPrayerView({super.key, required this.props, required this.style, this.venue, this.today, this.design = 'default'});

  static String _dur(Duration d) {
    final s = d.inSeconds < 0 ? 0 : d.inSeconds;
    final h = s ~/ 3600, m = (s % 3600) ~/ 60, sec = s % 60;
    String two(int v) => v.toString().padLeft(2, '0');
    return h > 0 ? '$h:${two(m)}:${two(sec)}' : '${two(m)}:${two(sec)}';
  }

  @override
  Widget build(BuildContext context) {
    final keys = propStringList(props, 'prayers_to_show', const ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha']);
    final countTo = propString(props, 'count_to', 'azan');
    final tf = propString(props, 'time_format', '12');
    final label = propString(props, 'label', 'Next prayer');
    return _Ticker(
      every: const Duration(seconds: 1),
      builder: (context, now) {
        final ev = nextPrayerEvent(venue, today, now, keys, countTo);
        if (ev == null) return Text('Prayer times unavailable', style: style.copyWith(fontSize: 16, color: Colors.white54));
        final cd = _dur(ev.at.difference(now));
        if (design == 'pill') {
          return Text('${ev.label}${ev.isIqama ? ' iqama' : ''} in $cd', style: style.copyWith(fontFeatures: const [FontFeature.tabularFigures()]));
        }
        final title = ev.isIqama ? '${ev.label} iqama in' : (label.isEmpty ? ev.label : '$label • ${ev.label}');
        final at = fmtTime(ev.isIqama ? ev.iqama : ev.azan, tf == '24' ? '24' : '12ampm');
        final base = style.fontSize ?? 40;
        return Column(mainAxisSize: MainAxisSize.min, children: [
          Text(title.toUpperCase(), style: style.copyWith(fontSize: base * 0.45, fontWeight: FontWeight.w700, letterSpacing: 2)),
          Text(cd, style: style.copyWith(fontSize: base * 1.6, fontWeight: FontWeight.w800, height: 1.1, fontFeatures: const [FontFeature.tabularFigures()])),
          if (propBool(props, 'show_prayer_time', true)) Text('at $at', style: style.copyWith(fontSize: base * 0.5, color: style.color?.withValues(alpha: 0.75))),
        ]);
      },
    );
  }
}

/* ------------------------------------------------------------ rich text */

/// Renders the small HTML subset the web editor produces (b/strong, i/em,
/// u, br, p/div, ul/ol/li, font color/size, span style color). Anything
/// else is shown as plain text.
class RichTextView extends StatelessWidget {
  final String html;
  final TextStyle style;
  final TextAlign align;
  final double lineHeight;
  const RichTextView({super.key, required this.html, required this.style, this.align = TextAlign.center, this.lineHeight = 1.4});

  static Color? _color(String? v) {
    if (v == null) return null;
    final m = RegExp(r'#([0-9a-fA-F]{6})').firstMatch(v);
    if (m != null) return Color(int.parse('FF${m.group(1)}', radix: 16));
    final rgb = RegExp(r'rgba?\((\d+),\s*(\d+),\s*(\d+)').firstMatch(v);
    if (rgb != null) return Color.fromARGB(255, int.parse(rgb.group(1)!), int.parse(rgb.group(2)!), int.parse(rgb.group(3)!));
    return null;
  }

  List<InlineSpan> _parse() {
    final spans = <InlineSpan>[];
    final stack = <TextStyle>[style];
    final listStack = <List<int>>[]; // [isOrdered, counter]
    final tokens = RegExp(r'<[^>]+>|[^<]+').allMatches(html);
    String decode(String s) => s
        .replaceAll('&nbsp;', ' ')
        .replaceAll('&amp;', '&')
        .replaceAll('&lt;', '<')
        .replaceAll('&gt;', '>')
        .replaceAll('&quot;', '"')
        .replaceAll('&#39;', "'");
    void newline() {
      if (spans.isNotEmpty) spans.add(const TextSpan(text: '\n'));
    }

    for (final t in tokens) {
      final tok = t.group(0)!;
      if (!tok.startsWith('<')) {
        final text = decode(tok);
        if (text.trim().isEmpty && text.contains('\n')) continue;
        spans.add(TextSpan(text: text, style: stack.last));
        continue;
      }
      final closing = tok.startsWith('</');
      final name = RegExp(r'^</?\s*([a-zA-Z0-9]+)').firstMatch(tok)?.group(1)?.toLowerCase() ?? '';
      if (name == 'br') {
        spans.add(const TextSpan(text: '\n'));
        continue;
      }
      if (closing) {
        if (const ['b', 'strong', 'i', 'em', 'u', 'font', 'span', 'h1', 'h2', 'h3'].contains(name) && stack.length > 1) stack.removeLast();
        if (name == 'ul' || name == 'ol') {
          if (listStack.isNotEmpty) listStack.removeLast();
        }
        continue;
      }
      var s = stack.last;
      switch (name) {
        case 'b':
        case 'strong':
          stack.add(s.copyWith(fontWeight: FontWeight.w700));
          break;
        case 'i':
        case 'em':
          stack.add(s.copyWith(fontStyle: FontStyle.italic));
          break;
        case 'u':
          stack.add(s.copyWith(decoration: TextDecoration.underline));
          break;
        case 'h1':
        case 'h2':
        case 'h3':
          newline();
          stack.add(s.copyWith(fontWeight: FontWeight.w800, fontSize: (s.fontSize ?? 24) * (name == 'h1' ? 1.6 : name == 'h2' ? 1.35 : 1.15)));
          break;
        case 'font':
        case 'span':
          final color = _color(RegExp(r'''color\s*[:=]\s*["']?([^"';>]+)''').firstMatch(tok)?.group(1));
          final size = int.tryParse(RegExp(r'''size\s*=\s*["']?(\d)''').firstMatch(tok)?.group(1) ?? '');
          const scale = {1: 0.6, 2: 0.8, 3: 1.0, 4: 1.15, 5: 1.35, 6: 1.7, 7: 2.2};
          stack.add(s.copyWith(color: color ?? s.color, fontSize: size != null ? (style.fontSize ?? 24) * (scale[size] ?? 1) : s.fontSize));
          break;
        case 'p':
        case 'div':
          newline();
          break;
        case 'ul':
        case 'ol':
          listStack.add([name == 'ol' ? 1 : 0, 0]);
          break;
        case 'li':
          newline();
          if (listStack.isNotEmpty) {
            final l = listStack.last;
            l[1]++;
            spans.add(TextSpan(text: l[0] == 1 ? '${l[1]}. ' : '•  ', style: s));
          }
          break;
      }
    }
    return spans;
  }

  @override
  Widget build(BuildContext context) {
    return Text.rich(TextSpan(children: _parse(), style: style.copyWith(height: lineHeight)), textAlign: align);
  }
}

/* ------------------------------------------------------------ feeds */

/// Announcements / events / programs / services from The Hashir, as a list,
/// cards or one item at a time ("rotate").
class FeedView extends StatefulWidget {
  final List<FeedItem> items;
  final Map<String, dynamic> props;
  final TextStyle style;
  final String defaultTitle;
  final bool isEditorPreview;
  final String Function(String?) resolveImage;
  const FeedView({
    super.key,
    required this.items,
    required this.props,
    required this.style,
    required this.defaultTitle,
    required this.resolveImage,
    this.isEditorPreview = false,
  });

  @override
  State<FeedView> createState() => _FeedViewState();
}

class _FeedViewState extends State<FeedView> {
  Timer? _timer;
  int _index = 0;

  String get _layout => propString(widget.props, 'layout', widget.defaultTitle == 'Announcements' ? 'rotate' : 'list');

  @override
  void initState() {
    super.initState();
    _schedule();
  }

  @override
  void didUpdateWidget(covariant FeedView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (_index >= _items.length) _index = 0;
    _schedule();
  }

  List<FeedItem> get _items {
    final max = propInt(widget.props, 'max_items', 5).clamp(1, 50);
    return widget.items.take(max).toList();
  }

  void _schedule() {
    _timer?.cancel();
    if (_layout != 'rotate' || _items.length < 2) return;
    final ms = propInt(widget.props, 'interval_ms', 8000).clamp(2000, 600000);
    _timer = Timer.periodic(Duration(milliseconds: ms), (_) {
      if (mounted) setState(() => _index = (_index + 1) % _items.length);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  String _when(FeedItem i) {
    final parts = <String>[];
    String? d(String? v) {
      final dt = v == null ? null : DateTime.tryParse(v);
      return dt == null ? v : DateFormat('EEE d MMM').format(dt);
    }

    if (i.startDate != null) {
      parts.add(i.endDate != null && i.endDate != i.startDate ? '${d(i.startDate)} – ${d(i.endDate)}' : d(i.startDate)!);
    } else if (i.date != null) {
      parts.add(d(i.date)!);
    } else if (i.day != null) {
      parts.add(i.day!);
    }
    if (i.time != null) parts.add(i.time!);
    if (i.location != null) parts.add(i.location!);
    return parts.join(' · ');
  }

  Widget _image(FeedItem i, double size) {
    if (!propBool(widget.props, 'show_images', true) || i.imageUrl == null) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(right: 12),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(size * 0.12),
        child: CachedNetworkImage(
          imageUrl: widget.resolveImage(i.imageUrl),
          width: size,
          height: size,
          fit: BoxFit.cover,
          errorWidget: (_, __, ___) => SizedBox(width: size, height: size),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final style = widget.style;
    final base = style.fontSize ?? 22;
    final items = _items;
    final title = propString(widget.props, 'title', widget.defaultTitle);
    final showDate = propBool(widget.props, 'show_date', true);
    final muted = style.copyWith(fontSize: base * 0.7, color: style.color?.withValues(alpha: 0.75));

    if (items.isEmpty) {
      return Center(
        child: Text(widget.isEditorPreview ? 'No ${widget.defaultTitle.toLowerCase()} published on The Hashir yet' : '',
            style: muted, textAlign: TextAlign.center),
      );
    }

    Widget header() => title.isEmpty
        ? const SizedBox.shrink()
        : Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(title, style: style.copyWith(fontSize: base * 1.25, fontWeight: FontWeight.w800), maxLines: 1, overflow: TextOverflow.ellipsis),
          );

    Widget row(FeedItem i) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            _image(i, base * 2.6),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(i.title, style: style.copyWith(fontWeight: FontWeight.w700), maxLines: 1, overflow: TextOverflow.ellipsis),
                if (showDate && _when(i).isNotEmpty) Text(_when(i), style: muted, maxLines: 1, overflow: TextOverflow.ellipsis),
              ]),
            ),
          ]),
        );

    if (_layout == 'rotate') {
      final i = items[_index % items.length];
      return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        header(),
        Expanded(
          child: AnimatedSwitcher(
            duration: const Duration(milliseconds: 600),
            child: Column(
              key: ValueKey(_index),
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (propBool(widget.props, 'show_images', true) && i.imageUrl != null)
                  Flexible(
                    flex: 3,
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(10),
                      child: CachedNetworkImage(imageUrl: widget.resolveImage(i.imageUrl), fit: BoxFit.cover, width: double.infinity, errorWidget: (_, __, ___) => const SizedBox.shrink()),
                    ),
                  ),
                const SizedBox(height: 8),
                Text(i.title, style: style.copyWith(fontSize: base * 1.15, fontWeight: FontWeight.w800), maxLines: 2, overflow: TextOverflow.ellipsis),
                if (showDate && _when(i).isNotEmpty) Text(_when(i), style: muted),
                if ((i.description ?? '').isNotEmpty)
                  Flexible(flex: 2, child: Text(i.description!, style: style.copyWith(fontSize: base * 0.85), overflow: TextOverflow.fade)),
              ],
            ),
          ),
        ),
      ]);
    }

    if (_layout == 'cards') {
      return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        header(),
        Expanded(
          child: LayoutBuilder(builder: (context, c) {
            final cols = c.maxWidth > base * 30 ? 3 : (c.maxWidth > base * 18 ? 2 : 1);
            return GridView.count(
              physics: const NeverScrollableScrollPhysics(),
              crossAxisCount: cols,
              mainAxisSpacing: 10,
              crossAxisSpacing: 10,
              childAspectRatio: 1.25,
              children: [
                for (final i in items)
                  Container(
                    decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.07), borderRadius: BorderRadius.circular(10)),
                    clipBehavior: Clip.antiAlias,
                    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                      if (propBool(widget.props, 'show_images', true) && i.imageUrl != null)
                        Expanded(child: CachedNetworkImage(imageUrl: widget.resolveImage(i.imageUrl), fit: BoxFit.cover, errorWidget: (_, __, ___) => const SizedBox.shrink())),
                      Padding(
                        padding: const EdgeInsets.all(8),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text(i.title, style: style.copyWith(fontWeight: FontWeight.w700, fontSize: base * 0.85), maxLines: 2, overflow: TextOverflow.ellipsis),
                          if (showDate && _when(i).isNotEmpty) Text(_when(i), style: muted.copyWith(fontSize: base * 0.6), maxLines: 1, overflow: TextOverflow.ellipsis),
                        ]),
                      ),
                    ]),
                  ),
              ],
            );
          }),
        ),
      ]);
    }

    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      header(),
      Expanded(
        child: ClipRect(
          child: SingleChildScrollView(
            physics: const NeverScrollableScrollPhysics(),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [for (final i in items) row(i)]),
          ),
        ),
      ),
    ]);
  }
}
