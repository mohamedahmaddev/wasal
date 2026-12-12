import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api/api_client.dart';
import 'push/push_service.dart';
import 'models.dart';
import 'strings.dart';

/// Holds the session, the language and the unread badges for the whole app.
class AppState extends ChangeNotifier {
  AppState({required this.api});

  static const _kToken = 'wasal_token';
  static const _kLang = 'wasal_lang';
  static const _kDark = 'wasal_dark';
  static const _kTheme = 'wasal_theme';
  static const _kSound = 'wasal_sound';

  final ApiClient api;

  String lang = 'ar';

  /// 'dark', 'light' or 'system'. [dark] stays as the simple on/off view of it.
  String themeMode = 'dark';
  bool soundOn = true;
  Author? me;
  int unreadMessages = 0;
  int unreadAlerts = 0;
  int missedCalls = 0;

  /// Set right after a sign-up so the shell can show the welcome screen once.
  bool pendingOnboarding = false;
  SharedPreferences? _prefs;

  bool get signedIn => api.token != null && me != null;

  Future<void> load() async {
    _prefs = await SharedPreferences.getInstance();
    lang = _prefs?.getString(_kLang) ?? 'ar';
    ApiClient.lang = lang;
    setPlainError(T(lang)('actionFailed'));
    api.onAuthLost = handleAuthLost;
    themeMode = _prefs?.getString(_kTheme) ?? ((_prefs?.getBool(_kDark) ?? true) ? 'dark' : 'light');
    soundOn = _prefs?.getBool(_kSound) ?? true;
    final saved = _prefs?.getString(_kToken);
    if (saved != null && saved.isNotEmpty) {
      api.token = saved;
      try {
        me = await api.me();
      } on ApiException catch (e) {
        if (e.isAuth) {
          api.token = null;
          await _prefs?.remove(_kToken);
        }
      } catch (_) {
        // offline start: keep the token and let the screens retry
      }
    }
    notifyListeners();
  }

  /// The server no longer accepts this phone's token: back to the sign-in
  /// screen, with the saved token gone so a restart cannot try it again.
  void handleAuthLost() {
    if (me == null && api.token == null) return;
    api.token = null;
    me = null;
    _prefs?.remove(_kToken);
    notifyListeners();
  }

  Future<void> setLang(String code) async {
    lang = code;
    ApiClient.lang = code;
    setPlainError(T(code)('actionFailed'));
    await _prefs?.setString(_kLang, code);
    notifyListeners();
  }

  bool get dark => themeMode != 'light';

  Future<void> setDark(bool value) => setThemeMode(value ? 'dark' : 'light');

  Future<void> setThemeMode(String mode) async {
    themeMode = mode;
    await _prefs?.setString(_kTheme, mode);
    await _prefs?.setBool(_kDark, mode != 'light');
    notifyListeners();
  }

  Future<void> setSound(bool value) async {
    soundOn = value;
    await _prefs?.setBool(_kSound, value);
    notifyListeners();
  }

  void setMe(Author user) {
    me = user;
    notifyListeners();
  }

  Future<void> signedInAs(Author user) async {
    me = user;
    await _prefs?.setString(_kToken, api.token ?? '');
    notifyListeners();
    // The phone starts listening for its pushes the moment there is an account.
    await PushService.start(api);
  }

  Future<void> signOut() async {
    await PushService.stop(api);
    await api.logout();
    me = null;
    unreadMessages = 0;
    unreadAlerts = 0;
    missedCalls = 0;
    await _prefs?.remove(_kToken);
    notifyListeners();
  }

  Future<void> refreshCounts() async {
    if (!signedIn) return;
    try {
      final c = await api.counts();
      if (c.messages != unreadMessages || c.notifications != unreadAlerts || c.missedCalls != missedCalls) {
        unreadMessages = c.messages;
        unreadAlerts = c.notifications;
        missedCalls = c.missedCalls;
        notifyListeners();
      }
    } catch (_) {
      // badges are best effort
    }
  }
}

class AppScope extends InheritedNotifier<AppState> {
  const AppScope({super.key, required AppState state, required super.child}) : super(notifier: state);

  static AppState of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope?.notifier != null, 'AppScope is missing above this widget');
    return scope!.notifier!;
  }
}
