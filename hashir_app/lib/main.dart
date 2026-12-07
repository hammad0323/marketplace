import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'core/app_services.dart';
import 'core/theme/app_theme.dart';
import 'mosque_admin/core/app_services.dart';
import 'mosque_admin/state/auth_provider.dart';
import 'mosque_admin/state/screens_provider.dart';
import 'signage/signage_module.dart';
import 'state/auth_provider.dart';
import 'state/location_provider.dart';
import 'state/my_mosque_provider.dart';
import 'state/prayer_design_provider.dart';
import 'ui/splash/splash_screen.dart';

// Firebase (push notifications) is deliberately not wired up here — see
// services/push_service.dart. Add `Firebase.initializeApp()` back in this
// main() only once firebase_core/firebase_messaging are back in pubspec.yaml
// and this project's own google-services.json/GoogleService-Info.plist are
// in place; PushService already no-ops safely without it in the meantime.

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final services = AppServices();
  final mosqueAdminServices = DisplayAppServices();
  // A device (e.g. a mosque TV) left showing a signage screen goes straight
  // back to it after a restart; everyone else gets The Hashir as usual.
  final displayStart = await SignageModule.displayModeStart();
  runApp(HashirApp(services: services, mosqueAdminServices: mosqueAdminServices, displayStart: displayStart));
}

class HashirApp extends StatelessWidget {
  final AppServices services;
  final DisplayAppServices mosqueAdminServices;
  final String? displayStart;
  const HashirApp({super.key, required this.services, required this.mosqueAdminServices, this.displayStart});

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        Provider<AppServices>.value(value: services),
        ChangeNotifierProvider(create: (_) => AuthProvider(services)),
        ChangeNotifierProvider(create: (_) => LocationProvider(services)),
        ChangeNotifierProvider(
            create: (_) => MyMosqueProvider(services)..restore()),
        ChangeNotifierProvider(
            create: (_) => PrayerDesignProvider()..restore()),
        // "Mosque Login" — a mosque signing in to manage its digital signage
        // screens (ported from the standalone display app). Registered here
        // at the true app root, not scoped to just the entry screen, so
        // every screen it pushes further (editor, templates, grid builder)
        // can still reach these via context.read/watch — they all share
        // this one Navigator.
        Provider<DisplayAppServices>.value(value: mosqueAdminServices),
        ChangeNotifierProvider(
            create: (_) => MosqueAuthProvider(mosqueAdminServices)..restore()),
        ChangeNotifierProvider(
            create: (_) => ScreensProvider(mosqueAdminServices)),
      ],
      child: MaterialApp(
        title: 'The Hashir',
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light,
        home: displayStart == null ? const SplashScreen() : SignageModule(initialLocation: displayStart!, canExit: false),
      ),
    );
  }
}
