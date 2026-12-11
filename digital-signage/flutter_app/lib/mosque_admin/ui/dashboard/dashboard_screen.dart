import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/venue_models.dart';
import '../../state/auth_provider.dart';
import '../../state/screens_provider.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import 'package:hashir_app/ui/common/empty_state.dart';
import '../templates/template_picker_screen.dart';
import '../screens/screens_list_screen.dart';
import '../player/player_screen.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => context.read<ScreensProvider>().loadAll());
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<MosqueAuthProvider>();
    final screensProvider = context.watch<ScreensProvider>();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Dashboard'),
        actions: [
          IconButton(
            icon: const Icon(Icons.tv_rounded),
            tooltip: 'Use this device as a display',
            onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const SignagePlayerScreen())),
          ),
          IconButton(
            icon: const Icon(Icons.logout),
            tooltip: 'Log out',
            onPressed: () => context.read<MosqueAuthProvider>().logout(),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => screensProvider.loadAll(),
        child: screensProvider.isLoading && screensProvider.stats == null
            ? const LoadingView()
            : screensProvider.error != null && screensProvider.stats == null
                ? ErrorRetryView(message: screensProvider.error!, onRetry: () => screensProvider.loadAll())
                : _buildContent(context, auth, screensProvider),
      ),
    );
  }

  Widget _buildContent(BuildContext context, MosqueAuthProvider auth, ScreensProvider screensProvider) {
    final stats = screensProvider.stats;
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Row(
          children: [
            CircleAvatar(
              radius: 28,
              backgroundColor: DisplayColors.primary.withOpacity(0.1),
              backgroundImage: auth.venue?.profileImage != null && auth.venue!.profileImage!.isNotEmpty
                  ? NetworkImage(DisplayAppConfig.resolveVenueImageUrl(auth.venue!.profileImage))
                  : null,
              child: (auth.venue?.profileImage == null || auth.venue!.profileImage!.isEmpty)
                  ? const Icon(Icons.mosque, color: DisplayColors.primary)
                  : null,
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Welcome back,', style: const TextStyle(color: DisplayColors.textMuted, fontSize: 13)),
                  Text(auth.venue?.venueTitle ?? '', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: 24),
        if (stats != null) _ScreensUsageCard(stats: stats),
        const SizedBox(height: 20),
        Row(
          children: [
            Expanded(
              child: ElevatedButton.icon(
                onPressed: (stats?.atLimit ?? false)
                    ? () => ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Screen limit reached. Delete a screen or ask admin to raise your limit.')))
                    : () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const TemplatePickerScreen())),
                icon: const Icon(Icons.add),
                label: const Text('Create New Screen'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 20),
        OutlinedButton.icon(
          onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ScreensListScreen())),
          icon: const Icon(Icons.tv_outlined),
          label: const Text('View all screens'),
        ),
      ],
    );
  }
}

class _ScreensUsageCard extends StatelessWidget {
  final DashboardStats stats;
  const _ScreensUsageCard({required this.stats});

  @override
  Widget build(BuildContext context) {
    final limitLabel = stats.unlimited ? 'Unlimited' : '${stats.total} / ${stats.limit}';
    final progress = stats.unlimited || stats.limit == 0 ? 0.0 : (stats.total / stats.limit).clamp(0, 1).toDouble();
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                const Text('Screens', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                Text(limitLabel, style: const TextStyle(color: DisplayColors.textMuted)),
              ],
            ),
            const SizedBox(height: 12),
            ClipRRect(
              borderRadius: BorderRadius.circular(6),
              child: LinearProgressIndicator(
                value: stats.unlimited ? null : progress,
                minHeight: 8,
                backgroundColor: DisplayColors.border,
                valueColor: AlwaysStoppedAnimation(stats.atLimit ? DisplayColors.danger : DisplayColors.primary),
              ),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                _StatChip(label: 'Active', value: stats.active, color: DisplayColors.primary),
                const SizedBox(width: 12),
                _StatChip(label: 'Draft', value: stats.draft, color: DisplayColors.warning),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _StatChip extends StatelessWidget {
  final String label;
  final int value;
  final Color color;
  const _StatChip({required this.label, required this.value, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(color: color.withOpacity(0.1), borderRadius: BorderRadius.circular(8)),
      child: Text('$value $label', style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 13)),
    );
  }
}
