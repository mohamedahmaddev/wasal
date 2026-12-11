import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/page_screen.dart';

/// The page header must sit inside the screen. The golden snapshot for this
/// screen is captured a little narrower than the layout, which made the name
/// look cut off; this checks the real bounds instead of a picture.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  @override
  Future<Map<String, dynamic>> pageInfo(String slug) async => {
        'id': 5,
        'name': 'مطعم النيل',
        'slug': slug,
        'category': 'business',
        'about': 'صفحة تجريبية للاختبار',
        'cover': null,
        'followers_count': 240,
        'following': false,
        'mine': false,
      };

  @override
  Future<PostPage> pagePosts(String slug, {int page = 1}) async => PostPage(posts: const [], hasMore: false);
}

void main() {
  testWidgets('the page name and its follower line stay inside the screen', (tester) async {
    tester.view.physicalSize = const Size(390 * 2, 844 * 2);
    tester.view.devicePixelRatio = 2.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final state = AppState(api: _FakeApi())..lang = 'ar';
    state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

    await tester.pumpWidget(MaterialApp(
      home: AppScope(state: state, child: const Directionality(
        textDirection: TextDirection.rtl,
        child: PageScreen(slug: 'nile', name: 'مطعم النيل'),
      )),
    ));
    await tester.pumpAndSettle();

    const width = 390.0;
    for (final finder in [find.text('مطعم النيل'), find.textContaining('متابع')]) {
      final rect = tester.getRect(finder.last);
      expect(rect.left, greaterThanOrEqualTo(-0.5), reason: 'runs off the left edge');
      expect(rect.right, lessThanOrEqualTo(width + 0.5), reason: 'runs off the right edge');
    }

    expect(tester.takeException(), isNull);
  });
}
