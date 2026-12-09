import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/widgets/mentions.dart';

/// Tags inside a post body used to be plain text in the app while the website
/// linked them, so a tag you saw in a post was a dead end on the phone.
/// Text wraps what it is given in another span, so the tags sit a level down.
Iterable<TextSpan> _spansOf(InlineSpan root) sync* {
  if (root is! TextSpan) return;
  yield root;
  for (final child in root.children ?? const <InlineSpan>[]) {
    yield* _spansOf(child);
  }
}

void main() {
  testWidgets('a #tag in a body can be tapped and arrives lower-case', (tester) async {
    String? tapped;
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: MentionText('كلام عن #Flutter و @sara', onTapTag: (tag) => tapped = tag),
      ),
    ));

    final rich = tester
        .widgetList<RichText>(find.byType(RichText))
        .firstWhere((r) => r.text.toPlainText().contains('#Flutter'));
    final span = _spansOf(rich.text).firstWhere((s) => s.text == '#Flutter');

    (span.recognizer! as TapGestureRecognizer).onTap!();

    expect(tapped, 'flutter');
  });

  testWidgets('a mention still taps as a person', (tester) async {
    String? user;
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: MentionText('شكرًا @sara على الكلام', onTapUser: (name) => user = name),
      ),
    ));

    final rich = tester
        .widgetList<RichText>(find.byType(RichText))
        .firstWhere((r) => r.text.toPlainText().contains('@sara'));
    final span = _spansOf(rich.text).firstWhere((s) => s.text == '@sara');

    (span.recognizer! as TapGestureRecognizer).onTap!();

    expect(user, 'sara');
  });
}
