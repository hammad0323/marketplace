import 'package:flutter/material.dart';
import 'mosque_listing_tab.dart';

class ServicesTab extends StatelessWidget {
  final int venueId;
  const ServicesTab({super.key, required this.venueId});

  @override
  Widget build(BuildContext context) {
    return MosqueListingTab(
      venueId: venueId,
      fetch: (services, id, page) => services.mosques.services(id, page: page),
      emptyIcon: Icons.handshake_outlined,
      emptyTitle: 'No services found',
      emptySubtitle: 'This mosque has no active services right now.',
    );
  }
}
