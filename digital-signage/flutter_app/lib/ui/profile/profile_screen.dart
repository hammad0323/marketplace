import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../mosque_admin/mosque_admin_entry_screen.dart';
import '../../state/my_mosque_provider.dart';
import '../mosque_profile/mosque_profile_screen.dart';
import '../mosques/mosque_finder_screen.dart';
import 'followed_mosques_screen.dart' show FollowedMosquesGrid;

/// Profile tab — the app has no login, so this is just "your mosque" (the
/// default mosque personalizing the home screen) plus basic app info,
/// instead of an account screen.
class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final myMosque = context.watch<MyMosqueProvider>();
    final defaultMosque = myMosque.defaultMosque;
    final followedCount = myMosque.followed.length;

    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          const Text('Your Mosque', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          const SizedBox(height: 10),
          if (defaultMosque == null)
            Container(
              padding: const EdgeInsets.all(20),
              decoration: BoxDecoration(color: AppColors.surface, borderRadius: BorderRadius.circular(16), border: Border.all(color: AppColors.border)),
              child: Column(
                children: [
                  const Icon(Icons.mosque_outlined, size: 40, color: AppColors.textMuted),
                  const SizedBox(height: 10),
                  const Text('You\'re not following a mosque yet', style: TextStyle(fontWeight: FontWeight.w700), textAlign: TextAlign.center),
                  const SizedBox(height: 4),
                  const Text(
                    'Follow a mosque to personalize your home feed with its prayer times, Jummah, programs, services and events.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: AppColors.textMuted, fontSize: 13),
                  ),
                  const SizedBox(height: 16),
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton.icon(
                      icon: const Icon(Icons.mosque, size: 18),
                      label: const Text('Follow a Mosque'),
                      onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const MosqueFinderScreen())),
                    ),
                  ),
                ],
              ),
            )
          else
            Card(
              clipBehavior: Clip.antiAlias,
              child: ListTile(
                contentPadding: const EdgeInsets.all(12),
                leading: CircleAvatar(
                  radius: 24,
                  backgroundColor: AppColors.primaryLight,
                  child: ClipOval(
                    child: (defaultMosque.profileImage != null && defaultMosque.profileImage!.isNotEmpty)
                        ? CachedNetworkImage(imageUrl: defaultMosque.profileImage!, width: 48, height: 48, fit: BoxFit.cover, errorWidget: (_, __, ___) => const Icon(Icons.mosque, color: AppColors.primary))
                        : const Icon(Icons.mosque, color: AppColors.primary),
                  ),
                ),
                title: Text(defaultMosque.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                subtitle: const Text('Default mosque · tap to view'),
                trailing: const Icon(Icons.chevron_right, color: AppColors.textMuted),
                onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: defaultMosque.venueId))),
              ),
            ),
          if (followedCount > 0) ...[
            const SizedBox(height: 28),
            Text('Followed Mosques ($followedCount)', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const SizedBox(height: 10),
            const FollowedMosquesGrid(shrinkWrap: true),
          ],
          const SizedBox(height: 28),
          const Divider(),
          const SizedBox(height: 12),
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const CircleAvatar(backgroundColor: AppColors.primaryLight, child: Icon(Icons.admin_panel_settings_outlined, color: AppColors.primary)),
            title: const Text('Mosque Login', style: TextStyle(fontWeight: FontWeight.w700)),
            subtitle: const Text('Sign in to manage your mosque\'s digital signage screens', style: TextStyle(fontSize: 12)),
            trailing: const Icon(Icons.chevron_right, color: AppColors.textMuted),
            onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const MosqueAdminEntryScreen())),
          ),
          const SizedBox(height: 20),
          const Center(
            child: Column(
              children: [
                Icon(Icons.mosque, color: AppColors.primary, size: 32),
                SizedBox(height: 8),
                Text('The Hashir', style: TextStyle(fontWeight: FontWeight.w800)),
                SizedBox(height: 2),
                Text('Your local Muslim community, all in one place.', style: TextStyle(color: AppColors.textMuted, fontSize: 12)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
