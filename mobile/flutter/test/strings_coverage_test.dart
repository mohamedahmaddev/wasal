import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// A missing word shows the raw key on screen ("twoFactorManage" instead of
/// "إدارة"), which is exactly the kind of thing nobody notices until it ships.
/// This reads the source, so a new key must land in both languages.
void main() {
  test('every word the app asks for exists in Arabic and English', () {
    final strings = File('lib/strings.dart').readAsStringSync();
    final arStart = strings.indexOf('static const _ar');
    final enStart = strings.indexOf('static const _en');

    final keyPattern = RegExp(r"^\s*'([A-Za-z0-9_]+)':", multiLine: true);
    final ar = keyPattern.allMatches(strings.substring(arStart, enStart)).map((m) => m.group(1)!).toSet();
    final en = keyPattern.allMatches(strings.substring(enStart)).map((m) => m.group(1)!).toSet();

    final used = <String>{};
    final callPattern = RegExp(r"\bt\('([A-Za-z0-9_]+)'\)");
    for (final entity in Directory('lib').listSync(recursive: true)) {
      if (entity is! File || !entity.path.endsWith('.dart')) continue;
      used.addAll(callPattern.allMatches(entity.readAsStringSync()).map((m) => m.group(1)!));
    }

    expect(used.difference(ar), isEmpty, reason: 'missing from Arabic');
    expect(used.difference(en), isEmpty, reason: 'missing from English');
    expect(ar.difference(en), isEmpty, reason: 'Arabic-only keys');
    expect(en.difference(ar), isEmpty, reason: 'English-only keys');
  });
}
