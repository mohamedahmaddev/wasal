// End-to-end check of the app's own ApiClient against the live wasal API.
// Run: dart run tool/live_check.dart
import 'dart:io';

import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/models.dart';

int _pass = 0;
int _fail = 0;

void check(String name, bool ok, [String extra = '']) {
  stdout.writeln('${ok ? 'PASS' : 'FAIL'}  $name${extra.isEmpty ? '' : '  [$extra]'}');
  if (ok) {
    _pass++;
  } else {
    _fail++;
  }
}

List<String> _creds(String path) => File(path).readAsLinesSync().where((l) => l.trim().isNotEmpty).toList();

int _answer(String question) {
  final parts = question.split('+');
  return int.parse(parts[0].trim()) + int.parse(parts[1].trim());
}

Future<Author> _login(ApiClient api, String user, String password) async {
  Object? last;
  for (var attempt = 1; attempt <= 3; attempt++) {
    try {
      final challenge = await api.challenge();
      await Future<void>.delayed(const Duration(seconds: 4)); // the server rejects challenges younger than 3s
      return await api.login(login: user, password: password, challenge: challenge.token, captcha: _answer(challenge.question));
    } catch (e) {
      last = e;
      stdout.writeln('  (login attempt $attempt failed: $e)');
      await Future<void>.delayed(const Duration(seconds: 5));
    }
  }
  throw Exception('login failed: $last');
}

Future<void> main() async {
  final a = _creds('/tmp/live_a.txt');
  final b = _creds('/tmp/live_b.txt');

  final apiA = ApiClient();
  final apiB = ApiClient();
  int? postId;
  int? messageId;

  try {
    final meA = await _login(apiA, a[0], a[1]);
    check('A login', meA.username == a[0], 'id=${meA.id}');
    check('A me()', (await apiA.me()).username == a[0]);
  } catch (e) {
    check('A login', false, '$e');
  }

  try {
    final feed = await apiA.feed();
    check('A feed page 1', true, 'posts=${feed.posts.length} hasMore=${feed.hasMore}');
    final explore = await apiA.explore();
    check('A explore', true, 'posts=${explore.posts.length}');
  } catch (e) {
    check('A feed', false, '$e');
  }

  try {
    final post = await apiA.createPost('بوست اختبار من تطبيق فلاتر — هيتحذف بعد الاختبار');
    postId = post.id;
    check('A create post', post.id > 0, 'id=${post.id}');
    final like = await apiA.like(post.id);
    check('A like', like.liked && like.count >= 1, 'count=${like.count}');
    final unlike = await apiA.like(post.id);
    check('A unlike', !unlike.liked, 'count=${unlike.count}');
    final comment = await apiA.addComment(post.id, 'تعليق اختبار');
    check('A comment', comment.comment.id > 0 && comment.count >= 1, 'count=${comment.count}');
    final detail = await apiA.post(post.id);
    check('A post detail', detail.comments >= 1 && detail.body.contains('فلاتر'), 'comments=${detail.comments}');
    final list = await apiA.comments(post.id);
    check('A comments list', list.isNotEmpty, 'n=${list.length}');
  } catch (e) {
    check('A post/like/comment', false, '$e');
  }

  try {
    final meB = await _login(apiB, b[0], b[1]);
    check('B login', meB.username == b[0], 'id=${meB.id}');
    final sent = await apiA.send(b[0], 'رسالة اختبار من فلاتر', clientId: 'live-${DateTime.now().millisecondsSinceEpoch}');
    messageId = sent.id;
    check('A send chat', sent.id > 0 && sent.mine, 'id=${sent.id}');
    final counts = await apiB.counts();
    check('B unread counts', counts.messages >= 1 && counts.notifications >= 1,
        'msgs=${counts.messages} alerts=${counts.notifications}');
    final inbox = await apiB.messages(a[0]);
    check('B receives chat', inbox.any((m) => m.id == sent.id), 'n=${inbox.length}');
    final afterRead = await apiB.counts();
    check('B counts clear after reading', afterRead.messages == 0, 'msgs=${afterRead.messages}');
    final alerts = await apiB.alerts();
    check('B alerts', alerts.isNotEmpty, 'n=${alerts.length} first="${alerts.isEmpty ? '' : alerts.first.message}"');
    final poll = await apiA.messages(b[0], after: sent.id);
    check('A poll after id', poll.isEmpty || poll.every((m) => m.id > sent.id), 'n=${poll.length}');
    final conv = await apiA.conversations();
    check('A conversations', conv.any((c) => c.partner.username == b[0]), 'n=${conv.length}');
    final first = await apiA.send(b[0], 'رسالة تكرار', clientId: 'live-dup-1');
    final again = await apiA.send(b[0], 'رسالة تكرار', clientId: 'live-dup-1');
    check('A client_id is idempotent', first.id == again.id, 'first=${first.id} again=${again.id}');
  } catch (e) {
    check('chat block', false, '$e');
  }

  try {
    final profile = await apiA.profile(b[0]);
    check('A profile B', profile.author.username == b[0], 'posts=${profile.posts} followers=${profile.followers}');
    final followed = await apiA.follow(b[0]);
    final unfollowed = await apiA.follow(b[0]);
    check('A follow/unfollow', followed != unfollowed, 'follow=$followed then=$unfollowed');
    final mine = await apiA.profile(a[0]);
    check('A own profile', mine.isMe, 'posts=${mine.posts}');
  } catch (e) {
    check('profile block', false, '$e');
  }

  // Real account, read-only: no writes, nothing visible to anyone.
  final real = ApiClient(token: _creds('/tmp/live_real.txt').first);
  try {
    final me = await real.me();
    check('real account me()', me.username == 'mohamed', 'id=${me.id}');
    final feed = await real.feed();
    check('real account feed', true, 'posts=${feed.posts.length}');
    final counts = await real.counts();
    check('real account counts', true, 'msgs=${counts.messages} alerts=${counts.notifications}');
    final alerts = await real.alerts();
    check('real account alerts', true, 'n=${alerts.length}');
    final chats = await real.conversations();
    check('real account chats', true, 'n=${chats.length}');
    final profile = await real.profile('mohamed');
    check('real account profile', profile.isMe, 'posts=${profile.posts} followers=${profile.followers}');
    final other = await real.profile('sara_ahmed');
    check('real account view other profile', other.author.username == 'sara_ahmed', 'posts=${other.posts}');
  } catch (e) {
    check('real account read-only', false, '$e');
  }

  try {
    await apiA.logout();
    final revoked = await apiA.counts();
    check('A logout revokes token', false, 'still authorized: $revoked');
  } on ApiException catch (e) {
    check('A logout revokes token', e.status == 401, 'status=${e.status}');
  }

  stdout.writeln('\nSUMMARY pass=$_pass fail=$_fail postId=$postId messageId=$messageId');
  exit(_fail == 0 ? 0 : 1);
}
