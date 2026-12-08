// Every Arabic string needs an English twin, or the toggle silently shows
// Arabic on an English phone.
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('the Arabic and English string maps have the same keys', () {
    final source = File('lib/strings.dart').readAsStringSync();
    final split = source.indexOf('static const _en');

    Set<String> keysOf(String text) => RegExp(
      r"^\s*'([a-zA-Z0-9_]+)':",
      multiLine: true,
    ).allMatches(text).map((m) => m.group(1)!).toSet();

    final arabic = keysOf(
      source.substring(source.indexOf('static const _ar'), split),
    );
    final english = keysOf(source.substring(split));

    expect(
      arabic.difference(english),
      isEmpty,
      reason: 'Arabic keys with no English',
    );
    expect(
      english.difference(arabic),
      isEmpty,
      reason: 'English keys with no Arabic',
    );
  });
}
