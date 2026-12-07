import '../core/api_client.dart';
import '../models/user.dart';

class AuthResult {
  final String token;
  final AppUser user;
  AuthResult({required this.token, required this.user});
}

class AuthService {
  final ApiClient api;
  AuthService(this.api);

  Future<AuthResult> login({required String usernameOrEmail, required String password, String? deviceLabel}) async {
    final data = await api.post('auth/login.php', body: {'username_or_email': usernameOrEmail, 'password': password, 'device_label': deviceLabel});
    return AuthResult(token: data['token'], user: AppUser.fromJson(Map<String, dynamic>.from(data['user'])));
  }

  Future<AuthResult> register({
    required String username,
    required String password,
    required String email,
    String? phoneNumber,
    String accountType = 'community',
    int? venueId,
    String? deviceLabel,
  }) async {
    final data = await api.post('auth/register.php', body: {
      'username': username,
      'password': password,
      'email': email,
      'phone_number': phoneNumber,
      'account_type': accountType,
      'venue_id': venueId,
      'device_label': deviceLabel,
    });
    return AuthResult(token: data['token'], user: AppUser.fromJson(Map<String, dynamic>.from(data['user'])));
  }

  Future<void> logout() async {
    await api.post('auth/logout.php');
  }

  Future<AppUser> me() async {
    final data = await api.get('auth/me.php');
    return AppUser.fromJson(data);
  }

  Future<void> requestPasswordReset(String email) async {
    await api.post('auth/forgot_password.php', body: {'email': email});
  }

  Future<void> resetPassword({required String email, required String token, required String newPassword}) async {
    await api.post('auth/forgot_password.php', body: {'email': email, 'token': token, 'new_password': newPassword});
  }
}
