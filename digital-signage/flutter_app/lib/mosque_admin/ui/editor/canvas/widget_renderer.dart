import 'package:flutter/material.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:hashir_app/mosque_admin/models/prayer_models.dart';
import '../../../core/constants.dart';
import '../../../models/screen_models.dart';
import 'prop_helpers.dart';
import 'render_context.dart';
import 'clock_widget.dart';
import 'carousel_widget.dart';
import 'video_widget.dart';
import 'ticker_widget.dart';
import 'text_carousel_widget.dart';
import 'signage_widgets.dart';

/// Turns one WidgetInstance + live data into pixels. Used by BOTH the editor
/// canvas (live preview, spec §20) and the full-screen DisplayModeScreen —
/// exactly one rendering code path so what the mosque designs is what the
/// signage shows.
class WidgetRenderer extends StatelessWidget {
  final WidgetInstance instance;
  final WidgetRenderContext context_;

  const WidgetRenderer(
      {super.key, required this.instance, required this.context_});

  /// Widget kinds whose content is built from a plain Column of Text (no
  /// Row-with-spaceBetween, no Expanded/Flexible) — safe to wrap in
  /// FittedBox, which measures its child under UNBOUNDED constraints.
  /// `Row(mainAxisAlignment: spaceBetween)` or `Expanded`/`Flexible` would
  /// crash under those unbounded constraints ("RenderFlex children have
  /// non-zero flex but incoming height/width constraints are unbounded"),
  /// so `prayer_times`/`announcement` were restructured below specifically
  /// to avoid those and be safe here too.
  static const _scaleToFitTypes = {
    'clock',
    'prayer_times',
    'jummah',
    'mosque_info',
    'announcement',
    'date_time',
    'next_prayer',
  };

  /// Information widgets grow to fill their box on large screens (signage
  /// upgrade) unless the widget turns `auto_fit` off — then they only
  /// shrink, as before. Matches the web/TV renderer.
  static const _autoFitTypes = {'clock', 'date_time', 'prayer_times', 'next_prayer', 'jummah'};

  @override
  Widget build(BuildContext context) {
    if (!instance.visible) return const SizedBox.shrink();

    // Merge order (database/JSON_SCHEMAS.md §4): widget default <
    // design.configuration_json < this instance's own saved properties.
    final props = {
      ...context_.designDefaultsFor(instance.type, instance.designKey),
      ...instance.properties,
    };

    Widget content = _buildContent(props);
    if (_scaleToFitTypes.contains(instance.type)) {
      // A signage box is often smaller than a design's "ideal" font size
      // (spec §17 lets any widget be freely resized) — scale the content
      // down to fit rather than overflowing the box (never scales *up*
      // past natural size, so a tiny box just shows smaller text).
      final grow = _autoFitTypes.contains(instance.type) && propBool(props, 'auto_fit', true);
      content = Center(child: FittedBox(fit: grow ? BoxFit.contain : BoxFit.scaleDown, child: content));
    }

    final padding = propDouble(props, 'padding', 0);
    final margin = propDouble(props, 'margin', 0);
    final bgColor = propColor(props, 'background_color', Colors.transparent);
    final borderRadius = propDouble(props, 'border_radius', 0);
    final borderWidth = propDouble(props, 'border_width', 0);
    final borderColor = propColor(props, 'border_color', Colors.black);
    final opacity = propDouble(props, 'opacity', 1).clamp(0.0, 1.0);

    Widget wrapped = Container(
      margin: EdgeInsets.all(margin),
      padding: EdgeInsets.all(padding),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: BorderRadius.circular(borderRadius),
        border: borderWidth > 0
            ? Border.all(color: borderColor, width: borderWidth)
            : null,
      ),
      clipBehavior: borderRadius > 0 ? Clip.antiAlias : Clip.none,
      child: content,
    );

    if (opacity < 1) wrapped = Opacity(opacity: opacity, child: wrapped);
    return wrapped;
  }

  Widget _buildContent(Map<String, dynamic> props) {
    switch (instance.type) {
      case 'image':
        return _buildImage(props);
      case 'text':
        return _buildText(props, isHeading: false);
      case 'heading':
        return _buildText(props, isHeading: true);
      case 'carousel':
        return _buildCarousel(props);
      case 'video':
        return _buildVideo(props);
      case 'clock':
        return _buildClock(props);
      case 'prayer_times':
        return _buildPrayerTimes(props);
      case 'jummah':
        return _buildJummah(props);
      case 'mosque_logo':
        return _buildMosqueLogo(props);
      case 'mosque_info':
        return _buildMosqueInfo(props);
      case 'announcement':
        return _buildAnnouncement(props);
      case 'ticker':
        return _buildTicker(props);
      case 'text_carousel':
        return _buildTextCarousel(props);
      case 'rich_text':
        return _buildRichText(props);
      case 'date_time':
        return DateTimeView(
          props: props,
          style: _fontStyle(props, defaultSize: 36),
          venue: context_.venue,
          today: context_.prayerTimes,
          inline: instance.designKey == 'inline',
        );
      case 'next_prayer':
        return NextPrayerView(
          props: props,
          style: _fontStyle(props, defaultSize: 40),
          venue: context_.venue,
          today: context_.prayerTimes,
          design: instance.designKey,
        );
      case 'mosque_announcements':
      case 'programs':
      case 'events':
      case 'services':
        return _buildFeed(props);
      default:
        return Center(
            child: Text('Unknown widget: ${instance.type}',
                style: const TextStyle(color: Colors.red)));
    }
  }

  TextStyle _fontStyle(Map<String, dynamic> props, {double defaultSize = 24}) {
    return TextStyle(
      fontFamily: propString(props, 'font_family', 'Inter'),
      // font_size is stored against the screen's reference design
      // resolution — canvasScale (1.0 on the real signage display, smaller
      // on a cramped editor pane) is what makes the editor preview match
      // the real display proportionally instead of looking disproportionately
      // bigger/smaller just because the editor's canvas happens to render
      // at a different physical pixel size.
      fontSize: propDouble(props, 'font_size', defaultSize) * context_.canvasScale,
      color: propColor(props, 'font_color', Colors.white),
      fontWeight: parseFontWeight(props['font_weight']?.toString()),
    );
  }

  Widget _buildImage(Map<String, dynamic> props) {
    final url = DisplayAppConfig.resolveMediaUrl(propString(props, 'media_url', ''));
    if (url.isEmpty)
      return const Center(
          child: Icon(Icons.image_outlined, color: Colors.white24, size: 40));
    final rotation = propDouble(props, 'rotation', 0);
    Widget image = CachedNetworkImage(
        imageUrl: url,
        fit: parseBoxFit(propString(props, 'fit', 'cover')),
        width: double.infinity,
        height: double.infinity);
    if (rotation != 0)
      image =
          Transform.rotate(angle: rotation * 3.14159265 / 180, child: image);
    return image;
  }

  Widget _buildText(Map<String, dynamic> props, {required bool isHeading}) {
    final text =
        _interpolate(propString(props, 'text', isHeading ? 'Heading' : 'Text'));
    final textWidget = Text(
      text,
      textAlign: parseTextAlign(propString(props, 'align', 'center')),
      style: _fontStyle(props, defaultSize: isHeading ? 32 : 22).copyWith(
        height: propDouble(props, 'line_height', 1.3),
        letterSpacing: propDouble(props, 'letter_spacing', 0),
      ),
      textDirection: propString(props, 'direction', 'ltr') == 'rtl'
          ? TextDirection.rtl
          : TextDirection.ltr,
    );
    // FittedBox(contain), not just an Align — this scales the text to fill
    // however much of its box resizing has given it, growing AND shrinking
    // (unlike the scaleDown-only treatment the other widget types get
    // above), so dragging the resize handle visibly grows/shrinks the font
    // to match instead of leaving it at a fixed pixel size that just gets
    // clipped (box shrunk) or leaves dead empty space (box grown).
    return Align(
      alignment: _alignmentFrom(propString(props, 'align', 'center')),
      child: FittedBox(fit: BoxFit.contain, child: textWidget),
    );
  }

  Widget _buildCarousel(Map<String, dynamic> props) {
    final slides = (props['slides'] as List?) ?? [];
    return CarouselWidgetView(
      slides: slides,
      intervalMs: propInt(props, 'interval_ms', 5000),
      transition: propString(props, 'transition', 'fade'),
      autoplay: propBool(props, 'autoplay', true),
      loop: propBool(props, 'loop', true),
      fit: parseBoxFit(propString(props, 'fit', 'cover')),
    );
  }

  Widget _buildVideo(Map<String, dynamic> props) {
    final url = DisplayAppConfig.resolveMediaUrl(propString(props, 'media_url', ''));
    return VideoWidgetView(
      url: url,
      autoplay: propBool(props, 'autoplay', true),
      loop: propBool(props, 'loop', true),
      muted: propBool(props, 'muted', true),
      volume: propDouble(props, 'volume', 0),
      fit: parseBoxFit(propString(props, 'fit', 'cover')),
    );
  }

  Widget _buildClock(Map<String, dynamic> props) {
    // No Center/Align wrapper here — this goes inside build()'s
    // Center(FittedBox(...)) for 'clock', and Center/Align try to grow to
    // fill infinite space under FittedBox's unbounded measurement pass,
    // which crashes ("BoxConstraints forces an infinite height").
    return ClockWidgetView(
      format: propString(props, 'format', '12'),
      showDate: propBool(props, 'show_date', true),
      showSeconds: propBool(props, 'show_seconds', false),
      style: _fontStyle(props, defaultSize: 48),
      align: parseTextAlign(propString(props, 'align', 'center')),
    );
  }

  static const _prayerOrder = [
    'fajr',
    'sunrise',
    'dhuhr',
    'asr',
    'sunset',
    'maghrib',
    'isha'
  ];
  static const _prayerLabels = {
    'fajr': 'Fajr',
    'sunrise': 'Sunrise',
    'dhuhr': 'Dhuhr',
    'asr': 'Asr',
    'sunset': 'Sunset',
    'maghrib': 'Maghrib',
    'isha': 'Isha',
  };

  Widget _buildPrayerTimes(Map<String, dynamic> props) {
    final prayerTimes = context_.prayerTimes;
    final showToShow = propStringList(
        props, 'prayers_to_show', ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha']);
    final showIqama = propBool(props, 'show_iqama', true);
    final style = _fontStyle(props, defaultSize: 24);

    if (prayerTimes == null || !prayerTimes.available) {
      // No Center wrapper — see the comment on _buildClock; this is inside
      // build()'s own Center(FittedBox(...)) for 'prayer_times'.
      return Text('Prayer times unavailable',
          style: style.copyWith(fontSize: 16, color: Colors.white54));
    }

    // A prayer whose azan is blank/"00:00:00" isn't actually configured for
    // this venue (some prayer_timings rows leave a column as that literal
    // placeholder rather than NULL) — skip the whole row rather than
    // showing a misleading midnight time.
    final visibleKeys = _prayerOrder
        .where(showToShow.contains)
        .where((k) => !isBlankTime(prayerTimes[k]?.azan))
        .toList();
    if (visibleKeys.isEmpty) {
      return Text('Prayer times unavailable',
          style: style.copyWith(fontSize: 16, color: Colors.white54));
    }

    // The "current"/next prayer — the 'card' and 'bold' designs below always
    // hero this (that's the whole point of picking those designs), while
    // 'classic'/'grid'/'minimal'/'split' only bold it when the widget's own
    // highlight_next toggle is on.
    final nextKey = prayerTimes.nextPrayerKey(DateTime.now(), visibleKeys);
    final highlightNext = propBool(props, 'highlight_next', false);

    // Each design is a genuinely different layout (spec request: "6 different
    // designs completely" — not just recolored copies of the same list), keyed
    // by the widget's own designKey rather than a style property, since a
    // design IS a structural choice here, not just colors/fonts.
    switch (instance.designKey) {
      case 'card':
        return _prayerTimesCards(
            visibleKeys, prayerTimes, nextKey, showIqama, style);
      case 'grid':
        return _prayerTimesGrid(visibleKeys, prayerTimes,
            highlightNext ? nextKey : null, showIqama, style);
      case 'minimal':
        return _prayerTimesMinimal(visibleKeys, prayerTimes,
            highlightNext ? nextKey : null, showIqama, style);
      case 'bold':
        return _prayerTimesBold(
            visibleKeys, prayerTimes, nextKey, showIqama, style);
      case 'split':
        return _prayerTimesSplit(visibleKeys, prayerTimes,
            highlightNext ? nextKey : null, showIqama, style);
      case 'classic':
      default:
        return _prayerTimesList(visibleKeys, prayerTimes,
            highlightNext ? nextKey : null, showIqama, style);
    }
  }

  /// Design 1 — Classic List: one row per prayer, name left / time right.
  Widget _prayerTimesList(List<String> keys, PrayerTimes pt, String? nextKey,
      bool showIqama, TextStyle style) {
    // Table, not Row(spaceBetween) — a Row with the default (max) mainAxisSize
    // needs a *bounded* width to distribute space, but this widget is scaled
    // via FittedBox, which measures its child under UNBOUNDED constraints
    // first. Table computes each column's width from its cells' intrinsic
    // size instead, so it works correctly either way (bounded or not).
    return Table(
      defaultVerticalAlignment: TableCellVerticalAlignment.middle,
      columnWidths: const {
        0: IntrinsicColumnWidth(),
        1: FixedColumnWidth(20),
        2: IntrinsicColumnWidth()
      },
      children: [
        for (final key in keys)
          TableRow(children: [
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Text(_prayerLabels[key] ?? key,
                  style: style.copyWith(
                      fontWeight:
                          key == nextKey ? FontWeight.w800 : style.fontWeight)),
            ),
            const SizedBox(),
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(_t(pt[key]!.azan),
                      style: style.copyWith(
                          fontWeight: key == nextKey
                              ? FontWeight.w800
                              : style.fontWeight)),
                  if (showIqama && !isBlankTime(pt[key]?.iqama)) ...[
                    const SizedBox(width: 12),
                    Text('(${_t(pt[key]!.iqama)})',
                        style: style.copyWith(
                            fontSize: (style.fontSize ?? 24) * 0.75,
                            color: Colors.white70)),
                  ],
                ],
              ),
            ),
          ]),
      ],
    );
  }

  /// Design 2 — Card Grid: the current prayer as a big hero card, the rest as
  /// a row of smaller cards underneath ("only show which is current namaz
  /// time and show [the other] cards of namaz").
  Widget _prayerTimesCards(List<String> keys, PrayerTimes pt, String? nextKey,
      bool showIqama, TextStyle style) {
    final heroKey = nextKey ?? keys.first;
    final others = keys.where((k) => k != heroKey).toList();
    final accent = style.color ?? Colors.white;
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 28),
          decoration: BoxDecoration(
              color: accent.withOpacity(0.16),
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: accent, width: 2)),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text('NOW • ${(_prayerLabels[heroKey] ?? heroKey).toUpperCase()}',
                  style: style.copyWith(
                      fontSize: (style.fontSize ?? 24) * 0.5,
                      fontWeight: FontWeight.w700,
                      letterSpacing: 1.5)),
              const SizedBox(height: 4),
              Text(_t(pt[heroKey]!.azan),
                  style: style.copyWith(
                      fontSize: (style.fontSize ?? 24) * 1.4,
                      fontWeight: FontWeight.w800)),
              if (showIqama && !isBlankTime(pt[heroKey]?.iqama))
                Text('Iqama ${_t(pt[heroKey]!.iqama)}',
                    style: style.copyWith(
                        fontSize: (style.fontSize ?? 24) * 0.6,
                        color: accent.withOpacity(0.75))),
            ],
          ),
        ),
        if (others.isNotEmpty) ...[
          const SizedBox(height: 12),
          Row(mainAxisSize: MainAxisSize.min, children: [
            for (final k in others)
              _prayerCardTile(k, pt, showIqama, false, style)
          ]),
        ],
      ],
    );
  }

  /// Design 3 — Grid: every prayer as an equal-weight tile, wrapped several
  /// per row (visually distinct from the Card design's single hero + row).
  Widget _prayerTimesGrid(List<String> keys, PrayerTimes pt, String? nextKey,
      bool showIqama, TextStyle style) {
    const perRow = 3;
    final rows = <Widget>[];
    for (var i = 0; i < keys.length; i += perRow) {
      final chunk = keys.skip(i).take(perRow).toList();
      rows.add(Row(mainAxisSize: MainAxisSize.min, children: [
        for (final k in chunk)
          _prayerCardTile(k, pt, showIqama, k == nextKey, style)
      ]));
    }
    return Column(mainAxisSize: MainAxisSize.min, children: rows);
  }

  Widget _prayerCardTile(String key, PrayerTimes pt, bool showIqama,
      bool highlighted, TextStyle style) {
    final accent = style.color ?? Colors.white;
    return Container(
      width: 112,
      margin: const EdgeInsets.all(6),
      padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 8),
      decoration: BoxDecoration(
        color: highlighted
            ? accent.withOpacity(0.18)
            : Colors.white.withOpacity(0.06),
        borderRadius: BorderRadius.circular(14),
        border: highlighted ? Border.all(color: accent, width: 2) : null,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text((_prayerLabels[key] ?? key).toUpperCase(),
              style: style.copyWith(
                  fontSize: (style.fontSize ?? 24) * 0.42,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 1),
              textAlign: TextAlign.center),
          const SizedBox(height: 6),
          Text(_t(pt[key]!.azan),
              style: style.copyWith(
                  fontSize: (style.fontSize ?? 24) * (highlighted ? 0.8 : 0.7),
                  fontWeight: highlighted ? FontWeight.w800 : style.fontWeight),
              textAlign: TextAlign.center),
          if (showIqama && !isBlankTime(pt[key]?.iqama))
            Text('Iqama ${_t(pt[key]!.iqama)}',
                style: style.copyWith(
                    fontSize: (style.fontSize ?? 24) * 0.4,
                    color: accent.withOpacity(0.7)),
                textAlign: TextAlign.center),
        ],
      ),
    );
  }

  /// Design 4 — Minimal Row: everything on one compact line, dot-separated.
  Widget _prayerTimesMinimal(List<String> keys, PrayerTimes pt, String? nextKey,
      bool showIqama, TextStyle style) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (int i = 0; i < keys.length; i++) ...[
          if (i > 0)
            Padding(
                padding: const EdgeInsets.symmetric(horizontal: 10),
                child: Text('•',
                    style: style.copyWith(
                        color:
                            (style.color ?? Colors.white).withOpacity(0.4)))),
          Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text((_prayerLabels[keys[i]] ?? keys[i]).toUpperCase(),
                  style: style.copyWith(
                      fontSize: (style.fontSize ?? 22) * 0.4,
                      letterSpacing: 1,
                      color: (style.color ?? Colors.white).withOpacity(0.6))),
              Text(_t(pt[keys[i]]!.azan),
                  style: style.copyWith(
                      fontWeight: keys[i] == nextKey
                          ? FontWeight.w800
                          : style.fontWeight)),
            ],
          ),
        ],
      ],
    );
  }

  /// Design 5 — Bold Highlight: one giant next-prayer time, everything else
  /// shrunk to a small line beneath it.
  Widget _prayerTimesBold(List<String> keys, PrayerTimes pt, String? nextKey,
      bool showIqama, TextStyle style) {
    final heroKey = nextKey ?? keys.first;
    final rest = keys.where((k) => k != heroKey).toList();
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text((_prayerLabels[heroKey] ?? heroKey).toUpperCase(),
            style: style.copyWith(
                fontSize: (style.fontSize ?? 30) * 0.55,
                fontWeight: FontWeight.w700,
                letterSpacing: 2)),
        Text(_t(pt[heroKey]!.azan),
            style: style.copyWith(
                fontSize: (style.fontSize ?? 30) * 1.8,
                fontWeight: FontWeight.w800)),
        if (showIqama && !isBlankTime(pt[heroKey]?.iqama))
          Text('Iqama ${_t(pt[heroKey]!.iqama)}',
              style: style.copyWith(
                  fontSize: (style.fontSize ?? 30) * 0.7,
                  color: (style.color ?? Colors.white).withOpacity(0.8))),
        if (rest.isNotEmpty) ...[
          const SizedBox(height: 14),
          Wrap(
            alignment: WrapAlignment.center,
            spacing: 14,
            runSpacing: 4,
            children: [
              for (final k in rest)
                Text('${_prayerLabels[k] ?? k} ${_t(pt[k]!.azan)}',
                    style: style.copyWith(
                        fontSize: (style.fontSize ?? 30) * 0.42,
                        color: (style.color ?? Colors.white).withOpacity(0.7)))
            ],
          ),
        ],
      ],
    );
  }

  /// Design 6 — Split Azan/Iqama: two side-by-side boxes, one all Azan times
  /// and one all Iqama times.
  Widget _prayerTimesSplit(List<String> keys, PrayerTimes pt, String? nextKey,
      bool showIqama, TextStyle style) {
    final accent = style.color ?? Colors.white;
    Widget column(String title, String Function(String k) valueFor) =>
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
          decoration: BoxDecoration(
              border: Border.all(color: accent.withOpacity(0.25)),
              borderRadius: BorderRadius.circular(10)),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(title.toUpperCase(),
                  style: style.copyWith(
                      fontSize: (style.fontSize ?? 24) * 0.5,
                      fontWeight: FontWeight.w700,
                      letterSpacing: 1.5,
                      color: accent.withOpacity(0.6))),
              const SizedBox(height: 8),
              for (final k in keys)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 3),
                  child: Text('${_prayerLabels[k] ?? k}: ${valueFor(k)}',
                      style: style.copyWith(
                          fontWeight: k == nextKey
                              ? FontWeight.w800
                              : style.fontWeight)),
                ),
            ],
          ),
        );
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        column('Azan', (k) => _t(pt[k]!.azan)),
        const SizedBox(width: 16),
        if (showIqama)
          column(
              'Iqama', (k) => isBlankTime(pt[k]?.iqama) ? '—' : _t(pt[k]!.iqama)),
      ],
    );
  }

  Widget _buildJummah(Map<String, dynamic> props) {
    // A slot with a blank/"00:00:00" azan isn't actually a real Jummah time.
    final jummah = (context_.jummah ?? [])
        .where((slot) => !isBlankTime(slot.azanTime))
        .toList();
    final showImam = propBool(props, 'show_imam', true);
    final style = _fontStyle(props, defaultSize: 22);

    if (jummah.isEmpty) {
      return Text('No Jummah scheduled',
          style: style.copyWith(fontSize: 14, color: Colors.white54));
    }

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text('JUMU\'AH',
            style: style.copyWith(
                fontWeight: FontWeight.w800, letterSpacing: 1.5)),
        const SizedBox(height: 6),
        for (final slot in jummah)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 2),
            child: Text(
              '${_t(slot.azanTime)}'
              '${isBlankTime(slot.iqamaTime) ? "" : " (Iqama ${_t(slot.iqamaTime)})"}'
              '${showImam && slot.imamName != null && slot.imamName!.isNotEmpty ? " — ${slot.imamName}" : ""}',
              style: style.copyWith(fontSize: (style.fontSize ?? 22) * 0.8),
              textAlign: TextAlign.center,
            ),
          ),
      ],
    );
  }

  Widget _buildMosqueLogo(Map<String, dynamic> props) {
    final url = context_.venueLogoUrl;
    if (url == null || url.isEmpty)
      return const Center(
          child: Icon(Icons.mosque, color: Colors.white38, size: 40));
    return CachedNetworkImage(
        imageUrl: DisplayAppConfig.resolveVenueImageUrl(url),
        fit: parseBoxFit(propString(props, 'fit', 'contain')));
  }

  Widget _buildMosqueInfo(Map<String, dynamic> props) {
    final profile = context_.profile;
    final fields = propStringList(props, 'fields', ['name', 'address', 'city']);
    final style = _fontStyle(props, defaultSize: 18);
    if (profile == null) return const SizedBox.shrink();

    String? valueFor(String field) {
      switch (field) {
        case 'name':
          return profile.venueTitle;
        case 'address':
          return profile.streetAddress;
        case 'city':
          return [profile.city, profile.state]
              .where((e) => e != null && e.isNotEmpty)
              .join(', ');
        case 'phone':
          return profile.phoneNumber;
        case 'website':
          return profile.websiteLink;
        case 'email':
          return profile.emailAddress;
        default:
          return null;
      }
    }

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final field in fields)
          if ((valueFor(field) ?? '').isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Text(valueFor(field)!, style: style),
            ),
      ],
    );
  }

  Widget _buildAnnouncement(Map<String, dynamic> props) {
    final title = propString(props, 'title', '');
    final description = propString(props, 'description', '');
    final mediaUrl = propString(props, 'media_url', '');
    final startDate = props['start_date'] as String?;
    final endDate = props['end_date'] as String?;

    if (!_isWithinDateRange(startDate, endDate)) return const SizedBox.shrink();

    final style = _fontStyle(props, defaultSize: 20);
    // mainAxisSize.min + no Expanded/Flexible: this Column is scaled via
    // FittedBox, which measures it under UNBOUNDED constraints first —
    // Expanded/Flexible and MainAxisSize.max both require a *bounded* main
    // axis to work and crash otherwise ("RenderFlex children have non-zero
    // flex but incoming height constraints are unbounded"). The image gets a
    // fixed height instead of expanding to fill.
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (title.isNotEmpty)
          Text(title,
              style: style.copyWith(
                  fontWeight: FontWeight.w800,
                  fontSize: (style.fontSize ?? 20) * 1.2)),
        if (mediaUrl.isNotEmpty) ...[
          const SizedBox(height: 8),
          ClipRRect(
            borderRadius: BorderRadius.circular(8),
            child: SizedBox(
              height: 140,
              width: 240,
              child: CachedNetworkImage(
                  imageUrl: DisplayAppConfig.resolveMediaUrl(mediaUrl),
                  fit: BoxFit.cover),
            ),
          ),
          const SizedBox(height: 8),
        ],
        if (description.isNotEmpty)
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 320),
            child: Text(description,
                style: style, maxLines: 4, overflow: TextOverflow.ellipsis),
          ),
      ],
    );
  }

  Widget _buildTicker(Map<String, dynamic> props) {
    final text = _interpolate(propString(
        props, 'text', 'Add your ticker text in the properties panel'));
    final speed = propDouble(props, 'speed', 80);
    final direction = propString(props, 'direction', 'left');
    return Center(
      child: TickerWidgetView(
        text: text,
        speed: direction == 'right' ? -speed.abs() : speed.abs(),
        style: _fontStyle(props, defaultSize: 24),
      ),
    );
  }

  Widget _buildTextCarousel(Map<String, dynamic> props) {
    final slides = (props['slides'] as List?) ?? [];
    return TextCarouselWidgetView(
      slides: slides,
      intervalMs: propInt(props, 'interval_ms', 5000),
      transition: propString(props, 'transition', 'fade'),
      autoplay: propBool(props, 'autoplay', true),
      loop: propBool(props, 'loop', true),
      style: _fontStyle(props, defaultSize: 26),
      align: parseTextAlign(propString(props, 'align', 'center')),
    );
  }

  bool _isWithinDateRange(String? start, String? end) {
    final now = DateTime.now();
    if (start != null && start.isNotEmpty) {
      final startDate = DateTime.tryParse(start);
      if (startDate != null && now.isBefore(startDate)) return false;
    }
    if (end != null && end.isNotEmpty) {
      final endDate = DateTime.tryParse(end);
      if (endDate != null && now.isAfter(endDate.add(const Duration(days: 1))))
        return false;
    }
    return true;
  }

  /// Display a stored 24-hour time in the widget's chosen format.
  String _t(String? value) {
    final f = instance.properties['time_format'] ??
        context_.designDefaultsFor(instance.type, instance.designKey)['time_format'] ??
        '12';
    return fmtTime(value, f.toString());
  }

  Widget _buildRichText(Map<String, dynamic> props) {
    final html = _interpolate(propString(props, 'html', ''));
    final align = parseTextAlign(propString(props, 'align', 'center'));
    final v = propString(props, 'vertical_align', 'middle');
    return Align(
      alignment: Alignment(
        align == TextAlign.left ? -1 : (align == TextAlign.right ? 1 : 0),
        v == 'top' ? -1 : (v == 'bottom' ? 1 : 0),
      ),
      child: FittedBox(
        fit: BoxFit.scaleDown,
        child: ConstrainedBox(
          // Wrap at a sensible width before scaling, like the web renderer.
          constraints: BoxConstraints(maxWidth: 1200 * context_.canvasScale.clamp(0.1, 4.0)),
          child: RichTextView(
            html: html,
            style: _fontStyle(props, defaultSize: 28),
            align: align,
            lineHeight: propDouble(props, 'line_height', 1.4),
          ),
        ),
      ),
    );
  }

  Widget _buildFeed(Map<String, dynamic> props) {
    const titles = {
      'mosque_announcements': 'Announcements',
      'programs': 'Upcoming Programs',
      'events': 'Upcoming Events',
      'services': 'Our Services',
    };
    return FeedView(
      items: context_.venue?.feed(instance.type) ?? const [],
      props: props,
      style: _fontStyle(props, defaultSize: 22),
      defaultTitle: titles[instance.type] ?? '',
      isEditorPreview: context_.isEditorPreview,
      resolveImage: (u) => DisplayAppConfig.resolveMediaUrl(u),
    );
  }

  String _interpolate(String text) {
    return text.replaceAll('{{mosque_name}}', context_.venueName ?? '');
  }

  Alignment _alignmentFrom(String align) {
    switch (align) {
      case 'left':
        return Alignment.centerLeft;
      case 'right':
        return Alignment.centerRight;
      default:
        return Alignment.center;
    }
  }
}
