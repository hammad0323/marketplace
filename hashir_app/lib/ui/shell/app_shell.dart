import 'package:flutter/material.dart';
import '../home/home_screen.dart';
import '../explore/explore_screen.dart';
import '../mosques/mosque_finder_screen.dart';
import '../explore/events_screen.dart';
import '../profile/profile_screen.dart';

/// Set this to request AppShell switch to a given tab index the next time
/// it's visible — used by pages pushed ON TOP of AppShell (like the mosque
/// profile page) whose own bottom nav bar needs to actually change tabs
/// rather than just popping back to whatever tab was active before. AppShell
/// listens for this and resets it to null once applied.
final appShellTabRequest = ValueNotifier<int?>(null);

/// The 5-tab bottom navigation (master prompt §4): Home, Explore, Mosques,
/// Events, Profile.
class AppShell extends StatefulWidget {
  const AppShell({super.key});

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  int _index = 0;

  static const _screens = [
    HomeScreen(),
    ExploreScreen(),
    MosqueFinderScreen(),
    EventsScreen(),
    ProfileScreen(),
  ];

  @override
  void initState() {
    super.initState();
    appShellTabRequest.addListener(_onTabRequest);
  }

  void _onTabRequest() {
    final requested = appShellTabRequest.value;
    if (requested != null && requested != _index) {
      setState(() => _index = requested);
    }
    if (requested != null) appShellTabRequest.value = null;
  }

  @override
  void dispose() {
    appShellTabRequest.removeListener(_onTabRequest);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: IndexedStack(index: _index, children: _screens),
      bottomNavigationBar: AppBottomNavBar(currentIndex: _index, onTap: (i) => setState(() => _index = i)),
    );
  }
}

/// The same 5-item bottom bar AppShell uses — shared so a page pushed ON
/// TOP of AppShell (like the mosque profile page) can show it too without
/// losing access to the other tabs. [onTap] defaults to "pop back to
/// AppShell and switch to that tab" for exactly that use case; AppShell
/// itself passes its own direct tab-switch instead.
class AppBottomNavBar extends StatelessWidget {
  final int currentIndex;
  final void Function(int index)? onTap;
  const AppBottomNavBar({super.key, required this.currentIndex, this.onTap});

  static const _items = [
    BottomNavigationBarItem(icon: Icon(Icons.home_outlined), activeIcon: Icon(Icons.home), label: 'Home'),
    BottomNavigationBarItem(icon: Icon(Icons.explore_outlined), activeIcon: Icon(Icons.explore), label: 'Explore'),
    BottomNavigationBarItem(icon: Icon(Icons.mosque_outlined), activeIcon: Icon(Icons.mosque), label: 'Mosques'),
    BottomNavigationBarItem(icon: Icon(Icons.event_outlined), activeIcon: Icon(Icons.event), label: 'Events'),
    BottomNavigationBarItem(icon: Icon(Icons.person_outline), activeIcon: Icon(Icons.person), label: 'Profile'),
  ];

  void _defaultTap(BuildContext context, int index) {
    appShellTabRequest.value = index;
    Navigator.of(context).popUntil((route) => route.isFirst);
  }

  @override
  Widget build(BuildContext context) {
    return BottomNavigationBar(
      currentIndex: currentIndex,
      onTap: (i) => onTap != null ? onTap!(i) : _defaultTap(context, i),
      items: _items,
    );
  }
}
