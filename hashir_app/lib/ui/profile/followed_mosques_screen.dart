import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../state/my_mosque_provider.dart';
import '../common/empty_state.dart';
import '../mosque_profile/mosque_profile_screen.dart';

/// The mosques this device follows (fully local — MyMosqueProvider, no
/// login, no server call needed to show this list). Tap a card to open its
/// page; the star marks/sets which ONE followed mosque is the default shown
/// on the home screen.
///
/// The grid itself is [FollowedMosquesGrid] so it can be shown either as
/// its own full page (this screen) or inlined directly on the Profile tab.
class FollowedMosquesScreen extends StatelessWidget {
  const FollowedMosquesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Followed Mosques')),
      body: const Padding(padding: EdgeInsets.all(16), child: FollowedMosquesGrid()),
    );
  }
}

/// Just the grid — no Scaffold/AppBar — so ProfileScreen can embed it
/// directly without nesting scaffolds or scrollables awkwardly.
class FollowedMosquesGrid extends StatelessWidget {
  final bool shrinkWrap;
  const FollowedMosquesGrid({super.key, this.shrinkWrap = false});

  @override
  Widget build(BuildContext context) {
    final myMosque = context.watch<MyMosqueProvider>();
    final mosques = myMosque.followed;

    if (mosques.isEmpty) {
      return const EmptyState(icon: Icons.mosque_outlined, title: 'No followed mosques yet', subtitle: 'Follow a mosque from its page to see it here.');
    }

    return GridView.builder(
      shrinkWrap: shrinkWrap,
      physics: shrinkWrap ? const NeverScrollableScrollPhysics() : null,
      padding: shrinkWrap ? EdgeInsets.zero : const EdgeInsets.all(16),
      gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 260, mainAxisSpacing: 16, crossAxisSpacing: 16, mainAxisExtent: 180),
      itemCount: mosques.length,
      itemBuilder: (context, i) {
        final m = mosques[i];
        final isDefault = myMosque.isDefault(m.venueId);
        return _FollowedMosqueCard(
          mosque: m,
          isDefault: isDefault,
          onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: m.venueId))),
          onSetDefault: isDefault ? null : () => myMosque.setDefault(m.venueId),
          onUnfollow: () => myMosque.unfollow(m.venueId),
        );
      },
    );
  }
}

class _FollowedMosqueCard extends StatelessWidget {
  final MyMosqueRef mosque;
  final bool isDefault;
  final VoidCallback onTap;
  final VoidCallback? onSetDefault;
  final VoidCallback onUnfollow;

  const _FollowedMosqueCard({required this.mosque, required this.isDefault, required this.onTap, required this.onSetDefault, required this.onUnfollow});

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Stack(
              children: [
                Container(
                  height: 72,
                  width: double.infinity,
                  color: AppColors.primaryLight,
                  child: (mosque.coverImage != null && mosque.coverImage!.isNotEmpty)
                      ? CachedNetworkImage(imageUrl: mosque.coverImage!, fit: BoxFit.cover, errorWidget: (_, __, ___) => const SizedBox.shrink())
                      : null,
                ),
                Positioned(
                  top: 6,
                  right: 6,
                  child: Material(
                    color: isDefault ? AppColors.primary : Colors.black.withOpacity(0.35),
                    shape: const CircleBorder(),
                    child: InkWell(
                      customBorder: const CircleBorder(),
                      onTap: onSetDefault,
                      child: Padding(
                        padding: const EdgeInsets.all(6),
                        child: Icon(isDefault ? Icons.star_rounded : Icons.star_outline_rounded, size: 16, color: Colors.white),
                      ),
                    ),
                  ),
                ),
              ],
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      CircleAvatar(
                        radius: 16,
                        backgroundColor: AppColors.primaryLight,
                        child: ClipOval(
                          child: (mosque.profileImage != null && mosque.profileImage!.isNotEmpty)
                              ? CachedNetworkImage(imageUrl: mosque.profileImage!, width: 32, height: 32, fit: BoxFit.cover, errorWidget: (_, __, ___) => const Icon(Icons.mosque, size: 14, color: AppColors.primary))
                              : const Icon(Icons.mosque, size: 14, color: AppColors.primary),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(child: Text(mosque.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13))),
                    ],
                  ),
                  const SizedBox(height: 6),
                  if (isDefault)
                    const Text('Default mosque', style: TextStyle(fontSize: 11, color: AppColors.primary, fontWeight: FontWeight.w700))
                  else
                    GestureDetector(
                      onTap: onUnfollow,
                      child: const Text('Unfollow', style: TextStyle(fontSize: 11, color: AppColors.danger, fontWeight: FontWeight.w700)),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
