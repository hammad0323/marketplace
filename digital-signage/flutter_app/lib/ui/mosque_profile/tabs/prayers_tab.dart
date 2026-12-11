import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/app_services.dart';
import '../../../models/prayer.dart';
import '../../common/empty_state.dart';
import '../../common/loading_view.dart';
import '../../common/prayer_design_picker.dart';
import '../../common/prayer_design_view.dart';

/// Prayers tab — the detail most people open the mosque page to check
/// first, so it's the default/active tab on the profile page. Renders
/// through the same selectable 5-design system as the home page (a design
/// picked here or on the home page applies both places). The live
/// countdown is owned by PrayerDesignView itself, not this screen.
class PrayersTab extends StatefulWidget {
  final int venueId;
  final String? mosqueName;
  const PrayersTab({super.key, required this.venueId, this.mosqueName});

  @override
  State<PrayersTab> createState() => _PrayersTabState();
}

class _PrayersTabState extends State<PrayersTab> {
  PrayerDay? _day;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final day = await context.read<AppServices>().mosques.prayers(widget.venueId);
      if (mounted) setState(() => _day = day);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) return ErrorRetryView(message: _error!, onRetry: () { setState(() => _error = null); _load(); });
    if (_day == null) return const LoadingView();
    if (!_day!.available || _day!.visiblePrayersForDisplay.isEmpty) {
      return const EmptyState(icon: Icons.schedule_outlined, title: 'No prayer times published', subtitle: 'This mosque hasn\'t published prayer times for today yet.');
    }
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Align(
          alignment: Alignment.centerRight,
          child: TextButton.icon(
            onPressed: () => showPrayerDesignPicker(context),
            icon: const Icon(Icons.palette_outlined, size: 16),
            label: const Text('Change design', style: TextStyle(fontSize: 12)),
          ),
        ),
        PrayerDesignView(day: _day!, mosqueName: widget.mosqueName),
      ],
    );
  }
}
