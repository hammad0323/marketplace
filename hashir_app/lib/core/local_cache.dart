import 'dart:convert';
import 'package:shared_preferences/shared_preferences.dart';

/// Thin key-value wrapper — the auth token/user/last-known-location are the
/// only things this app persists locally (everything else always comes
/// fresh from the API, per master prompt §48 "the app should not maintain
/// an independent copy of the core content database").
class LocalCache {
  LocalCache._();
  static final instance = LocalCache._();

  SharedPreferences? _prefs;

  Future<SharedPreferences> get _sp async => _prefs ??= await SharedPreferences.getInstance();

  Future<void> setString(String key, String value) async => (await _sp).setString(key, value);
  Future<String?> getString(String key) async => (await _sp).getString(key);
  Future<void> remove(String key) async => (await _sp).remove(key);

  Future<void> setJson(String key, dynamic value) async => (await _sp).setString(key, jsonEncode(value));
  Future<dynamic> getJson(String key) async {
    final raw = (await _sp).getString(key);
    if (raw == null) return null;
    try {
      return jsonDecode(raw);
    } catch (_) {
      return null;
    }
  }
}
