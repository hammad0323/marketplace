import 'package:flutter/foundation.dart';
import '../core/app_services.dart';
import 'package:hashir_app/core/local_cache.dart';
import '../core/constants.dart';
import '../models/venue_models.dart';

enum MosqueAuthStatus { unknown, authenticated, unauthenticated }

class MosqueAuthProvider extends ChangeNotifier {
  final DisplayAppServices services;
  MosqueAuthProvider(this.services);

  MosqueAuthStatus status = MosqueAuthStatus.unknown;
  VenueSession? venue;
  String? error;
  bool isLoading = false;

  Future<void> restore() async {
    final restored = await services.auth.restoreSession();
    if (!restored) {
      status = MosqueAuthStatus.unauthenticated;
      notifyListeners();
      return;
    }
    final title = await LocalCache.instance.getString(DisplayStorageKeys.venueTitle);
    final idStr = await LocalCache.instance.getString(DisplayStorageKeys.venueId);
    final logo = await LocalCache.instance.getString(DisplayStorageKeys.venueLogo);
    if (title != null && idStr != null) {
      venue = VenueSession(venueId: int.parse(idStr), venueTitle: title, profileImage: logo);
      status = MosqueAuthStatus.authenticated;
    } else {
      status = MosqueAuthStatus.unauthenticated;
    }
    notifyListeners();
  }

  Future<bool> login(String username, String password) async {
    isLoading = true;
    error = null;
    notifyListeners();
    try {
      venue = await services.auth.login(username: username, password: password, deviceLabel: defaultTargetPlatform.name);
      status = MosqueAuthStatus.authenticated;
      return true;
    } catch (e) {
      error = e.toString();
      return false;
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }

  Future<void> logout() async {
    await services.auth.logout();
    venue = null;
    status = MosqueAuthStatus.unauthenticated;
    notifyListeners();
  }

  /// Called by any screen that catches a 401 mid-session (expired token).
  void forceLogout() {
    venue = null;
    status = MosqueAuthStatus.unauthenticated;
    notifyListeners();
  }
}
