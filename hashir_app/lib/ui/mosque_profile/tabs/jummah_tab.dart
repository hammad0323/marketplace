import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/app_services.dart';
import '../../../models/prayer.dart';
import '../../common/empty_state.dart';
import '../../common/loading_view.dart';
import '../../common/jummah_card.dart';

class JummahTab extends StatefulWidget {
  final int venueId;
  const JummahTab({super.key, required this.venueId});

  @override
  State<JummahTab> createState() => _JummahTabState();
}

class _JummahTabState extends State<JummahTab> {
  List<JummahSession>? _sessions;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final sessions = await context.read<AppServices>().mosques.jummah(widget.venueId);
      if (mounted) setState(() => _sessions = sessions);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) return ErrorRetryView(message: _error!, onRetry: () { setState(() => _error = null); _load(); });
    if (_sessions == null) return const LoadingView();
    if (_sessions!.isEmpty) return const EmptyState(icon: Icons.groups_outlined, title: 'No Jummah scheduled', subtitle: 'This mosque hasn\'t published Jummah times.');
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [for (final s in _sessions!) Padding(padding: const EdgeInsets.only(bottom: 12), child: JummahCard(session: s))],
    );
  }
}
