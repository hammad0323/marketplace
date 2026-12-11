import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/venue_models.dart';
import '../../state/auth_provider.dart';
import '../../state/screens_provider.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import 'package:hashir_app/ui/common/empty_state.dart';
import '../../core/app_services.dart';
import '../../models/design_models.dart';
import '../designs/template_gallery_screen.dart';
import '../designs/my_designs_screen.dart';
import '../screens/screens_list_screen.dart';
import '../player/player_screen.dart';

class DashboardScreen extends StatefulWidget {
  final VoidCallback? onOpenTemplates;
  final VoidCallback? onOpenDesigns;
  const DashboardScreen({super.key, this.onOpenTemplates, this.onOpenDesigns});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  DesignerStats? _designer;
  List<DesignTemplate> _templates = const [];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<ScreensProvider>().loadAll();
      _loadDesigner();
    });
  }

  Future<void> _loadDesigner() async {
    final svc = context.read<DisplayAppServices>().designs;
    try {
      final r = await Future.wait([svc.stats(), svc.templates()]);
      if (!mounted) return;
      setState(() {
        _designer = r[0] as DesignerStats;
        _templates = (r[1] as TemplateLibrary).templates.take(10).toList();
      });
    } catch (_) {
      // The dashboard still works with the screen numbers alone.
    }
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
        onRefresh: () => Future.wait([screensProvider.loadAll(), _loadDesigner()]),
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
    final d = _designer;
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
                  const Text('Assalamu alaikum,', style: TextStyle(color: DisplayColors.textMuted, fontSize: 13)),
                  Text(auth.venue?.venueTitle ?? '', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: 20),
        // Designer numbers: screens on/offline, designs, templates.
        GridView.count(
          crossAxisCount: MediaQuery.of(context).size.width > 700 ? 5 : 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 10,
          crossAxisSpacing: 10,
          childAspectRatio: 1.7,
          children: [
            _Stat(icon: Icons.tv, value: stats?.total ?? d?.screensTotal ?? 0, label: 'Total screens', sub: stats == null ? null : (stats.unlimited ? 'No limit' : '${stats.limit} allowed')),
            _Stat(icon: Icons.wifi, value: d?.screensOnline ?? 0, label: 'Active screens', sub: 'Playing now', color: const Color(0xFF12805C)),
            _Stat(icon: Icons.wifi_off, value: d?.screensOffline ?? 0, label: 'Offline screens', sub: 'No TV seen lately', color: DisplayColors.warning),
            _Stat(icon: Icons.palette_outlined, value: d?.designs ?? 0, label: 'My designs', sub: '${d?.published ?? 0} published', onTap: widget.onOpenDesigns),
            _Stat(icon: Icons.dashboard_customize_outlined, value: d?.templates ?? 0, label: 'Templates', sub: (d?.ownTemplates ?? 0) > 0 ? '${d!.ownTemplates} of your own' : 'Ready to use', onTap: widget.onOpenTemplates),
          ],
        ),
        const SizedBox(height: 20),
        Row(children: [
          Expanded(
            child: FilledButton.icon(
              style: FilledButton.styleFrom(backgroundColor: DisplayColors.primary, padding: const EdgeInsets.symmetric(vertical: 14)),
              onPressed: widget.onOpenTemplates,
              icon: const Icon(Icons.dashboard_customize_outlined),
              label: const Text('Browse templates'),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: OutlinedButton.icon(
              style: OutlinedButton.styleFrom(padding: const EdgeInsets.symmetric(vertical: 14)),
              onPressed: (stats?.atLimit ?? false)
                  ? () => ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Screen limit reached. Delete a screen or ask admin to raise your limit.')))
                  : () => showCreateScreenSheet(context),
              icon: const Icon(Icons.add),
              label: const Text('Create screen'),
            ),
          ),
        ]),
        if (_templates.isNotEmpty) ...[
          const SizedBox(height: 26),
          Row(children: [
            const Expanded(child: Text('Start from a template', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 17))),
            TextButton(onPressed: widget.onOpenTemplates, child: const Text('See all')),
          ]),
          const SizedBox(height: 6),
          SizedBox(
            height: 170,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              itemCount: _templates.length,
              separatorBuilder: (_, __) => const SizedBox(width: 12),
              itemBuilder: (c, i) => SizedBox(
                width: 210,
                child: TemplateCard(template: _templates[i], onTap: () => showTemplatePreview(context, _templates[i]).then((_) => _loadDesigner())),
              ),
            ),
          ),
        ],
        if (stats != null) ...[
          const SizedBox(height: 22),
          _ScreensUsageCard(stats: stats),
        ],
        if ((d?.activity ?? const []).isNotEmpty) ...[
          const SizedBox(height: 22),
          const Text('Recent activity', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 17)),
          const SizedBox(height: 8),
          Card(
            child: Column(children: [
              for (final a in d!.activity.take(6))
                ListTile(
                  dense: true,
                  leading: const Icon(Icons.circle, size: 10, color: DisplayColors.primary),
                  title: Text.rich(TextSpan(children: [
                    TextSpan(text: a.label),
                    if (a.subject != null) TextSpan(text: ' ${a.subject}', style: const TextStyle(fontWeight: FontWeight.w600)),
                  ])),
                  trailing: Text(_ago(a.at), style: const TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
                ),
            ]),
          ),
        ],
        const SizedBox(height: 16),
        OutlinedButton.icon(
          onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ScreensListScreen())),
          icon: const Icon(Icons.tv_outlined),
          label: const Text('View all screens'),
        ),
      ],
    );
  }

  static String _ago(String at) {
    final t = DateTime.tryParse(at.replaceFirst(' ', 'T'));
    if (t == null) return '';
    final m = DateTime.now().difference(t).inMinutes;
    if (m < 1) return 'just now';
    if (m < 60) return '$m min ago';
    if (m < 1440) return '${m ~/ 60} h ago';
    return '${m ~/ 1440} d ago';
  }
}

class _Stat extends StatelessWidget {
  final IconData icon;
  final int value;
  final String label;
  final String? sub;
  final Color color;
  final VoidCallback? onTap;
  const _Stat({required this.icon, required this.value, required this.label, this.sub, this.color = DisplayColors.primary, this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: const BorderSide(color: DisplayColors.border)),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Row(children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(color: color.withOpacity(0.1), borderRadius: BorderRadius.circular(11)),
              child: Icon(icon, color: color, size: 20),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('$value', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, height: 1.1)),
                Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 12.5)),
                if (sub != null) Text(sub!, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: DisplayColors.textMuted, fontSize: 11)),
              ]),
            ),
          ]),
        ),
      ),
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
