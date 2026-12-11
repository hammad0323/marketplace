import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/theme/app_theme.dart';
import '../../state/location_provider.dart';
import '../shell/app_shell.dart';

/// First-launch location prompt (master prompt §6) — briefly explains why
/// location is requested, then fires the OS permission dialog automatically.
/// There's no manual Country/State/City picker step here anymore: whatever
/// GPS resolves (or doesn't) is used as-is, and the home screen itself
/// falls back to a random/global selection when no city has data — so the
/// user is never blocked waiting to pick a location by hand.
class LocationPermissionScreen extends StatefulWidget {
  const LocationPermissionScreen({super.key});

  @override
  State<LocationPermissionScreen> createState() => _LocationPermissionScreenState();
}

class _LocationPermissionScreenState extends State<LocationPermissionScreen> {
  @override
  void initState() {
    super.initState();
    // Fire the OS permission prompt automatically as soon as this screen
    // appears, then continue into the app regardless of the outcome —
    // denied/unavailable GPS just means the home screen shows
    // random/global content instead of city-scoped content.
    WidgetsBinding.instance.addPostFrameCallback((_) => _useDeviceLocation());
  }

  Future<void> _useDeviceLocation() async {
    final location = context.read<LocationProvider>();
    try {
      await location.resolveFromDevice();
    } catch (_) {
      // Belt-and-suspenders: resolveFromDevice() already catches its own
      // errors, but this screen must never stay stuck on the spinner no
      // matter what — a denied/unavailable location is not a reason to
      // block entry into the app.
    }
    // Marked done regardless of whether a location actually came back —
    // this is what stops the OS permission dialog firing again on every
    // future launch just because resolution didn't work out this time.
    await location.markPrompted();
    if (!mounted) return;
    Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => const AppShell()));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(28),
          child: Column(
            children: [
              const Spacer(),
              Container(
                width: 88,
                height: 88,
                decoration: const BoxDecoration(color: AppColors.primaryLight, shape: BoxShape.circle),
                child: const Icon(Icons.location_on_rounded, color: AppColors.primary, size: 44),
              ),
              const SizedBox(height: 28),
              const Text('Discover your Muslim community', textAlign: TextAlign.center, style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800)),
              const SizedBox(height: 12),
              const Text(
                'Use your location to discover nearby mosques, events, programs and services.',
                textAlign: TextAlign.center,
                style: TextStyle(fontSize: 14, color: AppColors.textMuted, height: 1.4),
              ),
              const SizedBox(height: 24),
              const SizedBox(width: 28, height: 28, child: CircularProgressIndicator(strokeWidth: 2.5, color: AppColors.primary)),
              const Spacer(),
            ],
          ),
        ),
      ),
    );
  }
}
