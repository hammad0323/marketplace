import 'dart:convert';
import 'package:flutter/foundation.dart';
import '../core/app_services.dart';
import '../core/constants.dart';
import '../core/local_cache.dart';
import '../models/user.dart';

class AuthProvider extends ChangeNotifier {
  final AppServices services;
  AuthProvider(this.services);

  AppUser? user;
  bool isLoading = true; // true while restoring a saved session on app start
  bool isSubmitting = false;
  String? error;

  bool get isLoggedIn => user != null;

  /// Called once at app start — restores a saved token so the user isn't
  /// bounced back to the login screen every time they reopen the app.
  Future<void> restoreSession() async {
    final token = await LocalCache.instance.getString(StorageKeys.authToken);
    if (token == null) {
      isLoading = false;
      notifyListeners();
      return;
    }
    services.api.setToken(token);
    try {
      user = await services.auth.me();
      services.push.registerForPush();
    } catch (_) {
      // Expired/invalid token — quietly fall back to logged-out rather than
      // surfacing an error on the splash screen for something the user
      // didn't do anything wrong to cause.
      services.api.setToken(null);
      await LocalCache.instance.remove(StorageKeys.authToken);
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }

  Future<bool> login(String usernameOrEmail, String password) async {
    isSubmitting = true;
    error = null;
    notifyListeners();
    try {
      final result = await services.auth.login(usernameOrEmail: usernameOrEmail, password: password);
      await _persistSession(result.token, result.user);
      return true;
    } catch (e) {
      error = e.toString();
      return false;
    } finally {
      isSubmitting = false;
      notifyListeners();
    }
  }

  Future<bool> register({
    required String username,
    required String password,
    required String email,
    String? phoneNumber,
    String accountType = 'community',
    int? venueId,
  }) async {
    isSubmitting = true;
    error = null;
    notifyListeners();
    try {
      final result = await services.auth.register(
        username: username, password: password, email: email, phoneNumber: phoneNumber, accountType: accountType, venueId: venueId,
      );
      await _persistSession(result.token, result.user);
      return true;
    } catch (e) {
      error = e.toString();
      return false;
    } finally {
      isSubmitting = false;
      notifyListeners();
    }
  }

  Future<void> _persistSession(String token, AppUser loggedInUser) async {
    services.api.setToken(token);
    user = loggedInUser;
    await LocalCache.instance.setString(StorageKeys.authToken, token);
    await LocalCache.instance.setString(StorageKeys.user, jsonEncode(loggedInUser.toJson()));
    // Fire-and-forget — push registration must never block getting the user
    // into the app (see PushService's own comment on why it swallows errors).
    services.push.registerForPush();
  }

  Future<void> logout() async {
    try {
      await services.auth.logout();
    } catch (_) {
      // Even if the network call fails, still clear the local session below
      // — the user asked to log out and the app must honor that locally.
    }
    services.api.setToken(null);
    user = null;
    await LocalCache.instance.remove(StorageKeys.authToken);
    await LocalCache.instance.remove(StorageKeys.user);
    notifyListeners();
  }
}
