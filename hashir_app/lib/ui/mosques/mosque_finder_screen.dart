import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../models/location.dart';
import '../../models/mosque.dart';
import '../../state/location_provider.dart';
import '../common/empty_state.dart';
import '../common/loading_view.dart';
import '../common/mosque_card.dart';
import '../mosque_profile/mosque_profile_screen.dart';

/// Mosque Finder (master prompt §8/§9) — shows EVERY mosque by default
/// (sorted with the user's own city first), not just their city, with
/// search/sort and a Country -> State -> City filter to narrow it down.
class MosqueFinderScreen extends StatefulWidget {
  const MosqueFinderScreen({super.key});

  @override
  State<MosqueFinderScreen> createState() => _MosqueFinderScreenState();
}

class _MosqueFinderScreenState extends State<MosqueFinderScreen> {
  final _searchController = TextEditingController();
  Timer? _searchDebounce;
  Country? _country;
  StateProvince? _state;
  City? _city;
  String _sort = 'nearest';

  final List<Mosque> _items = [];
  int _page = 1;
  bool _hasMore = true;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _reload();
  }

  @override
  void dispose() {
    _searchDebounce?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  /// Auto-searches 400ms after the user stops typing — same debounce as the
  /// global Search screen — instead of requiring a tap on the arrow/submit
  /// button to trigger a search.
  void _onSearchChanged(String _) {
    _searchDebounce?.cancel();
    _searchDebounce = Timer(const Duration(milliseconds: 400), _reload);
  }

  Future<void> _reload() async {
    setState(() { _items.clear(); _page = 1; _hasMore = true; _loading = true; _error = null; });
    await _loadMore();
  }

  Future<void> _loadMore() async {
    if (!_hasMore) return;
    setState(() => _loading = true);
    try {
      // No explicit city filter chosen yet? Show every mosque, but hint the
      // "nearest" sort with the user's own resolved city so it surfaces
      // first rather than filtering everything else away.
      final preferCityId = _city == null ? context.read<LocationProvider>().current?.cityId : null;
      final page = await context.read<AppServices>().mosques.list(
            q: _searchController.text.trim().isEmpty ? null : _searchController.text.trim(),
            countryId: _country?.id,
            stateId: _state?.id,
            cityId: _city?.id,
            preferCityId: preferCityId,
            sort: _sort,
            page: _page,
          );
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
      builder: (_) => _FilterSheet(
        country: _country, state: _state, city: _city, sort: _sort,
        onApply: (country, state, city, sort) {
          setState(() { _country = country; _state = state; _city = city; _sort = sort; });
          _reload();
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Mosque Finder'),
        actions: [IconButton(icon: const Icon(Icons.tune), onPressed: _openFilters)],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
            child: TextField(
              controller: _searchController,
              onChanged: _onSearchChanged,
              decoration: const InputDecoration(
                hintText: 'Search mosque name',
                prefixIcon: Icon(Icons.search),
              ),
            ),
          ),
          if (_country != null || _state != null || _city != null)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Align(
                alignment: Alignment.centerLeft,
                child: Wrap(spacing: 8, children: [
                  if (_country != null) Chip(label: Text(_country!.name)),
                  if (_state != null) Chip(label: Text(_state!.name)),
                  if (_city != null) Chip(label: Text(_city!.name)),
                ]),
              ),
            ),
          Expanded(child: _buildBody()),
        ],
      ),
    );
  }

  Widget _buildBody() {
    if (_error != null && _items.isEmpty) return Center(child: Text(_error!));
    if (_loading && _items.isEmpty) return const LoadingView();
    if (_items.isEmpty) {
      return const EmptyState(icon: Icons.mosque_outlined, title: 'No mosques found', subtitle: 'Try a different city, or clear your filters.');
    }
    return NotificationListener<ScrollNotification>(
      onNotification: (n) {
        if (n.metrics.pixels > n.metrics.maxScrollExtent - 300 && !_loading) _loadMore();
        return false;
      },
      child: RefreshIndicator(
        onRefresh: _reload,
        child: GridView.builder(
          padding: const EdgeInsets.all(16),
          // mainAxisExtent (a fixed row height), not childAspectRatio — the
          // card's height no longer scales with its width (see
          // MosqueCard's own comment), so deriving height from width via an
          // aspect ratio would overflow on any screen narrower than the
          // width that ratio was tuned for.
          gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 260, mainAxisSpacing: 16, crossAxisSpacing: 16, mainAxisExtent: MosqueCard.previewHeight),
          itemCount: _items.length,
          itemBuilder: (context, i) {
            final m = _items[i];
            return MosqueCard(mosque: m, width: double.infinity, onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: m.venueId))));
          },
        ),
      ),
    );
  }
}

class _FilterSheet extends StatefulWidget {
  final Country? country;
  final StateProvince? state;
  final City? city;
  final String sort;
  final void Function(Country?, StateProvince?, City?, String) onApply;

  const _FilterSheet({required this.country, required this.state, required this.city, required this.sort, required this.onApply});

  @override
  State<_FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends State<_FilterSheet> {
  List<Country> _countries = [];
  List<StateProvince> _states = [];
  List<City> _cities = [];
  Country? _country;
  StateProvince? _state;
  City? _city;
  late String _sort = widget.sort;

  @override
  void initState() {
    super.initState();
    _country = widget.country;
    _state = widget.state;
    _city = widget.city;
    _init();
  }

  Future<void> _init() async {
    try {
      final services = context.read<AppServices>();
      final countries = await services.locations.countries();
      if (!mounted) return;
      setState(() => _countries = countries);
      if (_country != null) {
        final states = await services.locations.states(_country!.id);
        if (mounted) setState(() => _states = states);
      }
      if (_state != null) {
        final cities = await services.locations.cities(_state!.id);
        if (mounted) setState(() => _cities = cities);
      }
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(left: 20, right: 20, top: 20, bottom: 20 + MediaQuery.of(context).viewInsets.bottom),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text('Filters', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: 16),
              DropdownButtonFormField<Country>(
                decoration: const InputDecoration(labelText: 'Country'),
                value: _country,
                items: [for (final c in _countries) DropdownMenuItem(value: c, child: Text(c.name))],
                onChanged: (c) async {
                  setState(() { _country = c; _state = null; _city = null; _states = []; _cities = []; });
                  if (c == null) return;
                  try {
                    final states = await context.read<AppServices>().locations.states(c.id);
                    if (mounted) setState(() => _states = states);
                  } catch (e) {
                    if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
                  }
                },
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<StateProvince>(
                decoration: const InputDecoration(labelText: 'State / Province'),
                value: _state,
                items: [for (final s in _states) DropdownMenuItem(value: s, child: Text(s.name))],
                onChanged: _states.isEmpty ? null : (s) async {
                  setState(() { _state = s; _city = null; _cities = []; });
                  if (s == null) return;
                  try {
                    final cities = await context.read<AppServices>().locations.cities(s.id);
                    if (mounted) setState(() => _cities = cities);
                  } catch (e) {
                    if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
                  }
                },
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<City>(
                decoration: const InputDecoration(labelText: 'City'),
                value: _city,
                items: [for (final c in _cities) DropdownMenuItem(value: c, child: Text(c.name))],
                onChanged: _cities.isEmpty ? null : (c) => setState(() => _city = c),
              ),
              const SizedBox(height: 16),
              const Text('Sort by', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              Wrap(spacing: 8, children: [
                for (final entry in const {'alphabetical': 'A-Z', 'most_followed': 'Most followed', 'recent': 'Recently updated', 'nearest': 'Nearest'}.entries)
                  ChoiceChip(label: Text(entry.value), selected: _sort == entry.key, onSelected: (_) => setState(() => _sort = entry.key)),
              ]),
              const SizedBox(height: 20),
              Row(children: [
                Expanded(child: OutlinedButton(onPressed: () { setState(() { _country = null; _state = null; _city = null; _sort = 'alphabetical'; }); }, child: const Text('Clear'))),
                const SizedBox(width: 12),
                Expanded(
                  child: FilledButton(
                    onPressed: () { widget.onApply(_country, _state, _city, _sort); Navigator.pop(context); },
                    child: const Text('Apply'),
                  ),
                ),
              ]),
            ],
          ),
        ),
      ),
    );
  }
}
