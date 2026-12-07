import 'dart:async';
import 'package:flutter/material.dart';

/// Auto-advancing text slideshow — same rotation mechanics as
/// [CarouselWidgetView] but for plain text slides (a list of
/// `{"text": "..."}` maps stored in the widget's `properties.slides`)
/// instead of images, e.g. rotating announcements or Quran verses.
class TextCarouselWidgetView extends StatefulWidget {
  final List<dynamic> slides;
  final int intervalMs;
  final String transition; // fade | slide | none
  final bool autoplay;
  final bool loop;
  final TextStyle style;
  final TextAlign align;

  const TextCarouselWidgetView({
    super.key,
    required this.slides,
    required this.intervalMs,
    required this.transition,
    required this.autoplay,
    required this.loop,
    required this.style,
    required this.align,
  });

  @override
  State<TextCarouselWidgetView> createState() => _TextCarouselWidgetViewState();
}

class _TextCarouselWidgetViewState extends State<TextCarouselWidgetView> {
  int _index = 0;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _scheduleNext();
  }

  @override
  void didUpdateWidget(covariant TextCarouselWidgetView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.intervalMs != widget.intervalMs || oldWidget.autoplay != widget.autoplay || oldWidget.slides.length != widget.slides.length) {
      _index = 0;
      _scheduleNext();
    }
  }

  void _scheduleNext() {
    _timer?.cancel();
    if (!widget.autoplay || widget.slides.length < 2) return;
    _timer = Timer.periodic(Duration(milliseconds: widget.intervalMs.clamp(1000, 3600000)), (_) {
      setState(() {
        if (_index < widget.slides.length - 1) {
          _index++;
        } else if (widget.loop) {
          _index = 0;
        } else {
          _timer?.cancel();
        }
      });
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (widget.slides.isEmpty) {
      return Text('Add slides in the properties panel', style: widget.style.copyWith(color: Colors.white38), textAlign: widget.align);
    }
    final text = (widget.slides[_index] is Map ? widget.slides[_index]['text'] : widget.slides[_index])?.toString() ?? '';
    final child = Text(text, key: ValueKey('$_index-$text'), style: widget.style, textAlign: widget.align);

    if (widget.transition == 'none') return child;
    if (widget.transition == 'slide') {
      return ClipRect(
        child: AnimatedSwitcher(
          duration: const Duration(milliseconds: 500),
          transitionBuilder: (child, animation) => SlideTransition(position: Tween<Offset>(begin: const Offset(1, 0), end: Offset.zero).animate(animation), child: child),
          child: child,
        ),
      );
    }
    return AnimatedSwitcher(duration: const Duration(milliseconds: 600), child: child);
  }
}
