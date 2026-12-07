import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';
import '../../models/prayer.dart';

/// One Jummah session card (master prompt §14) — Khutbah + Iqamah times,
/// imam if known.
class JummahCard extends StatelessWidget {
  final JummahSession session;
  const JummahCard({super.key, required this.session});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: AppColors.primary,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(session.label.toUpperCase(), style: const TextStyle(color: Colors.white70, fontWeight: FontWeight.w800, letterSpacing: 1.2, fontSize: 12)),
          const SizedBox(height: 14),
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(formatPrayerTime12h(session.khutbahTime), style: const TextStyle(color: Colors.white, fontSize: 24, fontWeight: FontWeight.w800)),
                    const Text('Khutbah', style: TextStyle(color: Colors.white70, fontSize: 12)),
                  ],
                ),
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(formatPrayerTime12h(session.iqamaTime), style: const TextStyle(color: Colors.white, fontSize: 24, fontWeight: FontWeight.w800)),
                    const Text('Iqamah', style: TextStyle(color: Colors.white70, fontSize: 12)),
                  ],
                ),
              ),
            ],
          ),
          if (session.imamName != null && session.imamName!.isNotEmpty) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                const Icon(Icons.person_outline, size: 14, color: Colors.white70),
                const SizedBox(width: 6),
                Text(session.imamName!, style: const TextStyle(color: Colors.white70, fontSize: 12)),
              ],
            ),
          ],
        ],
      ),
    );
  }
}
