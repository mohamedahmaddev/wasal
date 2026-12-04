import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api/api_client.dart';
import 'models.dart';

/// Holds the session, the language and the unread badges for the whole app.
class AppState extends ChangeNotifier {
  AppState({required this.api});

  static const _kToken = 'wasal_token';
  static const _kLang = 'wasal_lang';
  static const _kDark = 'wasal_dark';

  final ApiClient api;

  String lang = 'ar';
  bool dark = true;
  Author? me;
  int unreadMessages = 0;
  int unreadAlerts = 0;
  SharedPreferences? _prefs;

  bool get signedIn => api.token != null && me != null;

  Future<void> load() async {
    _prefs = await SharedPreferences.getInstance();
    lang = _prefs?.getString(_kLang) ?? 'ar';
    dark = _prefs?.getBool(_kDark) ?? true;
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

  Future<void> setLang(String code) async {
    lang = code;
    await _prefs?.setString(_kLang, code);
    notifyListeners();
  }

  Future<void> setDark(bool value) async {
    dark = value;
    await _prefs?.setBool(_kDark, value);
    notifyListeners();
  }

  Future<void> signedInAs(Author user) async {
    me = user;
    await _prefs?.setString(_kToken, api.token ?? '');
    notifyListeners();
  }

  Future<void> signOut() async {
    await api.logout();
    me = null;
    unreadMessages = 0;
    unreadAlerts = 0;
    await _prefs?.remove(_kToken);
    notifyListeners();
  }

  Future<void> refreshCounts() async {
    if (!signedIn) return;
    try {
      final c = await api.counts();
      if (c.messages != unreadMessages || c.notifications != unreadAlerts) {
        unreadMessages = c.messages;
        unreadAlerts = c.notifications;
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
