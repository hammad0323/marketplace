import 'package:hashir_app/core/local_cache.dart';
import '../core/api_client.dart';
import '../models/design_models.dart';

/// Template gallery, saved designs and putting designs on screens. Same
/// endpoints as the web Display Management app.
class DesignsService {
  final DisplayApiClient api;
  DesignsService(this.api);

  static const _cacheTemplates = 'cache_design_templates';
  static const _cacheDesigns = 'cache_designs';

  Future<TemplateLibrary> templates() async {
    try {
      final data = await api.get('design_templates.php');
      await LocalCache.instance.setJson(_cacheTemplates, data);
      return TemplateLibrary.fromJson(data);
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(_cacheTemplates);
      if (cached != null) return TemplateLibrary.fromJson(Map<String, dynamic>.from(cached as Map));
      rethrow;
    }
  }

  Future<List<DesignSummary>> designs() async {
    try {
      final data = await api.get('designs.php', query: {'include': 'none'});
      await LocalCache.instance.setJson(_cacheDesigns, data['designs']);
      return ((data['designs'] as List?) ?? const []).map((e) => DesignSummary.fromJson(Map<String, dynamic>.from(e as Map))).toList();
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(_cacheDesigns);
      if (cached != null) return (cached as List).map((e) => DesignSummary.fromJson(Map<String, dynamic>.from(e as Map))).toList();
      rethrow;
    }
  }

  Future<DesignerStats> stats() async => DesignerStats.fromJson(await api.get('dashboard.php'));

  /// New design from a template (or a blank page with [orientation]).
  Future<DesignSummary> create({int? templateId, String? orientation, String? name}) async {
    final data = await api.post('create_design.php', body: {
      if (templateId != null) 'template_id': templateId,
      if (orientation != null) 'orientation': orientation,
      if (name != null) 'name': name,
    });
    return DesignSummary.fromJson(data);
  }

  Future<void> rename(int id, String name) => api.post('update_design.php', body: {'id': id, 'name': name});
  Future<DesignSummary> duplicate(int id) async => DesignSummary.fromJson(await api.post('duplicate_design.php', body: {'id': id}));
  Future<void> delete(int id) => api.post('delete_design.php', body: {'id': id});
  Future<void> publish(int id) => api.post('publish_design.php', body: {'id': id});
  Future<void> reset(int id) => api.post('reset_design.php', body: {'id': id});
  Future<void> saveAsTemplate(int id, String name) => api.post('save_design_template.php', body: {'design_id': id, 'name': name});
  Future<void> deleteTemplate(int id) => api.post('delete_design_template.php', body: {'id': id});

  /// Shows [designId] on [screenId] (publishes the design first if it never was).
  Future<void> assign(int screenId, int designId) => api.post('assign_design.php', body: {'screen_id': screenId, 'design_id': designId});

  /// New screen that plays a design: returns its code, pairing code and URL.
  Future<CreatedScreen> createScreen({required String name, int? designId, String? orientation, int? width, int? height}) async {
    final data = await api.post('create_screen.php', body: {
      'name': name,
      if (designId != null) 'design_id': designId,
      if (orientation != null) 'orientation': orientation,
      if (width != null) 'width': width,
      if (height != null) 'height': height,
    });
    return CreatedScreen.fromJson(data);
  }
}
