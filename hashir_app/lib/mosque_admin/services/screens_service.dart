import '../core/api_client.dart';
import '../core/constants.dart';
import 'package:hashir_app/core/local_cache.dart';
import '../models/screen_models.dart';
import '../models/venue_models.dart';

class ScreensService {
  final DisplayApiClient api;
  ScreensService(this.api);

  Future<DashboardStats> dashboard() async {
    final data = await api.get('dashboard.php');
    return DashboardStats.fromJson(data);
  }

  Future<List<ScreenSummary>> list() async {
    try {
      final data = await api.get('screens.php');
      final rows = (data['screens'] as List).map((r) => ScreenSummary.fromJson(r)).toList();
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedScreensList, data['screens']);
      return rows;
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedScreensList);
      if (cached != null) {
        return (cached as List).map((r) => ScreenSummary.fromJson(Map<String, dynamic>.from(r))).toList();
      }
      rethrow;
    }
  }

  Future<ScreenDetail> get(int id) async {
    try {
      final data = await api.get('screen.php', query: {'id': id});
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedScreen(id), data);
      return ScreenDetail.fromJson(data);
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedScreen(id));
      if (cached != null) return ScreenDetail.fromJson(Map<String, dynamic>.from(cached));
      rethrow;
    }
  }

  Future<int> create({required String name, int? templateId, int? gridId, List<WidgetInstance>? widgets}) async {
    final data = await api.post('create_screen.php', body: {
      'name': name,
      if (templateId != null) 'template_id': templateId,
      if (gridId != null) 'grid_id': gridId,
      if (widgets != null) 'widgets': widgets.map((w) => w.toJson()).toList(),
    });
    return data['id'];
  }

  Future<void> update(int id, {String? name, ScreenConfiguration? configuration, String? status}) async {
    await api.post('update_screen.php', body: {
      'id': id,
      if (name != null) 'name': name,
      if (configuration != null) 'configuration': configuration.toJson(),
      if (status != null) 'status': status,
    });
  }

  Future<void> delete(int id) async {
    await api.post('delete_screen.php', body: {'id': id});
  }

  Future<int> duplicate(int id, {String? name}) async {
    final data = await api.post('duplicate_screen.php', body: {'id': id, if (name != null) 'name': name});
    return data['id'];
  }

  Future<void> setStatus(int id, String status) async {
    await api.post('publish_screen.php', body: {'id': id, 'status': status});
  }
}
