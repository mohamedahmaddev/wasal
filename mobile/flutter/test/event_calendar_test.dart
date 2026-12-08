import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';

void main() {
  test('the calendar link is built from the site root, not the api path', () {
    final api = ApiClient(baseUrl: 'https://wasal.example/api/v1');

    expect(api.webBase, 'https://wasal.example');
    expect('${api.webBase}/events/7/calendar.ics', 'https://wasal.example/events/7/calendar.ics');
  });

  test('a trailing slash on the api path does not leave a double slash', () {
    final api = ApiClient(baseUrl: 'https://wasal.example/api/v1/');

    expect(api.webBase, 'https://wasal.example');
  });
}
