import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';

import '../api/api_client.dart';
import 'deep_link.dart';

/// A push that lands while the app is closed is drawn by Android itself, so
/// there is nothing to fetch here; the handler only keeps the isolate honest.
@pragma('vm:entry-point')
Future<void> wasalPushBackground(RemoteMessage message) async {}

/// Tells the server where to send this phone's notifications, so the bell also
/// reaches it while the app is closed. Everything here is best effort: no
/// Firebase, no permission, no network must never stop the app from working.
class PushService {
  static String? _token;
  static bool _wired = false;
  static bool _listening = false;

  static Future<void> start(ApiClient api) async {
    try {
      await Firebase.initializeApp();
    } catch (_) {
      return;
    }

    try {
      if (!_wired) {
        FirebaseMessaging.onBackgroundMessage(wasalPushBackground);
        _wired = true;
      }

      final messaging = FirebaseMessaging.instance;
      await messaging.requestPermission();
      await _send(api, await messaging.getToken());
      messaging.onTokenRefresh.listen((fresh) => _send(api, fresh));

      // A tapped notification opens the page it is about, and the one that
      // started the app from cold is opened too.
      if (!_listening) {
        _listening = true;
        FirebaseMessaging.onMessageOpenedApp.listen(
          (message) => DeepLink.open(api, message.data['url'] as String?),
        );
        final first = await messaging.getInitialMessage();
        if (first != null) {
          await DeepLink.open(api, first.data['url'] as String?);
        }
      }
    } catch (_) {
      // A phone without Play services simply has no push.
    }
  }

  static Future<void> _send(ApiClient api, String? token) async {
    if (token == null || token.isEmpty) return;
    _token = token;
    await api.registerDevice(token);
  }

  /// Signing out stops the pushes: the next person on this phone should not
  /// see the last account's notifications.
  static Future<void> stop(ApiClient api) async {
    final token = _token;
    _token = null;
    if (token == null) return;
    await api.forgetDevice(token);
  }
}
