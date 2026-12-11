import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/user.dart';
import '../../state/auth_provider.dart';
import '../common/empty_state.dart';
import '../common/loading_view.dart';
import '../mosque_profile/mosque_profile_screen.dart';

/// The in-app notification list (master prompt §29/§36 GET /notifications) —
/// reads mosque_follow_notifications for the logged-in user.
class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  List<AppNotification>? _items;
  String? _error;

  @override
  void initState() {
    super.initState();
    if (context.read<AuthProvider>().isLoggedIn) _load();
  }

  Future<void> _load() async {
    try {
      final page = await context.read<AppServices>().notifications.list();
      if (mounted) setState(() => _items = page.items);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  Future<void> _open(AppNotification n) async {
    if (!n.isRead) {
      context.read<AppServices>().notifications.markRead(n.id);
    }
    if (n.mosqueVenueId != null) {
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => MosqueProfileScreen(venueId: n.mosqueVenueId!)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final loggedIn = context.watch<AuthProvider>().isLoggedIn;
    return Scaffold(
      appBar: AppBar(title: const Text('Notifications')),
      body: !loggedIn
          ? const EmptyState(icon: Icons.notifications_none, title: 'No account notifications', subtitle: 'This app doesn\'t require an account. Follow a mosque to get local prayer-time reminders automatically.')
          : _error != null
              ? Center(child: Text(_error!))
              : _items == null
                  ? const LoadingView()
                  : _items!.isEmpty
                      ? const EmptyState(icon: Icons.notifications_none, title: 'No notifications yet', subtitle: 'Follow a mosque to get updates about its events, programs and announcements.')
                      : ListView.separated(
                          itemCount: _items!.length,
                          separatorBuilder: (_, __) => const Divider(height: 1),
                          itemBuilder: (context, i) {
                            final n = _items![i];
                            return ListTile(
                              tileColor: n.isRead ? null : AppColors.primaryLight,
                              leading: CircleAvatar(
                                backgroundColor: AppColors.primaryLight,
                                child: n.mosqueImage != null && n.mosqueImage!.isNotEmpty
                                    ? ClipOval(child: CachedNetworkImage(imageUrl: n.mosqueImage!, width: 40, height: 40, fit: BoxFit.cover))
                                    : const Icon(Icons.mosque, color: AppColors.primary),
                              ),
                              title: Text(n.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                              subtitle: Text(n.body, maxLines: 2, overflow: TextOverflow.ellipsis),
                              onTap: () => _open(n),
                            );
                          },
                        ),
    );
  }
}
