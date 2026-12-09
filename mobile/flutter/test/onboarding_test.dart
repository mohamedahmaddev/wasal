import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/onboarding_screen.dart';

/// The welcome screen is the first thing a new account sees, so it has to do
/// its three jobs: show people, follow the chosen ones, and get out of the way.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  int completed = 0;
  final List<String> followed = [];

  @override
  Future<List<Author>> suggestedUsers() async => const [
        Author(id: 2, name: 'سارة أحمد', username: 'sara_ahmed'),
        Author(id: 3, name: 'أحمد علي', username: 'ahmed_ali'),
      ];

  @override
  Future<void> completeOnboarding() async {
    completed++;
  }

  @override
  Future<String> follow(String username) async {
    followed.add(username);
    return 'following';
  }

  @override
  Future<Author> updateMe({String? name, String? bio, String? avatarPath, String? coverPath}) async =>
      Author(id: 1, name: 'مريم', username: 'maryam', bio: bio);
}

Future<AppState> _pump(WidgetTester tester, _FakeApi api) async {
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'مريم', username: 'maryam');

  await tester.pumpWidget(AppScope(
    state: state,
    child: const MaterialApp(home: OnboardingScreen()),
  ));
  await tester.pumpAndSettle();
  return state;
}

void main() {
  testWidgets('the welcome screen offers people and follows the ticked ones', (tester) async {
    final api = _FakeApi();
    await _pump(tester, api);

    expect(find.text('أهلاً بيك في وصال 👋'), findsOneWidget);
    expect(find.text('سارة أحمد'), findsOneWidget);
    expect(find.text('أحمد علي'), findsOneWidget);

    // Everyone starts ticked, so one tap follows both and closes the screen.
    await tester.tap(find.text('يلا نبدأ'));
    await tester.pumpAndSettle();

    expect(api.followed, ['sara_ahmed', 'ahmed_ali']);
    expect(api.completed, 1);
  });

  testWidgets('skipping closes the welcome screen without following anyone', (tester) async {
    final api = _FakeApi();
    await _pump(tester, api);

    await tester.dragUntilVisible(
      find.text('بعدين'),
      find.byType(ListView),
      const Offset(0, -200),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('بعدين'));
    await tester.pumpAndSettle();

    expect(api.followed, isEmpty);
    expect(api.completed, 1);
  });
}
