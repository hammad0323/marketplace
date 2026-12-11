import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/text_utils.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';
import '../common/empty_state.dart';
import '../common/loading_view.dart';
import 'listings_screen.dart';

/// Categories under one grand category (master prompt §17/§18). Tapping a
/// category goes straight to its listings — there's no further subcategory
/// level in the real schema (see database/DB_MAPPING.md), so this is the
/// bottom of the taxonomy drill-down.
class CategoryListingScreen extends StatefulWidget {
  final GrandCategory grandCategory;
  const CategoryListingScreen({super.key, required this.grandCategory});

  @override
  State<CategoryListingScreen> createState() => _CategoryListingScreenState();
}

class _CategoryListingScreenState extends State<CategoryListingScreen> {
  List<ListingCategory>? _categories;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// th_grand_category has no explicit program/service/event slug — same
  /// inference ExploreScreen._iconFor already uses for its own icon choice.
  /// Without this, every category drilled into from here opened
  /// ListingsScreen with no `type` at all, and its filter sheet fell back
  /// to `type ?? 'event'` — hiding Gender/Age Group even for an actual
  /// Programs category, which is exactly "filter not showing gender/age
  /// group when coming from Explore".
  String? get _inferredType {
    final name = widget.grandCategory.name.toLowerCase();
    if (name.contains('program')) return 'program';
    if (name.contains('service')) return 'service';
    if (name.contains('event')) return 'event';
    return null;
  }

  Future<void> _load() async {
    try {
      final categories = await context.read<AppServices>().categories.categories(widget.grandCategory.id);
      if (mounted) setState(() => _categories = categories);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.grandCategory.name)),
      body: _error != null
          ? Center(child: Text(_error!))
          : _categories == null
              ? const LoadingView()
              : _categories!.isEmpty
                  ? EmptyState(icon: Icons.category_outlined, title: 'No categories yet', subtitle: 'Check back soon for ${widget.grandCategory.name.toLowerCase()} categories.')
                  : ListView.separated(
                      padding: const EdgeInsets.all(16),
                      itemCount: _categories!.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 12),
                      itemBuilder: (context, i) {
                        final c = _categories![i];
                        return Card(
                          clipBehavior: Clip.antiAlias,
                          child: InkWell(
                            onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ListingsScreen(title: c.name, categoryId: c.id, type: _inferredType))),
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Row(
                                children: [
                                  ClipRRect(
                                    borderRadius: BorderRadius.circular(12),
                                    child: c.image != null && c.image!.isNotEmpty
                                        ? CachedNetworkImage(imageUrl: c.image!, width: 56, height: 56, fit: BoxFit.cover, errorWidget: (_, __, ___) => _placeholder())
                                        : _placeholder(),
                                  ),
                                  const SizedBox(width: 14),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(c.name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                                        if (c.description != null && c.description!.isNotEmpty)
                                          Text(stripHtml(c.description), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                                        const SizedBox(height: 4),
                                        Text('${c.listingCount} available', style: const TextStyle(color: AppColors.primary, fontSize: 12, fontWeight: FontWeight.w700)),
                                      ],
                                    ),
                                  ),
                                  const Icon(Icons.chevron_right, color: AppColors.textMuted),
                                ],
                              ),
                            ),
                          ),
                        );
                      },
                    ),
    );
  }

  Widget _placeholder() => Container(width: 56, height: 56, color: AppColors.primaryLight, child: const Icon(Icons.category_outlined, color: AppColors.primary));
}
