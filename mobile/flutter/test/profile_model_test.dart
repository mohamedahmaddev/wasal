import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/models.dart';

void main() {
  test('a profile carries how many people you both follow', () {
    final profile = Profile.fromJson({
      'id': 2,
      'name': 'Target Person',
      'username': 'target',
      'is_me': false,
      'mutual': 3,
    });

    expect(profile.mutual, 3);
  });

  test('an old payload without the field still parses', () {
    final profile = Profile.fromJson({'id': 2, 'name': 'Target', 'username': 'target'});

    expect(profile.mutual, 0);
  });
}
