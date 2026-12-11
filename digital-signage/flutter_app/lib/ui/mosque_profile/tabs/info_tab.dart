import 'package:flutter/material.dart';
import '../../../core/text_utils.dart';
import '../../../core/theme/app_theme.dart';
import '../../../models/mosque.dart';
import '../../common/empty_state.dart';

/// About/Announcements/People — moved out of the inline header (see
/// MosqueInfoHeader's own doc comment) and into their own tab so the tab
/// bar itself appears right after the identity card instead of after a
/// scroll past all of this.
class InfoTab extends StatelessWidget {
  final Mosque mosque;
  final List<MosquePerson>? people;
  final List<Map<String, dynamic>>? announcements;
  const InfoTab({super.key, required this.mosque, this.people, this.announcements});

  @override
  Widget build(BuildContext context) {
    final m = mosque;
    final hasAbout = m.about != null && m.about!.isNotEmpty;
    final hasAnnouncements = announcements != null && announcements!.isNotEmpty;
    final hasPeople = people != null && people!.isNotEmpty;

    if (!hasAbout && !hasAnnouncements && !hasPeople) {
      return const EmptyState(icon: Icons.info_outline, title: 'Nothing here yet', subtitle: 'This mosque hasn\'t added an About section, announcements or people yet.');
    }

    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        if (hasAbout) _ExpandableAbout(text: stripHtml(m.about)),
        if (hasAnnouncements) ...[
          if (hasAbout) const SizedBox(height: 24),
          const Text('Announcements', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          const SizedBox(height: 10),
          for (final a in announcements!)
            Container(
              margin: const EdgeInsets.only(bottom: 10),
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(color: AppColors.surface, borderRadius: BorderRadius.circular(14), border: Border.all(color: AppColors.border)),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(a['title'] ?? '', style: const TextStyle(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 4),
                  Text(stripHtml(a['description']), style: const TextStyle(color: AppColors.textMuted, fontSize: 13)),
                ],
              ),
            ),
        ],
        if (hasPeople) ...[
          if (hasAbout || hasAnnouncements) const SizedBox(height: 24),
          const Text('People', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          const SizedBox(height: 10),
          for (final p in people!)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Row(children: [
                const CircleAvatar(backgroundColor: AppColors.primaryLight, child: Icon(Icons.person, color: AppColors.primary)),
                const SizedBox(width: 12),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(p.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                  if (p.designation != null) Text(p.designation!, style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                ])),
              ]),
            ),
        ],
      ],
    );
  }
}

/// About text truncated with a "Read More"/"Show Less" toggle.
class _ExpandableAbout extends StatefulWidget {
  final String text;
  const _ExpandableAbout({required this.text});

  @override
  State<_ExpandableAbout> createState() => _ExpandableAboutState();
}

class _ExpandableAboutState extends State<_ExpandableAbout> {
  bool _expanded = false;
  static const _collapsedLength = 160;

  @override
  Widget build(BuildContext context) {
    final isLong = widget.text.length > _collapsedLength;
    final shown = !isLong || _expanded ? widget.text : '${widget.text.substring(0, _collapsedLength).trimRight()}...';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('About Mosque', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
        const SizedBox(height: 8),
        Text(shown, style: const TextStyle(height: 1.5, color: AppColors.textPrimary)),
        if (isLong) ...[
          const SizedBox(height: 4),
          GestureDetector(
            onTap: () => setState(() => _expanded = !_expanded),
            child: Text(_expanded ? 'Show Less' : 'Read More', style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary, fontSize: 13)),
          ),
        ],
      ],
    );
  }
}
