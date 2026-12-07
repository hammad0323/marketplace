import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../models/user.dart';
import '../common/empty_state.dart';
import '../common/loading_view.dart';

/// Notification toggles (master prompt §32) — mirrors
/// notification_preferences' columns exactly.
class NotificationPreferencesScreen extends StatefulWidget {
  const NotificationPreferencesScreen({super.key});

  @override
  State<NotificationPreferencesScreen> createState() => _NotificationPreferencesScreenState();
}

class _NotificationPreferencesScreenState extends State<NotificationPreferencesScreen> {
  NotificationPreferences? _prefs;
  final Map<String, bool> _values = {};

  static const _labels = {
    'events': 'Events',
    'programs': 'Programs',
    'services': 'Services',
    'mosque_updates': 'Mosque Updates',
    'prayers': 'Prayer Notifications',
    'jummah': 'Jummah Reminders',
    'announcements': 'General Announcements',
  };

  @override
  void initState() {
    super.initState();
    _load();
  }

  String? _error;

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final prefs = await context.read<AppServices>().notifications.getPreferences();
      if (!mounted) return;
      setState(() {
        _prefs = prefs;
        _values.addAll({
          'events': prefs.events, 'programs': prefs.programs, 'services': prefs.services,
          'mosque_updates': prefs.mosqueUpdates, 'prayers': prefs.prayers, 'jummah': prefs.jummah, 'announcements': prefs.announcements,
        });
      });
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  Future<void> _toggle(String key, bool value) async {
    setState(() => _values[key] = value);
    try {
      await context.read<AppServices>().notifications.updatePreferences({key: value});
    } catch (e) {
      if (mounted) {
        setState(() => _values[key] = !value);
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Notification Preferences')),
      body: _error != null
          ? ErrorRetryView(message: _error!, onRetry: _load)
          : _prefs == null
              ? const LoadingView()
              : ListView(
              children: [
                for (final entry in _labels.entries)
                  SwitchListTile(title: Text(entry.value), value: _values[entry.key] ?? true, onChanged: (v) => _toggle(entry.key, v)),
              ],
            ),
    );
  }
}
