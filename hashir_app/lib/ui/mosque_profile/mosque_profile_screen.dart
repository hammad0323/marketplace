import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/mosque.dart';
import '../common/loading_view.dart';
import '../common/empty_state.dart';
import '../shell/app_shell.dart';
import 'mosque_info_header.dart';
import 'tabs/prayers_tab.dart';
import 'tabs/jummah_tab.dart';
import 'tabs/programs_tab.dart';
import 'tabs/services_tab.dart';
import 'tabs/events_tab.dart';
import 'tabs/info_tab.dart';

/// The mosque profile page — cover image (stretching to the very top of the
/// screen, with a floating back button over it rather than a separate
/// AppBar — no Hashir branding here, this page is the mosque's own),
/// logo/name/aka, every contact detail available (phone/email/website/
/// address/social/WhatsApp), then the tab bar immediately — Prayers/
/// Jummah/Programs/Services/Events/Info, Prayers active by default, Info
/// holding About/Announcements/People (moved out of the inline header so
/// the tabs aren't pushed down below all of that). The info block above
/// the tabs is MosqueInfoHeader.
class MosqueProfileScreen extends StatefulWidget {
  final int venueId;
  const MosqueProfileScreen({super.key, required this.venueId});

  @override
  State<MosqueProfileScreen> createState() => _MosqueProfileScreenState();
}

class _MosqueProfileScreenState extends State<MosqueProfileScreen>
    with SingleTickerProviderStateMixin {
  Mosque? _mosque;
  String? _error;
  List<MosquePerson>? _people;
  List<Map<String, dynamic>>? _announcements;

  // Info first (index 0) and active by default, per the user's own request
  // — About/Announcements/People right when the page opens, then Prayers/
  // Jummah/Programs/Services/Events after it.
  late final TabController _tabController =
      TabController(length: 6, vsync: this, initialIndex: 0);

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final services = context.read<AppServices>();
      final mosque = await services.mosques.detail(widget.venueId);
      if (mounted) setState(() => _mosque = mosque);
      try {
        final people = await services.mosques.people(widget.venueId);
        final page = await services.mosques.announcements(widget.venueId);
        if (mounted)
          setState(() {
            _people = people;
            _announcements = page.items;
          });
      } catch (_) {
        // People/announcements are optional extras — the rest of the page
        // still renders fine without them.
      }
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null)
      return Scaffold(
          appBar: AppBar(),
          body: ErrorRetryView(
              message: _error!,
              onRetry: () {
                setState(() => _error = null);
                _load();
              }));
    if (_mosque == null) return const Scaffold(body: LoadingView());
    final m = _mosque!;

    return Scaffold(
      // No AppBar — the cover image itself runs to the very top of the
      // screen (under the status bar), with a floating back button over it
      // instead of a separate opaque bar. No Hashir branding here either;
      // this page is the mosque's own. Bottom tab bar stays so leaving this
      // page doesn't feel like leaving the app.
      bottomNavigationBar: const AppBottomNavBar(currentIndex: 2),
      body: Stack(
        children: [
          NestedScrollView(
            headerSliverBuilder: (context, _) => [
              SliverToBoxAdapter(child: MosqueInfoHeader(mosque: m)),
              SliverPersistentHeader(
                pinned: true,
                delegate: _TabBarDelegate(TabBar(
                  controller: _tabController,
                  isScrollable: true,
                  // Capsule/segmented-control look (spec: "new version of
                  // iOS update tabs capsule type design") — a filled pill
                  // sits fully behind whichever tab is active and slides
                  // between them (TabBar's own built-in indicator
                  // animation), rather than the default thin underline.
                  indicatorSize: TabBarIndicatorSize.tab,
                  indicator: BoxDecoration(
                      color: AppColors.primary,
                      borderRadius: BorderRadius.circular(20)),
                  indicatorPadding:
                      const EdgeInsets.symmetric(vertical: 8, horizontal: 2),
                  dividerColor: Colors.transparent,
                  labelColor: Colors.white,
                  unselectedLabelColor: AppColors.textMuted,
                  labelStyle: const TextStyle(
                      fontWeight: FontWeight.w700, fontSize: 13),
                  unselectedLabelStyle: const TextStyle(
                      fontWeight: FontWeight.w600, fontSize: 13),
                  tabs: const [
                    Tab(text: 'Info'),
                    Tab(text: 'Prayers'),
                    Tab(text: 'Jummah'),
                    Tab(text: 'Programs'),
                    Tab(text: 'Services'),
                    Tab(text: 'Events'),
                  ],
                )),
              ),
            ],
            body: TabBarView(
              controller: _tabController,
              children: [
                InfoTab(
                    mosque: m, people: _people, announcements: _announcements),
                PrayersTab(venueId: m.venueId, mosqueName: m.name),
                JummahTab(venueId: m.venueId),
                ProgramsTab(venueId: m.venueId),
                ServicesTab(venueId: m.venueId),
                EventsTab(venueId: m.venueId),
              ],
            ),
          ),
          Positioned(
            top: 0,
            left: 0,
            child: SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Material(
                  color: Colors.black38,
                  shape: const CircleBorder(),
                  child: InkWell(
                    customBorder: const CircleBorder(),
                    onTap: () => Navigator.of(context).maybePop(),
                    child: const Padding(
                      padding: EdgeInsets.all(8),
                      child:
                          Icon(Icons.arrow_back, color: Colors.white, size: 20),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _TabBarDelegate extends SliverPersistentHeaderDelegate {
  final TabBar tabBar;
  _TabBarDelegate(this.tabBar);

  // +12 for the capsule track's own vertical padding (6 top + 6 bottom) in
  // build() below — without accounting for it here, the sliver only
  // reserves the bare TabBar's height and the track gets clipped/overflows.
  static const _trackPadding = 12.0;

  @override
  double get minExtent => tabBar.preferredSize.height + _trackPadding;
  @override
  double get maxExtent => tabBar.preferredSize.height + _trackPadding;

  @override
  Widget build(
      BuildContext context, double shrinkOffset, bool overlapsContent) {
    // A light rounded "track" behind the whole row, matching the iOS
    // segmented-control look — the active tab's own filled capsule
    // (TabBar.indicator above) then sits inside this.
    return Container(
      color: AppColors.background,
      padding: const EdgeInsets.fromLTRB(16, 6, 16, 6),
      child: Container(
        decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(22),
            border: Border.all(color: AppColors.border)),
        child: tabBar,
      ),
    );
  }

  @override
  bool shouldRebuild(covariant _TabBarDelegate oldDelegate) => false;
}
