import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';
import '../../models/screen_models.dart';

/// Static, read-only visualization of a GridConfig's areas — used by the
/// grid picker so a mosque user can see a layout's shape before choosing it,
/// without needing to open the full editor.
class GridPreview extends StatelessWidget {
  final GridConfig config;
  const GridPreview({super.key, required this.config});

  static const _colors = [DisplayColors.primary, Color(0xFF1B4332), Color(0xFF0B1B2B), Color(0xFF102A43), Color(0xFFB7791F), Color(0xFF374151)];

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final unitW = constraints.maxWidth / config.cols;
        final unitH = constraints.maxHeight / config.rows;
        return Stack(
          children: [
            for (int i = 0; i < config.areas.length; i++)
              Positioned(
                left: config.areas[i].x * unitW,
                top: config.areas[i].y * unitH,
                width: config.areas[i].w * unitW,
                height: config.areas[i].h * unitH,
                child: Container(
                  margin: const EdgeInsets.all(1.5),
                  decoration: BoxDecoration(
                    color: _colors[i % _colors.length].withOpacity(0.85),
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}
