import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';

/// Changing the password (or "sign out everywhere") kills this phone's token.
/// The app must go back to the sign-in screen on its own instead of showing
/// one error after another until it is restarted.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  @override
  Future<Author> me() async => const Author(id: 1, name: 'محمد', username: 'mohamed');
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({'wasal_token': 'old-token'}));

  test('a dead token drops the saved one and signs the app out', () async {
    final api = _FakeApi();
    final state = AppState(api: api);

    await state.load();
    expect(state.signedIn, isTrue, reason: 'a saved token that still works signs the app in');

    // The client is wired to tell the app when the server rejects the token.
    expect(api.onAuthLost, isNotNull);

    api.onAuthLost!();

    expect(state.signedIn, isFalse);
    expect(api.token, isNull);
    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString('wasal_token'), isNull, reason: 'a restart must not try the dead token again');
  });

  test('losing the token twice does not notify twice', () async {
    final api = _FakeApi();
    final state = AppState(api: api);
    await state.load();

    var notified = 0;
    state.addListener(() => notified++);

    state.handleAuthLost();
    state.handleAuthLost();

    expect(notified, 1);
  });
}
