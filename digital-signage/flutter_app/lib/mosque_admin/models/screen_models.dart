/// See database/JSON_SCHEMAS.md in the project root — these classes are a
/// 1:1 mirror of the JSON shape the API stores/returns for a screen's
/// `configuration_json` (and a template's `template_config_json`).
library screen_models;

/// PHP's json_decode('{}', true) returns an empty array rather than an empty
/// object (there's no way to represent one as a plain associative array), so
/// an empty `{}` sub-object from the API can — if a future endpoint change
/// ever regresses the server-side fix — arrive here as `[]` instead. Passing
/// that straight to a `Map<String,dynamic>?`-typed parameter throws rather
/// than just being empty, so every *.fromJson factory in this file that
/// expects a nested object goes through this guard instead of trusting the
/// wire shape directly.
Map<String, dynamic>? _asStringMapOrNull(dynamic value) {
  if (value is Map) return Map<String, dynamic>.from(value);
  return null;
}

Map<String, dynamic> _asStringMap(dynamic value) => _asStringMapOrNull(value) ?? {};

/// PHP's json_encode can hand back a numeric id/count as either a JSON
/// number or a numeric string depending on how mysqli/PDO fetched the
/// column — and a freshly-created row's status/name can arrive as a literal
/// JSON null if the backend hasn't set a default for it yet. Assigning
/// either straight to a non-nullable `int`/`String` field throws ("type
/// 'Null' is not a subtype of type 'String'"), which is exactly what
/// surfaced as a raw exception in the screens list right after creating
/// (then deleting) a new screen — every *.fromJson factory below goes
/// through these instead of trusting the wire type directly.
int _asInt(dynamic value, [int fallback = 0]) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value) ?? fallback;
  return fallback;
}

int? _asIntOrNull(dynamic value) => value == null ? null : _asInt(value);

double _asDouble(dynamic value, [double fallback = 0]) {
  if (value is num) return value.toDouble();
  if (value is String) return double.tryParse(value) ?? fallback;
  return fallback;
}

String _asString(dynamic value, [String fallback = '']) => value == null ? fallback : value.toString();

String? _asStringOrNull(dynamic value) => value == null ? null : value.toString();

bool _asBool(dynamic value, [bool fallback = true]) {
  if (value is bool) return value;
  if (value is num) return value != 0;
  if (value is String) return value == '1' || value.toLowerCase() == 'true';
  return fallback;
}

class CanvasSize {
  final int width;
  final int height;
  const CanvasSize({this.width = 1920, this.height = 1080});

  factory CanvasSize.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const CanvasSize();
    return CanvasSize(width: _asInt(json['width'], 1920), height: _asInt(json['height'], 1080));
  }

  Map<String, dynamic> toJson() => {'width': width, 'height': height};
}

class BackgroundConfig {
  final String type; // 'color' | 'image'
  final String? color;
  final int? imageMediaId;
  final String? imageUrl;
  final String fit;
  final double opacity;

  const BackgroundConfig({
    this.type = 'color',
    this.color = '#0B1B2B',
    this.imageMediaId,
    this.imageUrl,
    this.fit = 'cover',
    this.opacity = 1,
  });

  factory BackgroundConfig.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const BackgroundConfig();
    return BackgroundConfig(
      type: _asString(json['type'], 'color'),
      color: _asStringOrNull(json['color']) ?? '#0B1B2B',
      imageMediaId: _asIntOrNull(json['image_media_id']),
      imageUrl: _asStringOrNull(json['image_url']),
      fit: _asString(json['fit'], 'cover'),
      opacity: _asDouble(json['opacity'], 1),
    );
  }

  Map<String, dynamic> toJson() => {
        'type': type,
        'color': color,
        'image_media_id': imageMediaId,
        'image_url': imageUrl,
        'fit': fit,
        'opacity': opacity,
      };

  BackgroundConfig copyWith({String? type, String? color, int? imageMediaId, String? imageUrl, String? fit, double? opacity}) {
    return BackgroundConfig(
      type: type ?? this.type,
      color: color ?? this.color,
      imageMediaId: imageMediaId ?? this.imageMediaId,
      imageUrl: imageUrl ?? this.imageUrl,
      fit: fit ?? this.fit,
      opacity: opacity ?? this.opacity,
    );
  }
}

class GridArea {
  final String key;
  final String label;
  final int x, y, w, h; // grid units

  /// This area's own background color — independent of the whole screen's
  /// background (spec request: "whole grid or single grid both background
  /// color should be change"). Null means "inherit the screen background",
  /// so a grid saved before this feature existed still renders exactly as
  /// it did.
  final String? backgroundColor;

  const GridArea({required this.key, required this.label, required this.x, required this.y, required this.w, required this.h, this.backgroundColor});

  factory GridArea.fromJson(Map<String, dynamic> json) => GridArea(
        key: _asString(json['key']),
        label: _asStringOrNull(json['label']) ?? _asString(json['key']),
        x: _asInt(json['x']),
        y: _asInt(json['y']),
        w: _asInt(json['w']),
        h: _asInt(json['h']),
        backgroundColor: _asStringOrNull(json['background_color']),
      );

  Map<String, dynamic> toJson() => {'key': key, 'label': label, 'x': x, 'y': y, 'w': w, 'h': h, 'background_color': backgroundColor};

  GridArea copyWith({String? key, String? label, int? x, int? y, int? w, int? h, String? backgroundColor, bool clearBackgroundColor = false}) {
    return GridArea(
      key: key ?? this.key,
      label: label ?? this.label,
      x: x ?? this.x,
      y: y ?? this.y,
      w: w ?? this.w,
      h: h ?? this.h,
      backgroundColor: clearBackgroundColor ? null : (backgroundColor ?? this.backgroundColor),
    );
  }
}

class GridConfig {
  final int cols;
  final int rows;
  final List<GridArea> areas;

  const GridConfig({this.cols = 12, this.rows = 12, this.areas = const []});

  factory GridConfig.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const GridConfig();
    return GridConfig(
      cols: _asInt(json['cols'], 12),
      rows: _asInt(json['rows'], 12),
      areas: ((json['areas'] as List?) ?? []).map((a) => GridArea.fromJson(_asStringMap(a))).toList(),
    );
  }

  Map<String, dynamic> toJson() => {'cols': cols, 'rows': rows, 'areas': areas.map((a) => a.toJson()).toList()};

  GridArea? areaByKey(String? key) {
    if (key == null) return null;
    try {
      return areas.firstWhere((a) => a.key == key);
    } catch (_) {
      return null;
    }
  }
}

/// One widget placed on the canvas. `x/y/w/h` are percentages (0-100) of its
/// `areaKey` box (spec §19 — widgets stay inside their assigned grid area).
class WidgetInstance {
  final String id;
  final String type;
  final String designKey;
  final String? areaKey;
  double x, y, w, h;
  int zIndex;
  bool visible;
  Map<String, dynamic> properties;

  WidgetInstance({
    required this.id,
    required this.type,
    this.designKey = 'default',
    this.areaKey,
    this.x = 0,
    this.y = 0,
    this.w = 100,
    this.h = 100,
    this.zIndex = 1,
    this.visible = true,
    Map<String, dynamic>? properties,
  }) : properties = properties ?? {};

  factory WidgetInstance.fromJson(Map<String, dynamic> json) => WidgetInstance(
        id: _asString(json['id']),
        type: _asString(json['type']),
        designKey: _asStringOrNull(json['design_key']) ?? 'default',
        areaKey: _asStringOrNull(json['area_key']),
        x: _asDouble(json['x'], 0),
        y: _asDouble(json['y'], 0),
        w: _asDouble(json['w'], 100),
        h: _asDouble(json['h'], 100),
        zIndex: _asInt(json['z_index'], 1),
        visible: _asBool(json['visible'], true),
        properties: _asStringMap(json['properties']),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'type': type,
        'design_key': designKey,
        'area_key': areaKey,
        'x': x,
        'y': y,
        'w': w,
        'h': h,
        'z_index': zIndex,
        'visible': visible,
        'properties': properties,
      };

  WidgetInstance clone() => WidgetInstance.fromJson(jsonSafeCopy(toJson()));
}

/// Deep-copies a JSON-safe map (avoids mutating shared nested maps/lists).
Map<String, dynamic> jsonSafeCopy(Map<String, dynamic> map) {
  return Map<String, dynamic>.from(map).map((key, value) {
    if (value is Map) return MapEntry(key, Map<String, dynamic>.from(value));
    if (value is List) return MapEntry(key, List.from(value));
    return MapEntry(key, value);
  });
}

class ScreenConfiguration {
  final CanvasSize canvas;
  final BackgroundConfig background;
  final GridConfig grid;
  final List<WidgetInstance> widgets;

  /// Lines drawn around every grid area (spec: "border on each column and
  /// row for separating the grid"). Defaults to 0/invisible so a screen
  /// saved before this feature existed renders exactly as it did — this key
  /// is simply absent from its stored JSON, not zero on purpose vs by accident.
  final double gridBorderWidth;
  final String gridBorderColor;

  ScreenConfiguration({
    required this.canvas,
    required this.background,
    required this.grid,
    required this.widgets,
    this.gridBorderWidth = 0,
    this.gridBorderColor = '#FFFFFF',
  });

  factory ScreenConfiguration.fromJson(Map<String, dynamic> json) => ScreenConfiguration(
        canvas: CanvasSize.fromJson(_asStringMapOrNull(json['canvas'])),
        background: BackgroundConfig.fromJson(_asStringMapOrNull(json['background'])),
        grid: GridConfig.fromJson(_asStringMapOrNull(json['grid'])),
        widgets: ((json['widgets'] as List?) ?? []).map((w) => WidgetInstance.fromJson(_asStringMap(w))).toList(),
        gridBorderWidth: _asDouble(json['grid_border_width'], 0),
        gridBorderColor: _asStringOrNull(json['grid_border_color']) ?? '#FFFFFF',
      );

  Map<String, dynamic> toJson() => {
        'canvas': canvas.toJson(),
        'background': background.toJson(),
        'grid': grid.toJson(),
        'widgets': widgets.map((w) => w.toJson()).toList(),
        'grid_border_width': gridBorderWidth,
        'grid_border_color': gridBorderColor,
      };

  ScreenConfiguration copyWith({
    CanvasSize? canvas,
    BackgroundConfig? background,
    GridConfig? grid,
    List<WidgetInstance>? widgets,
    double? gridBorderWidth,
    String? gridBorderColor,
  }) {
    return ScreenConfiguration(
      canvas: canvas ?? this.canvas,
      background: background ?? this.background,
      grid: grid ?? this.grid,
      widgets: widgets ?? this.widgets,
      gridBorderWidth: gridBorderWidth ?? this.gridBorderWidth,
      gridBorderColor: gridBorderColor ?? this.gridBorderColor,
    );
  }
}

class ScreenSummary {
  final int id;
  final String name;
  final String status;
  final String? thumbnail;
  final String? templateName;
  final int? templateId;
  final int? gridId;
  final String createdAt;
  final String updatedAt;

  /// Signage upgrade: every screen has a permanent public code/URL and a
  /// rotatable 6-digit pairing code (shown as a QR code to connect TVs).
  final ScreenConnection connection;
  final bool hasUnpublishedChanges;
  final int? publishedVersion;
  final int widgetsCount;

  /// Designer: the design this screen plays (null for classic widget screens).
  final int? designId;
  final String? designName;
  final String? designOrientation;
  bool get usesDesign => designId != null;

  /// Playlists: several designs shown in turn (null when not playing one).
  final int? playlistId;
  final String? playlistName;
  bool get usesPlaylist => playlistId != null;

  ScreenSummary({
    required this.id,
    required this.name,
    required this.status,
    this.thumbnail,
    this.templateName,
    this.templateId,
    this.gridId,
    required this.createdAt,
    required this.updatedAt,
    this.connection = const ScreenConnection(),
    this.hasUnpublishedChanges = false,
    this.publishedVersion,
    this.widgetsCount = 0,
    this.designId,
    this.designName,
    this.designOrientation,
    this.playlistId,
    this.playlistName,
  });

  factory ScreenSummary.fromJson(Map<String, dynamic> json) => ScreenSummary(
        id: _asInt(json['id']),
        name: _asStringOrNull(json['name']) ?? 'Untitled screen',
        // A brand-new screen's status is the field most likely to still be
        // NULL server-side (not yet explicitly saved as draft/published) —
        // this used to pass that null straight to a non-nullable String and
        // throw while re-parsing the list right after create/delete.
        status: _asStringOrNull(json['status']) ?? 'draft',
        thumbnail: _asStringOrNull(json['thumbnail']),
        templateName: _asStringOrNull(json['template_name']),
        templateId: _asIntOrNull(json['template_id']),
        gridId: _asIntOrNull(json['grid_id']),
        createdAt: _asString(json['created_at']),
        updatedAt: _asString(json['updated_at']),
        connection: ScreenConnection.fromJson(json),
        hasUnpublishedChanges: _asBool(json['has_unpublished_changes'], false),
        publishedVersion: _asIntOrNull(json['published_version']),
        widgetsCount: _asInt(json['widgets_count']),
        designId: _asIntOrNull(json['design_id']),
        designName: _asStringOrNull(json['design_name']),
        designOrientation: _asStringOrNull(json['design_orientation']),
        playlistId: _asIntOrNull(json['playlist_id']),
        playlistName: _asStringOrNull(json['playlist_name']),
      );
}

/// How a TV finds this screen: the permanent display URL
/// (https://…/display/{screenCode}) and the pairing code/QR link.
class ScreenConnection {
  final String? screenCode;
  final String? pairingCode;
  final String? publicUrl;
  final String? pairingUrl;
  final int devicesCount;
  final int onlineDevices;

  const ScreenConnection({
    this.screenCode,
    this.pairingCode,
    this.publicUrl,
    this.pairingUrl,
    this.devicesCount = 0,
    this.onlineDevices = 0,
  });

  factory ScreenConnection.fromJson(Map<String, dynamic> json) => ScreenConnection(
        screenCode: _asStringOrNull(json['screen_code']),
        pairingCode: _asStringOrNull(json['pairing_code']),
        publicUrl: _asStringOrNull(json['public_url']),
        pairingUrl: _asStringOrNull(json['pairing_url']),
        devicesCount: _asInt(json['devices_count']),
        onlineDevices: _asInt(json['online_devices']),
      );

  bool get hasCode => screenCode != null && screenCode!.isNotEmpty;

  ScreenConnection copyWith({String? pairingCode, String? pairingUrl}) => ScreenConnection(
        screenCode: screenCode,
        pairingCode: pairingCode ?? this.pairingCode,
        publicUrl: publicUrl,
        pairingUrl: pairingUrl ?? this.pairingUrl,
        devicesCount: devicesCount,
        onlineDevices: onlineDevices,
      );
}

class ScreenDetail {
  final int id;
  final String name;
  final String status;
  final int? templateId;
  final int? gridId;
  final int currentVersion;
  final ScreenConfiguration configuration;
  final ScreenConnection connection;
  final bool hasUnpublishedChanges;

  ScreenDetail({
    required this.id,
    required this.name,
    required this.status,
    this.templateId,
    this.gridId,
    required this.currentVersion,
    required this.configuration,
    this.connection = const ScreenConnection(),
    this.hasUnpublishedChanges = false,
  });

  factory ScreenDetail.fromJson(Map<String, dynamic> json) => ScreenDetail(
        id: _asInt(json['id']),
        name: _asStringOrNull(json['name']) ?? 'Untitled screen',
        status: _asStringOrNull(json['status']) ?? 'draft',
        templateId: _asIntOrNull(json['template_id']),
        gridId: _asIntOrNull(json['grid_id']),
        currentVersion: _asInt(json['current_version'], 1),
        configuration: ScreenConfiguration.fromJson(_asStringMap(json['configuration'])),
        connection: ScreenConnection.fromJson(json),
        hasUnpublishedChanges: _asBool(json['has_unpublished_changes'], false),
      );
}
