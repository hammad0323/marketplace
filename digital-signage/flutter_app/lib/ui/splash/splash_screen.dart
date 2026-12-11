import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../state/auth_provider.dart';
import '../../state/location_provider.dart';
import '../onboarding/location_permission_screen.dart';
import '../shell/app_shell.dart';

/// Restores the saved session + last-known location, then routes to either
/// the first-launch location prompt (master prompt §6) or straight into the
/// app. Browsing doesn't require login (master prompt positions the app as
/// discovery-first) — only following/personalizing does, prompted later.
class SplashScreen extends StatefulWidget {
  const SplashScreen({super.key});

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _bootstrap());
  }

  Future<void> _bootstrap() async {
    final auth = context.read<AuthProvider>();
    final location = context.read<LocationProvider>();
    await Future.wait([auth.restoreSession(), location.restore()]);
    if (!mounted) return;
    // Only ever the FIRST launch, not every launch where location happens
    // to still be unresolved — see LocationProvider.hasPromptedOnce.
    Navigator.of(context).pushReplacement(
      MaterialPageRoute(
          builder: (_) => (location.current == null && !location.hasPromptedOnce)
              ? const LocationPermissionScreen()
              : const AppShell()),
    );
  }

  @override
  Widget build(BuildContext context) {
    return const Scaffold(
      backgroundColor: AppColors.primary,
      body: Center(
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(Icons.mosque, color: Colors.white, size: 64),
            SizedBox(height: 16),
            Text('The Hashir',
                style: TextStyle(
                    color: Colors.white,
                    fontSize: 26,
                    fontWeight: FontWeight.w800)),
            SizedBox(height: 6),
            Text('Your local Muslim community, all in one place.',
                style: TextStyle(color: Colors.white70, fontSize: 13)),
          ],
        ),
      ),
    );
  }
}
