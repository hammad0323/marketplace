import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:hashir_app/models/location.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/mosque.dart';
import '../../models/prayer.dart';
import '../../state/auth_provider.dart';
import '../../state/location_provider.dart';
import '../../state/my_mosque_provider.dart';
import '../common/empty_state.dart';
import '../common/follow_button.dart';
import '../common/listing_card.dart';
import '../common/mosque_card.dart';
import '../common/prayer_design_picker.dart';
import '../common/prayer_design_view.dart';
import '../common/skeleton.dart';
import '../explore/events_screen.dart';
import '../explore/listings_screen.dart';
import '../mosque_profile/mosque_info_header.dart';
import '../mosque_profile/mosque_profile_screen.dart';
import '../mosques/mosque_finder_screen.dart';
import '../onboarding/location_picker_screen.dart';
import '../notifications/notifications_screen.dart';
import '../profile/profile_screen.dart';
import '../search/search_screen.dart';
import 'listing_section.dart';

/// The home dashboard (master prompt §5/§7). With no followed mosque — or a
/// followed mosque that hasn't actually published prayer times — it's
/// search, nearby mosques, the nearest city-matched prayer times, and
/// nearby events/programs/services. Once a mosque is followed AND has
/// usable prayer data, the whole page instead becomes that mosque's own
/// page — logo/name/AKA/phone, the Prayers design/countdown, Events/
/// Programs/Services scoped to it, only the Hashir logo + a search button
/// left at the top, and Nearby Mosques kept as a browse section at the
/// very bottom.
class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  List<Mosque>? _nearbyMosques;
  PrayerDay? _prayers;
  // isLocal: true only when this mosque is genuinely in the user's own
  // city — false means the search had to widen (state/country/global), so
  // the UI should say so rather than implying these are local times.
  ({String name, String? profileImage, String? city, bool isLocal})? _prayerMosque;
  String? _error;
  ResolvedLocation? _loadedFor;
  bool _hasLoadedOnce = false;
  int? _loadedForMosqueVenueId;

  // Full mosque record (+people/announcements) for the followed-mosque home
  // layout — the home screen's own prayer lookup only needs the venue id,
  // but rendering the mosque page's own MosqueInfoHeader needs the rest.
  Mosque? _myMosqueDetail;
  List<MosquePerson>? _myMosquePeople;
  List<Map<String, dynamic>>? _myMosqueAnnouncements;
  bool _myMosqueLoading = false;

  // Guards against two _load() calls running at once — build() schedules
  // one via postFrameCallback whenever location/myMosque don't match what
  // was last loaded, and a rapid run of notifyListeners() calls (following
  // a mosque fires one from MyMosqueProvider, which can itself trigger
  // further rebuilds) could otherwise schedule several overlapping loads,
  // each firing its own network calls and setState chain concurrently.
  bool _loadInFlight = false;

  /// [location] is nullable — GPS denied/unavailable and no manual override
  /// both mean "no known location" now that there's no forced picker step.
  /// The API's own nearby()/prayersNearby() fall back to a random/global
  /// selection when every location param is null, so the home screen still
  /// has something to show rather than sitting empty forever.
  Future<void> _load(ResolvedLocation? location) async {
    if (_loadInFlight) return;
    _loadInFlight = true;
    final myMosqueAtLoad = context.read<MyMosqueProvider>().defaultMosque;
    setState(() {
      _error = null;
      _loadedFor = location;
      _hasLoadedOnce = true;
      _loadedForMosqueVenueId = myMosqueAtLoad?.venueId;
      _prayers = null;
      _prayerMosque = null;
      _myMosqueDetail = null;
      _myMosquePeople = null;
      _myMosqueAnnouncements = null;
      _myMosqueLoading = myMosqueAtLoad != null;
    });
    try {
      await _loadBody(location, myMosqueAtLoad);
    } finally {
      _loadInFlight = false;
    }
  }

  Future<void> _loadBody(ResolvedLocation? location, MyMosqueRef? myMosqueAtLoad) async {
    final services = context.read<AppServices>();
    String? nearbyMatchLevel;
    try {
      final result = await services.mosques.nearby(cityId: location?.cityId, stateId: location?.stateId, countryId: location?.countryId, limit: 10);
      if (!mounted) return;
      setState(() => _nearbyMosques = result.mosques);
      nearbyMatchLevel = result.matchLevel;
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
      return;
    }

    // Following a mosque? The home screen becomes that mosque's own page —
    // fetch its full detail (for MosqueInfoHeader) alongside its prayer
    // times, same calls the mosque profile page itself makes.
    if (myMosqueAtLoad != null) {
      await Future.wait([
        _loadPrayersFor(myMosqueAtLoad.venueId, myMosqueAtLoad.name, myMosqueAtLoad.profileImage, isLocal: true),
        _loadMyMosqueDetail(myMosqueAtLoad.venueId),
      ]);
      if (mounted) setState(() => _myMosqueLoading = false);
      return;
    }

    // Prayer times are a supplementary section — a failure here (or a
    // mosque with no times published) should never blank out the
    // already-successful mosque list above. Only try the "nearest" mosque's
    // own prayers when it's a genuine city match — if nearby() already had
    // to widen to state/country to find ANY mosque, trying its prayers
    // first would just waste a request before the comprehensive widen below
    // (which independently re-checks city level anyway).
    if (_nearbyMosques != null && _nearbyMosques!.isNotEmpty && nearbyMatchLevel == 'city') {
      final nearest = _nearbyMosques!.first;
      final usedNearest = await _loadPrayersFor(nearest.venueId, nearest.name, nearest.profileImage, isLocal: true, city: nearest.city);
      if (usedNearest) {
        return;
      }
    }

    // No usable prayer times from a mosque genuinely in the user's city.
    // This used to widen to state/country/global and show that instead —
    // but with most cities having no mosque publishing prayer times yet,
    // that meant the home page showed the SAME one or two mosques'
    // (alphabetically-first-with-data) times everywhere, which read as a
    // bug ("prayer times are the same in every city") rather than the
    // "always show something" fallback it was meant to be. Per the user's
    // own correction: only show this section when there's a genuine match
    // in their own city — no followed mosque and no city match means no
    // prayer section at all, rather than an unrelated city's times.
    try {
      final fallback = await services.mosques.prayersNearby(cityId: location?.cityId, stateId: location?.stateId, countryId: location?.countryId);
      if (mounted && fallback.available && fallback.matchLevel == 'city' && fallback.visiblePrayers.isNotEmpty) {
        setState(() {
          _prayers = fallback;
          _prayerMosque = fallback.mosque != null
              ? (name: fallback.mosque!.name, profileImage: fallback.mosque!.profileImage, city: fallback.mosque!.city, isLocal: true)
              : null;
        });
      }
    } catch (_) {
      // leave _prayers null — the section just stays hidden.
    }
  }

  /// Loads prayer times for one specific mosque. Returns true if usable
  /// prayer times were found (so the caller knows whether to fall back to
  /// a different mosque).
  Future<bool> _loadPrayersFor(int venueId, String name, String? profileImage, {required bool isLocal, String? city}) async {
    final services = context.read<AppServices>();
    try {
      final prayers = await services.mosques.prayers(venueId);
      if (mounted) setState(() { _prayers = prayers; _prayerMosque = (name: name, profileImage: profileImage, city: city, isLocal: isLocal); });
      return prayers.available && prayers.visiblePrayers.isNotEmpty;
    } catch (_) {
      // fall through — caller decides whether to try a different mosque.
    }
    return false;
  }

  /// The followed mosque's full record — same three calls the mosque
  /// profile page makes (detail/people/announcements) — so the home page
  /// can render the identical MosqueInfoHeader. People/announcements are
  /// optional extras; their failure shouldn't blank the rest of the page.
  Future<void> _loadMyMosqueDetail(int venueId) async {
    final services = context.read<AppServices>();
    try {
      final mosque = await services.mosques.detail(venueId);
      if (mounted) setState(() => _myMosqueDetail = mosque);
    } catch (_) {
      return;
    }
    try {
      final people = await services.mosques.people(venueId);
      final page = await services.mosques.announcements(venueId);
      if (mounted) setState(() { _myMosquePeople = people; _myMosqueAnnouncements = page.items; });
    } catch (_) {
      // optional extras — ignore.
    }
  }

  @override
  Widget build(BuildContext context) {
    final location = context.watch<LocationProvider>().current;
    final myMosque = context.watch<MyMosqueProvider>().defaultMosque;
    if (!_hasLoadedOnce || location != _loadedFor || myMosque?.venueId != _loadedForMosqueVenueId) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load(location));
    }

    final nearbyMosquesSection = [
      _sectionTitle('Nearby Mosques', action: _ViewAllButton(onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const MosqueFinderScreen())))),
      const SizedBox(height: 12),
      _buildNearbyMosques(),
    ];

    // A followed mosque with nothing actually published yet (no prayer
    // times — the headline reason anyone follows a mosque here) means the
    // mosque-specific layout would just be a near-empty identity strip.
    // Show the normal browse-everything home page instead, exactly as if
    // no mosque were followed, rather than a personalized page with
    // nothing on it. Still shown (with its own loading skeleton) while
    // that mosque's data is still being fetched for the first time, so
    // this doesn't flash the normal page and then swap.
    final followedMosqueHasData = _prayers != null && _prayers!.available && _prayers!.visiblePrayersForDisplay.isNotEmpty;
    final showMosqueLayout = myMosque != null && (_myMosqueLoading || followedMosqueHasData);

    if (showMosqueLayout) {
      return Scaffold(
        body: SafeArea(
          child: RefreshIndicator(
            onRefresh: () => _load(location),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(0, 0, 0, 24),
              children: [
                const Padding(padding: EdgeInsets.fromLTRB(20, 12, 20, 0), child: _CompactTopBar()),
                _buildMyMosqueBody(),
                const SizedBox(height: 30),
                Padding(padding: const EdgeInsets.symmetric(horizontal: 20), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: nearbyMosquesSection)),
              ],
            ),
          ),
        ),
      );
    }

    final prayerSection = (_prayers != null && _prayers!.available && _prayers!.visiblePrayersForDisplay.isNotEmpty)
        ? [
            _sectionTitle(
              "Today's Prayer Times",
              subtitle: (_prayers!.islamicDate ?? '').isEmpty ? null : _prayers!.islamicDate,
              action: IconButton(
                icon: const Icon(Icons.palette_outlined, size: 20),
                tooltip: 'Change prayer times design',
                onPressed: () => showPrayerDesignPicker(context),
              ),
            ),
            const SizedBox(height: 12),
            PrayerDesignView(day: _prayers!, mosqueName: _prayerMosque?.name),
          ]
        : <Widget>[];

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: () => _load(location),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
            children: [
              _Header(locationLabel: location?.label ?? 'Set your location'),
              const SizedBox(height: 18),
              GestureDetector(
                onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const SearchScreen())),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                  decoration: BoxDecoration(color: AppColors.surface, borderRadius: BorderRadius.circular(16), border: Border.all(color: AppColors.border)),
                  child: const Row(children: [
                    Icon(Icons.search, color: AppColors.textMuted),
                    SizedBox(width: 10),
                    Expanded(child: Text('Search mosques, programs, services & events', style: TextStyle(color: AppColors.textMuted))),
                  ]),
                ),
              ),
              const SizedBox(height: 22),
              _DiscoveryTiles(location: location),
              const SizedBox(height: 30),
              ...nearbyMosquesSection,
              if (prayerSection.isNotEmpty) ...[const SizedBox(height: 30), ...prayerSection],
              const SizedBox(height: 30),
              ListingSection(title: 'Nearby Events', type: 'event', location: location),
              const SizedBox(height: 26),
              ListingSection(title: 'Programs', type: 'program', location: location),
              const SizedBox(height: 26),
              ListingSection(title: 'Services', type: 'service', location: location),
            ],
          ),
        ),
      ),
    );
  }

  /// The followed mosque's own page content, inlined on the home screen —
  /// a compact cover photo with the logo overlapping its bottom edge
  /// (same profile-header pattern as the mosque's own page), the full
  /// mosque name below it (wraps rather than being cut off), AKA and
  /// phone number, no about/WhatsApp/social/announcements (those stay on
  /// the full profile page, one tap away). Prayer times are the main
  /// event here, right below the identity block, in the dark
  /// hero-banner-plus-table "Masjid App" design — an explicit "not
  /// published yet" state instead of silently showing nothing when there's
  /// no data for today.
  static const _myMosqueCoverHeight = 130.0;
  static const _myMosqueLogoSize = 64.0;

  Widget _buildMyMosqueBody() {
    final venueId = context.read<MyMosqueProvider>().defaultMosque!.venueId;
    if (_myMosqueDetail == null) {
      return _myMosqueLoading
          ? const Padding(padding: EdgeInsets.fromLTRB(20, 14, 20, 0), child: Skeleton(height: 220, borderRadius: BorderRadius.all(Radius.circular(16))))
          : const SizedBox.shrink();
    }
    final m = _myMosqueDetail!;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(18),
                child: SizedBox(
                  height: _myMosqueCoverHeight,
                  width: double.infinity,
                  child: Stack(
                    fit: StackFit.expand,
                    children: [
                      (m.coverImage != null && m.coverImage!.isNotEmpty)
                          ? CachedNetworkImage(imageUrl: m.coverImage!, fit: BoxFit.cover, errorWidget: (_, __, ___) => Container(color: AppColors.primaryLight))
                          : Container(color: AppColors.primaryLight),
                      // Bottom gradient so the floating action buttons and
                      // the overlapping logo both stay legible over any
                      // cover photo.
                      const DecoratedBox(
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            begin: Alignment.topCenter,
                            end: Alignment.bottomCenter,
                            colors: [Colors.transparent, Colors.black26],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              Positioned(
                top: 8,
                right: 8,
                child: Row(
                  children: [
                    _myMosqueCoverButton(icon: Icons.palette_outlined, tooltip: 'Change prayer times design', onPressed: () => showPrayerDesignPicker(context)),
                    const SizedBox(width: 6),
                    DecoratedBox(
                      decoration: const BoxDecoration(color: Colors.black26, shape: BoxShape.circle),
                      child: DefaultMosqueToggle(venueId: m.venueId, mosqueName: m.name, mosqueProfileImage: m.profileImage, mosqueCoverImage: m.coverImage),
                    ),
                  ],
                ),
              ),
              Positioned(
                left: 16,
                bottom: -_myMosqueLogoSize / 2,
                child: Container(
                  width: _myMosqueLogoSize,
                  height: _myMosqueLogoSize,
                  padding: const EdgeInsets.all(3),
                  decoration: const BoxDecoration(color: AppColors.surface, shape: BoxShape.circle),
                  child: ClipOval(
                    child: (m.profileImage != null && m.profileImage!.isNotEmpty)
                        ? CachedNetworkImage(imageUrl: m.profileImage!, fit: BoxFit.cover, errorWidget: (_, __, ___) => const Icon(Icons.mosque, color: AppColors.primary, size: 24))
                        : Container(color: AppColors.primaryLight, child: const Icon(Icons.mosque, color: AppColors.primary, size: 24)),
                  ),
                ),
              ),
            ],
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 40, 20, 0),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(m.name, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800, height: 1.2)),
                    if (m.aka != null && m.aka!.isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 3),
                        child: Text('A.K.A - ${m.aka}', style: const TextStyle(fontSize: 12, color: AppColors.primary, fontWeight: FontWeight.w600)),
                      ),
                    if (m.phone != null && m.phone!.isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: InkWell(
                          onTap: () => launchMosqueUrl('tel:${m.phone}'),
                          child: Row(mainAxisSize: MainAxisSize.min, children: [
                            const Icon(Icons.phone_iphone, size: 13, color: AppColors.textMuted),
                            const SizedBox(width: 5),
                            Text(m.phone!, style: const TextStyle(fontSize: 12.5, color: AppColors.textMuted, fontWeight: FontWeight.w600)),
                          ]),
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Padding(
                padding: const EdgeInsets.only(top: 2),
                child: FollowButton(venueId: m.venueId, mosqueName: m.name, mosqueProfileImage: m.profileImage, mosqueCoverImage: m.coverImage, compact: true),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 20),
          child: _prayers != null && _prayers!.available && _prayers!.visiblePrayersForDisplay.isNotEmpty
              ? PrayerDesignView(day: _prayers!, mosqueName: m.name)
              : const EmptyState(icon: Icons.schedule_outlined, title: 'No prayer times published', subtitle: 'This mosque hasn\'t published prayer times for today yet.'),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
          child: Align(
            alignment: Alignment.centerRight,
            child: TextButton.icon(
              onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: venueId))),
              icon: const Icon(Icons.open_in_new, size: 15),
              label: const Text('Full profile, Jummah & more', style: TextStyle(fontSize: 12)),
            ),
          ),
        ),
        const SizedBox(height: 20),
        ListingSection(title: 'Events', type: 'event', location: null, venueId: venueId),
        const SizedBox(height: 26),
        ListingSection(title: 'Programs', type: 'program', location: null, venueId: venueId),
        const SizedBox(height: 26),
        ListingSection(title: 'Services', type: 'service', location: null, venueId: venueId),
      ],
    );
  }

  /// A small frosted circular button floating over the mosque cover photo.
  Widget _myMosqueCoverButton({required IconData icon, required String tooltip, required VoidCallback onPressed}) {
    return Material(
      color: Colors.black26,
      shape: const CircleBorder(),
      child: IconButton(icon: Icon(icon, size: 18, color: Colors.white), tooltip: tooltip, onPressed: onPressed, visualDensity: VisualDensity.compact),
    );
  }

  Widget _sectionTitle(String title, {String? subtitle, Widget? action}) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        Text(title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        if (subtitle != null) ...[
          const SizedBox(width: 8),
          Expanded(child: Text(subtitle, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, color: AppColors.textMuted))),
        ] else
          const Spacer(),
        if (action != null) action,
      ],
    );
  }

  Widget _buildNearbyMosques() {
    if (_error != null) {
      return Text(_error!, style: const TextStyle(color: AppColors.danger));
    }
    if (_nearbyMosques == null) {
      return SizedBox(
        height: MosqueCard.previewHeight,
        child: ListView.separated(scrollDirection: Axis.horizontal, itemCount: 3, separatorBuilder: (_, __) => const SizedBox(width: 12), itemBuilder: (_, __) => const CardSkeleton(width: 220)),
      );
    }
    if (_nearbyMosques!.isEmpty) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 20),
        child: Text('No mosques found nearby. Try expanding your location or check another city.', style: TextStyle(color: AppColors.textMuted)),
      );
    }
    return SizedBox(
      height: MosqueCard.previewHeight,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        itemCount: _nearbyMosques!.length,
        separatorBuilder: (_, __) => const SizedBox(width: 12),
        itemBuilder: (context, i) {
          final m = _nearbyMosques![i];
          return MosqueCard(mosque: m, onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: m.venueId))));
        },
      ),
    );
  }
}

class _ViewAllButton extends StatelessWidget {
  final VoidCallback onTap;
  const _ViewAllButton({required this.onTap});

  @override
  Widget build(BuildContext context) {
    return TextButton(
      onPressed: onTap,
      style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 8), minimumSize: Size.zero, tapTargetSize: MaterialTapTargetSize.shrinkWrap),
      child: const Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text('View All', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: AppColors.primary)),
          Icon(Icons.chevron_right, size: 16, color: AppColors.primary),
        ],
      ),
    );
  }
}

/// Top bar shown instead of the full greeting/location header once a mosque
/// is followed — per request, only the Hashir logo and a search button
/// remain at the top in that state.
class _CompactTopBar extends StatelessWidget {
  const _CompactTopBar();

  static const String _logoUrl = 'https://www.thehashir.com/images/logos/hashirLogo.png';

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        SizedBox(
          height: 36,
          width: 130,
          child: CachedNetworkImage(
            imageUrl: _logoUrl,
            fit: BoxFit.contain,
            alignment: Alignment.centerLeft,
            placeholder: (_, __) => const SizedBox.shrink(),
            errorWidget: (_, __, ___) => const Text('The Hashir', style: TextStyle(color: AppColors.primaryDark, fontWeight: FontWeight.w800, fontSize: 16)),
          ),
        ),
        const Spacer(),
        IconButton(
          icon: const Icon(Icons.search),
          tooltip: 'Search',
          onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const SearchScreen())),
        ),
      ],
    );
  }
}

class _Header extends StatelessWidget {
  final String locationLabel;
  const _Header({required this.locationLabel});

  static const String _logoUrl = 'https://www.thehashir.com/images/logos/hashirLogo.png';

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final greeting = auth.isLoggedIn ? 'Assalamu Alaikum, ${auth.user!.name.split(' ').first}' : 'Discover your community';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            SizedBox(
              height: 60,
              width: 150,
              child: CachedNetworkImage(
                imageUrl: _logoUrl,
                fit: BoxFit.contain,
                alignment: Alignment.centerLeft,
                placeholder: (_, __) => _logoFallback(),
                errorWidget: (_, __, ___) => _logoFallback(),
              ),
            ),
            const Spacer(),
            IconButton(
              icon: const Icon(Icons.notifications_outlined),
              onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const NotificationsScreen())),
            ),
            GestureDetector(
              onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ProfileScreen())),
              child: CircleAvatar(
                radius: 18,
                backgroundColor: AppColors.primaryLight,
                child: auth.isLoggedIn
                    ? Text(auth.user!.name.isNotEmpty ? auth.user!.name[0].toUpperCase() : '?', style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w800))
                    : const Icon(Icons.person_outline, color: AppColors.primary, size: 18),
              ),
            ),
          ],
        ),
        const SizedBox(height: 10),
        GestureDetector(
          onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LocationPickerScreen())),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(greeting, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, color: AppColors.textMuted)),
              Row(children: [
                const Icon(Icons.place, size: 14, color: AppColors.primary),
                const SizedBox(width: 3),
                Flexible(child: Text(locationLabel, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15))),
                const Icon(Icons.expand_more, size: 18, color: AppColors.textMuted),
              ]),
            ],
          ),
        ),
      ],
    );
  }

  Widget _logoFallback() => Container(
        height: 60,
        width: 60,
        decoration: const BoxDecoration(color: AppColors.primary, shape: BoxShape.circle),
        child: const Icon(Icons.mosque, color: Colors.white, size: 28),
      );
}

/// The "four primary discovery areas" (master prompt §16) — Mosques,
/// Programs, Services, Events as SaaS-style icon navigation modules.
/// Programs/Services/Events open already scoped to [location] (city ->
/// state -> country -> everywhere, same widening as Nearby Mosques) rather
/// than an unscoped browse-everything list.
class _DiscoveryTiles extends StatelessWidget {
  final ResolvedLocation? location;

  const _DiscoveryTiles({required this.location});

  @override
  Widget build(BuildContext context) {
    final tiles = [
      (icon: Icons.mosque_outlined, label: 'Mosques', onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const MosqueFinderScreen()))),
      (icon: Icons.auto_stories_outlined, label: 'Programs', onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ListingsScreen(title: 'Programs', type: 'program', cityId: location?.cityId, stateId: location?.stateId, countryId: location?.countryId)))),
      (icon: Icons.handshake_outlined, label: 'Services', onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ListingsScreen(title: 'Services', type: 'service', cityId: location?.cityId, stateId: location?.stateId, countryId: location?.countryId)))),
      (icon: Icons.event_outlined, label: 'Events', onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => EventsScreen(cityId: location?.cityId, stateId: location?.stateId, countryId: location?.countryId)))),
    ];

    return Row(
      children: [
        for (final tile in tiles)
          Expanded(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4),
              child: Material(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(16),
                child: InkWell(
                  borderRadius: BorderRadius.circular(16),
                  onTap: tile.onTap,
                  child: Container(
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    decoration: BoxDecoration(borderRadius: BorderRadius.circular(16), border: Border.all(color: AppColors.border)),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(tile.icon, color: AppColors.primary, size: 22),
                        const SizedBox(height: 6),
                        Text(tile.label, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}
