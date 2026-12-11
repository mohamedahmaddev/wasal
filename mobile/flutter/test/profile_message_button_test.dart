import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/profile_screen.dart';

/// The website's profile has a "رسالة" button. The phone had none, and it must
/// not offer one to someone who closed their messages.
class _FakeApi extends ApiClient {
  _FakeApi({required this.canMessage}) : super(baseUrl: 'http://localhost/api/v1');

  final bool canMessage;

  @override
  Future<Profile> profile(String username) async => Profile(
        author: Author(id: 5, name: 'سارة أحمد', username: username),
        posts: 3,
        followers: 10,
        following: 4,
        canMessage: canMessage,
      );

  @override
  Future<List<Highlight>> highlights(String username) async => const [];

  @override
  Future<StoryGroup> userStories(String username) async =>
      StoryGroup(author: Author(id: 5, name: 'سارة أحمد', username: username), stories: const []);
}

Future<void> _pump(WidgetTester tester, _FakeApi api) async {
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

  await tester.pumpWidget(AppScope(
    state: state,
    child: const MaterialApp(home: ProfileScreen(username: 'sara_ahmed')),
  ));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('a profile offers a message button when the person takes messages', (tester) async {
    await _pump(tester, _FakeApi(canMessage: true));

    expect(find.byIcon(Icons.chat_bubble_outline_rounded), findsOneWidget);
  });

  testWidgets('no message button when they closed their messages', (tester) async {
    await _pump(tester, _FakeApi(canMessage: false));

    expect(find.byIcon(Icons.chat_bubble_outline_rounded), findsNothing);
  });
}
