import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';
import '../common/empty_state.dart';
import '../common/loading_view.dart';
import 'category_listing_screen.dart';

/// Explore tab — the grand-category tiles (master prompt §16 "Programs /
/// Services / Events" as SaaS navigation modules). Fully data-driven: shows
/// whatever grand categories actually exist in th_grand_category rather
/// than three hardcoded tiles — see database/DB_MAPPING.md open question #1.
class ExploreScreen extends StatefulWidget {
  const ExploreScreen({super.key});

  @override
  State<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends State<ExploreScreen> {
  List<GrandCategory>? _grandCategories;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final categories = await context.read<AppServices>().categories.grandCategories();
      if (mounted) setState(() => _grandCategories = categories);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  static const _icons = {'program': Icons.auto_stories_outlined, 'service': Icons.handshake_outlined, 'event': Icons.event_outlined};
  IconData _iconFor(String name) {
    final lower = name.toLowerCase();
    for (final entry in _icons.entries) {
      if (lower.contains(entry.key)) return entry.value;
    }
    return Icons.category_outlined;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Explore')),
      body: _error != null
          ? Center(child: Text(_error!))
          : _grandCategories == null
              ? const LoadingView()
              : _grandCategories!.isEmpty
                  ? const EmptyState(icon: Icons.category_outlined, title: 'Nothing to explore yet', subtitle: 'Categories will show up here once they\'re published.')
                  : GridView.builder(
                      padding: const EdgeInsets.all(20),
                      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 16, crossAxisSpacing: 16, childAspectRatio: 1.05),
                      itemCount: _grandCategories!.length,
                      itemBuilder: (context, i) {
                        final gc = _grandCategories![i];
                        return _GrandCategoryTile(category: gc, icon: _iconFor(gc.name));
                      },
                    ),
    );
  }
}

class _GrandCategoryTile extends StatelessWidget {
  final GrandCategory category;
  final IconData icon;
  const _GrandCategoryTile({required this.category, required this.icon});

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => CategoryListingScreen(grandCategory: category))),
        child: Padding(
          padding: const EdgeInsets.all(18),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 46,
                height: 46,
                decoration: const BoxDecoration(color: AppColors.primaryLight, shape: BoxShape.circle),
                child: Icon(icon, color: AppColors.primary),
              ),
              const Spacer(),
              Text(category.name, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
              const SizedBox(height: 4),
              Text('${category.categoryCount} categor${category.categoryCount == 1 ? 'y' : 'ies'}', style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
            ],
          ),
        ),
      ),
    );
  }
}
