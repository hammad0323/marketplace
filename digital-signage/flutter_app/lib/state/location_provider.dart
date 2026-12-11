import 'package:flutter/foundation.dart';
import '../core/app_services.dart';
import '../core/constants.dart';
import '../core/local_cache.dart';
import '../models/location.dart';

/// Where the user is discovering mosques/programs/services/events from —
/// resolved once from GPS (reverse-geocoded to a city, then matched against
/// the API's own city list) or set explicitly via the manual
/// country/state/city picker (master prompt §6). Persisted locally so the
/// app doesn't re-ask on every launch.
class LocationProvider extends ChangeNotifier {
  final AppServices services;
  LocationProvider(this.services);

  ResolvedLocation? current;
  bool isResolving = false;
  bool permissionDenied = false;

  // Whether the first-launch location prompt has ever actually run, set
  // regardless of its outcome. `current == null` used to be the only signal
  // splash_screen.dart had for "show the permission screen" — but a denied
  // permission, GPS switched off, or a failed reverse-geocode (no network,
  // Nominatim unreachable, etc.) ALSO leaves `current` null, so splash
  // re-showed that screen — and it re-fires the OS permission dialog in its
  // own initState — on every single app launch for anyone whose location
  // never successfully resolved. This flag distinguishes "never asked" from
  // "asked once, didn't work out" so it's only ever shown the one time.
  bool hasPromptedOnce = false;

  Future<void> restore() async {
    final saved = await LocalCache.instance.getJson(StorageKeys.lastLocation);
    if (saved is Map) {
      current = ResolvedLocation.fromJson(Map<String, dynamic>.from(saved));
    }
    hasPromptedOnce = await LocalCache.instance.getString(StorageKeys.hasPromptedLocation) == 'true';
    notifyListeners();
  }

  /// Marks the first-launch prompt as done — called once by
  /// LocationPermissionScreen regardless of whether it actually got a
  /// usable location, so splash never shows it again.
  Future<void> markPrompted() async {
    if (hasPromptedOnce) return;
    hasPromptedOnce = true;
    await LocalCache.instance.setString(StorageKeys.hasPromptedLocation, 'true');
  }

  /// Tries device GPS first; on total failure (denied, services off, no
  /// network for reverse-geocoding) falls back silently — the home screen
  /// itself shows random/global content when there's no resolved location
  /// (master prompt §44 "handle location permission denied").
  ///
  /// A GPS fix that geocodes to a real place but doesn't match our city
  /// list EXACTLY (a common mismatch — the OS geocoder's names don't always
  /// match our database's spelling/wording) used to fail the whole lookup
  /// and set nothing at all. Now it degrades gracefully: exact match, then
  /// a fuzzy match, then falls back to state-level or country-level instead
  /// of giving up entirely — so "the location area" almost always gets set
  /// to *something* real rather than staying "Set your location".
  Future<bool> resolveFromDevice() async {
    isResolving = true;
    permissionDenied = false;
    notifyListeners();
    try {
      final place = await services.deviceLocation.resolveCurrentPlace();
      if (place == null) {
        permissionDenied = true;
        return false;
      }

      // The GPS fix itself never throws (resolveCurrentPlace() swallows its
      // own errors), but matching it against our API's country/state/city
      // lists does real network calls that can throw (offline, server
      // error, timeout, bad JSON). Previously uncaught, that exception
      // propagated all the way up through the onboarding screen's
      // post-frame callback and left the app stuck on the loading spinner
      // forever — "auto location fetch doesn't work" was this, not a
      // permissions problem. Treat any failure here the same as "couldn't
      // resolve a place": degrade gracefully instead of throwing.
      final countries = await services.locations.countries();
      final country = _findByName(countries, place.country, (c) => c.name);
      if (country == null) {
        permissionDenied = true;
        return false;
      }

      final states = await services.locations.states(country.id);
      final state = _findByName(states, place.state, (s) => s.name);
      if (state == null) {
        await setManual(countryId: country.id, label: country.name);
        return true;
      }

      final cities = place.city == null ? <City>[] : await services.locations.cities(state.id);
      final city = place.city == null ? null : _findByName(cities, place.city, (c) => c.name);
      if (city == null) {
        await setManual(countryId: country.id, stateId: state.id, label: '${state.name}, ${country.name}');
        return true;
      }

      await setManual(countryId: country.id, stateId: state.id, cityId: city.id, label: '${city.name}, ${state.name}');
      return true;
    } catch (_) {
      permissionDenied = true;
      return false;
    } finally {
      isResolving = false;
      notifyListeners();
    }
  }

  Future<void> setManual({int? countryId, int? stateId, int? cityId, required String label}) async {
    current = ResolvedLocation(countryId: countryId, stateId: stateId, cityId: cityId, label: label);
    await LocalCache.instance.setJson(StorageKeys.lastLocation, current!.toJson());
    notifyListeners();
  }
}

/// Exact (case-insensitive) match first, then a fuzzy contains-match either
/// way — the OS geocoder's place names don't always match our database's
/// spelling/wording exactly (extra words, abbreviations, etc.).
T? _findByName<T>(List<T> items, String? name, String Function(T) nameOf) {
  final target = name?.trim().toLowerCase();
  if (target == null || target.isEmpty) return null;
  for (final item in items) {
    if (nameOf(item).toLowerCase() == target) return item;
  }
  for (final item in items) {
    final n = nameOf(item).toLowerCase();
    if (n.contains(target) || target.contains(n)) return item;
  }
  return null;
}
