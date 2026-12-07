import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/catalog_models.dart';
import 'package:hashir_app/ui/common/loading_view.dart';
import 'package:hashir_app/ui/common/empty_state.dart';
import '../editor/screen_editor_screen.dart';
import '../../state/screens_provider.dart';
import 'custom_grid_builder_screen.dart';
import 'grid_preview.dart';

/// Lists every grid this venue can build a screen from: the system grids
/// admin has published (admin-display-grid-form.php) plus any custom grid
/// this venue built itself. This was the missing piece behind "the grid
/// admin designed isn't showing" — grids.php always supported this, but no
/// screen in the app ever called it; the only paths were the 6 fixed
/// templates or building a brand new custom grid from scratch.
class GridPickerScreen extends StatefulWidget {
  const GridPickerScreen({super.key});

  @override
  State<GridPickerScreen> createState() => _GridPickerScreenState();
}

class _GridPickerScreenState extends State<GridPickerScreen> {
  late Future<List<GridSummary>> _future;

  @override
  void initState() {
    super.initState();
    _future = context.read<DisplayAppServices>().catalog.grids();
  }

  Future<void> _createFromGrid(GridSummary grid) async {
    final controller = TextEditingController(text: grid.name);
    final name = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Name your screen'),
        content: TextField(controller: controller, autofocus: true, decoration: const InputDecoration(labelText: 'Screen name')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, controller.text.trim()), child: const Text('Create')),
        ],
      ),
    );
    if (name == null || name.isEmpty || !mounted) return;

    showDialog(context: context, barrierDismissible: false, builder: (_) => const Dialog(child: Padding(padding: EdgeInsets.all(24), child: LoadingView(message: 'Creating screen…'))));
    try {
      final services = context.read<DisplayAppServices>();
      final id = await services.screens.create(name: name, gridId: grid.id);
      if (!mounted) return;
      Navigator.pop(context);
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
      appBar: AppBar(
        title: const Text('Choose a Grid'),
        actions: [
          TextButton.icon(
            onPressed: () => Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => const CustomGridBuilderScreen())),
            icon: const Icon(Icons.add),
            label: const Text('Build custom'),
          ),
        ],
      ),
      body: RefreshIndicator(
        // Pull to refresh — a grid an admin just deleted/deactivated on the
        // website is only ever as fresh as the last fetch, so give an
        // explicit way to re-fetch without navigating away and back.
        onRefresh: () async => setState(() => _future = context.read<DisplayAppServices>().catalog.grids()),
        child: FutureBuilder<List<GridSummary>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) return const LoadingView();
          if (snapshot.hasError) {
            return ErrorRetryView(message: snapshot.error.toString(), onRetry: () => setState(() => _future = context.read<DisplayAppServices>().catalog.grids()));
          }
          final grids = snapshot.data ?? [];
          if (grids.isEmpty) {
            return EmptyState(
              icon: Icons.grid_view_outlined,
              title: 'No grids available yet',
              subtitle: 'Ask The Hashir admin to publish a grid, or build your own from scratch.',
              action: ElevatedButton.icon(
                onPressed: () => Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => const CustomGridBuilderScreen())),
                icon: const Icon(Icons.add),
                label: const Text('Build a custom grid'),
              ),
            );
          }

          return GridView.builder(
            padding: const EdgeInsets.all(16),
            gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 280, mainAxisSpacing: 16, crossAxisSpacing: 16, childAspectRatio: 1.15),
            itemCount: grids.length,
            itemBuilder: (context, index) {
              final grid = grids[index];
              return Card(
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: () => _createFromGrid(grid),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Expanded(
                        child: Container(
                          color: DisplayColors.canvasDark,
                          padding: const EdgeInsets.all(6),
                          child: GridPreview(config: grid.gridConfig),
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.all(12),
                        child: Row(
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(grid.name, style: const TextStyle(fontWeight: FontWeight.w700), maxLines: 1, overflow: TextOverflow.ellipsis),
                                  Text('${grid.gridConfig.areas.length} area${grid.gridConfig.areas.length == 1 ? '' : 's'}', style: const TextStyle(color: DisplayColors.textMuted, fontSize: 12)),
                                ],
                              ),
                            ),
                            if (grid.isCustom) const Icon(Icons.person_outline, size: 16, color: DisplayColors.textMuted),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              );
            },
          );
        },
        ),
      ),
    );
  }
}
