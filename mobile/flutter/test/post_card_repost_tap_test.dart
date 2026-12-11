import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/widgets/post_card.dart';

/// The repost number on a card opens the list of who reposted, the same way the
/// like number opens the likers.
class _FakeApi extends ApiClient {
  _FakeApi() : super(baseUrl: 'http://localhost/api/v1');

  int askedFor = 0;

  @override
  Future<List<Author>> reposters(int postId) async {
    askedFor = postId;
    return const [Author(id: 9, name: 'منى حسن', username: 'mona_hassan')];
  }
}

void main() {
  testWidgets('tapping the repost count opens the reposters sheet', (tester) async {
    final api = _FakeApi();
    final state = AppState(api: api)..lang = 'ar';
    state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

    final post = Post(
      id: 77,
      body: 'بوست',
      author: const Author(id: 2, name: 'سارة أحمد', username: 'sara_ahmed'),
      createdAt: DateTime(2026, 12, 1),
      reposts: 3,
    );

    await tester.pumpWidget(AppScope(
      state: state,
      child: MaterialApp(
        home: Scaffold(body: SingleChildScrollView(child: PostCard(post: post))),
      ),
    ));
    await tester.pumpAndSettle();

    await tester.tap(find.text('3').first);
    await tester.pumpAndSettle();

    expect(api.askedFor, 77);
    expect(find.text('اللي عملوا ريبوست · 3'), findsOneWidget);
    expect(find.text('منى حسن'), findsOneWidget);
  });
}
