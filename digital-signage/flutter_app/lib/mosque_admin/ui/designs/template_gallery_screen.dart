import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/design_models.dart';
import 'design_web_screen.dart';

/// Template gallery: the first thing Display Management shows. Pick a
/// ready-made design, preview it with your own mosque data, then customise.
class TemplateGalleryScreen extends StatefulWidget {
  final String? initialCategory;
  const TemplateGalleryScreen({super.key, this.initialCategory});

  @override
  State<TemplateGalleryScreen> createState() => _TemplateGalleryScreenState();
}

class _TemplateGalleryScreenState extends State<TemplateGalleryScreen> {
  TemplateLibrary? _lib;
  String? _error;
  late String _cat = widget.initialCategory ?? 'all';
  String _orient = 'all';
  String _q = '';

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final lib = await context.read<DisplayAppServices>().designs.templates();
      if (mounted) setState(() => _lib = lib);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  List<DesignTemplate> get _visible => (_lib?.templates ?? const [])
      .where((t) => (_cat == 'all' || t.category == _cat) && (_orient == 'all' || t.orientation == _orient) && t.matches(_q))
      .toList();

  @override
  Widget build(BuildContext context) {
    final lib = _lib;
    return Scaffold(
      backgroundColor: DisplayColors.background,
      appBar: AppBar(title: const Text('Templates')),
      body: lib == null
          ? Center(
              child: _error != null
                  ? Column(mainAxisSize: MainAxisSize.min, children: [
                      Text(_error!, textAlign: TextAlign.center),
                      const SizedBox(height: 12),
                      FilledButton(onPressed: _load, child: const Text('Try again')),
                    ])
                  : const CircularProgressIndicator(),
            )
          : RefreshIndicator(
              onRefresh: _load,
              child: CustomScrollView(
                slivers: [
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
                      child: TextField(
                        decoration: InputDecoration(
                          hintText: 'Search templates',
                          prefixIcon: const Icon(Icons.search),
                          filled: true,
                          fillColor: Colors.white,
                          isDense: true,
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: DisplayColors.border)),
                          enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: DisplayColors.border)),
                        ),
                        onChanged: (v) => setState(() => _q = v.trim()),
                      ),
                    ),
                  ),
                  SliverToBoxAdapter(
                    child: SizedBox(
                      height: 52,
                      child: ListView(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                        children: [
                          _chip('all', 'All', lib.templates.length),
                          for (final c in lib.categories) _chip(c.key, c.label, c.count),
                        ],
                      ),
                    ),
                  ),
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                      child: SegmentedButton<String>(
                        segments: const [
                          ButtonSegment(value: 'all', label: Text('All')),
                          ButtonSegment(value: 'landscape', label: Text('Landscape'), icon: Icon(Icons.crop_landscape, size: 18)),
                          ButtonSegment(value: 'portrait', label: Text('Portrait'), icon: Icon(Icons.crop_portrait, size: 18)),
                        ],
                        selected: {_orient},
                        showSelectedIcon: false,
                        onSelectionChanged: (s) => setState(() => _orient = s.first),
                      ),
                    ),
                  ),
                  if (_visible.isEmpty)
                    const SliverFillRemaining(hasScrollBody: false, child: Center(child: Text('No templates found.')))
                  else
                    SliverPadding(
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                      sliver: SliverGrid(
                        gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 360, mainAxisSpacing: 14, crossAxisSpacing: 14, childAspectRatio: 1.25),
                        delegate: SliverChildBuilderDelegate((c, i) => TemplateCard(template: _visible[i], onTap: () => showTemplatePreview(context, _visible[i])), childCount: _visible.length),
                      ),
                    ),
                ],
              ),
            ),
    );
  }

  Widget _chip(String key, String label, int count) {
    final on = _cat == key;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4),
      child: ChoiceChip(
        label: Text('$label  $count'),
        selected: on,
        onSelected: (_) => setState(() => _cat = key),
        selectedColor: DisplayColors.primary,
        labelStyle: TextStyle(color: on ? Colors.white : DisplayColors.textPrimary, fontWeight: FontWeight.w600, fontSize: 13),
        showCheckmark: false,
        side: const BorderSide(color: DisplayColors.border),
        backgroundColor: Colors.white,
      ),
    );
  }
}

/// Picture of a template (pre-rendered by the server). Portrait designs are
/// shown whole on a soft background so every card has the same height.
class TemplateThumb extends StatelessWidget {
  final String? url;
  final bool portrait;
  const TemplateThumb({super.key, this.url, this.portrait = false});

  @override
  Widget build(BuildContext context) {
    final placeholder = Container(
      color: const Color(0xFF0B2E2D),
      child: const Center(child: Icon(Icons.dashboard_customize_outlined, color: Colors.white38, size: 36)),
    );
    if (url == null || url!.isEmpty) return placeholder;
    return Container(
      color: portrait ? const Color(0xFFE9EEEF) : const Color(0xFF0B2E2D),
      child: CachedNetworkImage(
        imageUrl: url!,
        fit: portrait ? BoxFit.contain : BoxFit.cover,
        fadeInDuration: const Duration(milliseconds: 150),
        errorWidget: (_, __, ___) => placeholder,
        placeholder: (_, __) => placeholder,
      ),
    );
  }
}

class TemplateCard extends StatelessWidget {
  final DesignTemplate template;
  final VoidCallback onTap;
  const TemplateCard({super.key, required this.template, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      clipBehavior: Clip.antiAlias,
      elevation: 0,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: const BorderSide(color: DisplayColors.border)),
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(child: TemplateThumb(url: template.thumbnailUrl, portrait: template.isPortrait)),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(template.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                  const SizedBox(height: 2),
                  Text(
                    '${template.categoryLabel}${template.isDynamic ? ' · Live data' : ''}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(color: DisplayColors.textMuted, fontSize: 12),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Bottom sheet: big preview, details and "Use this template".
Future<void> showTemplatePreview(BuildContext context, DesignTemplate t) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    backgroundColor: Colors.white,
    builder: (sheet) => SafeArea(
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(14),
              child: AspectRatio(
                aspectRatio: t.isPortrait ? 4 / 3 : 16 / 9,
                child: TemplateThumb(url: t.thumbnailUrl, portrait: t.isPortrait),
              ),
            ),
            const SizedBox(height: 16),
            Text(t.categoryLabel.toUpperCase(), style: const TextStyle(color: DisplayColors.primary, fontWeight: FontWeight.w700, fontSize: 11.5, letterSpacing: 1)),
            const SizedBox(height: 4),
            Text(t.name, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
            if ((t.description ?? '').isNotEmpty) ...[
              const SizedBox(height: 6),
              Text(t.description!, style: const TextStyle(color: DisplayColors.textMuted)),
            ],
            const SizedBox(height: 12),
            Wrap(spacing: 8, runSpacing: 8, children: [
              Chip(avatar: Icon(t.isPortrait ? Icons.stay_current_portrait : Icons.tv, size: 18), label: Text(t.isPortrait ? 'Portrait' : 'Landscape')),
              Chip(label: Text('${t.width} × ${t.height}')),
              if (t.isDynamic) const Chip(avatar: Icon(Icons.storage_rounded, size: 18), label: Text('Uses your mosque data')),
            ]),
            if (t.isDynamic)
              const Padding(
                padding: EdgeInsets.only(top: 8),
                child: Text(
                  'Prayer times, Jumu\'ah times, events and your mosque name fill in automatically from The Hashir and stay up to date on the TV.',
                  style: TextStyle(color: DisplayColors.textMuted, fontSize: 13),
                ),
              ),
            const SizedBox(height: 20),
            FilledButton.icon(
              style: FilledButton.styleFrom(backgroundColor: DisplayColors.primary, padding: const EdgeInsets.symmetric(vertical: 16)),
              icon: const Icon(Icons.edit_outlined),
              label: const Text('Use this template'),
              onPressed: () async {
                final nav = Navigator.of(sheet);
                final messenger = ScaffoldMessenger.of(context);
                try {
                  final d = await sheet.read<DisplayAppServices>().designs.create(templateId: t.id);
                  nav.pop();
                  if (context.mounted) await openDesignEditor(context, d.id);
                } catch (e) {
                  messenger.showSnackBar(SnackBar(content: Text(e.toString()), backgroundColor: DisplayColors.danger));
                }
              },
            ),
            if (t.isOwn) ...[
              const SizedBox(height: 8),
              TextButton.icon(
                style: TextButton.styleFrom(foregroundColor: DisplayColors.danger),
                icon: const Icon(Icons.delete_outline),
                label: const Text('Delete this template'),
                onPressed: () async {
                  final nav = Navigator.of(sheet);
                  try {
                    await sheet.read<DisplayAppServices>().designs.deleteTemplate(t.id);
                    nav.pop();
                  } catch (e) {
                    if (sheet.mounted) ScaffoldMessenger.of(sheet).showSnackBar(SnackBar(content: Text(e.toString())));
                  }
                },
              ),
            ],
          ],
        ),
      ),
    ),
  );
}
