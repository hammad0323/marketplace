import 'package:flutter/material.dart';
import 'package:flutter/scheduler.dart';

/// A continuously-scrolling news-ticker style banner. The text is laid out
/// twice back-to-back (with a gap) inside a non-interactive horizontal
/// scroll view; a `Ticker` advances the scroll offset every frame by
/// `speed` px/sec and wraps it exactly one text-width back once the first
/// copy has fully scrolled past, so the loop has no visible seam or jump.
class TickerWidgetView extends StatefulWidget {
  final String text;
  final double speed; // pixels per second; negative scrolls the other way
  final TextStyle style;
  final double gap;

  const TickerWidgetView({
    super.key,
    required this.text,
    required this.speed,
    required this.style,
    this.gap = 80,
  });

  @override
  State<TickerWidgetView> createState() => _TickerWidgetViewState();
}

class _TickerWidgetViewState extends State<TickerWidgetView> with SingleTickerProviderStateMixin {
  late final Ticker _ticker;
  final ScrollController _controller = ScrollController();
  double _textWidth = 0;
  Duration? _lastElapsed;

  @override
  void initState() {
    super.initState();
    _measure();
    _ticker = createTicker(_onTick)..start();
  }

  @override
  void didUpdateWidget(covariant TickerWidgetView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.text != widget.text || oldWidget.style != widget.style) _measure();
  }

  void _measure() {
    final painter = TextPainter(
      text: TextSpan(text: widget.text, style: widget.style),
      textDirection: TextDirection.ltr,
      maxLines: 1,
    )..layout();
    _textWidth = painter.width;
  }

  void _onTick(Duration elapsed) {
    if (!_controller.hasClients || _textWidth <= 0 || widget.speed == 0) {
      _lastElapsed = elapsed;
      return;
    }
    final wrapPoint = _textWidth + widget.gap;
    if (_lastElapsed != null) {
      final dtSeconds = (elapsed - _lastElapsed!).inMicroseconds / 1000000;
      var next = _controller.offset + widget.speed * dtSeconds;
      // Keep the running offset inside [0, wrapPoint) either direction, so
      // the duplicated second copy is always exactly what scrolls into view.
      next = next % wrapPoint;
      if (next < 0) next += wrapPoint;
      _controller.jumpTo(next);
    }
    _lastElapsed = elapsed;
  }

  @override
  void dispose() {
    _ticker.dispose();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ClipRect(
      child: SingleChildScrollView(
        controller: _controller,
        scrollDirection: Axis.horizontal,
        physics: const NeverScrollableScrollPhysics(),
        child: Row(
          children: [
            Text(widget.text, style: widget.style, maxLines: 1, softWrap: false),
            SizedBox(width: widget.gap),
            Text(widget.text, style: widget.style, maxLines: 1, softWrap: false),
            SizedBox(width: widget.gap),
          ],
        ),
      ),
    );
  }
}
