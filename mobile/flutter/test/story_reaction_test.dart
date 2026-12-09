import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/story_viewer_screen.dart';

/// The emoji row is the fastest way to say something about a story, so it has
/// to reach the API and it must not appear on your own story.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  final calls = <String>[];

  @override
  Future<int> recordStoryView(int id) async => 1;

  @override
  Future<({String? emoji, int count})> reactToStory(int storyId, String emoji) async {
    calls.add('$storyId:$emoji');
    return (emoji: emoji, count: 1);
  }
}

Future<void> _open(WidgetTester tester, _FakeApi api, {bool mine = false}) async {
  final state = AppState(api: api)..lang = 'ar';
  final group = StoryGroup(
    author: Author(id: mine ? 1 : 2, name: 'مريم', username: 'maryam'),
    isMe: mine,
    stories: [Story(id: 9, body: 'ستوري النهاردة')],
  );

  await tester.pumpWidget(AppScope(
    state: state,
    child: MaterialApp(home: StoryViewerScreen(groups: [group])),
  ));
  // The story runs its own timer, so settle by hand instead of pumpAndSettle.
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 120));
}

void main() {
  testWidgets('tapping an emoji on someone else\'s story sends it', (tester) async {
    final api = _FakeApi();
    await _open(tester, api);

    expect(find.text('❤️'), findsOneWidget);
    await tester.tap(find.text('❤️'));
    await tester.pump(const Duration(milliseconds: 120));

    expect(api.calls, ['9:❤️']);
  });

  testWidgets('my own story has no emoji row', (tester) async {
    final api = _FakeApi();
    await _open(tester, api, mine: true);

    expect(find.text('❤️'), findsNothing);
    expect(api.calls, isEmpty);
  });
}
