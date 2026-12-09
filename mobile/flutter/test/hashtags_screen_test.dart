import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/hashtags_screen.dart';

/// The hashtag directory is the only place a tag from last week can be found
/// again, so it has to list them all and search them.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  String lastQuery = '';
  int lastLimit = 20;
  List<({String name, int count})> following = const [];

  @override
  Future<List<({String name, int count})>> trendingHashtags({String q = '', int limit = 20}) async {
    lastQuery = q;
    lastLimit = limit;
    const all = [(name: 'رياضة', count: 12), (name: 'قراية', count: 4)];
    if (q.trim().isEmpty) return all;
    return all.where((t) => t.name.contains(q.trim())).toList();
  }

  @override
  Future<List<({String name, int count})>> followedHashtags() async => following;
}

Future<AppState> _pump(WidgetTester tester, _FakeApi api) async {
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'مريم', username: 'maryam');

  await tester.pumpWidget(AppScope(
    state: state,
    child: const MaterialApp(home: HashtagsScreen()),
  ));
  await tester.pumpAndSettle();
  return state;
}

void main() {
  testWidgets('the topics I follow sit on top of the directory', (tester) async {
    final api = _FakeApi()..following = const [(name: 'موسيقى', count: 3)];
    await _pump(tester, api);

    expect(find.text('بتتابعها'), findsOneWidget);
    expect(find.text('#موسيقى'), findsOneWidget);
  });

  testWidgets('the directory lists every tag with its post count', (tester) async {
    final api = _FakeApi();
    await _pump(tester, api);

    expect(find.text('#رياضة'), findsOneWidget);
    expect(find.text('12 بوست'), findsOneWidget);
    expect(find.text('#قراية'), findsOneWidget);
    // The strip above the feed only holds a few, so the page asks for more.
    expect(api.lastLimit, 50);
  });

  testWidgets('typing narrows the list', (tester) async {
    final api = _FakeApi();
    await _pump(tester, api);

    await tester.enterText(find.byType(TextField), 'ريا');
    await tester.pump(const Duration(milliseconds: 500));
    await tester.pumpAndSettle();

    expect(api.lastQuery, 'ريا');
    expect(find.text('#رياضة'), findsOneWidget);
    expect(find.text('#قراية'), findsNothing);
  });

  testWidgets('a search with no hits says so instead of showing nothing', (tester) async {
    final api = _FakeApi();
    await _pump(tester, api);

    await tester.enterText(find.byType(TextField), 'طبخ');
    await tester.pump(const Duration(milliseconds: 500));
    await tester.pumpAndSettle();

    expect(find.text('مفيش نتائج'), findsOneWidget);
  });
}
