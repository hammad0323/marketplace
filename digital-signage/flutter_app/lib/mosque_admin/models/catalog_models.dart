import 'screen_models.dart';

class TemplateSummary {
  final int id;
  final String name;
  final String slug;
  final String? description;
  final int gridId;
  final String? thumbnail;
  final String? category;
  final bool isDefault;
  final int sortOrder;

  TemplateSummary({
    required this.id,
    required this.name,
    required this.slug,
    this.description,
    required this.gridId,
    this.thumbnail,
    this.category,
    required this.isDefault,
    required this.sortOrder,
  });

  factory TemplateSummary.fromJson(Map<String, dynamic> json) => TemplateSummary(
        id: json['id'],
        name: json['name'],
        slug: json['slug'],
        description: json['description'],
        gridId: json['grid_id'],
        thumbnail: json['thumbnail'],
        category: json['category'],
        isDefault: json['is_default'] ?? false,
        sortOrder: json['sort_order'] ?? 0,
      );
}

class TemplateDetail {
  final int id;
  final String name;
  final GridConfig grid;
  final CanvasSize canvas;
  final BackgroundConfig background;
  final List<WidgetInstance> widgets;

  TemplateDetail({
    required this.id,
    required this.name,
    required this.grid,
    required this.canvas,
    required this.background,
    required this.widgets,
  });

  factory TemplateDetail.fromJson(Map<String, dynamic> json) {
    final tpl = json['template'] as Map<String, dynamic>? ?? {};
    return TemplateDetail(
      id: json['id'],
      name: json['name'],
      grid: GridConfig.fromJson(json['grid']),
      canvas: CanvasSize.fromJson(tpl['canvas']),
      background: BackgroundConfig.fromJson(tpl['background']),
      widgets: ((tpl['widgets'] as List?) ?? []).map((w) => WidgetInstance.fromJson(w)).toList(),
    );
  }
}

class GridSummary {
  final int id;
  final String name;
  final String slug;
  final String? description;
  final String? category;
  final bool isDefault;
  final bool isCustom;
  final GridConfig gridConfig;

  GridSummary({
    required this.id,
    required this.name,
    required this.slug,
    this.description,
    this.category,
    required this.isDefault,
    required this.isCustom,
    required this.gridConfig,
  });

  factory GridSummary.fromJson(Map<String, dynamic> json) => GridSummary(
        id: json['id'],
        name: json['name'],
        slug: json['slug'],
        description: json['description'],
        category: json['category'],
        isDefault: json['is_default'] ?? false,
        isCustom: json['is_custom'] ?? false,
        gridConfig: GridConfig.fromJson(json['grid_config']),
      );
}

class WidgetFieldSchema {
  final String key;
  final String label;
  final String type; // text, textarea, number, color, select, multiselect, boolean, image, font, slider, date, slides
  final dynamic defaultValue;
  final List<String>? options;
  final num? min;
  final num? max;

  WidgetFieldSchema({required this.key, required this.label, required this.type, this.defaultValue, this.options, this.min, this.max});

  factory WidgetFieldSchema.fromJson(Map<String, dynamic> json) => WidgetFieldSchema(
        key: json['key'],
        label: json['label'],
        type: json['type'],
        defaultValue: json['default'],
        options: (json['options'] as List?)?.map((e) => e.toString()).toList(),
        min: json['min'],
        max: json['max'],
      );
}

class WidgetDefinition {
  final int id;
  final String widgetKey;
  final String name;
  final String? description;
  final String? icon;
  final bool isDynamic;
  final List<String> commonFields;
  final List<WidgetFieldSchema> fields;

  WidgetDefinition({
    required this.id,
    required this.widgetKey,
    required this.name,
    this.description,
    this.icon,
    required this.isDynamic,
    required this.commonFields,
    required this.fields,
  });

  factory WidgetDefinition.fromJson(Map<String, dynamic> json) {
    final schema = json['schema'] as Map<String, dynamic>? ?? {};
    return WidgetDefinition(
      id: json['id'],
      widgetKey: json['widget_key'],
      name: json['name'],
      description: json['description'],
      icon: json['icon'],
      isDynamic: json['is_dynamic'] ?? false,
      commonFields: ((schema['common'] as List?) ?? []).map((e) => e.toString()).toList(),
      fields: ((schema['fields'] as List?) ?? []).map((f) => WidgetFieldSchema.fromJson(f)).toList(),
    );
  }
}

class WidgetDesignOption {
  final int id;
  final String? widgetKey;
  final String name;
  final String designKey;
  final String? previewImage;
  final Map<String, dynamic> defaultProperties;

  WidgetDesignOption({
    required this.id,
    this.widgetKey,
    required this.name,
    required this.designKey,
    this.previewImage,
    required this.defaultProperties,
  });

  factory WidgetDesignOption.fromJson(Map<String, dynamic> json) => WidgetDesignOption(
        id: json['id'],
        widgetKey: json['widget_key'],
        name: json['name'],
        designKey: json['design_key'],
        previewImage: json['preview_image'],
        defaultProperties: _asStringMap(json['default_properties']),
      );
}

/// PHP's json_decode('{}', true) returns an empty array (there's no way to
/// tell an empty object from an empty array as a plain associative array),
/// so an empty `{}` from the API can arrive here as `[]` if any endpoint
/// ever regresses that fix server-side. `Map.from([])` throws ("List is not
/// a subtype of Map") rather than just being empty, so this guards every
/// call site that expects a properties/schema map instead of trusting the
/// wire shape.
Map<String, dynamic> _asStringMap(dynamic value) {
  if (value is Map) return Map<String, dynamic>.from(value);
  return {};
}
