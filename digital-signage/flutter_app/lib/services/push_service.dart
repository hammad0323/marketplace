import 'package:flutter/foundation.dart';
import 'notification_service.dart';

/// Push notifications (master prompt §29-32) are DISABLED for now —
/// firebase_core/firebase_messaging were pulled out of pubspec.yaml entirely
/// to unblock an iOS build (Flutter's Swift Package Manager integration was
/// failing to resolve firebase_core's local package on that machine). This
/// class is a no-op stub so every caller (AuthProvider on login/register/
/// restoreSession) keeps working unchanged; the in-app notification list
/// (mosque_follow_notifications, via NotificationService) is unaffected —
/// only the OS push layer on top of it is off.
///
/// To re-enable: add back to pubspec.yaml —
///   firebase_core: ^3.6.0
///   firebase_messaging: ^15.1.3
/// run `flutterfire configure` from flutter_app/ once your iOS build is
/// otherwise working, add `await Firebase.initializeApp();` near the top of
/// main()'s main() function, and replace the body of registerForPush()
/// below with:
///
/// ```dart
/// import 'dart:io';
/// import 'package:firebase_messaging/firebase_messaging.dart';
///
/// Future<void> registerForPush() async {
///   try {
///     final messaging = FirebaseMessaging.instance;
///     final settings = await messaging.requestPermission(alert: true, badge: true, sound: true);
///     if (settings.authorizationStatus == AuthorizationStatus.denied) return;
///     final token = await messaging.getToken();
///     if (token == null) return;
///     await notifications.registerDeviceToken(token: token, platform: Platform.isIOS ? 'ios' : 'android');
///     FirebaseMessaging.instance.onTokenRefresh.listen((newToken) {
///       notifications.registerDeviceToken(token: newToken, platform: Platform.isIOS ? 'ios' : 'android');
///     });
///   } catch (e) {
///     debugPrint('Push registration skipped: $e');
///   }
/// }
/// ```
class PushService {
  final NotificationService notifications;
  PushService(this.notifications);

  Future<void> registerForPush() async {
    debugPrint('Push notifications disabled (Firebase not included in this build) — skipping registration.');
  }
}
