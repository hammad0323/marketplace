import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../state/my_mosque_provider.dart';

/// FOLLOW / FOLLOWING toggle (master prompt §23) — used on the mosque card
/// and the mosque profile header. The app has no login — following is a
/// fully local, on-device action (MyMosqueProvider, persisted to
/// SharedPreferences) rather than a server call, so it works immediately
/// for anyone.
///
/// A user can follow as many mosques as they like now — this button just
/// adds/removes [venueId] from that list. Which ONE followed mosque is the
/// "default" shown on the home screen is a separate decision made via
/// DefaultMosqueToggle, not this button.
class FollowButton extends StatefulWidget {
  final int venueId;
  final String mosqueName;
  final String? mosqueProfileImage;
  final String? mosqueCoverImage;
  final bool compact;

  const FollowButton({
    super.key,
    required this.venueId,
    required this.mosqueName,
    this.mosqueProfileImage,
    this.mosqueCoverImage,
    this.compact = false,
  });

  @override
  State<FollowButton> createState() => _FollowButtonState();
}

class _FollowButtonState extends State<FollowButton> {
  bool _busy = false;

  Future<void> _toggle(bool currentlyFollowing) async {
    setState(() => _busy = true);
    try {
      final myMosque = context.read<MyMosqueProvider>();
      if (currentlyFollowing) {
        await myMosque.unfollow(widget.venueId);
      } else {
        await myMosque.follow(venueId: widget.venueId, name: widget.mosqueName, profileImage: widget.mosqueProfileImage, coverImage: widget.mosqueCoverImage);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final following = context.watch<MyMosqueProvider>().isFollowing(widget.venueId);
    final label = following ? 'Following' : 'Follow';
    if (widget.compact) {
      return SizedBox(
        height: 34,
        child: following
            ? OutlinedButton(onPressed: _busy ? null : () => _toggle(true), style: OutlinedButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 14)), child: _content(label))
            : ElevatedButton(onPressed: _busy ? null : () => _toggle(false), style: ElevatedButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 14)), child: _content(label)),
      );
    }
    return SizedBox(
      width: double.infinity,
      child: following
          ? OutlinedButton.icon(onPressed: _busy ? null : () => _toggle(true), icon: const Icon(Icons.check, size: 18), label: _content(label))
          : ElevatedButton.icon(onPressed: _busy ? null : () => _toggle(false), icon: const Icon(Icons.add, size: 18, color: Colors.white), label: _content(label)),
    );
  }

  Widget _content(String label) {
    if (_busy) {
      return const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: AppColors.primary));
    }
    return Text(label, style: TextStyle(fontSize: widget.compact ? 12 : 15, fontWeight: FontWeight.w700));
  }
}

/// A small "Set as default" / "Default mosque" control — shown next to
/// FollowButton on the mosque profile page, only meaningful once the user
/// is already following that mosque. Tapping it when not yet default makes
/// this mosque the one the home screen personalizes around; when it's
/// already the default, this just shows that fact (not tappable).
class DefaultMosqueToggle extends StatelessWidget {
  final int venueId;
  final String mosqueName;
  final String? mosqueProfileImage;
  final String? mosqueCoverImage;

  const DefaultMosqueToggle({
    super.key,
    required this.venueId,
    required this.mosqueName,
    this.mosqueProfileImage,
    this.mosqueCoverImage,
  });

  @override
  Widget build(BuildContext context) {
    final myMosque = context.watch<MyMosqueProvider>();
    if (!myMosque.isFollowing(venueId)) return const SizedBox.shrink();
    final isDefault = myMosque.isDefault(venueId);

    return Material(
      color: isDefault ? AppColors.primaryLight : Colors.transparent,
      shape: const CircleBorder(),
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: isDefault
            ? null
            : () => myMosque.setDefault(venueId),
        child: Tooltip(
          message: isDefault ? 'Default mosque — shown on your home page' : 'Set as default mosque',
          child: Padding(
            padding: const EdgeInsets.all(9),
            child: Icon(isDefault ? Icons.star_rounded : Icons.star_outline_rounded, size: 20, color: isDefault ? AppColors.primary : AppColors.textMuted),
          ),
        ),
      ),
    );
  }
}
