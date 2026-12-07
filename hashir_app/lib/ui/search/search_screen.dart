import 'dart:async';
import 'package:flutter/foundation.dart' show listEquals;
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';
import '../../models/mosque.dart';
import '../../services/search_service.dart';
import '../common/mosque_card.dart';
import '../common/listing_card.dart';
import '../mosque_profile/mosque_profile_screen.dart';
import '../explore/listing_detail_screen.dart';

/// Global search (master prompt §37) — results grouped into Mosque/
/// Programs/Services/Events tabs (only the tabs that actually have results
/// are shown), each a vertically-scrolling grid rather than a horizontal
/// carousel, so results beyond the first few don't require sideways
/// swiping to find.
class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> with TickerProviderStateMixin {
  final _controller = TextEditingController();
  Timer? _debounce;
  SearchResults? _results;
  bool _loading = false;

  TabController? _tabController;
  List<_ResultTab> _tabs = [];

  void _onChanged(String q) {
    _debounce?.cancel();
    if (q.trim().length < 2) {
      setState(() { _results = null; _rebuildTabs([]); });
      return;
    }
    _debounce = Timer(const Duration(milliseconds: 400), () => _search(q.trim()));
  }

  Future<void> _search(String q) async {
    setState(() => _loading = true);
    try {
      final results = await context.read<AppServices>().search.search(q);
      if (!mounted) return;
      setState(() => _results = results);
      _rebuildTabs(_buildTabs(results));
    } catch (_) {
      // A failed search just shows nothing rather than an error banner —
      // the user is mid-typing, not performing a deliberate action.
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  List<_ResultTab> _buildTabs(SearchResults results) {
    final programs = results.listings.where((l) => _isGrandCategory(l, const ['program', 'halaqah'])).toList();
    final services = results.listings.where((l) => _isGrandCategory(l, const ['service'])).toList();
    final events = results.listings.where((l) => _isGrandCategory(l, const ['event'])).toList();

    return [
      if (results.mosques.isNotEmpty) _ResultTab(label: 'Mosques', icon: Icons.mosque_outlined, mosques: results.mosques),
      if (programs.isNotEmpty) _ResultTab(label: 'Programs', icon: Icons.auto_stories_outlined, listings: programs),
      if (services.isNotEmpty) _ResultTab(label: 'Services', icon: Icons.handshake_outlined, listings: services),
      if (events.isNotEmpty) _ResultTab(label: 'Events', icon: Icons.event_outlined, listings: events),
    ];
  }

  bool _isGrandCategory(Listing l, List<String> keys) {
    final g = l.grandCategory?.toLowerCase() ?? '';
    return keys.any((k) => g.contains(k));
  }

  /// Rebuilds the TabController only when the actual set of tabs changes —
  /// a TabController's length is fixed at construction, and recreating it
  /// on every keystroke would reset whichever tab the user has selected.
  void _rebuildTabs(List<_ResultTab> tabs) {
    final sameShape = listEquals([for (final t in tabs) t.label], [for (final t in _tabs) t.label]);
    if (sameShape) {
      // Same tabs, fresh data underneath (e.g. a re-search) — just swap
      // the data without touching the controller/selected index.
      _tabs = tabs;
      return;
    }
    _tabController?.dispose();
    _tabs = tabs;
    _tabController = tabs.isEmpty ? null : TabController(length: tabs.length, vsync: this);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _tabController?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: TextField(
          controller: _controller,
          autofocus: true,
          onChanged: _onChanged,
          decoration: const InputDecoration(hintText: 'Search mosques, programs, services & events', border: InputBorder.none),
        ),
        bottom: _tabController == null
            ? null
            : TabBar(
                controller: _tabController,
                isScrollable: true,
                labelColor: AppColors.primary,
                unselectedLabelColor: AppColors.textMuted,
                indicatorColor: AppColors.primary,
                tabs: [for (final t in _tabs) Tab(icon: Icon(t.icon, size: 18), text: t.label)],
              ),
      ),
      body: _loading
          ? const LinearProgressIndicator()
          : _results == null
              ? const Padding(padding: EdgeInsets.all(24), child: Text('Start typing to search.', style: TextStyle(color: AppColors.textMuted)))
              : _results!.isEmpty
                  ? const Padding(padding: EdgeInsets.all(24), child: Text('No results found.', style: TextStyle(color: AppColors.textMuted)))
                  : Column(
                      children: [
                        if (_results!.categories.isNotEmpty || _results!.cities.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                            child: Wrap(spacing: 8, runSpacing: 8, children: [
                              for (final c in _results!.categories) Chip(label: Text(c['name'] ?? '')),
                              for (final c in _results!.cities) Chip(label: Text(c['name'] ?? '')),
                            ]),
                          ),
                        Expanded(
                          child: _tabController == null
                              ? const SizedBox.shrink()
                              : TabBarView(
                                  controller: _tabController,
                                  children: [for (final t in _tabs) _ResultGrid(tab: t)],
                                ),
                        ),
                      ],
                    ),
    );
  }
}

class _ResultTab {
  final String label;
  final IconData icon;
  final List<Mosque> mosques;
  final List<Listing> listings;
  _ResultTab({required this.label, required this.icon, this.mosques = const [], this.listings = const []});
}

/// A vertically-scrolling grid of either mosques or listings — replaces the
/// old horizontal carousel so results aren't limited to what fits on one
/// swipe-able row.
class _ResultGrid extends StatelessWidget {
  final _ResultTab tab;
  const _ResultGrid({required this.tab});

  @override
  Widget build(BuildContext context) {
    if (tab.mosques.isNotEmpty) {
      return GridView.builder(
        padding: const EdgeInsets.all(16),
        gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 260, mainAxisSpacing: 16, crossAxisSpacing: 16, mainAxisExtent: MosqueCard.previewHeight),
        itemCount: tab.mosques.length,
        itemBuilder: (context, i) {
          final m = tab.mosques[i];
          return MosqueCard(mosque: m, width: double.infinity, onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: m.venueId))));
        },
      );
    }
    return GridView.builder(
      padding: const EdgeInsets.all(16),
      gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 220, mainAxisSpacing: 16, crossAxisSpacing: 16, mainAxisExtent: ListingCard.previewHeight),
      itemCount: tab.listings.length,
      itemBuilder: (context, i) {
        final l = tab.listings[i];
        return ListingCard(listing: l, width: double.infinity, onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ListingDetailScreen(id: l.id))));
      },
    );
  }
}
