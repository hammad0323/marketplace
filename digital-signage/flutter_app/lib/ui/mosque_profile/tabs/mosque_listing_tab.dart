import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/api_client.dart';
import '../../../core/app_services.dart';
import '../../../models/listing.dart';
import '../../common/empty_state.dart';
import '../../common/listing_card.dart';
import '../../common/loading_view.dart';
import '../../explore/listing_detail_screen.dart';

/// Shared implementation behind ProgramsTab/ServicesTab/EventsTab on a
/// mosque's profile — same paginated grid, different MosqueService call and
/// empty-state copy (master prompt §43).
class MosqueListingTab extends StatefulWidget {
  final int venueId;
  final Future<ApiPage<Listing>> Function(AppServices services, int venueId, int page) fetch;
  final String emptyTitle;
  final String emptySubtitle;
  final IconData emptyIcon;

  const MosqueListingTab({super.key, required this.venueId, required this.fetch, required this.emptyTitle, required this.emptySubtitle, required this.emptyIcon});

  @override
  State<MosqueListingTab> createState() => _MosqueListingTabState();
}

class _MosqueListingTabState extends State<MosqueListingTab> {
  final List<Listing> _items = [];
  int _page = 1;
  bool _hasMore = true;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadMore();
  }

  Future<void> _loadMore() async {
    if (!_hasMore) return;
    setState(() => _loading = true);
    try {
      final result = await widget.fetch(context.read<AppServices>(), widget.venueId, _page);
      if (!mounted) return;
      setState(() {
        _items.addAll(result.items);
        _hasMore = result.hasMore;
        _page++;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null && _items.isEmpty) return Center(child: Text(_error!));
    if (_loading && _items.isEmpty) return const LoadingView();
    if (_items.isEmpty) return EmptyState(icon: widget.emptyIcon, title: widget.emptyTitle, subtitle: widget.emptySubtitle);

    return NotificationListener<ScrollNotification>(
      onNotification: (n) {
        if (n.metrics.pixels > n.metrics.maxScrollExtent - 200 && !_loading) _loadMore();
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
    );
  }
}
