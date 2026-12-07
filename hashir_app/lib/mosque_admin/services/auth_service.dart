import '../core/api_client.dart';
import '../core/constants.dart';
import 'package:hashir_app/core/local_cache.dart';
import '../models/venue_models.dart';

class DisplayAuthService {
  final DisplayApiClient api;
  DisplayAuthService(this.api);

  Future<VenueSession> login({required String username, required String password, String? deviceLabel}) async {
    final data = await api.post('login.php', body: {
      'username': username,
      'password': password,
      if (deviceLabel != null) 'device_label': deviceLabel,
    });

    final token = data['token'] as String;
    final venue = VenueSession.fromJson(data['venue']);

    api.setToken(token);
    await LocalCache.instance.setString(DisplayStorageKeys.authToken, token);
    await LocalCache.instance.setString(DisplayStorageKeys.venueId, venue.venueId.toString());
    await LocalCache.instance.setString(DisplayStorageKeys.venueTitle, venue.venueTitle);
    if (venue.profileImage != null) {
      await LocalCache.instance.setString(DisplayStorageKeys.venueLogo, venue.profileImage!);
    }
    return venue;
  }

  Future<void> logout() async {
    try {
      await api.post('logout.php');
    } catch (_) {
      // Even if the network call fails, still clear local state below —
      // the user must always be able to sign out of the device.
    }
    api.setToken(null);
    // Only this service's own keys — LocalCache's SharedPreferences store is
    // shared with the consumer app (followed mosques, default mosque, prayer
    // design, location), and a mosque admin logging out must never wipe any
    // of that.
    await LocalCache.instance.remove(DisplayStorageKeys.authToken);
    await LocalCache.instance.remove(DisplayStorageKeys.venueId);
    await LocalCache.instance.remove(DisplayStorageKeys.venueTitle);
    await LocalCache.instance.remove(DisplayStorageKeys.venueLogo);
  }

  /// Restores a saved session at app launch. Returns true if a token was found
  /// (does not itself verify the token is still valid — the first authenticated
  /// call will surface a 401 via DisplayApiException.isAuthError if it has expired).
  Future<bool> restoreSession() async {
    final token = await LocalCache.instance.getString(DisplayStorageKeys.authToken);
    if (token == null) return false;
    api.setToken(token);
    return true;
  }
}
