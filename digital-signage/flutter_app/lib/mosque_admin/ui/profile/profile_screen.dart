import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/venue_models.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import 'package:hashir_app/ui/common/empty_state.dart';

/// Spec §6: read-only mosque profile. Every field here is controlled by
/// The Hashir/admin — see profile.php and README "Product decisions" for
/// why v1 ships zero editable fields rather than guessing which are safe.
class MosqueAccountScreen extends StatefulWidget {
  const MosqueAccountScreen({super.key});

  @override
  State<MosqueAccountScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<MosqueAccountScreen> {
  late Future<VenueProfile> _future;

  @override
  void initState() {
    super.initState();
    _future = context.read<DisplayAppServices>().profile.get();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Mosque Profile')),
      body: FutureBuilder<VenueProfile>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) return const LoadingView();
          if (snapshot.hasError) return ErrorRetryView(message: snapshot.error.toString(), onRetry: () => setState(() => _future = context.read<DisplayAppServices>().profile.get()));
          final profile = snapshot.data!;
          return ListView(
            padding: const EdgeInsets.all(20),
            children: [
              Center(
                child: CircleAvatar(
                  radius: 40,
                  backgroundColor: DisplayColors.primary.withOpacity(0.1),
                  backgroundImage: profile.profileImage != null && profile.profileImage!.isNotEmpty
                      ? NetworkImage(DisplayAppConfig.resolveVenueImageUrl(profile.profileImage))
                      : null,
                  child: (profile.profileImage == null || profile.profileImage!.isEmpty) ? const Icon(Icons.mosque, size: 36, color: DisplayColors.primary) : null,
                ),
              ),
              const SizedBox(height: 12),
              Center(child: Text(profile.venueTitle ?? '', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700), textAlign: TextAlign.center)),
              if (profile.venueAka != null && profile.venueAka!.isNotEmpty)
                Center(child: Text(profile.venueAka!, style: const TextStyle(color: DisplayColors.textMuted), textAlign: TextAlign.center)),
              const SizedBox(height: 24),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                decoration: BoxDecoration(color: DisplayColors.warning.withOpacity(0.1), borderRadius: BorderRadius.circular(8)),
                child: const Row(
                  children: [
                    Icon(Icons.lock_outline, size: 16, color: DisplayColors.warning),
                    SizedBox(width: 8),
                    Expanded(child: Text('This information is managed by The Hashir and cannot be edited here.', style: TextStyle(color: DisplayColors.warning, fontSize: 12))),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              _ProfileRow(icon: Icons.location_on_outlined, label: 'Address', value: profile.streetAddress),
              _ProfileRow(icon: Icons.location_city_outlined, label: 'City', value: [profile.city, profile.state, profile.country].where((e) => e != null && e.isNotEmpty).join(', ')),
              _ProfileRow(icon: Icons.markunread_mailbox_outlined, label: 'Postal code', value: profile.postalCode),
              _ProfileRow(icon: Icons.phone_outlined, label: 'Phone', value: profile.phoneNumber),
              _ProfileRow(icon: Icons.email_outlined, label: 'Email', value: profile.emailAddress),
              _ProfileRow(icon: Icons.language_outlined, label: 'Website', value: profile.websiteLink),
            ],
          );
        },
      ),
    );
  }
}

class _ProfileRow extends StatelessWidget {
  final IconData icon;
  final String label;
  final String? value;
  const _ProfileRow({required this.icon, required this.label, this.value});

  @override
  Widget build(BuildContext context) {
    if (value == null || value!.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 20, color: DisplayColors.textMuted),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: const TextStyle(fontSize: 12, color: DisplayColors.textMuted)),
                Text(value!, style: const TextStyle(fontSize: 15)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
