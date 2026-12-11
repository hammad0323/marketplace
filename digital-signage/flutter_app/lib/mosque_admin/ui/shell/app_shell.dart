import 'package:flutter/material.dart';
import '../../core/theme/app_theme.dart';
import '../dashboard/dashboard_screen.dart';
import '../screens/screens_list_screen.dart';
import '../profile/profile_screen.dart';
import '../designs/template_gallery_screen.dart';
import '../designs/my_designs_screen.dart';

class MosqueAdminShell extends StatefulWidget {
  const MosqueAdminShell({super.key});

  @override
  State<MosqueAdminShell> createState() => _AppShellState();
}

class _AppShellState extends State<MosqueAdminShell> {
  int _index = 0;

  // Display Management opens on the dashboard; templates and designs are one tap away.
  late final List<Widget> _tabs = [
    DashboardScreen(onOpenTemplates: () => setState(() => _index = 1), onOpenDesigns: () => setState(() => _index = 2)),
    const TemplateGalleryScreen(),
    const MyDesignsScreen(),
    const ScreensListScreen(),
    const MosqueAccountScreen(),
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: IndexedStack(index: _index, children: _tabs),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        backgroundColor: DisplayColors.surface,
        indicatorColor: DisplayColors.primary.withOpacity(0.12),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.dashboard_outlined), selectedIcon: Icon(Icons.dashboard), label: 'Dashboard'),
          NavigationDestination(icon: Icon(Icons.dashboard_customize_outlined), selectedIcon: Icon(Icons.dashboard_customize), label: 'Templates'),
          NavigationDestination(icon: Icon(Icons.palette_outlined), selectedIcon: Icon(Icons.palette), label: 'Designs'),
          NavigationDestination(icon: Icon(Icons.tv_outlined), selectedIcon: Icon(Icons.tv), label: 'Screens'),
          NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Profile'),
        ],
      ),
    );
  }
}
