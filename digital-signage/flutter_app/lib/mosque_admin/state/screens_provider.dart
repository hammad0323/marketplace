import 'package:flutter/foundation.dart';
import '../core/app_services.dart';
import '../models/screen_models.dart';
import '../models/venue_models.dart';

class ScreensProvider extends ChangeNotifier {
  final DisplayAppServices services;
  ScreensProvider(this.services);

  bool isLoading = false;
  String? error;
  List<ScreenSummary> screens = [];
  DashboardStats? stats;

  Future<void> loadAll() async {
    isLoading = true;
    error = null;
    notifyListeners();
    try {
      final results = await Future.wait([services.screens.list(), services.screens.dashboard()]);
      screens = results[0] as List<ScreenSummary>;
      stats = results[1] as DashboardStats;
    } catch (e) {
      error = e.toString();
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }

  Future<bool> deleteScreen(int id) async {
    try {
      await services.screens.delete(id);
      screens.removeWhere((s) => s.id == id);
      notifyListeners();
      await loadAll();
      return true;
    } catch (e) {
      error = e.toString();
      notifyListeners();
      return false;
    }
  }

  Future<bool> duplicateScreen(int id) async {
    try {
      await services.screens.duplicate(id);
      await loadAll();
      return true;
    } catch (e) {
      error = e.toString();
      notifyListeners();
      return false;
    }
  }

  Future<bool> toggleActive(ScreenSummary screen) async {
    final newStatus = screen.status == 'published' ? 'draft' : 'published';
    try {
      await services.screens.setStatus(screen.id, newStatus);
      await loadAll();
      return true;
    } catch (e) {
      error = e.toString();
      notifyListeners();
      return false;
    }
  }

  Future<bool> publish(int id) async {
    try {
      await services.screens.publish(id);
      await loadAll();
      return true;
    } catch (e) {
      error = e.toString();
      notifyListeners();
      return false;
    }
  }

  Future<bool> renameScreen(int id, String name) async {
    try {
      await services.screens.update(id, name: name);
      await loadAll();
      return true;
    } catch (e) {
      error = e.toString();
      notifyListeners();
      return false;
    }
  }
}
