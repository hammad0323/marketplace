import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/constants.dart';
import '../../core/theme/app_theme.dart';
import '../../models/catalog_models.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import 'package:hashir_app/ui/common/empty_state.dart';
import '../grids/custom_grid_builder_screen.dart';
import '../grids/grid_picker_screen.dart';
import '../editor/screen_editor_screen.dart';
import '../../state/screens_provider.dart';

/// Step 1 of "Create New Screen" (spec §9): pick one of the pre-built
/// templates, or drop down to "Create Custom Grid" (spec §10) for a
/// from-scratch layout. Neither path is hard-coded — templates/grids both
/// come from the API (spec §12 "Do NOT hard-code the six default templates").
class TemplatePickerScreen extends StatefulWidget {
  const TemplatePickerScreen({super.key});

  @override
  State<TemplatePickerScreen> createState() => _TemplatePickerScreenState();
}

class _TemplatePickerScreenState extends State<TemplatePickerScreen> {
  late Future<List<TemplateSummary>> _future;

  @override
  void initState() {
    super.initState();
    _future = context.read<DisplayAppServices>().catalog.templates();
  }

  Future<String?> _askScreenName(String suggested) {
    final controller = TextEditingController(text: suggested);
    return showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Name your screen'),
        content: TextField(controller: controller, autofocus: true, decoration: const InputDecoration(labelText: 'Screen name')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, controller.text.trim()), child: const Text('Continue')),
        ],
      ),
    );
  }

  Future<void> _createFromTemplate(TemplateSummary template) async {
    final name = await _askScreenName(template.name);
    if (name == null || name.isEmpty || !mounted) return;

    showDialog(context: context, barrierDismissible: false, builder: (_) => const Dialog(child: Padding(padding: EdgeInsets.all(24), child: LoadingView(message: 'Creating screen…'))));
    try {
      final services = context.read<DisplayAppServices>();
      final id = await services.screens.create(name: name, templateId: template.id);
      if (!mounted) return;
      Navigator.pop(context); // close loading dialog
      context.read<ScreensProvider>().loadAll();
      Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => ScreenEditorScreen(screenId: id)));
    } catch (e) {
      if (!mounted) return;
      Navigator.pop(context);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Create New Screen')),
      body: FutureBuilder<List<TemplateSummary>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) return const LoadingView();
          if (snapshot.hasError) return ErrorRetryView(message: snapshot.error.toString(), onRetry: () => setState(() => _future = context.read<DisplayAppServices>().catalog.templates()));
          final templates = snapshot.data ?? [];

          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              const Text('Choose a template', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
              const SizedBox(height: 4),
              const Text('Fully laid-out and ready to customize.', style: TextStyle(color: DisplayColors.textMuted)),
              const SizedBox(height: 16),
              GridView.builder(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 280, mainAxisSpacing: 16, crossAxisSpacing: 16, childAspectRatio: 1.1),
                itemCount: templates.length,
                itemBuilder: (context, index) {
                  final t = templates[index];
                  return Card(
                    clipBehavior: Clip.antiAlias,
                    child: InkWell(
                      onTap: () => _createFromTemplate(t),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Expanded(
                            child: Container(
                              color: DisplayColors.canvasDark,
                              child: t.thumbnail != null && t.thumbnail!.isNotEmpty
                                  ? Image.network(DisplayAppConfig.resolveMediaUrl(t.thumbnail), fit: BoxFit.cover, errorBuilder: (_, __, ___) => const Icon(Icons.dashboard_customize, color: Colors.white30, size: 40))
                                  : const Icon(Icons.dashboard_customize, color: Colors.white30, size: 40),
                            ),
                          ),
                          Padding(
                            padding: const EdgeInsets.all(12),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(t.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                                if (t.description != null)
                                  Text(t.description!, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                },
              ),
              const SizedBox(height: 24),
              const Divider(),
              const SizedBox(height: 8),
              // A Card (not ListTile's own tileColor+shape) is the widget
              // Flutter's own docs point to for a colored, rounded tile —
              // tileColor+shape together on a bare ListTile trip a debug-mode
              // warning ("background color or ink splashes may be invisible")
              // about the ink well not being guaranteed to paint/clip correctly.
              Card(
                margin: EdgeInsets.zero,
                color: DisplayColors.surface,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12), side: const BorderSide(color: DisplayColors.border)),
                clipBehavior: Clip.antiAlias,
                child: ListTile(
                  leading: const Icon(Icons.grid_view_rounded, color: DisplayColors.primary),
                  title: const Text('Choose a grid', style: TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: const Text('Pick from grids The Hashir admin has published, or one you built before.'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const GridPickerScreen())),
                ),
              ),
              const SizedBox(height: 12),
              Card(
                margin: EdgeInsets.zero,
                color: DisplayColors.surface,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12), side: const BorderSide(color: DisplayColors.border)),
                clipBehavior: Clip.antiAlias,
                child: ListTile(
                  leading: const Icon(Icons.dashboard_customize_outlined, color: DisplayColors.primary),
                  title: const Text('Build a custom grid', style: TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: const Text('Split rows and columns yourself, from a blank canvas.'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CustomGridBuilderScreen())),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}
