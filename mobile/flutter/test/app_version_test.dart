import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/app_version.dart';

/// The number in settings must be the number that was built.
void main() {
  test('the version shown in settings matches pubspec.yaml', () {
    final pubspec = File('pubspec.yaml').readAsStringSync();
    final match = RegExp(r'^version:\s*([0-9]+\.[0-9]+\.[0-9]+)', multiLine: true).firstMatch(pubspec);

    expect(match, isNotNull, reason: 'pubspec.yaml has no version');
    expect(appVersion, match!.group(1), reason: 'settings would show a version the phone is not running');
  });
}
