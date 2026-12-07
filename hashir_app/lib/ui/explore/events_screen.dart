import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/api_client.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';
import '../common/empty_state.dart';
import '../common/listing_card.dart';
import '../common/loading_view.dart';
import 'events_calendar_screen.dart';
import 'listing_detail_screen.dart';
import 'listings_filter_sheet.dart';

/// Events bottom-nav tab (master prompt §4) — every event everywhere by
/// default; city only narrows the results when explicitly picked from the
/// filter sheet, never ambiently from the device's own location. Reached
/// from the home page's Discovery Tiles instead (which pass the resolved
/// location), it opens already scoped to it — city -> state -> country ->
/// everywhere, same widening as GET /mosques/nearby.
class EventsScreen extends StatefulWidget {
  final int? cityId;
  final int? stateId;
  final int? countryId;

  const EventsScreen({super.key, this.cityId, this.stateId, this.countryId});

  @override
  State<EventsScreen> createState() => _EventsScreenState();
}

class _EventsScreenState extends State<EventsScreen> {
  final List<Listing> _items = [];
  int _page = 1;
  bool _hasMore = true;
  bool _loading = true;
  String? _error;
  ListingsFilterValues _filters = const ListingsFilterValues();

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
      type: 'event',
      cityId: cityId,
      stateId: stateId,
      countryId: countryId,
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
        type: 'event',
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
        title: const Text('Events'),
        actions: [
          IconButton(
            icon: const Icon(Icons.calendar_month_outlined),
            tooltip: 'Calendar view',
            onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const EventsCalendarScreen())),
          ),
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
    if (_items.isEmpty) {
      return const EmptyState(icon: Icons.event_busy_outlined, title: 'No events found', subtitle: 'Try different filters or check back later.');
    }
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
