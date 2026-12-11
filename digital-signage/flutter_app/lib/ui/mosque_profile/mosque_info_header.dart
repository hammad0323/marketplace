import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/theme/app_theme.dart';
import '../../models/mosque.dart';
import '../common/follow_button.dart';

Future<void> launchMosqueUrl(String? url) async {
  if (url == null || url.isEmpty) return;
  final uri = Uri.tryParse(url.contains('://') ? url : 'https://$url');
  if (uri != null) await launchUrl(uri, mode: LaunchMode.externalApplication);
}

String? mosqueWhatsappUrl(Mosque m) {
  final link = m.social?['whatsapp'] as String?;
  if (link != null && link.isNotEmpty) return link;
  if (m.phone != null && m.phone!.isNotEmpty) {
    final digits = m.phone!.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.isNotEmpty) return 'https://wa.me/$digits';
  }
  return null;
}

/// Street address + city/state + postal code + country, combined — the
/// venue's own `address` field by itself used to be the whole location
/// display, even though the API (th_venue joined through th_city -> th_state
/// -> th_country) already returns city/state/country/postal_code
/// separately; none of it ever reached the screen. Returns null only when
/// there's genuinely nothing to show.
String? mosqueFullLocation(Mosque m) {
  final parts = <String>[];
  if (m.address != null && m.address!.isNotEmpty) parts.add(m.address!);
  final cityState = [m.city, m.state].where((e) => e != null && e.isNotEmpty).join(', ');
  if (cityState.isNotEmpty) parts.add(cityState);
  if (m.postalCode != null && m.postalCode!.isNotEmpty) parts.add(m.postalCode!);
  if (m.country != null && m.country!.isNotEmpty) parts.add(m.country!);
  return parts.isEmpty ? null : parts.join(', ');
}

bool _hasSocialLinks(Mosque m) {
  if (m.social == null) return false;
  final whatsapp = mosqueWhatsappUrl(m);
  return m.social!.values.any((v) => v is String && v.isNotEmpty && v != whatsapp);
}

/// The mosque's cover/logo/name/contact/follow/WhatsApp/Directions/social
/// block that sits above the tab bar on the mosque's own profile page. The
/// logo overlaps the cover's bottom edge (classic profile-header pattern)
/// rather than sitting inline with the name. About/Announcements/People
/// used to live inline here too, pushing the tab bar down below all of
/// them — they're now their own "Info" tab (see tabs/info_tab.dart) instead,
/// so the tab bar — Prayers, the thing most people open this page to check
/// first — appears immediately after this card, not after a scroll past
/// About.
class MosqueInfoHeader extends StatelessWidget {
  final Mosque mosque;
  const MosqueInfoHeader({super.key, required this.mosque});

  static const coverHeight = 180.0;
  static const _logoSize = 76.0;

  @override
  Widget build(BuildContext context) {
    final m = mosque;
    final whatsapp = mosqueWhatsappUrl(m);
    final fullLocation = mosqueFullLocation(m);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Stack(
          clipBehavior: Clip.none,
          children: [
            ClipRRect(
              borderRadius: const BorderRadius.only(bottomLeft: Radius.circular(20), bottomRight: Radius.circular(20)),
              child: SizedBox(
                height: coverHeight,
                width: double.infinity,
                child: m.coverImage != null && m.coverImage!.isNotEmpty
                    ? CachedNetworkImage(imageUrl: m.coverImage!, fit: BoxFit.cover, errorWidget: (_, __, ___) => _coverFallback())
                    : _coverFallback(),
              ),
            ),
            Positioned(
              left: 20,
              bottom: -_logoSize / 2,
              child: Container(
                width: _logoSize,
                height: _logoSize,
                padding: const EdgeInsets.all(3),
                decoration: const BoxDecoration(color: AppColors.surface, shape: BoxShape.circle),
                child: ClipOval(
                  child: (m.profileImage != null && m.profileImage!.isNotEmpty)
                      ? CachedNetworkImage(imageUrl: m.profileImage!, fit: BoxFit.cover, errorWidget: (_, __, ___) => const Icon(Icons.mosque, color: AppColors.primary, size: 28))
                      : Container(color: AppColors.primaryLight, child: const Icon(Icons.mosque, color: AppColors.primary, size: 28)),
                ),
              ),
            ),
          ],
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 40, 20, 4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(m.name, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
              if (m.aka != null && m.aka!.isNotEmpty) ...[
                const SizedBox(height: 2),
                Text('A.K.A - ${m.aka}', style: const TextStyle(fontSize: 12.5, color: AppColors.primary, fontWeight: FontWeight.w600, height: 1.3)),
              ],
              const SizedBox(height: 14),
              if (m.phone != null && m.phone!.isNotEmpty) _contactRow(Icons.phone_iphone, m.phone!, () => launchMosqueUrl('tel:${m.phone}')),
              if (m.email != null && m.email!.isNotEmpty) _contactRow(Icons.email_outlined, m.email!, () => launchMosqueUrl('mailto:${m.email}')),
              if (m.website != null && m.website!.isNotEmpty) _contactRow(Icons.language, m.website!, () => launchMosqueUrl(m.website)),
              if (fullLocation != null) _contactRow(Icons.place_outlined, fullLocation, null, color: AppColors.textPrimary),
              if (m.followersCount != null) ...[
                const SizedBox(height: 4),
                Text('${m.followersCount} followers', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
              ],
              const SizedBox(height: 16),
              Row(
                children: [
                  Expanded(child: FollowButton(venueId: m.venueId, mosqueName: m.name, mosqueProfileImage: m.profileImage, mosqueCoverImage: m.coverImage)),
                  const SizedBox(width: 4),
                  DefaultMosqueToggle(venueId: m.venueId, mosqueName: m.name, mosqueProfileImage: m.profileImage, mosqueCoverImage: m.coverImage),
                ],
              ),
              const SizedBox(height: 10),
              if (whatsapp != null) ...[
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton.icon(
                    onPressed: () => launchMosqueUrl(whatsapp),
                    style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF25D366), foregroundColor: Colors.white, padding: const EdgeInsets.symmetric(vertical: 12)),
                    icon: const Icon(Icons.chat, size: 18),
                    label: const Text('WhatsApp', style: TextStyle(fontWeight: FontWeight.w700)),
                  ),
                ),
                const SizedBox(height: 10),
              ],
              if (fullLocation != null)
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () => launchMosqueUrl('https://www.google.com/maps/search/?api=1&query=${Uri.encodeComponent(fullLocation)}'),
                    style: OutlinedButton.styleFrom(padding: const EdgeInsets.symmetric(vertical: 12)),
                    icon: const Icon(Icons.directions_outlined, size: 18),
                    label: const Text('Directions', style: TextStyle(fontWeight: FontWeight.w700)),
                  ),
                ),
              if (_hasSocialLinks(m)) ...[
                const SizedBox(height: 14),
                _SocialLinksRow(social: m.social!, onTap: launchMosqueUrl),
              ],
              const SizedBox(height: 8),
            ],
          ),
        ),
      ],
    );
  }

  Widget _coverFallback() {
    return Container(
      decoration: const BoxDecoration(
        gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [AppColors.primary, AppColors.primaryDark]),
      ),
      child: Center(child: Icon(Icons.mosque, size: 100, color: Colors.white.withOpacity(0.14))),
    );
  }

  Widget _contactRow(IconData icon, String text, VoidCallback? onTap, {Color color = AppColors.primary}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: InkWell(
        onTap: onTap,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, size: 17, color: AppColors.textMuted),
            const SizedBox(width: 10),
            Expanded(child: Text(text, style: TextStyle(fontSize: 13.5, color: color, fontWeight: onTap != null ? FontWeight.w600 : FontWeight.w400))),
          ],
        ),
      ),
    );
  }
}

/// Every other social link besides WhatsApp (shown separately as its own
/// prominent button above) — a row of small circular icon buttons, only
/// shown when at least one is actually set.
class _SocialLinksRow extends StatelessWidget {
  final Map<String, dynamic> social;
  final void Function(String?) onTap;
  const _SocialLinksRow({required this.social, required this.onTap});

  // Hosted brand icons, swapped in for the old Material glyph stand-ins so
  // each platform shows its own real mark. linktree/snapchat/spotify are
  // listed for when the backend grows those links; th_venue has no such
  // columns yet, so `social` never actually carries those keys today.
  static const _icons = {
    'facebook': 'https://www.thehashir.com/images/venue-icons/facebook.png',
    'instagram': 'https://www.thehashir.com/images/venue-icons/instagram.png',
    'tiktok': 'https://www.thehashir.com/images/venue-icons/tiktok.png',
    'linkedin': 'https://www.thehashir.com/images/venue-icons/linkedin.png',
    'linktree': 'https://www.thehashir.com/images/venue-icons/linktree.png',
    'snapchat': 'https://www.thehashir.com/images/venue-icons/snapchat.png',
    'spotify': 'https://www.thehashir.com/images/venue-icons/spotify.png',
    'twitter': 'https://www.thehashir.com/images/venue-icons/twitter.png',
    'youtube': 'https://www.thehashir.com/images/venue-icons/youtue.png',
  };

  @override
  Widget build(BuildContext context) {
    final entries = _icons.entries.where((e) => (social[e.key] as String?)?.isNotEmpty == true);
    if (entries.isEmpty) return const SizedBox.shrink();
    return Wrap(
      spacing: 14,
      children: [
        for (final e in entries)
          Material(
            color: Colors.transparent,
            child: InkWell(
              borderRadius: BorderRadius.circular(8),
              onTap: () => onTap(social[e.key] as String?),
              child: Padding(
                padding: const EdgeInsets.all(4),
                child: SizedBox(
                  width: 32,
                  height: 32,
                  child: CachedNetworkImage(
                    imageUrl: e.value,
                    errorWidget: (_, __, ___) => const Icon(Icons.link, size: 32, color: AppColors.primary),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}
