import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/api_client.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';
import '../common/empty_state.dart';
import '../common/listing_card.dart';
import '../common/loading_view.dart';
import 'listing_detail_screen.dart';
import 'listings_filter_sheet.dart';

/// A paginated grid of programs/services/events (master prompt §19-21) —
/// scoped by categoryId, grandCategoryId, or type, whichever is passed.
/// Reached from Explore (no cityId/stateId/countryId passed in) it shows
/// every matching listing everywhere by default, matching the unscoped
/// "N available" count shown on the category list before this screen
/// opens — city only narrows those results when the user explicitly picks
/// one from the filter sheet. Reached from the home page's own Discovery
/// Tiles, which DO pass the user's resolved location, it instead opens
/// already scoped to it (city -> state -> country -> everywhere, same
/// widening as GET /mosques/nearby) — "click Programs from home and it
/// shows data where the user is located" rather than the Explore-style
/// unscoped browse.
class ListingsScreen extends StatefulWidget {
  final String title;
  final int? categoryId;
  final int? grandCategoryId;
  final String? type;
  final int? cityId;
  final int? stateId;
  final int? countryId;

  const ListingsScreen({super.key, required this.title, this.categoryId, this.grandCategoryId, this.type, this.cityId, this.stateId, this.countryId});

  @override
  State<ListingsScreen> createState() => _ListingsScreenState();
}

class _ListingsScreenState extends State<ListingsScreen> {
  final List<Listing> _items = [];
  int _page = 1;
  bool _hasMore = true;
  bool _loading = true;
  String? _error;
  ListingsFilterValues _filters = const ListingsFilterValues();

  // Which location tier actually had results — decided once on the first
  // page of the widening below, then reused for every later page so
  // pagination doesn't keep re-widening or land on a different tier than
  // page 1 did.
  int? _effectiveCityId;
  int? _effectiveStateId;
  int? _effectiveCountryId;
  bool _scopeDecided = false;

  @override
  void initState() {
    super.initState();
    _loadMore();
  }

  Future<void> _reload() async {
    setState(() { _items.clear(); _page = 1; _hasMore = true; _loading = true; _error = null; _scopeDecided = false; });
    await _loadMore();
  }

  Future<ApiPage<Listing>> _fetch({int? cityId, int? stateId, int? countryId}) {
    final services = context.read<AppServices>();
    return services.listings.list(
      type: widget.type,
      categoryId: _filters.category?.id ?? widget.categoryId,
      grandCategoryId: widget.grandCategoryId,
      cityId: cityId,
      stateId: stateId,
      countryId: countryId,
      genderId: _filters.gender?.id,
      ageGroupId: _filters.ageGroup?.id,
      day: _filters.day,
      date: _filters.date != null ? formatFilterDate(_filters.date!) : null,
      dateFrom: _filters.dateRange != null ? formatFilterDate(_filters.dateRange!.start) : null,
      dateTo: _filters.dateRange != null ? formatFilterDate(_filters.dateRange!.end) : null,
      page: _page,
    );
  }

  Future<void> _loadMore() async {
    if (!_hasMore) return;
    setState(() => _loading = true);
    try {
      final hasExplicitFilter = !_filters.isEmpty;
      ApiPage<Listing> page;
      if (hasExplicitFilter) {
        // The user's own filter choice always wins, every page — never
        // widened past what they explicitly picked.
        page = await _fetch(cityId: _filters.city?.id);
      } else if (!_scopeDecided) {
        page = await _fetch(cityId: widget.cityId);
        _effectiveCityId = widget.cityId;
        _effectiveStateId = null;
        _effectiveCountryId = null;
        if (page.items.isEmpty && widget.stateId != null) {
          page = await _fetch(stateId: widget.stateId);
          _effectiveCityId = null;
          _effectiveStateId = widget.stateId;
        }
        if (page.items.isEmpty && widget.countryId != null) {
          page = await _fetch(countryId: widget.countryId);
          _effectiveStateId = null;
          _effectiveCountryId = widget.countryId;
        }
        if (page.items.isEmpty) {
          page = await _fetch();
          _effectiveCountryId = null;
        }
        _scopeDecided = true;
      } else {
        page = await _fetch(cityId: _effectiveCityId, stateId: _effectiveStateId, countryId: _effectiveCountryId);
      }
      if (!mounted) return;
      setState(() { _items.addAll(page.items); _hasMore = page.hasMore; _page++; });
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openFilters() async {
    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (_) => ListingsFilterSheet(
        type: widget.type ?? 'event',
        initial: _filters,
        onApply: (values) {
          setState(() => _filters = values);
          _reload();
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.title),
        actions: [
          IconButton(
            icon: Icon(Icons.tune, color: _filters.isEmpty ? null : AppColors.primary),
            onPressed: _openFilters,
          ),
        ],
      ),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_error != null && _items.isEmpty) return Center(child: Text(_error!));
    if (_loading && _items.isEmpty) return const LoadingView();
    if (_items.isEmpty) return const EmptyState(icon: Icons.search_off, title: 'Nothing found', subtitle: 'Try different filters or check back later.');
    return RefreshIndicator(
      onRefresh: _reload,
      child: NotificationListener<ScrollNotification>(
        onNotification: (n) {
          if (n.metrics.pixels > n.metrics.maxScrollExtent - 300 && !_loading) _loadMore();
          return false;
        },
        child: GridView.builder(
          padding: const EdgeInsets.all(16),
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 14, crossAxisSpacing: 14, mainAxisExtent: ListingCard.previewHeight),
          itemCount: _items.length,
          itemBuilder: (context, i) {
            final item = _items[i];
            return ListingCard(listing: item, width: double.infinity, onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ListingDetailScreen(id: item.id))));
          },
        ),
      ),
    );
  }
}
