import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';
import '../../models/mosque.dart';
import 'follow_button.dart';

/// The mosque card used on Home, Mosque Finder, and search results (master
/// prompt §10) — cover image, logo, name/aka, location, followers, Follow.
///
/// The cover uses a fixed height (not an aspect ratio) so the card's total
/// height stays the same regardless of [width] — an aspect-ratio image
/// combined with a fixed-height horizontal scroller (as used on Home) meant
/// the card's actual content was taller than the space it was given,
/// overflowing at the bottom. [previewHeight] is the height that layout
/// actually needs; anywhere this card sits in a fixed-height horizontal
/// list should size that box from this constant instead of a guessed number,
/// so the two can never drift out of sync again.
class MosqueCard extends StatelessWidget {
  final Mosque mosque;
  final VoidCallback onTap;
  final double width;

  static const double coverHeight = 108;
  static const double previewHeight = 236;

  const MosqueCard({super.key, required this.mosque, required this.onTap, this.width = 240});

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
              Stack(
                clipBehavior: Clip.none,
                children: [
                  SizedBox(
                    height: coverHeight,
                    width: double.infinity,
                    child: mosque.coverImage != null && mosque.coverImage!.isNotEmpty
                        ? CachedNetworkImage(imageUrl: mosque.coverImage!, fit: BoxFit.cover, errorWidget: (_, __, ___) => _placeholder())
                        : _placeholder(),
                  ),
                  Positioned(
                    left: 12,
                    bottom: -16,
                    child: Container(
                      width: 40,
                      height: 40,
                      decoration: BoxDecoration(
                        color: AppColors.surface,
                        shape: BoxShape.circle,
                        border: Border.all(color: AppColors.surface, width: 3),
                        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.12), blurRadius: 6)],
                      ),
                      child: ClipOval(
                        child: mosque.profileImage != null && mosque.profileImage!.isNotEmpty
                            ? CachedNetworkImage(imageUrl: mosque.profileImage!, fit: BoxFit.cover, errorWidget: (_, __, ___) => const Icon(Icons.mosque, color: AppColors.primary, size: 18))
                            : const Icon(Icons.mosque, color: AppColors.primary, size: 18),
                      ),
                    ),
                  ),
                ],
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(14, 26, 14, 12),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(mosque.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                    if (mosque.locationLine.isNotEmpty) ...[
                      const SizedBox(height: 2),
                      Row(
                        children: [
                          const Icon(Icons.place_outlined, size: 13, color: AppColors.textMuted),
                          const SizedBox(width: 3),
                          Expanded(child: Text(mosque.locationLine, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, color: AppColors.textMuted))),
                        ],
                      ),
                    ],
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            '${mosque.followersCount ?? 0} follower${(mosque.followersCount ?? 0) == 1 ? '' : 's'}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 11, color: AppColors.textMuted, fontWeight: FontWeight.w600),
                          ),
                        ),
                        FollowButton(
                          venueId: mosque.venueId,
                          mosqueName: mosque.name,
                          mosqueProfileImage: mosque.profileImage,
                          mosqueCoverImage: mosque.coverImage,
                          compact: true,
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _placeholder() => Container(color: AppColors.primaryLight, alignment: Alignment.center, child: const Icon(Icons.mosque, color: AppColors.primary, size: 32));
}
