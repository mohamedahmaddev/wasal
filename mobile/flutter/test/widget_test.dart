import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/main.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/strings.dart';

class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  @override
  Future<Challenge> challenge() async => const Challenge(question: '3 + 4', token: 'challenge-token');

  @override
  Future<Author> me() async => const Author(id: 1, name: 'محمد', username: 'mohamed');
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  testWidgets('login screen shows the math challenge in Arabic by default', (tester) async {
    final state = AppState(api: _FakeApi());
    await state.load();
    await tester.pumpWidget(WasalApp(state: state));
    await tester.pumpAndSettle();

    expect(find.text('وصال'), findsWidgets);
    expect(find.text('تحقق بشري'), findsOneWidget);
    expect(find.text('3 + 4'), findsOneWidget);
    expect(find.text('دخول'), findsOneWidget);
  });

  testWidgets('language toggle switches the login screen to English', (tester) async {
    final state = AppState(api: _FakeApi());
    await state.load();
    await tester.pumpWidget(WasalApp(state: state));
    await tester.pumpAndSettle();

    await tester.tap(find.text('English'));
    await tester.pumpAndSettle();

    expect(find.text('Sign in'), findsWidgets);
    expect(find.text('Human check'), findsOneWidget);
  });

  test('relative time uses Arabic unit letters', () {
    final ar = T('ar');
    expect(timeAgo(ar, DateTime.now().subtract(const Duration(minutes: 5))), '5د');
    expect(timeAgo(ar, DateTime.now().subtract(const Duration(hours: 3))), '3س');
    expect(T('en')('login'), 'Sign in');
  });
}
