import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/push/deep_link.dart';
import 'package:wasal_app/screens/alerts_screen.dart';
import 'package:wasal_app/screens/calls_screen.dart';

void main() {
  test('a page address is split into its pieces', () {
    expect(DeepLink.segments('/posts/12'), ['posts', '12']);
    expect(DeepLink.segments('https://wasal-45zl.onrender.com/events/7'), ['events', '7']);
    expect(DeepLink.segments('/chat/@sara_atef'), ['chat', '@sara_atef']);
    expect(DeepLink.segments('/groups/el-shagara/'), ['groups', 'el-shagara']);
    expect(DeepLink.segments('/@sara_atef'), ['@sara_atef']);
    // A missed call carries a query, and the page it opens is the call list.
    expect(DeepLink.segments('/calls?filter=missed'), ['calls']);
  });

  test('a bell tap opens the page it names', () async {
    final api = ApiClient(token: 'test');

    expect(await DeepLink.pageFor(api, DeepLink.segments('/notifications')), isA<AlertsScreen>());
    expect(await DeepLink.pageFor(api, DeepLink.segments('/calls?filter=missed')), isA<CallsScreen>());
    expect(await DeepLink.pageFor(api, DeepLink.segments('/nothing-here/1')), isNull);
  });

  test('an empty or unknown address opens nothing', () {
    expect(DeepLink.segments(null), isEmpty);
    expect(DeepLink.segments(''), isEmpty);
    expect(DeepLink.segments('/'), isEmpty);
  });
}
