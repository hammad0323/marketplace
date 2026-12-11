import 'package:flutter/material.dart';
import 'mosque_listing_tab.dart';

class ProgramsTab extends StatelessWidget {
  final int venueId;
  const ProgramsTab({super.key, required this.venueId});

  @override
  Widget build(BuildContext context) {
    return MosqueListingTab(
      venueId: venueId,
      fetch: (services, id, page) => services.mosques.programs(id, page: page),
      emptyIcon: Icons.auto_stories_outlined,
      emptyTitle: 'No programs found',
      emptySubtitle: 'This mosque has no active programs right now.',
    );
  }
}
