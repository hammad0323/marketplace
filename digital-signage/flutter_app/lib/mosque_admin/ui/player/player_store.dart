import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';
import 'package:http/http.dart' as http;
import 'package:hashir_app/core/local_cache.dart';
import '../../core/constants.dart';

/// A player-side API error the screen should show (wrong code, revoked…).
class PlayerApiException implements Exception {
  final String message;
  final int status;
  PlayerApiException(this.message, this.status);
  @override
  String toString() => message;
}

/// Thrown when the server can't be reached: keep playing what we have.
class PlayerOfflineException implements Exception {}

/// Pairing state and the last good manifest, kept on the device so the
/// display starts — and keeps playing — without a connection.
class PlayerStore {
  PlayerStore._();
  static final instance = PlayerStore._();

  static const _kUid = 'ds_player_device_uid';
  static const _kToken = 'ds_player_device_token';
  static const _kCode = 'ds_player_screen_code';
  static const _kManifest = 'ds_player_manifest';

  final _cache = LocalCache.instance;

  /// A random 32-hex id for this device, created once.
  Future<String> deviceUid() async {
    final existing = await _cache.getString(_kUid);
    if (existing != null && existing.length == 32) return existing;
    final r = Random.secure();
    final uid = List.generate(16, (_) => r.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
    await _cache.setString(_kUid, uid);
    return uid;
  }

  Future<String?> deviceToken() => _cache.getString(_kToken);
  Future<String?> screenCode() => _cache.getString(_kCode);

  Future<void> savePairing(String token, String code) async {
    await _cache.setString(_kToken, token);
    await _cache.setString(_kCode, code);
  }

  Future<void> setScreenCode(String code) => _cache.setString(_kCode, code);

  Future<void> forget() async {
    await _cache.remove(_kToken);
    await _cache.remove(_kCode);
    await _cache.remove(_kManifest);
  }

  Future<Map<String, dynamic>?> cachedManifest() async {
    final raw = await _cache.getJson(_kManifest);
    return raw is Map ? Map<String, dynamic>.from(raw) : null;
  }

  Future<void> saveManifest(Map<String, dynamic> m) => _cache.setJson(_kManifest, m);

  // ---- server ---------------------------------------------------------------

  static Map<String, dynamic> _decode(http.Response res) {
    Map<String, dynamic> body;
    try {
      final d = jsonDecode(res.body);
      body = d is Map ? Map<String, dynamic>.from(d) : {};
    } catch (_) {
      throw PlayerApiException('Unexpected response from the server (${res.statusCode}).', res.statusCode);
    }
    if (body['success'] != true) {
      throw PlayerApiException(body['message']?.toString() ?? 'Request failed.', res.statusCode);
    }
    final data = body['data'];
    return data is Map ? Map<String, dynamic>.from(data) : {};
  }

  static Future<T> _net<T>(Future<T> Function() f) async {
    try {
      return await f().timeout(const Duration(seconds: 20));
    } on SocketException {
      throw PlayerOfflineException();
    } on TimeoutException {
      throw PlayerOfflineException();
    } on http.ClientException {
      throw PlayerOfflineException();
    }
  }

  /// Pairs this device with the screen that owns [pairingCode].
  Future<Map<String, dynamic>> pair(String pairingCode, {String? screenCode}) async {
    final uid = await deviceUid();
    final data = await _net(() async => _decode(await http.post(
          Uri.parse('${DisplayAppConfig.apiBaseUrl}/player/pair.php'),
          headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
          body: jsonEncode({
            'pairing_code': pairingCode,
            if (screenCode != null) 'screen_code': screenCode,
            'device_uid': uid,
            'platform': 'flutter-${Platform.operatingSystem}',
            'app_version': 'hashir_app',
          }),
        )));
    final token = data['device_token']?.toString();
    final code = data['screen_code']?.toString();
    if (token == null || code == null) throw PlayerApiException('Pairing failed. Please try again.', 500);
    await savePairing(token, code);
    return data;
  }

  /// The screen's manifest, or `{unchanged: true}` when [since] still matches.
  Future<Map<String, dynamic>> manifest(String code, {String? token, String? since, Map<String, dynamic>? cacheStatus}) {
    final q = {
      'code': code,
      if (token != null) 'device_token': token,
      if (since != null) 'since': since,
      if (cacheStatus != null) 'cache': jsonEncode(cacheStatus),
    };
    final uri = Uri.parse('${DisplayAppConfig.apiBaseUrl}/player/manifest.php').replace(queryParameters: q);
    return _net(() async => _decode(await http.get(uri, headers: {'Accept': 'application/json'})));
  }
}
