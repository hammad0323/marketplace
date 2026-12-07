import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';

class EmptyState extends StatelessWidget {
  final IconData icon;
  final String title;
  final String subtitle;
  final Widget? action;

  const EmptyState({super.key, required this.icon, required this.title, required this.subtitle, this.action});

  @override
  Widget build(BuildContext context) {
    // Wrapped in a SingleChildScrollView (not just Center) — this is used
    // inside NestedScrollView bodies (mosque profile tabs) whose available
    // height shrinks whenever the pinned header above grows, which was
    // overflowing this previously-fixed-height content on shorter screens.
    // LayoutBuilder centers it manually only when there's actually enough
    // room; otherwise it just scrolls, which can never overflow.
    return LayoutBuilder(
      builder: (context, constraints) {
        return SingleChildScrollView(
          physics: const ClampingScrollPhysics(),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: constraints.maxHeight),
            child: Center(
              child: Padding(
                padding: const EdgeInsets.all(32),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(icon, size: 56, color: AppColors.textMuted),
                    const SizedBox(height: 16),
                    Text(title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 6),
                    Text(subtitle, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.textMuted)),
                    if (action != null) ...[const SizedBox(height: 20), action!],
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}

class ErrorRetryView extends StatelessWidget {
  final String message;
  final VoidCallback onRetry;
  const ErrorRetryView({super.key, required this.message, required this.onRetry});

  @override
  Widget build(BuildContext context) {
    return EmptyState(
      icon: Icons.wifi_off_rounded,
      title: 'Something went wrong',
      subtitle: message,
      action: ElevatedButton(onPressed: onRetry, child: const Text('Retry')),
    );
  }
}
