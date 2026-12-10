import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/push/deep_link.dart';

void main() {
  test('a page address is split into its pieces', () {
    expect(DeepLink.segments('/posts/12'), ['posts', '12']);
    expect(DeepLink.segments('https://wasal-45zl.onrender.com/events/7'), ['events', '7']);
    expect(DeepLink.segments('/chat/@sara_atef'), ['chat', '@sara_atef']);
    expect(DeepLink.segments('/groups/el-shagara/'), ['groups', 'el-shagara']);
    expect(DeepLink.segments('/@sara_atef'), ['@sara_atef']);
  });

  test('an empty or unknown address opens nothing', () {
    expect(DeepLink.segments(null), isEmpty);
    expect(DeepLink.segments(''), isEmpty);
    expect(DeepLink.segments('/'), isEmpty);
  });
}
