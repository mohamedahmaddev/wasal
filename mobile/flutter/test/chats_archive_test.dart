import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/chats_screen.dart';

/// Putting a conversation away on the phone has to do something: it moves to
/// an archived section with a way back, like the website's chat page.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  bool archived = true;
  int restored = 0;

  @override
  Future<List<Conversation>> conversations() async => [
        Conversation(
          partner: const Author(id: 2, name: 'سارة أحمد', username: 'sara_ahmed'),
          snippet: 'آخر رسالة',
          archived: archived,
        ),
        Conversation(
          partner: const Author(id: 3, name: 'أحمد علي', username: 'ahmed_ali'),
          snippet: 'رسالة تانية',
        ),
      ];

  @override
  Future<void> setChatArchived(String username, bool archived) async {
    restored++;
    this.archived = archived;
  }
}

Future<_FakeApi> _pump(WidgetTester tester) async {
  final api = _FakeApi();
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

  await tester.pumpWidget(AppScope(
    state: state,
    child: const MaterialApp(home: ChatsScreen()),
  ));
  await tester.pumpAndSettle();
  return api;
}

void main() {
  testWidgets('an archived chat sits in its own section with a way back', (tester) async {
    final api = await _pump(tester);

    expect(find.text('المحادثات المؤرشفة (1)'), findsOneWidget);
    expect(find.text('سارة أحمد'), findsOneWidget);
    expect(find.byIcon(Icons.unarchive_outlined), findsOneWidget);

    await tester.tap(find.byIcon(Icons.unarchive_outlined));
    await tester.pumpAndSettle();

    expect(api.restored, 1);
    expect(find.text('المحادثات المؤرشفة (1)'), findsNothing);
  });

  testWidgets('nothing archived means no section at all', (tester) async {
    final api = _FakeApi()..archived = false;
    final state = AppState(api: api)..lang = 'ar';
    state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

    await tester.pumpWidget(AppScope(
      state: state,
      child: const MaterialApp(home: ChatsScreen()),
    ));
    await tester.pumpAndSettle();

    expect(find.textContaining('المحادثات المؤرشفة'), findsNothing);
  });
}
