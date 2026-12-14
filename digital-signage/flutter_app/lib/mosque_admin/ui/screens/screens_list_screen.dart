import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../models/screen_models.dart';
import '../../state/screens_provider.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import 'package:hashir_app/ui/common/empty_state.dart';
import '../editor/screen_editor_screen.dart';
import '../display/display_mode_screen.dart';
import 'screen_card.dart';
import 'connect_tv_sheet.dart';
import 'scan_tv_screen.dart';
import '../designs/design_web_screen.dart';
import '../designs/my_designs_screen.dart';

class ScreensListScreen extends StatefulWidget {
  const ScreensListScreen({super.key});

  @override
  State<ScreensListScreen> createState() => _ScreensListScreenState();
}

class _ScreensListScreenState extends State<ScreensListScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final provider = context.read<ScreensProvider>();
      if (provider.screens.isEmpty) provider.loadAll();
    });
  }

  /// Every screen-list action (delete/duplicate/rename/activate) used to
  /// silently do nothing on failure — the provider set an `error` string but
  /// no widget ever displayed it outside the initial-load state, so a failed
  /// delete looked exactly like a successful one that "didn't work". Every
  /// action below now runs through this so a failure is always visible.
  Future<void> _run(Future<bool> Function() action, {String? successMessage}) async {
    final ok = await action();
    if (!mounted) return;
    if (ok) {
      if (successMessage != null) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(successMessage)));
      }
    } else {
      final message = context.read<ScreensProvider>().error ?? 'Something went wrong. Please try again.';
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message), backgroundColor: Colors.red));
    }
  }

  Future<void> _rename(ScreenSummary screen) async {
    final controller = TextEditingController(text: screen.name);
    final newName = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Rename screen'),
        content: TextField(controller: controller, autofocus: true, decoration: const InputDecoration(labelText: 'Screen name')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, controller.text.trim()), child: const Text('Save')),
        ],
      ),
    );
    if (newName != null && newName.isNotEmpty && mounted) {
      await _run(() => context.read<ScreensProvider>().renameScreen(screen.id, newName));
    }
  }

  Future<void> _confirmDelete(ScreenSummary screen) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Delete screen?'),
        content: Text('This will remove "${screen.name}" from your signage. This cannot be undone from the app.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Colors.red),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed == true && mounted) {
      await _run(() => context.read<ScreensProvider>().deleteScreen(screen.id), successMessage: '"${screen.name}" deleted.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<ScreensProvider>();

    return Scaffold(
      appBar: AppBar(title: const Text('Screens'), actions: [
        TextButton.icon(
          onPressed: () async {
            await openSignageWeb(context, 'playlists');
            if (context.mounted) context.read<ScreensProvider>().loadAll();
          },
          icon: const Icon(Icons.playlist_play),
          label: const Text('Playlists'),
        ),
      ]),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => showCreateScreenSheet(context),
        icon: const Icon(Icons.add),
        label: const Text('New Screen'),
      ),
      body: RefreshIndicator(
        onRefresh: () => provider.loadAll(),
        child: provider.isLoading && provider.screens.isEmpty
            ? const LoadingView()
            : provider.screens.isEmpty
                ? EmptyState(
                    icon: Icons.tv_off_outlined,
                    title: 'No screens yet',
                    subtitle: 'Create your first digital signage screen for this mosque.',
                    action: ElevatedButton.icon(
                      onPressed: () => showCreateScreenSheet(context),
                      icon: const Icon(Icons.add),
                      label: const Text('Create New Screen'),
                    ),
                  )
                : GridView.builder(
                    padding: const EdgeInsets.all(16),
                    gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 320, mainAxisSpacing: 16, crossAxisSpacing: 16, childAspectRatio: 0.85),
                    itemCount: provider.screens.length,
                    itemBuilder: (context, index) {
                      final screen = provider.screens[index];
                      return ScreenCard(
                        screen: screen,
                        onEdit: () => screen.usesDesign
                            ? openDesignEditor(context, screen.designId!).then((_) => provider.loadAll())
                            : Navigator.of(context).push(MaterialPageRoute(builder: (_) => ScreenEditorScreen(screenId: screen.id))),
                        onPreview: () => screen.usesDesign
                            ? openDesignPreview(context, screen.designId!, portrait: screen.designOrientation == 'portrait')
                            : Navigator.of(context).push(MaterialPageRoute(builder: (_) => DisplayModeScreen(screenId: screen.id))),
                        onChooseDesign: () => showPickDesignForScreen(context, screen),
                        onDuplicate: () => _run(() => context.read<ScreensProvider>().duplicateScreen(screen.id), successMessage: 'Screen duplicated.'),
                        onDelete: () => _confirmDelete(screen),
                        onRename: () => _rename(screen),
                        onToggleActive: () => _run(() => context.read<ScreensProvider>().toggleActive(screen)),
                        onConnect: () => showConnectTvSheet(context, screen),
                        onScanTv: () => scanTvForScreen(context, screen).then((ok) { if (ok) provider.loadAll(); }),
                        onPublish: () => _run(() => context.read<ScreensProvider>().publish(screen.id), successMessage: 'Published to TVs.'),
                      );
                    },
                  ),
      ),
    );
  }
}
