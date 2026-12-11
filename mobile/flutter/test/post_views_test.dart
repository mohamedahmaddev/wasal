import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/post_screen.dart';

/// A post that people read shows how many did, next to its comments.
class _FakeApi extends ApiClient {
  _FakeApi(this.seeded) : super(baseUrl: 'http://localhost/api/v1');

  final Post seeded;



  @override
  Future<Post> post(int id) async => seeded;

  @override
  Future<List<Comment>> comments(int postId, {String sort = 'oldest'}) async => const [];
}

void main() {
  testWidgets('the reader count shows on a post that has readers', (tester) async {
    final post = Post(
      id: 5,
      body: 'بوست',
      author: const Author(id: 2, name: 'سارة أحمد', username: 'sara_ahmed'),
      comments: 2,
      views: 14,
      createdAt: DateTime(2026, 12, 1),
    );

    final state = AppState(api: _FakeApi(post))..lang = 'ar';
    state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

    await tester.pumpWidget(AppScope(
      state: state,
      child: MaterialApp(home: PostScreen(postId: 5, initial: post)),
    ));
    await tester.pumpAndSettle();

    expect(find.text('14'), findsOneWidget);
    expect(find.byIcon(Icons.visibility_outlined), findsOneWidget);
  });

  testWidgets('a post nobody opened yet shows no reader count', (tester) async {
    final post = Post(
      id: 6,
      body: 'بوست',
      author: const Author(id: 2, name: 'سارة أحمد', username: 'sara_ahmed'),
      comments: 1,
      createdAt: DateTime(2026, 12, 1),
    );

    final state = AppState(api: _FakeApi(post))..lang = 'ar';
    state.me = const Author(id: 1, name: 'محمد', username: 'mohamed');

    await tester.pumpWidget(AppScope(
      state: state,
      child: MaterialApp(home: PostScreen(postId: 6, initial: post)),
    ));
    await tester.pumpAndSettle();

    expect(find.byIcon(Icons.visibility_outlined), findsNothing);
  });
}
