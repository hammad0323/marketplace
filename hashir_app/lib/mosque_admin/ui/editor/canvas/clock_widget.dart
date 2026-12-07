import 'dart:async';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

/// Live digital clock. Calculated locally once per second — never polls the
/// API for the time (spec §42/§43 — clock is computed on-device, keyed off
/// the venue's own location context rather than assuming device timezone is
/// correct... in v1 we use the device's local time, since th_venue has no
/// stored IANA timezone column; see README "Product decisions").
class ClockWidgetView extends StatefulWidget {
  final String format; // '12' | '24'
  final bool showDate;
  final bool showSeconds;
  final TextStyle style;
  final TextAlign align;

  const ClockWidgetView({
    super.key,
    required this.format,
    required this.showDate,
    required this.showSeconds,
    required this.style,
    required this.align,
  });

  @override
  State<ClockWidgetView> createState() => _ClockWidgetViewState();
}

class _ClockWidgetViewState extends State<ClockWidgetView> {
  late DateTime _now;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _now = DateTime.now();
    _timer = Timer.periodic(const Duration(seconds: 1),
        (_) => setState(() => _now = DateTime.now()));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final timePattern = widget.format == '24'
        ? (widget.showSeconds ? 'HH:mm:ss' : 'HH:mm')
        : (widget.showSeconds ? 'h:mm:ss a' : 'h:mm a');
    final timeText = DateFormat(timePattern).format(_now);
    final dateText = DateFormat('EEEE, MMMM d').format(_now);

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: widget.align == TextAlign.left
          ? CrossAxisAlignment.start
          : widget.align == TextAlign.right
              ? CrossAxisAlignment.end
              : CrossAxisAlignment.center,
      children: [
        Text(timeText, style: widget.style, textAlign: widget.align),
        if (widget.showDate)
          Text(dateText,
              style: widget.style.copyWith(
                  fontSize: (widget.style.fontSize ?? 24) * 0.4,
                  fontWeight: FontWeight.w400),
              textAlign: widget.align),
      ],
    );
  }
}
