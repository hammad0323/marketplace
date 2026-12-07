import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/constants/app_config.dart';
import '../../core/utils/json.dart';
import 'render_context.dart';
import 'widget_renderers.dart';

// =============================================================================
// The Hashir — masjid widgets. Live data from {API}/api/hashir/feed.php?venue_id=…
// (cached on the signage server; the last good copy is also kept on the device for offline TVs).
// Mirrors web/assets/render.js so the app, the TV player and the web display look the same.
// =============================================================================

const _prayers = [
  ('fajr', 'Fajr', 'الفجر'),
  ('sunrise', 'Sunrise', 'الشروق'),
  ('dhuhr', 'Dhuhr', 'الظهر'),
  ('asr', 'Asr', 'العصر'),
  ('maghrib', 'Maghrib', 'المغرب'),
  ('isha', 'Isha', 'العشاء'),
];

bool isMasjidWidget(String type) => type.startsWith('masjid_');

/// Sample data for the editor and thumbnails until a mosque is chosen (never shown on a TV).
Map<String, dynamic> masjidSample() {
  String iso(DateTime d) => DateFormat('yyyy-MM-dd').format(d);
  final now = DateTime.now();
  const t = {
    'fajr': {'adhan': '05:45', 'iqamah': '06:15'}, 'sunrise': '07:10', 'dhuhr': {'adhan': '12:30', 'iqamah': '13:15'},
    'asr': {'adhan': '15:45', 'iqamah': '16:15'}, 'maghrib': {'adhan': '18:05', 'iqamah': '18:10'}, 'isha': {'adhan': '19:30', 'iqamah': '20:00'}, 'sunset': '18:05',
  };
  return {
    'sample': true,
    'venue': {'name': 'Your Masjid', 'address': '123 Main Street', 'city': 'Your City', 'state': '', 'phone': '+1 555 0100', 'website': 'www.yourmasjid.org', 'logo': '', 'timezone': null},
    'today': iso(now),
    'hijri_date': '15 Rajab 1448',
    'prayer_days': [for (var i = 0; i < 3; i++) {'date': iso(now.add(Duration(days: i))), 'times': t}],
    'jummah': {
      'sessions': [
        {'khutbah': '13:00', 'salah': '13:30', 'imam': 'Imam name', 'place': ''},
        {'khutbah': '14:00', 'salah': '14:30', 'imam': '', 'place': 'Basement hall'},
      ],
      'stale': false,
    },
    'announcements': [
      {'title': 'Weekend Quran classes', 'body': "Registration is open for children aged 6–14. Speak to the office after Jumu'ah.", 'image': '', 'date': iso(now)},
    ],
    'events': [
      {'title': 'Family night', 'when': 'Sat · 7:00 PM', 'category': 'Community Events', 'summary': 'Dinner and a short talk for the whole family.', 'image': ''},
    ],
    'programs': [],
  };
}

String masjidFeedUrl(int venueId) => '${AppConfig.apiBaseUrl.replaceAll(RegExp(r'/+$'), '')}/api/hashir/feed.php?venue_id=$venueId';

Future<Map<String, dynamic>> loadMasjidFeed(int venueId) async {
  final key = 'sg_hashir_$venueId';
  try {
    final j = asMap(await cachedFetch(masjidFeedUrl(venueId), const Duration(minutes: 5)));
    if (j['status'] != true) throw Exception(asString(j['message'], 'No data'));
    final data = asMap(j['data']);
    try {
      (await SharedPreferences.getInstance()).setString(key, jsonEncode(data));
    } catch (_) {}
    return data;
  } catch (e) {
    // Offline TV: keep showing the last downloaded times
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString(key);
    if (saved != null) return asMap(jsonDecode(saved));
    rethrow;
  }
}

int? _min(dynamic hm) {
  final m = RegExp(r'^(\d{1,2}):(\d{2})').firstMatch(asString(hm));
  return m == null ? null : int.parse(m.group(1)!) * 60 + int.parse(m.group(2)!);
}

String masjidTime(dynamic hm, String? format) {
  final m = _min(hm);
  if (m == null) return '—';
  final h = m ~/ 60, mm = (m % 60).toString().padLeft(2, '0');
  if (format == '24h') return '${h.toString().padLeft(2, '0')}:$mm';
  return '${h % 12 == 0 ? 12 : h % 12}:$mm ${h < 12 ? 'AM' : 'PM'}';
}

String? _tzOf(Map<String, dynamic> f, RenderScope scope) {
  final t = asMap(f['venue'])['timezone'];
  return t == null || asString(t).isEmpty ? scope.timezone : asString(t);
}

Map<String, dynamic>? _day(Map<String, dynamic> f, DateTime now, [int offset = 0]) {
  final want = DateFormat('yyyy-MM-dd').format(DateTime(now.year, now.month, now.day + offset));
  for (final d in asList(f['prayer_days'])) {
    if (asString(asMap(d)['date']) == want) return asMap(d);
  }
  return null;
}

class _Next {
  _Next(this.key, this.name, this.kind, this.hm, this.left, this.tomorrow);
  final String key, name, kind, hm;
  final int left; // seconds
  final bool tomorrow;
}

_Next? _nextPrayer(Map<String, dynamic> f, DateTime now, String mode) {
  final nowS = now.hour * 3600 + now.minute * 60 + now.second;
  final sessions = asList(asMap(f['jummah'])['sessions']);
  for (var off = 0; off <= 1; off++) {
    final d = _day(f, now, off);
    if (d == null) continue;
    final weekday = DateTime(now.year, now.month, now.day + off).weekday; // 5 = Friday
    final evs = <(String, String, String, String)>[];
    for (final (k, name, _) in _prayers) {
      if (k == 'sunrise') continue;
      final t = asMap(asMap(d['times'])[k]);
      if (k == 'dhuhr' && weekday == DateTime.friday && sessions.isNotEmpty) {
        final s = asMap(sessions.first);
        if (_min(s['khutbah']) != null) evs.add((k, "Jumu'ah", 'Khutbah', asString(s['khutbah'])));
        if (_min(s['salah']) != null) evs.add((k, "Jumu'ah", 'Salah', asString(s['salah'])));
        continue;
      }
      if (mode != 'iqamah' && _min(t['adhan']) != null) evs.add((k, name, 'Adhan', asString(t['adhan'])));
      if (mode != 'adhan' && _min(t['iqamah']) != null) evs.add((k, name, 'Iqamah', asString(t['iqamah'])));
      if (mode == 'iqamah' && _min(t['iqamah']) == null && _min(t['adhan']) != null) evs.add((k, name, 'Adhan', asString(t['adhan'])));
    }
    evs.sort((a, b) => _min(a.$4)!.compareTo(_min(b.$4)!));
    for (final e in evs) {
      final s = _min(e.$4)! * 60 + off * 86400;
      if (s > nowS) return _Next(e.$1, e.$2, e.$3, e.$4, s - nowS, off == 1);
    }
  }
  return null;
}

String _left(int s, bool secs) {
  final h = s ~/ 3600, m = (s % 3600) ~/ 60, ss = s % 60;
  if (secs) return '${h > 0 ? '$h:' : ''}${h > 0 ? m.toString().padLeft(2, '0') : m}:${ss.toString().padLeft(2, '0')}';
  return h > 0 ? '$h h $m min' : '${m < 1 ? 1 : m} min';
}

/// Loads the feed (or sample data in the editor) and rebuilds every [tick].
class MasjidBox extends StatelessWidget {
  const MasjidBox({super.key, required this.config, required this.tick, required this.builder, this.padding = 30, required this.widgetType});
  final Map<String, dynamic> config;
  final Duration tick;
  final double padding;
  final String widgetType;
  final Widget Function(BuildContext, Map<String, dynamic> feed, DateTime now) builder;

  @override
  Widget build(BuildContext context) {
    final scope = RenderScope.of(context);
    final vid = asInt(config['venue_id']);
    final color = colorOr(config['color'], Colors.white);
    Widget wrap(Widget child) => Container(decoration: panelDecoration(config), padding: EdgeInsets.all(padding), clipBehavior: Clip.antiAlias, child: child);
    Widget ticking(Map<String, dynamic> f) => Ticking(interval: tick, builder: (c) => builder(c, f, nowIn(null, _tzOf(f, scope))));
    if (vid <= 0 || scope.mode == RenderMode.thumbnail) {
      if (scope.mode == RenderMode.player) return const SizedBox.shrink();
      return wrap(ticking(masjidSample()));
    }
    return wrap(AutoRefresh<Map<String, dynamic>>(
      widgetType: widgetType,
      every: const Duration(minutes: 5),
      load: () => loadMasjidFeed(vid),
      builder: (context, f, err) {
        if (f == null) {
          if (scope.mode == RenderMode.player) return const SizedBox.shrink();
          return Center(
            child: FittedBox(
              child: Text(err == null ? 'Loading…' : 'Could not load masjid data', style: TextStyle(color: color.withValues(alpha: 0.7), fontSize: 34)),
            ),
          );
        }
        return ticking(f);
      },
    ));
  }
}

TextStyle _ts(Map<String, dynamic> c, Color color, double size) => fontStyle(c['font_family']?.toString(), TextStyle(color: color, fontSize: size));
const _arabicFont = TextStyle(fontFamily: 'Cairo');

// ---------------------------------------------------------------- prayer times
class MasjidPrayerTimesView extends StatelessWidget {
  const MasjidPrayerTimesView({super.key, required this.config});
  final Map<String, dynamic> config;
  @override
  Widget build(BuildContext context) {
    final c = config;
    final color = colorOr(c['color'], Colors.white);
    final accent = colorOr(c['accent_color'], const Color(0xFF008C86));
    final nextColor = colorOr(c['next_color'], const Color(0xFFF5A524));
    final horizontal = c['display_style'] == 'horizontal';
    final showIq = asBool(c['show_iqamah'], true), showAr = asBool(c['show_arabic'], true);
    return MasjidBox(
      config: c,
      widgetType: 'masjid_prayer_times',
      tick: const Duration(seconds: 30),
      padding: horizontal ? 24 : 34,
      builder: (context, f, now) {
        final ts = _ts(c, color, 42);
        final d = _day(f, now) ?? (asList(f['prayer_days']).isNotEmpty ? asMap(asList(f['prayer_days']).first) : null);
        if (d == null) return Center(child: FittedBox(child: Text('Prayer times not published yet', style: ts.copyWith(color: color.withValues(alpha: 0.8)))));
        final nx = asBool(c['highlight_next'], true) ? _nextPrayer(f, now, 'adhan') : null;
        final sessions = asList(asMap(f['jummah'])['sessions']);
        final isFri = now.weekday == DateTime.friday && asBool(c['friday_jummah'], true) && sessions.isNotEmpty;
        final rows = <({String k, String label, String ar, String adhan, String iqamah, bool next})>[];
        for (final (k, name, ar) in _prayers) {
          if (k == 'sunrise' && !asBool(c['show_sunrise'], true)) continue;
          final times = asMap(d['times']);
          final t = k == 'sunrise' ? {'adhan': times['sunrise'], 'iqamah': ''} : asMap(times[k]);
          var label = name, arl = ar, iq = asString(t['iqamah']);
          if (k == 'dhuhr' && isFri) {
            label = "Jumu'ah";
            arl = 'الجمعة';
            iq = asString(asMap(sessions.first)['salah']);
          }
          rows.add((k: k, label: label, ar: arl, adhan: asString(t['adhan']), iqamah: iq, next: nx != null && !nx.tomorrow && nx.key == k));
        }
        final head = <Widget>[
          if (asString(c['title']).isNotEmpty) Text(asString(c['title']), style: ts.copyWith(fontSize: horizontal ? 40 : 52, fontWeight: FontWeight.w700)),
          Builder(builder: (_) {
            final sub = [
              if (asBool(c['show_date'], true)) DateFormat('EEEE, d MMMM yyyy').format(now),
              if (asBool(c['show_hijri'], true) && asString(f['hijri_date']).isNotEmpty) asString(f['hijri_date']),
            ].join('  •  ');
            return sub.isEmpty ? const SizedBox.shrink() : Padding(padding: const EdgeInsets.only(top: 4, bottom: 16), child: Text(sub, style: ts.copyWith(fontSize: 28, color: color.withValues(alpha: 0.8))));
          }),
        ];
        if (horizontal) {
          return FittedBox(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              ...head,
              Row(mainAxisSize: MainAxisSize.min, children: [
                for (final r in rows)
                  Container(
                    width: 260,
                    margin: const EdgeInsets.only(right: 16),
                    padding: const EdgeInsets.symmetric(vertical: 18, horizontal: 10),
                    decoration: BoxDecoration(color: r.next ? nextColor : color.withValues(alpha: 0.07), borderRadius: BorderRadius.circular(22)),
                    child: Column(children: [
                      Text(r.label, style: ts.copyWith(fontSize: 34, fontWeight: FontWeight.w700, color: r.next ? const Color(0xFF1D1D1D) : color)),
                      if (showAr) Text(r.ar, style: _arabicFont.copyWith(fontSize: 28, color: (r.next ? const Color(0xFF1D1D1D) : color).withValues(alpha: 0.8))),
                      Text(masjidTime(r.adhan, c['format']?.toString()), style: ts.copyWith(fontSize: 56, fontWeight: FontWeight.w800, color: r.next ? const Color(0xFF1D1D1D) : color)),
                      if (showIq)
                        Text(r.k == 'sunrise' ? ' ' : '${asString(c['iqamah_label'], 'Iqamah')} ${masjidTime(r.iqamah, c['format']?.toString())}',
                            style: ts.copyWith(fontSize: 28, fontWeight: FontWeight.w600, color: (r.next ? const Color(0xFF1D1D1D) : color).withValues(alpha: 0.85))),
                    ]),
                  ),
              ]),
            ]),
          );
        }
        Widget line(Widget a, Widget b, Widget cc, {EdgeInsets? padding, Color? bg}) => Container(
              margin: const EdgeInsets.only(bottom: 10),
              padding: padding ?? const EdgeInsets.symmetric(horizontal: 24, vertical: 16),
              decoration: bg == null ? null : BoxDecoration(color: bg, borderRadius: BorderRadius.circular(18)),
              child: Row(children: [Expanded(flex: 14, child: a), Expanded(flex: 10, child: b), if (showIq) Expanded(flex: 10, child: cc)]),
            );
        return FittedBox(
          fit: BoxFit.scaleDown,
          alignment: Alignment.topCenter,
          child: SizedBox(
            width: 900,
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
              ...head,
              line(const SizedBox.shrink(), Text(asString(c['adhan_label'], 'Adhan').toUpperCase(), textAlign: TextAlign.right, style: ts.copyWith(fontSize: 24, color: color.withValues(alpha: 0.7), letterSpacing: 2)),
                  Text(asString(c['iqamah_label'], 'Iqamah').toUpperCase(), textAlign: TextAlign.right, style: ts.copyWith(fontSize: 24, color: color.withValues(alpha: 0.7), letterSpacing: 2)),
                  padding: const EdgeInsets.fromLTRB(24, 0, 24, 0)),
              for (final r in rows)
                line(
                  Text.rich(TextSpan(children: [
                    TextSpan(text: r.label, style: ts.copyWith(fontWeight: FontWeight.w700, color: r.next ? const Color(0xFF1D1D1D) : color)),
                    if (showAr) TextSpan(text: '  ${r.ar}', style: _arabicFont.copyWith(fontSize: 34, color: (r.next ? const Color(0xFF1D1D1D) : color).withValues(alpha: 0.75))),
                  ])),
                  Text(masjidTime(r.adhan, c['format']?.toString()), textAlign: TextAlign.right, style: ts.copyWith(fontWeight: FontWeight.w700, color: r.next ? const Color(0xFF1D1D1D) : color)),
                  Text(r.k == 'sunrise' ? '' : masjidTime(r.iqamah, c['format']?.toString()), textAlign: TextAlign.right, style: ts.copyWith(fontWeight: FontWeight.w700, color: r.next ? const Color(0xFF1D1D1D) : accent)),
                  bg: r.next ? nextColor : color.withValues(alpha: 0.06),
                ),
              if (f['sample'] == true && RenderScope.of(context).mode != RenderMode.player)
                Text('Sample times — choose your mosque in the settings', style: ts.copyWith(fontSize: 22, color: color.withValues(alpha: 0.6))),
            ]),
          ),
        );
      },
    );
  }
}

// ---------------------------------------------------------------- next prayer
class MasjidNextPrayerView extends StatelessWidget {
  const MasjidNextPrayerView({super.key, required this.config});
  final Map<String, dynamic> config;
  @override
  Widget build(BuildContext context) {
    final c = config;
    final color = colorOr(c['color'], Colors.white);
    final accent = colorOr(c['accent_color'], const Color(0xFFF5A524));
    final secs = asBool(c['show_seconds'], true);
    return MasjidBox(
      config: c,
      widgetType: 'masjid_next_prayer',
      tick: Duration(seconds: secs ? 1 : 15),
      padding: 26,
      builder: (context, f, now) {
        final ts = _ts(c, color, 44);
        final nx = _nextPrayer(f, now, asString(c['next_target'], 'auto'));
        if (nx == null) return Center(child: FittedBox(child: Text('Prayer times not published yet', style: ts)));
        return FittedBox(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            if (asString(c['label']).isNotEmpty) Text(asString(c['label']).toUpperCase(), style: ts.copyWith(fontSize: 40, letterSpacing: 4, color: color.withValues(alpha: 0.8))),
            Text(nx.name, style: ts.copyWith(fontSize: 110, fontWeight: FontWeight.w800, color: accent, height: 1.05)),
            Text('${nx.kind}${asBool(c['show_time'], true) ? ' · ${masjidTime(nx.hm, c['format']?.toString())}' : ''}${nx.tomorrow ? ' (tomorrow)' : ''}',
                style: ts.copyWith(fontSize: 46, fontWeight: FontWeight.w600)),
            if (asBool(c['show_countdown'], true))
              Text('${secs ? '' : 'in '}${_left(nx.left, secs)}', style: ts.copyWith(fontSize: 96, fontWeight: FontWeight.w700, fontFeatures: const [FontFeature.tabularFigures()])),
          ]),
        );
      },
    );
  }
}

// ---------------------------------------------------------------- jumu'ah
class MasjidJummahView extends StatelessWidget {
  const MasjidJummahView({super.key, required this.config});
  final Map<String, dynamic> config;
  @override
  Widget build(BuildContext context) {
    final c = config;
    final color = colorOr(c['color'], Colors.white);
    final accent = colorOr(c['accent_color'], const Color(0xFFF5A524));
    return LayoutBuilder(builder: (context, box) {
      final wide = box.maxHeight > 0 && box.maxWidth / box.maxHeight > 2.2;
      return MasjidBox(
        config: c,
        widgetType: 'masjid_jummah',
        tick: const Duration(minutes: 1),
        padding: 32,
        builder: (context, f, now) {
          final ts = _ts(c, color, 40);
          final ss = asList(asMap(f['jummah'])['sessions']).map(asMap).toList();
          Widget session(int i, Map<String, dynamic> s) {
            final meta = [
              if (asBool(c['show_imam'], true) && asString(s['imam']).isNotEmpty) 'Khateeb: ${s['imam']}',
              if (asBool(c['show_place'], true) && asString(s['place']).isNotEmpty) asString(s['place']),
            ].join(' · ');
            return Container(
              width: wide ? 480 : null,
              margin: EdgeInsets.only(bottom: wide ? 0 : 12, right: wide ? 16 : 0),
              padding: const EdgeInsets.symmetric(horizontal: 22, vertical: 18),
              decoration: BoxDecoration(color: color.withValues(alpha: 0.08), borderRadius: BorderRadius.circular(18)),
              child: Row(children: [
                if (ss.length > 1) SizedBox(width: 60, child: Text('${i + 1}', style: ts.copyWith(fontSize: 34, fontWeight: FontWeight.w800, color: accent))),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Wrap(spacing: 40, runSpacing: 6, children: [
                      if (asBool(c['show_khutbah'], true) && _min(s['khutbah']) != null)
                        Padding(
                          padding: EdgeInsets.zero,
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text('KHUTBAH', style: ts.copyWith(fontSize: 24, color: color.withValues(alpha: 0.7), letterSpacing: 2)),
                            Text(masjidTime(s['khutbah'], c['format']?.toString()), style: ts.copyWith(fontWeight: FontWeight.w700)),
                          ]),
                        ),
                      if (_min(s['salah']) != null)
                        Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text('SALAH', style: ts.copyWith(fontSize: 24, color: color.withValues(alpha: 0.7), letterSpacing: 2)),
                          Text(masjidTime(s['salah'], c['format']?.toString()), style: ts.copyWith(fontSize: 52, fontWeight: FontWeight.w800, color: accent)),
                        ]),
                    ]),
                    if (meta.isNotEmpty) Text(meta, style: ts.copyWith(fontSize: 28, color: color.withValues(alpha: 0.8))),
                  ]),
                ),
              ]),
            );
          }

          return FittedBox(
            fit: BoxFit.scaleDown,
            alignment: wide ? Alignment.center : Alignment.topCenter,
            child: SizedBox(
              width: wide ? (ss.length * 496.0).clamp(820, 2400) : 820,
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                if (asString(c['title']).isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 16),
                    child: Row(children: [Icon(Icons.groups_rounded, color: accent, size: 52), const SizedBox(width: 10), Text(asString(c['title']), style: ts.copyWith(fontSize: 52, fontWeight: FontWeight.w700))]),
                  ),
                if (ss.isEmpty) Text("Jumu'ah times not published yet", style: ts.copyWith(color: color.withValues(alpha: 0.8))),
                if (ss.isNotEmpty) wide ? Row(children: [for (var i = 0; i < ss.length; i++) session(i, ss[i])]) : Column(children: [for (var i = 0; i < ss.length; i++) session(i, ss[i])]),
                if (asBool(asMap(f['jummah'])['stale']))
                  Text('Last published schedule — times may have changed', style: ts.copyWith(fontSize: 24, color: color.withValues(alpha: 0.7))),
              ]),
            ),
          );
        },
      );
    });
  }
}

// ---------------------------------------------------------------- profile
class MasjidProfileView extends StatelessWidget {
  const MasjidProfileView({super.key, required this.config});
  final Map<String, dynamic> config;
  @override
  Widget build(BuildContext context) {
    final c = config;
    final color = colorOr(c['color'], Colors.white);
    final accent = colorOr(c['accent_color'], const Color(0xFF9FE3DC));
    final size = asDouble(c['name_size'], 64);
    final align = asString(c['align'], 'left');
    return MasjidBox(
      config: c,
      widgetType: 'masjid_profile',
      tick: const Duration(minutes: 5),
      padding: 0,
      builder: (context, f, now) {
        final v = asMap(f['venue']);
        final ts = _ts(c, color, size);
        final lines = [
          if (asBool(c['show_address'], true)) [v['address'], v['city'], v['state']].where((x) => asString(x).isNotEmpty).join(', '),
          if (asBool(c['show_contact'], false) && asString(v['phone']).isNotEmpty) asString(v['phone']),
          if (asBool(c['show_website'], false) && asString(v['website']).isNotEmpty) asString(v['website']).replaceAll(RegExp(r'^https?://'), '').replaceAll(RegExp(r'/$'), ''),
        ].where((x) => x.isNotEmpty);
        final logo = asString(v['logo']);
        final text = Column(
          crossAxisAlignment: align == 'center' ? CrossAxisAlignment.center : (align == 'right' ? CrossAxisAlignment.end : CrossAxisAlignment.start),
          mainAxisSize: MainAxisSize.min,
          children: [
            if (asBool(c['show_name'], true)) Text(asString(v['name']), style: ts.copyWith(fontWeight: FontWeight.w800, height: 1.1)),
            for (final l in lines) Padding(padding: const EdgeInsets.only(top: 6), child: Text(l, style: ts.copyWith(fontSize: size * 0.45, color: accent))),
          ],
        );
        return FittedBox(
          fit: BoxFit.scaleDown,
          alignment: align == 'center' ? Alignment.center : (align == 'right' ? Alignment.centerRight : Alignment.centerLeft),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            if (asBool(c['show_logo'], true) && logo.isNotEmpty)
              Container(
                width: size * 2,
                height: size * 2,
                margin: const EdgeInsets.only(right: 28),
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(20)),
                child: Image.network(logo, fit: BoxFit.contain, errorBuilder: (_, _, _) => const SizedBox.shrink()),
              ),
            text,
          ]),
        );
      },
    );
  }
}

// ---------------------------------------------------------------- date
class MasjidDateView extends StatelessWidget {
  const MasjidDateView({super.key, required this.config});
  final Map<String, dynamic> config;
  @override
  Widget build(BuildContext context) {
    final c = config;
    final color = colorOr(c['color'], Colors.white);
    final accent = colorOr(c['accent_color'], const Color(0xFF9FE3DC));
    final secs = asBool(c['show_seconds'], false);
    final align = asString(c['align'], 'right');
    return MasjidBox(
      config: c,
      widgetType: 'masjid_date',
      tick: Duration(seconds: secs ? 1 : 15),
      padding: 0,
      builder: (context, f, now) {
        final ts = _ts(c, color, 36);
        final pattern = c['format'] == '24h' ? (secs ? 'HH:mm:ss' : 'HH:mm') : (secs ? 'h:mm:ss a' : 'h:mm a');
        final cross = align == 'left' ? CrossAxisAlignment.start : (align == 'center' ? CrossAxisAlignment.center : CrossAxisAlignment.end);
        return FittedBox(
          fit: BoxFit.scaleDown,
          alignment: align == 'left' ? Alignment.centerLeft : (align == 'center' ? Alignment.center : Alignment.centerRight),
          child: Column(crossAxisAlignment: cross, mainAxisSize: MainAxisSize.min, children: [
            if (asBool(c['show_time'], true)) Text(DateFormat(pattern).format(now), style: ts.copyWith(fontSize: 96, fontWeight: FontWeight.w700, height: 1)),
            if (asBool(c['show_gregorian'], true)) Padding(padding: const EdgeInsets.only(top: 8), child: Text(DateFormat('EEEE, d MMMM yyyy').format(now), style: ts)),
            if (asBool(c['show_hijri'], true) && asString(f['hijri_date']).isNotEmpty) Text(asString(f['hijri_date']), style: ts.copyWith(color: accent, fontWeight: FontWeight.w600)),
          ]),
        );
      },
    );
  }
}

// ---------------------------------------------------------------- announcements & events
class MasjidRotatorView extends StatelessWidget {
  const MasjidRotatorView({super.key, required this.config, required this.events});
  final Map<String, dynamic> config;
  final bool events;
  @override
  Widget build(BuildContext context) {
    final c = config;
    final color = colorOr(c['color'], const Color(0xFFE5F5F3));
    final accent = colorOr(c['accent_color'], const Color(0xFFF5A524));
    final titleColor = colorOr(c['title_color'], Colors.white);
    final rotate = asInt(c['rotate_seconds'], 10).clamp(3, 600);
    return MasjidBox(
      config: c,
      widgetType: events ? 'masjid_events' : 'masjid_announcements',
      tick: Duration(seconds: rotate),
      padding: 34,
      builder: (context, f, now) {
        final ts = _ts(c, color, 36);
        final items = <Map<String, String>>[];
        if (events) {
          final kinds = asString(c['kinds'], 'both');
          for (final e in [if (kinds != 'programs') ...asList(f['events']), if (kinds != 'events') ...asList(f['programs'])].map(asMap)) {
            items.add({'title': asString(e['title']), 'body': asString(e['summary']), 'image': asString(e['image']), 'meta': [e['category'], e['when']].where((x) => asString(x).isNotEmpty).join(' · ')});
          }
        } else {
          for (final a in asList(f['announcements']).map(asMap)) {
            final d = DateTime.tryParse(asString(a['date']));
            items.add({'title': asString(a['title']), 'body': asString(a['body']), 'image': asString(a['image']), 'meta': asBool(c['show_date'], true) && d != null ? DateFormat('d MMMM yyyy').format(d) : ''});
          }
        }
        final shown = items.take(asInt(c['max_items'], 6).clamp(1, 30)).toList();
        final idx = shown.isEmpty ? 0 : (DateTime.now().millisecondsSinceEpoch ~/ (rotate * 1000)) % shown.length;
        final it = shown.isEmpty ? null : shown[idx];
        return FittedBox(
          fit: BoxFit.scaleDown,
          alignment: Alignment.topLeft,
          child: SizedBox(
            width: 900,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
              if (asString(c['title']).isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(bottom: 18),
                  child: Row(children: [
                    Icon(events ? Icons.event_rounded : Icons.campaign_rounded, color: accent, size: 50),
                    const SizedBox(width: 14),
                    Expanded(child: Text(asString(c['title']), style: ts.copyWith(fontSize: 50, fontWeight: FontWeight.w700, color: titleColor))),
                    if (shown.length > 1) Text('${idx + 1} / ${shown.length}', style: ts.copyWith(fontSize: 26, color: color.withValues(alpha: 0.7))),
                  ]),
                ),
              if (it == null)
                Text(asString(c['empty_text']).isNotEmpty ? asString(c['empty_text']) : (events ? 'No upcoming events.' : 'No announcements right now.'), style: ts.copyWith(color: color.withValues(alpha: 0.75)))
              else ...[
                if (asBool(c['show_image'], true) && it['image']!.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 18),
                    child: ClipRRect(borderRadius: BorderRadius.circular(20), child: Image.network(it['image']!, height: 420, width: 900, fit: BoxFit.cover, errorBuilder: (_, _, _) => const SizedBox.shrink())),
                  ),
                if (it['meta']!.isNotEmpty) Text(it['meta']!, style: ts.copyWith(fontSize: 28, fontWeight: FontWeight.w700, color: accent)),
                Text(it['title']!, style: ts.copyWith(fontSize: 48, fontWeight: FontWeight.w700, color: titleColor, height: 1.2)),
                if (it['body']!.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 10), child: Text(it['body']!, style: ts.copyWith(height: 1.35))),
              ],
            ]),
          ),
        );
      },
    );
  }
}
