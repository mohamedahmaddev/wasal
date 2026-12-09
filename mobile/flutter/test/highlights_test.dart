import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/highlights_screen.dart';

/// The app could create a highlight but never take one down again, so the
/// long-press menu has to reach the API and tell the profile to reload.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  int? deleted;

  @override
  Future<void> deleteHighlight(int id) async {
    deleted = id;
  }
}

void main() {
  testWidgets('the owner deletes a highlight from the profile row', (tester) async {
    final api = _FakeApi();
    final state = AppState(api: api)..lang = 'ar';
    var changed = 0;

    await tester.pumpWidget(AppScope(
      state: state,
      child: MaterialApp(
        home: Scaffold(
          body: HighlightsRow(
            highlights: [Highlight(id: 7, title: 'الرحلة')],
            isMe: true,
            onOpen: (_) {},
            onAdd: () {},
            onChanged: () => changed++,
          ),
        ),
      ),
    ));

    await tester.longPress(find.text('الرحلة'));
    await tester.pumpAndSettle();

    // The menu offers both things the owner can do with a pin.
    expect(find.text('تغيير الغلاف'), findsOneWidget);
    await tester.tap(find.text('حذف'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('حذف').last);
    await tester.pumpAndSettle();

    expect(api.deleted, 7);
    expect(changed, 1);
  });

  testWidgets('somebody else\'s row has no owner menu', (tester) async {
    final api = _FakeApi();
    final state = AppState(api: api)..lang = 'ar';

    await tester.pumpWidget(AppScope(
      state: state,
      child: MaterialApp(
        home: Scaffold(
          body: HighlightsRow(
            highlights: [Highlight(id: 7, title: 'الرحلة')],
            isMe: false,
            onOpen: (_) {},
            onAdd: () {},
          ),
        ),
      ),
    ));

    await tester.longPress(find.text('الرحلة'));
    await tester.pumpAndSettle();

    expect(find.text('حذف'), findsNothing);
    expect(api.deleted, isNull);
  });
}
