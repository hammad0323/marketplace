import '../core/api_client.dart';
import '../models/user.dart';

class NotificationService {
  final ApiClient api;
  NotificationService(this.api);

  Future<ApiPage<AppNotification>> list({int page = 1}) => api.getPage('notifications/list.php', AppNotification.fromJson, query: {'page': page});

  Future<void> markRead(int id) => api.post('notifications/read.php', query: {'id': id});

  Future<NotificationPreferences> getPreferences() async {
    final data = await api.get('notifications/preferences.php');
    return NotificationPreferences.fromJson(data);
  }

  Future<void> updatePreferences(Map<String, bool> changes) => api.put('notifications/preferences.php', body: changes);

  Future<void> registerDeviceToken({required String token, required String platform, String? deviceIdentifier}) {
    return api.post('notifications/device_token.php', body: {'device_token': token, 'platform': platform, 'device_identifier': deviceIdentifier});
  }
}
