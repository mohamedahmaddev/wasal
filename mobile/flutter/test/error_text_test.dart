import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';

/// What a person sees when something fails: the server's own sentence when it
/// answered, one plain line when the failure is technical.
void main() {
  test('the server message is shown as it came', () {
    expect(errorText(ApiException(403, 'مش ممكن تكلم الشخص ده.')), 'مش ممكن تكلم الشخص ده.');
  });

  test('a technical failure gets a plain line, not a Dart exception', () {
    final text = errorText(const SocketException('Connection refused'));
    expect(text, 'حصلت مشكلة، جرّب تاني.');
    expect(text.contains('SocketException'), isFalse);
  });

  test('the caller can pass its own line', () {
    expect(errorText(StateError('x'), fallback: 'مش قادر أحمّل دلوقتي'), 'مش قادر أحمّل دلوقتي');
  });
}
