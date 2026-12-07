import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';

/// One program/service/event card (master prompt §7/§15) — image, title,
/// mosque/organization, date, category.
///
/// The image uses a fixed height (not an aspect ratio) so the card's total
/// height stays constant regardless of [width] — same fix as MosqueCard,
/// for the same reason: an aspect-ratio image sized against a fixed outer
/// height (horizontal scrollers) or a width-derived height (grids using
/// childAspectRatio) meant the card's actual content could be taller than
/// the space it was given, overflowing at the bottom. [previewHeight] is
/// the height this layout actually needs — anywhere this card sits in a
/// fixed-size list/grid should size from this constant instead of a
/// guessed number.
class ListingCard extends StatelessWidget {
  final Listing listing;
  final VoidCallback onTap;
  final double width;

  static const double imageHeight = 130;
  static const double previewHeight = 258;

  const ListingCard({super.key, required this.listing, required this.onTap, this.width = 220});

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: width,
      child: Card(
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                height: imageHeight,
                width: double.infinity,
                color: AppColors.primaryLight.withOpacity(0.3),
                // BoxFit.contain (not cover) — many of these images are
                // square or portrait, and cover was cropping them badly
                // inside this wide card; contain shows the whole photo.
                // (The image-tap-to-zoom viewer lives on the detail page
                // only — tapping the card here just opens that detail page.)
                child: listing.image != null && listing.image!.isNotEmpty
                    ? CachedNetworkImage(imageUrl: listing.image!, fit: BoxFit.contain, errorWidget: (_, __, ___) => _placeholder())
                    : _placeholder(),
              ),
              Padding(
                padding: const EdgeInsets.all(10),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (listing.category != null)
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(color: AppColors.primaryLight, borderRadius: BorderRadius.circular(20)),
                        child: Text(listing.category!, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: AppColors.primary)),
                      ),
                    const SizedBox(height: 6),
                    Text(listing.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14, height: 1.2)),
                    const SizedBox(height: 4),
                    if (listing.mosque != null)
                      Text(listing.mosque!.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, color: AppColors.textMuted)),
                    if (listing.displayStartDate != null || listing.displayDetailTime != null) ...[
                      const SizedBox(height: 6),
                      Row(
                        children: [
                          const Icon(Icons.calendar_today_outlined, size: 12, color: AppColors.textMuted),
                          const SizedBox(width: 4),
                          Expanded(
                            child: Text(
                              [listing.displayStartDate, listing.displayDetailTime].where((e) => e != null && e.isNotEmpty).join(' • '),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _placeholder() => Container(color: AppColors.primaryLight, alignment: Alignment.center, child: const Icon(Icons.event_outlined, color: AppColors.primary, size: 28));
}
