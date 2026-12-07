import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:timezone/data/latest_all.dart' as tzdata;

import 'core/theme/app_theme.dart';
import 'features/display/code_display_service.dart';
import 'providers/providers.dart';
import 'routes/app_router.dart';

/// Leaves the signage module and returns to The Hashir app (null when the
/// module is the app's home, e.g. a TV that restarted in display mode).
final hashirExitProvider = Provider<VoidCallback?>((_) => null);

bool _tzReady = false;

/// "Mosque Login" → digital signage (screens, editor, templates, playlists,
/// TVs, display codes, Masjid widgets). Sign-in uses the mosque's
/// th_venue username and password, checked by the signage server against
/// the Hashir database.
///
/// The module keeps its own Riverpod scope and router, so nothing here touches
/// the rest of The Hashir app (its providers, theme or navigation).
class SignageModule extends StatefulWidget {
  /// First signage location ('/home', '/display/managed', '/display/play/CODE').
  final String initialLocation;

  /// True when the module is pushed from The Hashir (shows "Back to The Hashir").
  final bool canExit;

  const SignageModule({super.key, this.initialLocation = '/home', this.canExit = true});

  /// Opens the module from The Hashir app.
  static Future<void> open(BuildContext context) {
    return Navigator.of(context).push(MaterialPageRoute(builder: (_) => const SignageModule()));
  }

  /// Where a device left in display mode should start, or null for The Hashir's
  /// normal start (a TV running The Hashir goes straight back to its screen).
  static Future<String?> displayModeStart() async {
    final (mode, code) = await DisplayModePrefs.read();
    if (mode == 'managed') return '/display/managed';
    if (mode == 'code' && code != null) return '/display/play/$code';
    return null;
  }

  @override
  State<SignageModule> createState() => _SignageModuleState();
}

class _SignageModuleState extends State<SignageModule> {
  @override
  void initState() {
    super.initState();
    if (!_tzReady) {
      tzdata.initializeTimeZones();
      _tzReady = true;
    }
  }

  void _exit() {
    final nav = Navigator.of(context);
    if (nav.canPop()) nav.pop();
  }

  @override
  Widget build(BuildContext context) {
    return ProviderScope(
      retry: (_, _) => null,
      overrides: [
        initialLocationProvider.overrideWithValue(widget.initialLocation),
        hashirExitProvider.overrideWithValue(widget.canExit ? _exit : null),
      ],
      child: _SignageApp(onExit: widget.canExit ? _exit : null),
    );
  }
}

class _SignageApp extends ConsumerWidget {
  final VoidCallback? onExit;
  const _SignageApp({this.onExit});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final GoRouter router = ref.watch(routerProvider);
    final app = MaterialApp.router(
      title: 'The Hashir Screens',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(),
      darkTheme: AppTheme.dark(),
      themeMode: ref.watch(themeModeProvider),
      routerConfig: router,
    );
    // The Hashir's navigator receives the system back button first. Hand it to
    // the signage router; leave the module only when signage has nothing left
    // to go back to.
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        final handled = await router.routerDelegate.popRoute();
        if (!handled) onExit?.call();
      },
      child: app,
    );
  }
}
