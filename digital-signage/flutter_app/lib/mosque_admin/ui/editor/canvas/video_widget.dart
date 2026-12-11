import 'package:flutter/material.dart';
import 'package:video_player/video_player.dart';
import '../../player/media_cache.dart';

class VideoWidgetView extends StatefulWidget {
  final String url;
  final bool autoplay;
  final bool loop;
  final bool muted;
  final double volume;
  final BoxFit fit;

  const VideoWidgetView({
    super.key,
    required this.url,
    required this.autoplay,
    required this.loop,
    required this.muted,
    required this.volume,
    required this.fit,
  });

  @override
  State<VideoWidgetView> createState() => _VideoWidgetViewState();
}

class _VideoWidgetViewState extends State<VideoWidgetView> {
  VideoPlayerController? _controller;
  bool _ready = false;

  @override
  void initState() {
    super.initState();
    _init();
  }

  Future<void> _init() async {
    if (widget.url.isEmpty) return;
    final url = widget.url;
    // Play from the device when the file was downloaded before (offline
    // playback, no re-download, instant start); otherwise stream it and
    // store it in the background for next time.
    final local = await SignageMediaCache.instance.cachedVideo(url);
    if (!mounted || url != widget.url) return;
    final controller = local != null
        ? VideoPlayerController.file(local, videoPlayerOptions: VideoPlayerOptions(mixWithOthers: true))
        : VideoPlayerController.networkUrl(Uri.parse(url), videoPlayerOptions: VideoPlayerOptions(mixWithOthers: true));
    if (local == null) SignageMediaCache.instance.prefetch(videoUrls: [url]);
    _controller = controller;
    try {
      await controller.initialize();
      controller.setLooping(widget.loop);
      controller.setVolume(widget.muted ? 0 : widget.volume);
      if (widget.autoplay) controller.play();
      if (mounted) setState(() => _ready = true);
    } catch (_) {
      // Fails gracefully — the render_widget wrapper shows a placeholder if _ready stays false.
    }
  }

  @override
  void didUpdateWidget(covariant VideoWidgetView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.url != widget.url) {
      _controller?.dispose();
      _ready = false;
      _init();
    }
  }

  @override
  void dispose() {
    _controller?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (!_ready || _controller == null) {
      return const Center(child: Icon(Icons.movie_outlined, color: Colors.white24, size: 40));
    }
    return FittedBox(
      fit: widget.fit,
      child: SizedBox(
        width: _controller!.value.size.width,
        height: _controller!.value.size.height,
        child: VideoPlayer(_controller!),
      ),
    );
  }
}
