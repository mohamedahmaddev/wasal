import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/screens/events_screen.dart';
import 'package:wasal_app/strings.dart';

void main() {
  final ar = T('ar');
  final en = T('en');

  test('a countdown says how long is left, in the reader\'s language', () {
    final inThreeHours = DateTime.now().add(const Duration(hours: 3, minutes: 5));
    expect(eventCountdown(ar, inThreeHours), contains('3'));
    expect(eventCountdown(ar, inThreeHours), contains('ساعة'));
    expect(eventCountdown(en, inThreeHours), contains('in 3 h'));

    final inTwoDays = DateTime.now().add(const Duration(days: 2, minutes: 5));
    expect(eventCountdown(ar, inTwoDays), contains('يوم'));
    expect(eventCountdown(en, inTwoDays), contains('in 2 d'));

    final inTenMinutes = DateTime.now().add(const Duration(minutes: 10, seconds: 30));
    expect(eventCountdown(en, inTenMinutes), contains('min'));
  });

  test('an event that already started has no countdown', () {
    expect(eventCountdown(ar, DateTime.now().subtract(const Duration(minutes: 5))), isEmpty);
    expect(eventCountdown(ar, null), isEmpty);
  });
}
