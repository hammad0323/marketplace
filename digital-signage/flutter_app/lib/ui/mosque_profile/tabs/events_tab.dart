import 'package:flutter/material.dart';
import 'mosque_listing_tab.dart';

class EventsTab extends StatelessWidget {
  final int venueId;
  const EventsTab({super.key, required this.venueId});

  @override
  Widget build(BuildContext context) {
    return MosqueListingTab(
      venueId: venueId,
      fetch: (services, id, page) => services.mosques.events(id, page: page),
      emptyIcon: Icons.event_busy_outlined,
      emptyTitle: 'No events found',
      emptySubtitle: 'This mosque has no upcoming events right now.',
    );
  }
}
