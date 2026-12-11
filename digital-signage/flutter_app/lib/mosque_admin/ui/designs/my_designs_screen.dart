import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/design_models.dart';
import '../../models/screen_models.dart';
import '../../state/screens_provider.dart';
import '../screens/connect_tv_sheet.dart';
import 'design_web_screen.dart';
import 'template_gallery_screen.dart';

/// Saved designs: edit, preview, publish, show on a screen, duplicate,
/// rename, save as template, reset to the template, delete.
class MyDesignsScreen extends StatefulWidget {
  const MyDesignsScreen({super.key});

  @override
  State<MyDesignsScreen> createState() => _MyDesignsScreenState();
}

class _MyDesignsScreenState extends State<MyDesignsScreen> {
  List<DesignSummary>? _designs;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final list = await context.read<DisplayAppServices>().designs.designs();
      if (mounted) setState(() {
        _designs = list;
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  Future<void> _edit(DesignSummary d) async {
    await openDesignEditor(context, d.id);
    _load();
  }

  void _toast(String m, {bool err = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(m), backgroundColor: err ? DisplayColors.danger : null));
  }

  Future<void> _do(Future<void> Function() f, String ok) async {
    try {
      await f();
      _toast(ok);
      _load();
      if (mounted) context.read<ScreensProvider>().loadAll();
    } catch (e) {
      _toast(e.toString(), err: true);
    }
  }

  Future<String?> _ask(String title, String label, String value) {
    final c = TextEditingController(text: value);
    return showDialog<String>(
      context: context,
      builder: (d) => AlertDialog(
        title: Text(title),
        content: TextField(controller: c, autofocus: true, decoration: InputDecoration(labelText: label)),
        actions: [
          TextButton(onPressed: () => Navigator.pop(d), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(d, c.text.trim()), child: const Text('Save')),
        ],
      ),
    );
  }

  Future<bool> _confirm(String title, String text, String ok) async {
    final r = await showDialog<bool>(
      context: context,
      builder: (d) => AlertDialog(
        title: Text(title),
        content: Text(text),
        actions: [
          TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Cancel')),
          FilledButton(style: FilledButton.styleFrom(backgroundColor: DisplayColors.danger), onPressed: () => Navigator.pop(d, true), child: Text(ok)),
        ],
      ),
    );
    return r == true;
  }

  void _actions(DesignSummary d) {
    final svc = context.read<DisplayAppServices>().designs;
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (s) => SafeArea(
        child: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            ListTile(title: Text(d.name, style: const TextStyle(fontWeight: FontWeight.w700)), subtitle: Text(d.statusLabel)),
            const Divider(height: 1),
            _tile(s, Icons.edit_outlined, 'Edit', () => _edit(d)),
            _tile(s, Icons.play_circle_outline, 'Preview', () => openDesignPreview(context, d.id, portrait: d.isPortrait)),
            if (d.needsPublish) _tile(s, Icons.publish_outlined, 'Publish', () => _do(() => svc.publish(d.id), d.screens.isEmpty ? 'Published' : 'Published. Your screens update within a minute.')),
            _tile(s, Icons.connected_tv_outlined, 'Show on a screen', () => showAssignDesignSheet(context, d, onDone: _load)),
            _tile(s, Icons.drive_file_rename_outline, 'Rename', () async {
              final n = await _ask('Rename design', 'Name', d.name);
              if (n != null && n.isNotEmpty) _do(() => svc.rename(d.id, n), 'Renamed');
            }),
            _tile(s, Icons.copy_outlined, 'Duplicate', () => _do(() => svc.duplicate(d.id), 'Copy created')),
            _tile(s, Icons.bookmark_add_outlined, 'Save as my template', () async {
              final n = await _ask('Save as my template', 'Template name', d.name);
              if (n != null && n.isNotEmpty) _do(() => svc.saveAsTemplate(d.id, n), 'Saved to My Templates');
            }),
            if (d.sourceTemplateId != null)
              _tile(s, Icons.restore, 'Reset to original template', () async {
                if (await _confirm('Reset “${d.name}”?', 'Your changes are replaced by the original template. Screens keep the published version until you publish again.', 'Reset')) {
                  _do(() => svc.reset(d.id), 'Reset to the original template');
                }
              }),
            _tile(s, Icons.delete_outline, 'Delete', () async {
              if (await _confirm('Delete “${d.name}”?', 'This cannot be undone.', 'Delete')) _do(() => svc.delete(d.id), 'Design deleted');
            }, danger: true),
          ]),
        ),
      ),
    );
  }

  Widget _tile(BuildContext sheet, IconData icon, String label, VoidCallback onTap, {bool danger = false}) {
    final color = danger ? DisplayColors.danger : null;
    return ListTile(
      leading: Icon(icon, color: color),
      title: Text(label, style: TextStyle(color: color)),
      onTap: () {
        Navigator.pop(sheet);
        onTap();
      },
    );
  }

  Future<void> _newDesign() async {
    final choice = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (s) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          ListTile(leading: const Icon(Icons.dashboard_customize_outlined), title: const Text('From a template'), subtitle: const Text('Recommended'), onTap: () => Navigator.pop(s, 'tpl')),
          ListTile(leading: const Icon(Icons.crop_landscape), title: const Text('Blank landscape (1920 × 1080)'), onTap: () => Navigator.pop(s, 'landscape')),
          ListTile(leading: const Icon(Icons.crop_portrait), title: const Text('Blank portrait (1080 × 1920)'), onTap: () => Navigator.pop(s, 'portrait')),
        ]),
      ),
    );
    if (!mounted || choice == null) return;
    if (choice == 'tpl') {
      await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const TemplateGalleryScreen()));
      _load();
      return;
    }
    try {
      final d = await context.read<DisplayAppServices>().designs.create(orientation: choice);
      if (mounted) await _edit(d);
    } catch (e) {
      _toast(e.toString(), err: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final list = _designs;
    return Scaffold(
      backgroundColor: DisplayColors.background,
      appBar: AppBar(title: const Text('My designs')),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: DisplayColors.primary,
        foregroundColor: Colors.white,
        onPressed: _newDesign,
        icon: const Icon(Icons.add),
        label: const Text('New design'),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: list == null
            ? ListView(children: [
                const SizedBox(height: 120),
                Center(child: _error != null ? Text(_error!, textAlign: TextAlign.center) : const CircularProgressIndicator()),
              ])
            : list.isEmpty
                ? ListView(padding: const EdgeInsets.all(32), children: [
                    const SizedBox(height: 60),
                    const Icon(Icons.palette_outlined, size: 56, color: DisplayColors.primary),
                    const SizedBox(height: 12),
                    const Text('No designs yet', textAlign: TextAlign.center, style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 6),
                    const Text('Start from one of the ready-made templates; it only takes a minute.', textAlign: TextAlign.center, style: TextStyle(color: DisplayColors.textMuted)),
                    const SizedBox(height: 18),
                    Center(
                      child: FilledButton.icon(
                        onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const TemplateGalleryScreen())).then((_) => _load()),
                        icon: const Icon(Icons.dashboard_customize_outlined),
                        label: const Text('Browse templates'),
                      ),
                    ),
                  ])
                : GridView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
                    gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 380, mainAxisSpacing: 14, crossAxisSpacing: 14, childAspectRatio: 1.15),
                    itemCount: list.length,
                    itemBuilder: (c, i) => DesignCard(design: list[i], onTap: () => _edit(list[i]), onMore: () => _actions(list[i])),
                  ),
      ),
    );
  }
}

class DesignCard extends StatelessWidget {
  final DesignSummary design;
  final VoidCallback onTap;
  final VoidCallback onMore;
  const DesignCard({super.key, required this.design, required this.onTap, required this.onMore});

  @override
  Widget build(BuildContext context) {
    final d = design;
    final (Color bg, Color fg) = !d.isPublished
        ? (const Color(0xFFEEF1F2), DisplayColors.textMuted)
        : d.hasUnpublishedChanges
            ? (const Color(0xFFFEF3E2), DisplayColors.warning)
            : (const Color(0xFFE3F5EC), const Color(0xFF12805C));
    return Material(
      color: Colors.white,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: const BorderSide(color: DisplayColors.border)),
      child: InkWell(
        onTap: onTap,
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Expanded(
            child: Stack(fit: StackFit.expand, children: [
              TemplateThumb(url: d.templateThumbnailUrl, portrait: d.isPortrait),
              const Positioned(
                right: 8,
                bottom: 8,
                child: DecoratedBox(
                  decoration: BoxDecoration(color: Colors.white, shape: BoxShape.circle),
                  child: Padding(padding: EdgeInsets.all(6), child: Icon(Icons.edit, size: 16, color: DisplayColors.primary)),
                ),
              ),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 4, 10),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(d.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 4),
                  Row(children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(20)),
                      child: Text(d.statusLabel, style: TextStyle(color: fg, fontSize: 11.5, fontWeight: FontWeight.w600)),
                    ),
                    if (d.screens.isNotEmpty) ...[
                      const SizedBox(width: 6),
                      Flexible(child: Text('On ${d.screens.length} screen${d.screens.length > 1 ? 's' : ''}', overflow: TextOverflow.ellipsis, style: const TextStyle(color: DisplayColors.textMuted, fontSize: 12))),
                    ],
                  ]),
                ]),
              ),
              IconButton(onPressed: onMore, icon: const Icon(Icons.more_vert), tooltip: 'More actions'),
            ]),
          ),
        ]),
      ),
    );
  }
}

/// Choose which screens show a design (or create a new screen for it).
Future<void> showAssignDesignSheet(BuildContext context, DesignSummary d, {VoidCallback? onDone}) async {
  final provider = context.read<ScreensProvider>();
  final svc = context.read<DisplayAppServices>().designs;
  if (provider.screens.isEmpty) await provider.loadAll();
  if (!context.mounted) return;
  await showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (s) => SafeArea(
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.of(s).size.height * 0.7),
        child: ListView(shrinkWrap: true, children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
            child: Text('Show “${d.name}” on…', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          ),
          for (final sc in provider.screens)
            ListTile(
              leading: const Icon(Icons.tv),
              title: Text(sc.name),
              subtitle: Text(sc.designId == d.id ? 'Showing this design' : (sc.designName != null ? 'Showing “${sc.designName}”' : 'Classic layout')),
              trailing: sc.designId == d.id
                  ? const Icon(Icons.check_circle, color: DisplayColors.primary)
                  : FilledButton(
                      onPressed: () async {
                        final nav = Navigator.of(s);
                        final messenger = ScaffoldMessenger.of(context);
                        try {
                          await svc.assign(sc.id, d.id);
                          nav.pop();
                          messenger.showSnackBar(SnackBar(content: Text('“${d.name}” is now on “${sc.name}”')));
                          provider.loadAll();
                          onDone?.call();
                        } catch (e) {
                          messenger.showSnackBar(SnackBar(content: Text(e.toString()), backgroundColor: DisplayColors.danger));
                        }
                      },
                      child: const Text('Show here'),
                    ),
            ),
          ListTile(
            leading: const Icon(Icons.add, color: DisplayColors.primary),
            title: const Text('Create a new screen for it', style: TextStyle(color: DisplayColors.primary, fontWeight: FontWeight.w600)),
            onTap: () {
              Navigator.pop(s);
              showCreateScreenSheet(context, design: d).then((_) => onDone?.call());
            },
          ),
        ]),
      ),
    ),
  );
}

/// Create a screen: name, orientation, resolution and the design to show.
/// Afterwards the "Connect a TV" sheet shows its QR code, pairing code and URL.
Future<void> showCreateScreenSheet(BuildContext context, {DesignSummary? design}) async {
  final svc = context.read<DisplayAppServices>().designs;
  List<DesignSummary> designs = const [];
  try {
    designs = await svc.designs();
  } catch (_) {}
  if (!context.mounted) return;
  final created = await showModalBottomSheet<CreatedScreen>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _CreateScreenSheet(designs: designs, initial: design),
  );
  if (created == null || !context.mounted) return;
  final provider = context.read<ScreensProvider>();
  await provider.loadAll();
  if (!context.mounted) return;
  final match = provider.screens.where((s) => s.id == created.id);
  final screen = match.isNotEmpty
      ? match.first
      : ScreenSummary(
          id: created.id,
          name: 'New screen',
          status: 'published',
          createdAt: '',
          updatedAt: '',
          connection: ScreenConnection(screenCode: created.screenCode, pairingCode: created.pairingCode, publicUrl: created.publicUrl, pairingUrl: created.pairingUrl),
        );
  await showConnectTvSheet(context, screen);
}

class _CreateScreenSheet extends StatefulWidget {
  final List<DesignSummary> designs;
  final DesignSummary? initial;
  const _CreateScreenSheet({required this.designs, this.initial});

  @override
  State<_CreateScreenSheet> createState() => _CreateScreenSheetState();
}

class _CreateScreenSheetState extends State<_CreateScreenSheet> {
  final _name = TextEditingController();
  late String _orient = widget.initial?.orientation ?? 'landscape';
  String _res = '1920x1080';
  late int? _designId = widget.initial?.id;
  bool _busy = false;
  String? _err;

  static const _resolutions = {
    'landscape': [['1920x1080', 'Full HD 1920 × 1080'], ['3840x2160', '4K 3840 × 2160'], ['1280x720', 'HD 1280 × 720']],
    'portrait': [['1080x1920', 'Full HD 1080 × 1920'], ['2160x3840', '4K 2160 × 3840'], ['720x1280', 'HD 720 × 1280']],
  };

  @override
  void initState() {
    super.initState();
    _res = _resolutions[_orient]!.first[0];
  }

  Future<void> _create() async {
    final name = _name.text.trim();
    if (name.isEmpty) {
      setState(() => _err = 'Give the screen a name, e.g. “Main hall TV”.');
      return;
    }
    setState(() {
      _busy = true;
      _err = null;
    });
    final wh = _res.split('x').map(int.parse).toList();
    try {
      final r = await context.read<DisplayAppServices>().designs.createScreen(name: name, designId: _designId, orientation: _orient, width: wh[0], height: wh[1]);
      if (mounted) Navigator.pop(context, r);
    } catch (e) {
      if (mounted) setState(() {
        _busy = false;
        _err = e.toString();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final matching = widget.designs.where((d) => d.orientation == _orient).toList();
    if (_designId != null && !matching.any((d) => d.id == _designId)) _designId = null;
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: SingleChildScrollView(
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
          const Text('Create a screen', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          const Text('You get a unique screen code, a QR code and a web address for your TV.', style: TextStyle(color: DisplayColors.textMuted)),
          const SizedBox(height: 18),
          TextField(controller: _name, autofocus: true, decoration: const InputDecoration(labelText: 'Screen name', hintText: 'e.g. Main hall TV', border: OutlineInputBorder())),
          const SizedBox(height: 16),
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'landscape', label: Text('Landscape'), icon: Icon(Icons.crop_landscape)),
              ButtonSegment(value: 'portrait', label: Text('Portrait'), icon: Icon(Icons.crop_portrait)),
            ],
            selected: {_orient},
            onSelectionChanged: (s) => setState(() {
              _orient = s.first;
              _res = _resolutions[_orient]!.first[0];
            }),
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            initialValue: _res,
            decoration: const InputDecoration(labelText: 'Resolution', border: OutlineInputBorder()),
            items: [for (final r in _resolutions[_orient]!) DropdownMenuItem(value: r[0], child: Text(r[1]))],
            onChanged: (v) => setState(() => _res = v ?? _res),
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<int?>(
            initialValue: _designId,
            decoration: const InputDecoration(labelText: 'Design to show', border: OutlineInputBorder()),
            items: [
              const DropdownMenuItem<int?>(value: null, child: Text('Choose later')),
              for (final d in matching) DropdownMenuItem<int?>(value: d.id, child: Text(d.name, overflow: TextOverflow.ellipsis)),
            ],
            onChanged: (v) => setState(() => _designId = v),
          ),
          if (_err != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_err!, style: const TextStyle(color: DisplayColors.danger))),
          const SizedBox(height: 20),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: DisplayColors.primary, padding: const EdgeInsets.symmetric(vertical: 16)),
            onPressed: _busy ? null : _create,
            child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : const Text('Create screen'),
          ),
        ]),
      ),
    );
  }
}

/// Pick which saved design a screen shows.
Future<void> showPickDesignForScreen(BuildContext context, ScreenSummary screen) async {
  final svc = context.read<DisplayAppServices>().designs;
  final provider = context.read<ScreensProvider>();
  List<DesignSummary> designs;
  try {
    designs = await svc.designs();
  } catch (e) {
    if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    return;
  }
  if (!context.mounted) return;
  await showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (s) => SafeArea(
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.of(s).size.height * 0.75),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 12),
            child: Text('What should “${screen.name}” show?', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          ),
          if (designs.isEmpty)
            Padding(
              padding: const EdgeInsets.all(20),
              child: FilledButton.icon(
                onPressed: () {
                  Navigator.pop(s);
                  Navigator.of(context).push(MaterialPageRoute(builder: (_) => const TemplateGalleryScreen()));
                },
                icon: const Icon(Icons.dashboard_customize_outlined),
                label: const Text('Create a design from a template'),
              ),
            )
          else
            Flexible(
              child: GridView.builder(
                shrinkWrap: true,
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 260, mainAxisSpacing: 12, crossAxisSpacing: 12, childAspectRatio: 1.2),
                itemCount: designs.length,
                itemBuilder: (c, i) {
                  final d = designs[i];
                  final on = screen.designId == d.id;
                  return Material(
                    color: Colors.white,
                    clipBehavior: Clip.antiAlias,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(14),
                      side: BorderSide(color: on ? DisplayColors.primary : DisplayColors.border, width: on ? 2 : 1),
                    ),
                    child: InkWell(
                      onTap: () async {
                        final nav = Navigator.of(s);
                        final messenger = ScaffoldMessenger.of(context);
                        try {
                          await svc.assign(screen.id, d.id);
                          nav.pop();
                          messenger.showSnackBar(SnackBar(content: Text('“${screen.name}” now shows “${d.name}”')));
                          provider.loadAll();
                        } catch (e) {
                          messenger.showSnackBar(SnackBar(content: Text(e.toString()), backgroundColor: DisplayColors.danger));
                        }
                      },
                      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                        Expanded(child: TemplateThumb(url: d.templateThumbnailUrl, portrait: d.isPortrait)),
                        Padding(
                          padding: const EdgeInsets.all(10),
                          child: Row(children: [
                            Expanded(child: Text(d.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600))),
                            if (on) const Icon(Icons.check_circle, color: DisplayColors.primary, size: 20),
                          ]),
                        ),
                      ]),
                    ),
                  );
                },
              ),
            ),
        ]),
      ),
    ),
  );
}
