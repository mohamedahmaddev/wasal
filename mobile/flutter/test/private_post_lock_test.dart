import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/post_screen.dart';
import 'package:wasal_app/strings.dart';

/// A private account's post answers 403 for anyone it did not approve, so the
/// screen has to say why instead of showing it as a network failure.
class _LockedApi extends ApiClient {
  _LockedApi() : super(baseUrl: 'http://localhost/api/v1');

  @override
  Future<Post> post(int id) async => throw ApiException(403, 'private');

  @override
  Future<List<Comment>> comments(int postId, {String sort = 'oldest'}) async => throw ApiException(403, 'private');
}

void main() {
  testWidgets('a locked post says why it is locked', (tester) async {
    final state = AppState(api: _LockedApi())..lang = 'ar';

    await tester.pumpWidget(AppScope(
      state: state,
      child: const MaterialApp(home: PostScreen(postId: 7)),
    ));
    await tester.pumpAndSettle();

    expect(find.text(T('ar')('postsArePrivate')), findsOneWidget);
  });
}
