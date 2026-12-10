import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/widgets/likers_sheet.dart';

/// Who liked a post is a list the website shows under the post; the phone shows
/// it in a sheet when the number is tapped.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  int askedFor = 0;
  List<Author> rows = const [];
  bool fail = false;

  @override
  Future<List<Author>> likers(int postId) async {
    askedFor = postId;
    if (fail) throw ApiException(500, 'السيرفر مش متاح دلوقتي.');
    return rows;
  }
}

Future<void> _pump(WidgetTester tester, _FakeApi api) async {
  final state = AppState(api: api)..lang = 'ar';
  state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

  await tester.pumpWidget(AppScope(
    state: state,
    child: MaterialApp(
      home: Scaffold(
        body: Builder(
          builder: (context) => TextButton(
            onPressed: () => showLikersSheet(context, postId: 42, count: 2),
            child: const Text('open'),
          ),
        ),
      ),
    ),
  ));
  await tester.tap(find.text('open'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('the sheet lists who liked the post', (tester) async {
    final api = _FakeApi()
      ..rows = const [
        Author(id: 7, name: 'سارة أحمد', username: 'sara_ahmed'),
        Author(id: 8, name: 'يوسف كمال', username: 'youssef_kamal'),
      ];

    await _pump(tester, api);

    expect(api.askedFor, 42);
    expect(find.text('اللي عملوا لايك · 2'), findsOneWidget);
    expect(find.text('سارة أحمد'), findsOneWidget);
    expect(find.text('@youssef_kamal'), findsOneWidget);
  });

  testWidgets('an empty list says so instead of showing a blank sheet', (tester) async {
    await _pump(tester, _FakeApi());

    expect(find.text('محدش عمل لايك لسه.'), findsOneWidget);
  });

  testWidgets('a failed load offers a retry', (tester) async {
    final api = _FakeApi()..fail = true;
    await _pump(tester, api);

    expect(find.text('جرب تاني'), findsOneWidget);
  });
}
