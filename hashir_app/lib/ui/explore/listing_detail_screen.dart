import 'package:add_2_calendar/add_2_calendar.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/text_utils.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';
import '../common/loading_view.dart';
import '../common/empty_state.dart';
import '../common/fullscreen_image_viewer.dart';
import '../common/listing_card.dart';
import '../mosque_profile/mosque_profile_screen.dart';

/// The program/service/event detail page (master prompt §19-21) — one
/// screen for all three, since th_details backs them all identically.
class ListingDetailScreen extends StatefulWidget {
  final int id;
  const ListingDetailScreen({super.key, required this.id});

  @override
  State<ListingDetailScreen> createState() => _ListingDetailScreenState();
}

class _ListingDetailScreenState extends State<ListingDetailScreen> {
  Listing? _listing;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final listing = await context.read<AppServices>().listings.detail(widget.id);
      if (mounted) setState(() => _listing = listing);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  void _addToCalendar(Listing l) {
    DateTime start;
    try {
      start = DateTime.parse(l.startDate ?? '');
    } catch (_) {
      start = DateTime.now();
    }
    final event = Event(
      title: l.title,
      description: stripHtml(l.description),
      location: l.location ?? l.city ?? '',
      startDate: start,
      endDate: start.add(const Duration(hours: 2)),
    );
    Add2Calendar.addEvent2Cal(event);
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) return Scaffold(appBar: AppBar(), body: ErrorRetryView(message: _error!, onRetry: () { setState(() => _error = null); _load(); }));
    if (_listing == null) return const Scaffold(body: LoadingView());
    final l = _listing!;
    final isEvent = (l.grandCategory ?? '').toLowerCase().contains('event');

    return Scaffold(
      body: CustomScrollView(
        slivers: [
          SliverAppBar(
            expandedHeight: 240,
            pinned: true,
            iconTheme: const IconThemeData(color: Colors.white),
            flexibleSpace: FlexibleSpaceBar(
              background: GestureDetector(
                onTap: (l.image != null && l.image!.isNotEmpty) ? () => openImageViewer(context, l.image!) : null,
                child: l.image != null && l.image!.isNotEmpty
                    ? CachedNetworkImage(imageUrl: l.image!, fit: BoxFit.cover, errorWidget: (_, __, ___) => Container(color: AppColors.primaryDark))
                    : Container(color: AppColors.primaryDark, child: const Icon(Icons.image_outlined, color: Colors.white54, size: 48)),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (l.category != null)
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(color: AppColors.primaryLight, borderRadius: BorderRadius.circular(20)),
                      child: Text(l.category!, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: AppColors.primary)),
                    ),
                  const SizedBox(height: 10),
                  Text(l.title, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
                  if (l.mosque != null) ...[
                    const SizedBox(height: 6),
                    GestureDetector(
                      onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: l.mosque!.venueId))),
                      child: Row(children: [
                        const Icon(Icons.mosque_outlined, size: 15, color: AppColors.primary),
                        const SizedBox(width: 6),
                        Text(l.mosque!.name, style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600)),
                      ]),
                    ),
                  ],
                  const SizedBox(height: 18),
                  if (l.displayStartDate != null) _infoRow(Icons.calendar_today_outlined, [l.displayStartDate, l.detailDay].where((e) => e != null && e.isNotEmpty).join(' • ')),
                  if (l.displayDetailTime != null) _infoRow(Icons.schedule_outlined, l.displayDetailTime!),
                  // Checked for non-EMPTY, not just non-null — a blank ""
                  // location/city previously still passed the null check
                  // and showed the pin icon next to nothing.
                  if (_locationText(l) != null) _infoRow(Icons.place_outlined, _locationText(l)!),
                  if (l.description != null && l.description!.isNotEmpty) ...[
                    const SizedBox(height: 12),
                    const Text('About', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                    const SizedBox(height: 6),
                    Text(stripHtml(l.description), style: const TextStyle(height: 1.5)),
                  ],
                  const SizedBox(height: 22),
                  Row(children: [
                    if (l.mosque != null)
                      Expanded(
                        child: OutlinedButton(
                          onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: l.mosque!.venueId))),
                          child: const Text('Visit Mosque'),
                        ),
                      ),
                    if (l.mosque != null && isEvent) const SizedBox(width: 12),
                    if (isEvent) Expanded(child: ElevatedButton(onPressed: () => _addToCalendar(l), child: const Text('Add to Calendar'))),
                  ]),
                  if (l.related.isNotEmpty) ...[
                    const SizedBox(height: 30),
                    const Text('Related', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
                    const SizedBox(height: 12),
                    SizedBox(
                      height: ListingCard.previewHeight,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        itemCount: l.related.length,
                        separatorBuilder: (_, __) => const SizedBox(width: 12),
                        itemBuilder: (context, i) {
                          final r = l.related[i];
                          return ListingCard(listing: r, width: 190, onTap: () => Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => ListingDetailScreen(id: r.id))));
                        },
                      ),
                    ),
                  ],
                  const SizedBox(height: 20),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  String? _locationText(Listing l) {
    if (l.location != null && l.location!.isNotEmpty) return l.location;
    if (l.city != null && l.city!.isNotEmpty) return l.city;
    return null;
  }

  Widget _infoRow(IconData icon, String text) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Row(children: [Icon(icon, size: 16, color: AppColors.textMuted), const SizedBox(width: 10), Expanded(child: Text(text))]),
      );
}
