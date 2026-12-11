import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/widgets/common.dart';

/// A picture that cannot load must never leave a broken box on the app: the
/// avatar falls back to the person's first letter, the same way it does when
/// they never set a picture at all.
void main() {
  Widget wrap(Widget child) => MaterialApp(home: Scaffold(body: Center(child: child)));

  testWidgets('a person with no picture gets their first letter', (tester) async {
    await tester.pumpWidget(wrap(const Avatar(author: Author(id: 1, name: 'سارة أحمد', username: 'sara'))));

    expect(find.text('س'), findsOneWidget);
    expect(find.byType(Image), findsNothing);
  });

  testWidgets('a picture that fails to load falls back to the letter', (tester) async {
    await tester.pumpWidget(wrap(const Avatar(
      author: Author(id: 2, name: 'منى حسن', username: 'mona', avatar: 'http://127.0.0.1:1/nothing.png'),
    )));

    // The test image loader answers 400, so the error path runs.
    await tester.pumpAndSettle();

    expect(find.text('م'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a person with no name still shows something', (tester) async {
    await tester.pumpWidget(wrap(const Avatar(author: Author(id: 3, name: '', username: 'ghost'))));

    expect(find.text('؟'), findsOneWidget);
  });
}
