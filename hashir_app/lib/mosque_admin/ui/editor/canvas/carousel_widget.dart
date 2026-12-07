import 'dart:async';
import 'package:flutter/material.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../../../core/constants.dart';

/// Auto-advancing slideshow (spec §15.4). Slides are a list of
/// `{"media_url": "..."}` maps stored in the widget's `properties.slides`.
class CarouselWidgetView extends StatefulWidget {
  final List<dynamic> slides;
  final int intervalMs;
  final String transition; // fade | slide | none
  final bool autoplay;
  final bool loop;
  final BoxFit fit;

  const CarouselWidgetView({
    super.key,
    required this.slides,
    required this.intervalMs,
    required this.transition,
    required this.autoplay,
    required this.loop,
    required this.fit,
  });

  @override
  State<CarouselWidgetView> createState() => _CarouselWidgetViewState();
}

class _CarouselWidgetViewState extends State<CarouselWidgetView> {
  int _index = 0;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _scheduleNext();
  }

  @override
  void didUpdateWidget(covariant CarouselWidgetView oldWidget) {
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
      return const Center(child: Icon(Icons.image_outlined, color: Colors.white24, size: 40));
    }
    final url = DisplayAppConfig.resolveMediaUrl(widget.slides[_index]['media_url'] as String?);
    final image = CachedNetworkImage(imageUrl: url, fit: widget.fit, key: ValueKey(url));

    if (widget.transition == 'none') return image;
    if (widget.transition == 'slide') {
      return ClipRect(
        child: AnimatedSwitcher(
          duration: const Duration(milliseconds: 500),
          transitionBuilder: (child, animation) => SlideTransition(position: Tween<Offset>(begin: const Offset(1, 0), end: Offset.zero).animate(animation), child: child),
          child: image,
        ),
      );
    }
    return AnimatedSwitcher(duration: const Duration(milliseconds: 600), child: image);
  }
}
