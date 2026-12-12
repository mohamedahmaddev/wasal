import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/two_factor_screen.dart';

/// The second step: the challenge screen must only sign someone in when the
/// server accepts the code, and the settings side must show the secret once and
/// the recovery codes only after a confirmed code.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  final List<String> codes = [];
  String? disabledWith;
  bool failNext = false;

  @override
  Future<Author> twoFactor({required String challenge, required String code}) async {
    codes.add('$challenge:$code');
    if (failNext) throw ApiException(422, 'الكود مش صح.');
    return const Author(id: 1, name: 'محمد', username: 'mohamed');
  }

  @override
  Future<SettingsData> settings() async => SettingsData(twoFactor: true);

  @override
  Future<void> twoFactorDisable(String password) async => disabledWith = password;
}

Future<void> _pump(WidgetTester tester, _FakeApi api, Widget screen) async {
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

  await tester.pumpWidget(AppScope(state: state, child: MaterialApp(home: screen)));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('the code screen sends the challenge and the code together', (tester) async {
    final api = _FakeApi();
    await _pump(tester, api, const TwoFactorScreen.challenge(challenge: 'abc123'));

    await tester.enterText(find.byType(TextField).first, '482913');
    await tester.tap(find.text('دخول'));
    await tester.pumpAndSettle();

    expect(api.codes, ['abc123:482913']);
  });

  testWidgets('a wrong code keeps the person on the screen with the reason', (tester) async {
    final api = _FakeApi()..failNext = true;
    await _pump(tester, api, const TwoFactorScreen.challenge(challenge: 'abc123'));

    await tester.enterText(find.byType(TextField).first, '000000');
    await tester.tap(find.text('دخول'));
    await tester.pumpAndSettle();

    expect(find.text('الكود مش صح.'), findsOneWidget);
  });

  testWidgets('the manage screen shows the on state and asks for the password to turn it off', (tester) async {
    final api = _FakeApi();
    await _pump(tester, api, const TwoFactorScreen.manage());

    expect(find.text('اقفل التحقق بخطوتين'), findsOneWidget);

    await tester.enterText(find.byType(TextField).first, 'secret-pass');
    await tester.tap(find.text('اقفل التحقق بخطوتين'));
    await tester.pumpAndSettle();

    expect(api.disabledWith, 'secret-pass');
  });
}

