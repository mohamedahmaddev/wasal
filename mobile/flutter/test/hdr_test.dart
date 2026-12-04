import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/theme.dart';

void main() {
  testWidgets('header row', (tester) async {
    tester.view.physicalSize = const Size(390 * 2, 300 * 2);
    tester.view.devicePixelRatio = 2.0;
    addTearDown(tester.view.resetPhysicalSize);
    await tester.pumpWidget(MaterialApp(
      theme: wasalTheme(Brightness.dark),
      home: Scaffold(
        backgroundColor: const Color(0xFF0B0A12),
        body: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
          child: Row(
            children: const [
              AppLogo(size: 30),
              SizedBox(width: 9),
              Wordmark(size: 22),
              Spacer(),
              GlassIconButton(icon: Icons.search_rounded, onPressed: null),
            ],
          ),
        ),
      ),
    ));
    await tester.pumpAndSettle();
    await tester.runAsync(() async {
      await precacheImage(const AssetImage('assets/logo.png'), tester.element(find.byType(MaterialApp)));
    });
    await tester.pumpAndSettle();
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/hdr.png'));
  });
}
