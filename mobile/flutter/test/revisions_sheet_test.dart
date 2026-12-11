import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/widgets/revisions_sheet.dart';

/// An edited post keeps its older wordings; the website lists them under the
/// post, so the phone lists them in a sheet.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  int askedFor = 0;
  List<PostRevision> rows = const [];
  bool fail = false;

  @override
  Future<List<PostRevision>> revisions(int postId) async {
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
            onPressed: () => showRevisionsSheet(context, postId: 42),
            child: const Text('open'),
          ),
        ),
      ),
    ),
  ));
}

void main() {
  testWidgets('lists the older wordings of the post', (tester) async {
    final api = _FakeApi()
      ..rows = [
        PostRevision(body: 'النسخة القديمة', at: DateTime(2026, 12, 1)),
        PostRevision(body: 'نسخة أقدم', at: DateTime(2026, 11, 20)),
      ];

    await _pump(tester, api);
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    expect(api.askedFor, 42);
    expect(find.text('النسخ القديمة'), findsOneWidget);
    expect(find.text('النسخة القديمة'), findsOneWidget);
    expect(find.text('نسخة أقدم'), findsOneWidget);
  });

  testWidgets('says so when there is nothing older', (tester) async {
    await _pump(tester, _FakeApi());
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    expect(find.text('مفيش نسخ قديمة محفوظة.'), findsOneWidget);
  });

  testWidgets('offers a retry when the request fails', (tester) async {
    final api = _FakeApi()..fail = true;

    await _pump(tester, api);
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    expect(find.text('مفيش نسخ قديمة محفوظة.'), findsNothing);

    api.fail = false;
    api.rows = [PostRevision(body: 'نسخة')];
    await tester.tap(find.text('جرب تاني'));
    await tester.pumpAndSettle();

    expect(find.text('نسخة'), findsOneWidget);
  });
}
