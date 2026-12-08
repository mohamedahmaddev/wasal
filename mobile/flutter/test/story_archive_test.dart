import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/story_archive_screen.dart';

/// A story that left the ring is still the owner's, so the archive has to show
/// it with how many people saw it, and let the owner take it down for good.
class _FakeApi extends ApiClient {
  _FakeApi({this.rows = const []}) : super(baseUrl: 'http://localhost/api/v1');

  final List<Story> rows;
  final List<int> deleted = [];

  @override
  Future<List<Story>> archivedStories() async => rows;

  @override
  Future<void> deleteStory(int id) async => deleted.add(id);
}

Future<void> _pump(WidgetTester tester, _FakeApi api) async {
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'مريم', username: 'maryam');

  await tester.pumpWidget(AppScope(
    state: state,
    child: const MaterialApp(home: StoryArchiveScreen()),
  ));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('every past story shows up with its view count', (tester) async {
    final api = _FakeApi(rows: [
      Story(id: 7, body: 'نهار حلو', views: 12),
      Story(id: 8, body: 'قهوة الصبح', views: 3),
    ]);
    await _pump(tester, api);

    expect(find.text('نهار حلو'), findsOneWidget);
    expect(find.text('قهوة الصبح'), findsOneWidget);
    expect(find.text('12 مشاهدة'), findsOneWidget);
    expect(find.text('3 مشاهدة'), findsOneWidget);
  });

  testWidgets('an empty archive says so instead of showing a blank page', (tester) async {
    await _pump(tester, _FakeApi());

    expect(find.text('لسه مفيش ستوريز قديمة'), findsOneWidget);
  });

  testWidgets('deleting asks first, then takes the story down', (tester) async {
    final api = _FakeApi(rows: [Story(id: 7, body: 'نهار حلو', views: 12)]);
    await _pump(tester, api);

    await tester.longPress(find.text('نهار حلو'));
    await tester.pumpAndSettle();

    // Nothing goes until the owner says yes.
    expect(api.deleted, isEmpty);
    expect(find.text('هتتمسح خالص ومش هترجع تاني.'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilledButton, 'حذف'));
    await tester.pumpAndSettle();

    expect(api.deleted, [7]);
    expect(find.text('نهار حلو'), findsNothing);
  });

  testWidgets('backing out of the dialog keeps the story', (tester) async {
    final api = _FakeApi(rows: [Story(id: 7, body: 'نهار حلو', views: 12)]);
    await _pump(tester, api);

    await tester.longPress(find.text('نهار حلو'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(TextButton, 'إلغاء'));
    await tester.pumpAndSettle();

    expect(api.deleted, isEmpty);
    expect(find.text('نهار حلو'), findsOneWidget);
  });
}
