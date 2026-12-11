import 'package:flutter/material.dart';

/// Small readers for a widget's `properties` map with sane fallbacks — every
/// widget type shares these for its common styling keys (spec §17).
Color propColor(Map<String, dynamic> props, String key, Color fallback) {
  final raw = props[key];
  if (raw == null || raw is! String || raw.isEmpty || raw == 'transparent') {
    return raw == 'transparent' ? Colors.transparent : fallback;
  }
  try {
    var hex = raw.replaceFirst('#', '');
    if (hex.length == 6) hex = 'FF$hex';
    return Color(int.parse(hex, radix: 16));
  } catch (_) {
    return fallback;
  }
}

double propDouble(Map<String, dynamic> props, String key, double fallback) {
  final raw = props[key];
  if (raw == null) return fallback;
  if (raw is num) return raw.toDouble();
  return double.tryParse(raw.toString()) ?? fallback;
}

int propInt(Map<String, dynamic> props, String key, int fallback) {
  final raw = props[key];
  if (raw == null) return fallback;
  if (raw is num) return raw.toInt();
  return int.tryParse(raw.toString()) ?? fallback;
}

String propString(Map<String, dynamic> props, String key, String fallback) {
  final raw = props[key];
  return (raw == null || raw is! String) ? fallback : raw;
}

bool propBool(Map<String, dynamic> props, String key, bool fallback) {
  final raw = props[key];
  if (raw is bool) return raw;
  return fallback;
}

List<String> propStringList(Map<String, dynamic> props, String key, List<String> fallback) {
  final raw = props[key];
  if (raw is List) return raw.map((e) => e.toString()).toList();
  return fallback;
}

FontWeight parseFontWeight(String? value) {
  switch (value) {
    case '300':
      return FontWeight.w300;
    case '500':
      return FontWeight.w500;
    case '600':
      return FontWeight.w600;
    case '700':
      return FontWeight.w700;
    case '800':
      return FontWeight.w800;
    default:
      return FontWeight.w400;
  }
}

BoxFit parseBoxFit(String value) {
  switch (value) {
    case 'contain':
      return BoxFit.contain;
    case 'fill':
      return BoxFit.fill;
    case 'cover':
    default:
      return BoxFit.cover;
  }
}

/// True for a time value that means "not actually set" — `prayer_timings`
/// rows can have a column that's an empty string or a literal "00:00"/
/// "00:00:00" placeholder rather than NULL, which would otherwise render as
/// a real (wrong) prayer/Jummah time.
bool isBlankTime(String? value) {
  if (value == null) return true;
  final trimmed = value.trim();
  if (trimmed.isEmpty) return true;
  return RegExp(r'^0{1,2}:0{2}(:0{2})?$').hasMatch(trimmed);
}

TextAlign parseTextAlign(String value) {
  switch (value) {
    case 'left':
      return TextAlign.left;
    case 'right':
      return TextAlign.right;
    case 'center':
    default:
      return TextAlign.center;
  }
}
