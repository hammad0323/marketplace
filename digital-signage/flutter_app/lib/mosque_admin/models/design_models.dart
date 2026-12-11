/// Template-based designer: ready-made templates and the venue's own designs.
/// A design's document (canvas, background, free-positioned elements) is a
/// JSON format shared with the web editor and the TV player; the app does not
/// need to understand it, it only lists, previews and manages designs.

int _int(dynamic v, [int d = 0]) => v is int ? v : int.tryParse('${v ?? ''}') ?? d;
int? _intOrNull(dynamic v) => v == null ? null : int.tryParse('$v');
String? _str(dynamic v) => v == null ? null : '$v';
bool _bool(dynamic v) => v == true || v == 1 || v == '1' || v == 'true';

class TemplateCategory {
  final String key;
  final String label;
  final int count;
  const TemplateCategory({required this.key, required this.label, required this.count});

  factory TemplateCategory.fromJson(Map<String, dynamic> j) =>
      TemplateCategory(key: '${j['key']}', label: '${j['label']}', count: _int(j['count']));
}

class DesignTemplate {
  final int id;
  final String key;
  final String name;
  final String? description;
  final String category;
  final String categoryLabel;
  final String orientation;
  final int width;
  final int height;
  final String? thumbnailUrl;
  final bool isDynamic;
  final bool isOwn;
  final List<String> tags;

  const DesignTemplate({
    required this.id,
    required this.key,
    required this.name,
    this.description,
    required this.category,
    required this.categoryLabel,
    required this.orientation,
    required this.width,
    required this.height,
    this.thumbnailUrl,
    this.isDynamic = false,
    this.isOwn = false,
    this.tags = const [],
  });

  bool get isPortrait => orientation == 'portrait';

  factory DesignTemplate.fromJson(Map<String, dynamic> j) => DesignTemplate(
        id: _int(j['id']),
        key: '${j['template_key'] ?? j['key'] ?? ''}',
        name: '${j['name'] ?? 'Template'}',
        description: _str(j['description']),
        category: '${j['category'] ?? ''}',
        categoryLabel: '${j['category_label'] ?? ''}',
        orientation: '${j['orientation'] ?? 'landscape'}',
        width: _int(j['width'], 1920),
        height: _int(j['height'], 1080),
        thumbnailUrl: _str(j['thumbnail_url']),
        isDynamic: _bool(j['is_dynamic']),
        isOwn: _bool(j['is_own']),
        tags: (j['tags'] is List) ? (j['tags'] as List).map((e) => '$e').toList() : const [],
      );

  bool matches(String q) {
    if (q.isEmpty) return true;
    final hay = '$name $categoryLabel ${tags.join(' ')} ${description ?? ''}'.toLowerCase();
    return hay.contains(q.toLowerCase());
  }
}

class TemplateLibrary {
  final List<DesignTemplate> templates;
  final List<TemplateCategory> categories;
  const TemplateLibrary({this.templates = const [], this.categories = const []});

  factory TemplateLibrary.fromJson(Map<String, dynamic> j) => TemplateLibrary(
        templates: ((j['templates'] as List?) ?? const []).map((e) => DesignTemplate.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
        categories: ((j['categories'] as List?) ?? const []).map((e) => TemplateCategory.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
      );
}

class DesignScreenRef {
  final int id;
  final String name;
  const DesignScreenRef(this.id, this.name);
}

class DesignSummary {
  final int id;
  final String name;
  final String orientation;
  final int width;
  final int height;
  final bool isPublished;
  final bool hasUnpublishedChanges;
  final int? sourceTemplateId;
  final String? templateThumbnailUrl;
  final List<DesignScreenRef> screens;
  final String updatedAt;

  const DesignSummary({
    required this.id,
    required this.name,
    required this.orientation,
    required this.width,
    required this.height,
    required this.isPublished,
    required this.hasUnpublishedChanges,
    this.sourceTemplateId,
    this.templateThumbnailUrl,
    this.screens = const [],
    this.updatedAt = '',
  });

  bool get isPortrait => orientation == 'portrait';
  bool get needsPublish => !isPublished || hasUnpublishedChanges;

  String get statusLabel => !isPublished ? 'Not published' : (hasUnpublishedChanges ? 'Unpublished changes' : 'Published');

  factory DesignSummary.fromJson(Map<String, dynamic> j) => DesignSummary(
        id: _int(j['id']),
        name: '${j['name'] ?? 'Design'}',
        orientation: '${j['orientation'] ?? 'landscape'}',
        width: _int(j['width'], 1920),
        height: _int(j['height'], 1080),
        isPublished: _bool(j['is_published']),
        hasUnpublishedChanges: _bool(j['has_unpublished_changes']),
        sourceTemplateId: _intOrNull(j['source_template_id']),
        templateThumbnailUrl: _str(j['template_thumbnail_url']),
        screens: ((j['screens'] as List?) ?? const [])
            .map((e) => DesignScreenRef(_int((e as Map)['id']), '${e['name']}'))
            .toList(),
        updatedAt: '${j['updated_at'] ?? ''}',
      );
}

/// Designer numbers for the dashboard (from dashboard.php).
class DesignerStats {
  final int designs;
  final int published;
  final int templates;
  final int ownTemplates;
  final int screensOnline;
  final int screensOffline;
  final int screensTotal;
  final List<ActivityItem> activity;

  const DesignerStats({
    this.designs = 0,
    this.published = 0,
    this.templates = 0,
    this.ownTemplates = 0,
    this.screensOnline = 0,
    this.screensOffline = 0,
    this.screensTotal = 0,
    this.activity = const [],
  });

  factory DesignerStats.fromJson(Map<String, dynamic> j) {
    final d = j['designs'] is Map ? Map<String, dynamic>.from(j['designs']) : const <String, dynamic>{};
    final t = j['templates'] is Map ? Map<String, dynamic>.from(j['templates']) : const <String, dynamic>{};
    final s = j['screens'] is Map ? Map<String, dynamic>.from(j['screens']) : const <String, dynamic>{};
    return DesignerStats(
      designs: _int(d['total']),
      published: _int(d['published']),
      templates: _int(t['total']),
      ownTemplates: _int(t['own']),
      screensOnline: _int(s['online']),
      screensOffline: _int(s['offline']),
      screensTotal: _int(s['total']),
      activity: ((j['activity'] as List?) ?? const []).map((e) => ActivityItem.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
    );
  }
}

class ActivityItem {
  final String label;
  final String? subject;
  final String at;
  const ActivityItem(this.label, this.subject, this.at);
  factory ActivityItem.fromJson(Map<String, dynamic> j) => ActivityItem('${j['label'] ?? ''}', _str(j['subject']), '${j['at'] ?? ''}');
}

/// Result of creating a screen: everything needed to connect a TV.
class CreatedScreen {
  final int id;
  final String? screenCode;
  final String? pairingCode;
  final String? publicUrl;
  final String? pairingUrl;
  const CreatedScreen({required this.id, this.screenCode, this.pairingCode, this.publicUrl, this.pairingUrl});

  factory CreatedScreen.fromJson(Map<String, dynamic> j) {
    final s = j['screen'] is Map ? Map<String, dynamic>.from(j['screen']) : j;
    return CreatedScreen(
      id: _int(j['id'] ?? s['id']),
      screenCode: _str(j['screen_code'] ?? s['screen_code']),
      pairingCode: _str(j['pairing_code'] ?? s['pairing_code']),
      publicUrl: _str(j['public_url'] ?? s['public_url']),
      pairingUrl: _str(j['pairing_url'] ?? s['pairing_url']),
    );
  }
}
