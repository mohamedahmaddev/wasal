import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/profile_screen.dart';

/// The website lets you block from a profile; the phone had no way at all.
class _FakeApi extends ApiClient {
  _FakeApi({this.blocked = false}) : super(baseUrl: 'http://localhost/api/v1');

  bool blocked;
  int calls = 0;

  @override
  Future<Profile> profile(String username) async => Profile(
        author: Author(id: 5, name: 'سارة أحمد', username: username),
        canMessage: !blocked,
        blockedByMe: blocked,
      );

  @override
  Future<List<Highlight>> highlights(String username) async => const [];

  @override
  Future<StoryGroup> userStories(String username) async =>
      StoryGroup(author: Author(id: 5, name: 'سارة أحمد', username: username), stories: const []);

  @override
  Future<bool> toggleBlock(String username) async {
    calls++;
    blocked = !blocked;
    return blocked;
  }
}

Future<_FakeApi> _pump(WidgetTester tester, {bool blocked = false}) async {
  final api = _FakeApi(blocked: blocked);
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

  await tester.pumpWidget(AppScope(
    state: state,
    child: const MaterialApp(home: ProfileScreen(username: 'sara_ahmed')),
  ));
  await tester.pumpAndSettle();
  return api;
}

void main() {
  testWidgets('blocking from the profile asks first, then blocks', (tester) async {
    final api = await _pump(tester);

    await tester.tap(find.byIcon(Icons.block_rounded));
    await tester.pumpAndSettle();

    expect(find.text('حظر الحساب'), findsWidgets);
    await tester.tap(find.text('حظر الحساب').last);
    await tester.pumpAndSettle();

    expect(api.calls, 1);
    expect(api.blocked, isTrue);
    expect(find.byIcon(Icons.lock_open_rounded), findsOneWidget);
  });

  testWidgets('cancelling leaves the person alone', (tester) async {
    final api = await _pump(tester);

    await tester.tap(find.byIcon(Icons.block_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.text('إلغاء'));
    await tester.pumpAndSettle();

    expect(api.calls, 0);
    expect(api.blocked, isFalse);
  });

  testWidgets('an already blocked person can be unblocked from their profile', (tester) async {
    final api = await _pump(tester, blocked: true);

    await tester.tap(find.byIcon(Icons.lock_open_rounded));
    await tester.pumpAndSettle();

    expect(api.calls, 1);
    expect(api.blocked, isFalse);
  });
}
