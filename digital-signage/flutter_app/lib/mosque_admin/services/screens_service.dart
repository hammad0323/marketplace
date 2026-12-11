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

  /// Saves the screen. With `saveAsDraft` the design is stored but TVs keep
  /// showing the published version until [publish] (or status 'published').
  Future<void> update(int id, {String? name, ScreenConfiguration? configuration, String? status, bool saveAsDraft = false}) async {
    await api.post('update_screen.php', body: {
      'id': id,
      if (name != null) 'name': name,
      if (configuration != null) 'configuration': configuration.toJson(),
      if (status != null) 'status': status,
      if (saveAsDraft) 'save_as_draft': true,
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

  /// Sends the saved design to every TV showing this screen.
  Future<void> publish(int id) => setStatus(id, 'published');

  /// Issues a new 6-digit pairing code (the old code/QR stops working;
  /// TVs that are already connected keep playing).
  Future<ScreenConnection> rotatePairingCode(int id) async {
    final data = await api.post('screen_pairing.php', body: {'id': id});
    return ScreenConnection.fromJson(data);
  }

  /// Displays (TVs/browsers) paired with this mosque's screens.
  Future<List<Map<String, dynamic>>> devices() async {
    final data = await api.get('devices.php');
    return ((data['devices'] as List?) ?? []).map((d) => Map<String, dynamic>.from(d as Map)).toList();
  }

  /// Connects a TV that shows a claim code on its pairing screen.
  Future<void> claimDevice({required String code, required int screenId, String? name}) async {
    await api.post('devices.php', body: {'action': 'claim', 'code': code, 'screen_id': screenId, if (name != null && name.isNotEmpty) 'name': name});
  }
}
