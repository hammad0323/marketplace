import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';

/// A gently pulsing placeholder block — used everywhere a card/row is still
/// loading (master prompt §42 "do not show blank screens"). Cheaper than a
/// shimmer package and looks clean against this app's flat, minimal design.
class Skeleton extends StatefulWidget {
  final double width;
  final double height;
  final BorderRadius? borderRadius;
  const Skeleton({super.key, this.width = double.infinity, required this.height, this.borderRadius});

  @override
  State<Skeleton> createState() => _SkeletonState();
}

class _SkeletonState extends State<Skeleton> with SingleTickerProviderStateMixin {
  late final AnimationController _controller;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(vsync: this, duration: const Duration(milliseconds: 900))..repeat(reverse: true);
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _controller,
      builder: (context, _) => Container(
        width: widget.width,
        height: widget.height,
        decoration: BoxDecoration(
          color: Color.lerp(AppColors.border, AppColors.surface, _controller.value),
          borderRadius: widget.borderRadius ?? BorderRadius.circular(10),
        ),
      ),
    );
  }
}

/// The loading placeholder for one mosque/event/program card in a horizontal
/// or grid list — mirrors the real card's proportions so content doesn't
/// visibly "jump" once it loads in.
class CardSkeleton extends StatelessWidget {
  final double width;
  const CardSkeleton({super.key, this.width = 220});

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: width,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Skeleton(height: 120, borderRadius: BorderRadius.circular(16)),
          const SizedBox(height: 10),
          Skeleton(height: 14, width: width * 0.7),
          const SizedBox(height: 6),
          Skeleton(height: 12, width: width * 0.4),
        ],
      ),
    );
  }
}

class ListSkeleton extends StatelessWidget {
  final int count;
  const ListSkeleton({super.key, this.count = 3});

  @override
  Widget build(BuildContext context) {
    return Column(
      children: List.generate(
        count,
        (i) => Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Skeleton(height: 72, borderRadius: BorderRadius.circular(16)),
        ),
      ),
    );
  }
}
