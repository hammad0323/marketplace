import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../models/listing.dart';
import '../../models/location.dart';
import '../common/listing_card.dart';
import '../common/skeleton.dart';
import '../explore/listing_detail_screen.dart';

/// A horizontal "Nearby Events"/"Programs"/"Services" row (master prompt
/// §7) — fetches details/list.php scoped to `type` and the current location,
/// or (when [venueId] is set — the user has a followed "my mosque") scoped
/// to that one mosque's own programs/services/events instead.
class ListingSection extends StatefulWidget {
  final String title;
  final String type; // program | service | event
  final ResolvedLocation? location;
  final int? venueId;

  const ListingSection({super.key, required this.title, required this.type, required this.location, this.venueId});

  @override
  State<ListingSection> createState() => _ListingSectionState();
}

class _ListingSectionState extends State<ListingSection> {
  List<Listing>? _items;
  ResolvedLocation? _loadedFor;
  int? _loadedForVenue;

  Future<void> _load() async {
    final loc = widget.location;
    _loadedFor = loc;
    _loadedForVenue = widget.venueId;
    try {
      final services = context.read<AppServices>();
      final venueId = widget.venueId;
      if (venueId != null) {
        final page = await switch (widget.type) {
          'program' => services.mosques.programs(venueId),
          'service' => services.mosques.services(venueId),
          _ => services.mosques.events(venueId),
        };
        if (mounted) setState(() => _items = page.items);
        return;
      }

      // Same city -> state -> country -> everywhere widening hierarchy as
      // GET /mosques/nearby — this used to only ever try cityId and
      // otherwise accept an unscoped/global fetch as final, so a location
      // resolved only to state or country level (GPS matched a state but
      // not an exact city, say) skipped straight to global results while
      // Nearby Mosques correctly narrowed to that state/country. Requires
      // the backend's state_id/country_id support on details/list.php —
      // see ListingService.list()'s own comment.
      if (loc?.cityId != null) {
        final page = await services.listings.list(type: widget.type, cityId: loc!.cityId);
        if (page.items.isNotEmpty) {
          if (mounted) setState(() => _items = page.items);
          return;
        }
      }
      if (loc?.stateId != null) {
        final page = await services.listings.list(type: widget.type, stateId: loc!.stateId);
        if (page.items.isNotEmpty) {
          if (mounted) setState(() => _items = page.items);
          return;
        }
      }
      if (loc?.countryId != null) {
        final page = await services.listings.list(type: widget.type, countryId: loc!.countryId);
        if (page.items.isNotEmpty) {
          if (mounted) setState(() => _items = page.items);
          return;
        }
      }
      // Nothing resolved at any tier (or no location at all) — widen to
      // everywhere rather than showing an empty (or hidden) section.
      final anyCity = await services.listings.list(type: widget.type);
      if (mounted) setState(() => _items = anyCity.items);
    } catch (_) {
      if (mounted) setState(() => _items = []);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (widget.venueId != _loadedForVenue || (widget.venueId == null && widget.location != _loadedFor)) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }

    if (_items != null && _items!.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(widget.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        const SizedBox(height: 12),
        if (_items == null)
          SizedBox(
            height: ListingCard.previewHeight,
            child: ListView.separated(scrollDirection: Axis.horizontal, itemCount: 3, separatorBuilder: (_, __) => const SizedBox(width: 12), itemBuilder: (_, __) => const CardSkeleton(width: 190)),
          )
        else
          SizedBox(
            height: ListingCard.previewHeight,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              itemCount: _items!.length,
              separatorBuilder: (_, __) => const SizedBox(width: 12),
              itemBuilder: (context, i) {
                final item = _items![i];
                return ListingCard(listing: item, width: 190, onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ListingDetailScreen(id: item.id))));
              },
            ),
          ),
      ],
    );
  }
}
