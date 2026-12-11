import 'dart:async';
import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:geolocator/geolocator.dart';

/// Wraps the device's own GPS (via geolocator) + reverse-geocoding (master
/// prompt §6) — used once to resolve "what city is this device in", never
/// for continuous tracking ("Do not continuously track location
/// unnecessarily").
///
/// Reverse-geocoding is done via a direct call to OpenStreetMap's free
/// Nominatim API rather than the `geocoding` package — that package went
/// through 3 breaking changes across the versions tried in this project
/// (compileSdk churn in its native Android module, then a top-level-function
/// -> instance-method API break in 5.0.0), each one a fresh build failure.
/// A plain HTTP call has no native Android/iOS code at all, so it can never
/// cause an AAR-metadata/compileSdk conflict, and its shape is fully in our
/// own control — no more surprise breaking changes from an upstream plugin.
class DeviceLocationService {
  /// Nominatim's usage policy (https://operations.osmfoundation.org/policies/nominatim/)
  /// requires a descriptive User-Agent identifying the calling application —
  /// requests without one are liable to be blocked.
  static const _userAgent = 'TheHashirApp/1.0 (+https://thehashir.com)';

  Future<bool> hasPermission() async {
    final permission = await Geolocator.checkPermission();
    return permission == LocationPermission.always ||
        permission == LocationPermission.whileInUse;
  }

  /// Returns true if permission is granted (or was just granted), false if
  /// denied or location services are off — the caller proceeds into the app
  /// without a resolved location either way (the home screen falls back to
  /// random/global content), rather than blocking on a manual picker.
  ///
  /// Permission is requested FIRST, before checking whether the device's
  /// location service (GPS toggle) is even on — that toggle is a separate
  /// OS setting from the app's own permission grant. Checking it first (as
  /// this used to) meant the OS permission dialog never appeared at all
  /// whenever the device's location toggle happened to be off, which looks
  /// identical to "the app never asks for permission".
  Future<bool> requestPermission() async {
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission != LocationPermission.always &&
        permission != LocationPermission.whileInUse) {
      return false;
    }
    return await Geolocator.isLocationServiceEnabled();
  }

  /// One-shot GPS fix -> city/state/country names via a direct reverse-
  /// geocoding HTTP call. Returns null if location is unavailable/denied/
  /// fails — callers must treat that as "no known location", not an error.
  Future<({String? city, String? state, String? country})?>
      resolveCurrentPlace() async {
    try {
      if (!await requestPermission()) return null;
      // No named settings object here on purpose — its parameter name
      // changed across geolocator major versions (`desiredAccuracy` vs
      // `locationSettings`), and pub can resolve either depending on other
      // dependency constraints. A bare call plus our own timeout works
      // against every version instead of pinning to one API shape.
      final position = await Geolocator.getCurrentPosition()
          .timeout(const Duration(seconds: 10));
      return await _reverseGeocode(position.latitude, position.longitude);
    } catch (_) {
      return null;
    }
  }

  Future<({String? city, String? state, String? country})?> _reverseGeocode(
      double lat, double lon) async {
    try {
      final uri = Uri.https('nominatim.openstreetmap.org', '/reverse', {
        'format': 'jsonv2',
        'lat': lat.toString(),
        'lon': lon.toString(),
        'zoom': '10',
        'addressdetails': '1',
      });
      final response = await http.get(uri, headers: {
        'User-Agent': _userAgent
      }).timeout(const Duration(seconds: 10));
      if (response.statusCode != 200) return null;

      final body = jsonDecode(response.body) as Map<String, dynamic>;
      final address = body['address'] as Map<String, dynamic>?;
      if (address == null) return null;

      // Nominatim doesn't have one consistent "city" field across every
      // country/region — it varies by how granular OSM's own data is for
      // that place, so the first non-empty of these (in descending
      // specificity) is used as the city name.
      String? firstNonEmpty(List<String> keys) {
        for (final key in keys) {
          final value = address[key] as String?;
          if (value != null && value.isNotEmpty) return value;
        }
        return null;
      }

      return (
        city: firstNonEmpty(
            ['city', 'town', 'village', 'municipality', 'county']),
        state: firstNonEmpty(['state', 'state_district']),
        country: firstNonEmpty(['country']),
      );
    } catch (_) {
      return null;
    }
  }
}
