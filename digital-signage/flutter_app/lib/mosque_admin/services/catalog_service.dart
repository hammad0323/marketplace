import '../core/api_client.dart';
import '../core/constants.dart';
import 'package:hashir_app/core/local_cache.dart';
import '../models/catalog_models.dart';
import '../models/screen_models.dart';

/// Templates, grids, widgets and widget-designs — everything that is
/// data-driven from the database rather than hard-coded in the app
/// (spec §46 "configuration-driven").
class CatalogService {
  final DisplayApiClient api;
  CatalogService(this.api);

  Future<List<TemplateSummary>> templates() async {
    try {
      final data = await api.get('templates.php');
      final rows = (data['templates'] as List).map((r) => TemplateSummary.fromJson(r)).toList();
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedTemplates, data['templates']);
      return rows;
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedTemplates);
      if (cached != null) return (cached as List).map((r) => TemplateSummary.fromJson(Map<String, dynamic>.from(r))).toList();
      rethrow;
    }
  }

  Future<TemplateDetail> template(int id) async {
    final data = await api.get('template.php', query: {'id': id});
    return TemplateDetail.fromJson(data);
  }

  Future<List<GridSummary>> grids() async {
    try {
      final data = await api.get('grids.php');
      final rows = (data['grids'] as List).map((r) => GridSummary.fromJson(r)).toList();
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedGrids, data['grids']);
      return rows;
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedGrids);
      if (cached != null) return (cached as List).map((r) => GridSummary.fromJson(Map<String, dynamic>.from(r))).toList();
      rethrow;
    }
  }

  /// Create Custom Grid (spec §10).
  Future<int> createCustomGrid({required String name, String? description, required GridConfig config}) async {
    final data = await api.post('grids.php', body: {
      'name': name,
      if (description != null) 'description': description,
      'grid_config': config.toJson(),
    });
    return data['id'];
  }

  Future<List<WidgetDefinition>> widgets() async {
    try {
      final data = await api.get('widgets.php');
      final rows = (data['widgets'] as List).map((r) => WidgetDefinition.fromJson(r)).toList();
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedWidgets, data['widgets']);
      return rows;
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedWidgets);
      if (cached != null) return (cached as List).map((r) => WidgetDefinition.fromJson(Map<String, dynamic>.from(r))).toList();
      rethrow;
    }
  }

  Future<List<WidgetDesignOption>> designsFor(String widgetKey) async {
    final data = await api.get('widget_designs.php', query: {'widget_key': widgetKey});
    return (data['designs'] as List).map((r) => WidgetDesignOption.fromJson(r)).toList();
  }

  /// Every design across every widget type in one call (no `widget_key`
  /// filter). Used to build the widgetType→designKey→defaultProperties
  /// lookup the canvas renderer needs — see WidgetRenderContext.designDefaults
  /// and database/JSON_SCHEMAS.md §4's merge order.
  Future<List<WidgetDesignOption>> allDesigns() async {
    try {
      final data = await api.get('widget_designs.php');
      final rows = (data['designs'] as List).map((r) => WidgetDesignOption.fromJson(r)).toList();
      await LocalCache.instance.setJson(DisplayStorageKeys.cachedWidgetDesigns, data['designs']);
      return rows;
    } on DisplayApiOfflineException {
      final cached = await LocalCache.instance.getJson(DisplayStorageKeys.cachedWidgetDesigns);
      if (cached != null) return (cached as List).map((r) => WidgetDesignOption.fromJson(Map<String, dynamic>.from(r))).toList();
      rethrow;
    }
  }
}
