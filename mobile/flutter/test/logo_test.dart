import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/theme.dart';

void main() {
  testWidgets('logo renders', (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        appBar: AppBar(title: const Text('x'), leading: const AppLogo(size: 30)),
        body: const Center(child: AppLogo(size: 80)),
      ),
    ));
    await tester.pumpAndSettle();
    await tester.runAsync(() async {
      await precacheImage(const AssetImage('assets/logo.png'),
          tester.element(find.byType(MaterialApp)));
    });
    await tester.pumpAndSettle();
    // ignore: avoid_print
    print('EXCEPTION: ${tester.takeException()}');
    await expectLater(
        find.byType(MaterialApp), matchesGoldenFile('goldens/logo.png'));
  });
}
