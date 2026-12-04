// Renders the real screens with real Arabic fonts and writes PNG snapshots.
// Run with: flutter test --update-goldens test/screens_test.dart
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/main.dart';
import 'package:wasal_app/models.dart';

const _fontDir = '/usr/share/fonts/truetype/noto';
const _iconFont = '/downloads/flutter-dev/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf';

Future<void> _loadFont(String family, List<String> paths) async {
  final loader = FontLoader(family);
  for (final path in paths) {
    final file = File(path);
    if (file.existsSync()) {
      loader.addFont(Future.value(ByteData.view(file.readAsBytesSync().buffer)));
    }
  }
  await loader.load();
}

Future<void> _loadFonts() async {
  await _loadFont('NotoSans', [
    '$_fontDir/NotoSans-Regular.ttf',
    '$_fontDir/NotoSans-Medium.ttf',
    '$_fontDir/NotoSans-SemiBold.ttf',
    '$_fontDir/NotoSans-Bold.ttf',
  ]);
  await _loadFont('NotoSansArabic', [
    '$_fontDir/NotoSansArabic-Regular.ttf',
    '$_fontDir/NotoSansArabic-Medium.ttf',
    '$_fontDir/NotoSansArabic-SemiBold.ttf',
    '$_fontDir/NotoSansArabic-Bold.ttf',
  ]);
  await _loadFont('MaterialIcons', [_iconFont]);
}

final _me = const Author(id: 1, name: 'محمد أحمد', username: 'mohamed', bio: 'بابني وصل وبتعلم كل يوم.');
final _sara = const Author(id: 2, name: 'سارة أحمد', username: 'sara_ahmed');
final _ali = const Author(id: 3, name: 'أحمد علي', username: 'ahmed_ali');

class _DemoApi extends ApiClient {
  _DemoApi() : super(baseUrl: 'http://localhost/api/v1') {
    token = 'demo-token';
  }

  @override
  Future<Challenge> challenge() async => const Challenge(question: '4 + 5', token: 'demo');

  @override
  Future<Author> me() async => _me;

  @override
  Future<PostPage> feed({String sort = 'top', int page = 1}) async => PostPage(
        posts: [
          Post(
            id: 1,
            body: 'أول بوست من تطبيق وصل الجديد. التطبيق بقى Flutter وبيشتغل على نفس الـ API.',
            author: _me,
            likes: 12,
            comments: 3,
            likedByMe: true,
            createdAt: DateTime.now().subtract(const Duration(minutes: 6)),
          ),
          Post(
            id: 2,
            body: 'مين جرب الشات الجديد؟ الرسائل بتوصل لحظيًا والقراءة بتتعلّم بسرعة.',
            author: _sara,
            likes: 8,
            comments: 1,
            createdAt: DateTime.now().subtract(const Duration(hours: 2)),
          ),
          Post(
            id: 3,
            body: 'فكرة حلوة إن الواجهة عربية RTL من الأول، والإنجليزي اختياري.',
            author: _ali,
            likes: 5,
            createdAt: DateTime.now().subtract(const Duration(hours: 7)),
          ),
        ],
        page: 1,
        hasMore: false,
      );

  @override
  Future<PostPage> explore({int page = 1}) => feed(page: page);

  @override
  Future<PostPage> profilePosts(String username, {int page = 1}) => feed(page: page);

  @override
  Future<List<Conversation>> conversations() async => [
        Conversation(
          partner: _sara,
          snippet: 'تمام، هبص على التحديث وأقولك',
          at: DateTime.now().subtract(const Duration(minutes: 4)),
          unread: 2,
        ),
        Conversation(
          partner: _ali,
          snippet: 'أنت: البيلد خلص خلاص',
          mine: true,
          at: DateTime.now().subtract(const Duration(hours: 1)),
        ),
      ];

  @override
  Future<List<ChatMessage>> messages(String username, {int after = 0}) async => [
        ChatMessage(
          id: 1,
          body: 'إزيك، التطبيق شغال عندك؟',
          mine: false,
          createdAt: DateTime.now().subtract(const Duration(minutes: 12)),
        ),
        ChatMessage(
          id: 2,
          body: 'أه شغال تمام، لسه بجرب الشات',
          mine: true,
          read: true,
          createdAt: DateTime.now().subtract(const Duration(minutes: 9)),
        ),
        ChatMessage(
          id: 3,
          body: 'تمام، هبص على التحديث وأقولك',
          mine: false,
          createdAt: DateTime.now().subtract(const Duration(minutes: 4)),
        ),
      ];

  @override
  Future<List<AppAlert>> alerts() async => [
        AppAlert(
          id: 'a1',
          message: 'سارة أحمد عملت لايك على البوست بتاعك',
          createdAt: DateTime.now().subtract(const Duration(minutes: 3)),
        ),
        AppAlert(
          id: 'a2',
          message: 'أحمد علي بعتلك رسالة',
          createdAt: DateTime.now().subtract(const Duration(minutes: 40)),
          read: true,
        ),
      ];

  @override
  Future<Profile> profile(String username) async => Profile(
        author: username == 'mohamed' ? _me : _sara,
        posts: 24,
        followers: 132,
        following: 41,
        isMe: username == 'mohamed',
      );

  @override
  Future<Post> post(int id) async => (await feed()).posts.first;

  @override
  Future<List<Comment>> comments(int postId) async => [
        Comment(
          id: 1,
          postId: postId,
          body: 'جامد جدًا، الشات بقى أسرع بكتير',
          author: _sara,
          createdAt: DateTime.now().subtract(const Duration(minutes: 9)),
        ),
        Comment(
          id: 2,
          postId: postId,
          body: 'تسلم! لسه بشتغل على الإشعارات',
          author: _me,
          parentId: 1,
          replyTo: 'sara_ahmed',
          createdAt: DateTime.now().subtract(const Duration(minutes: 7)),
        ),
        Comment(
          id: 3,
          postId: postId,
          body: 'مستنية أشوفها',
          author: _sara,
          parentId: 2,
          replyTo: 'mohamed',
          createdAt: DateTime.now().subtract(const Duration(minutes: 5)),
        ),
        Comment(
          id: 4,
          postId: postId,
          body: 'وأنا كمان',
          author: _ali,
          parentId: 3,
          replyTo: 'sara_ahmed',
          createdAt: DateTime.now().subtract(const Duration(minutes: 3)),
        ),
      ];

  @override
  Future<({int messages, int notifications})> counts() async => (messages: 2, notifications: 1);
}

Future<void> _pumpApp(WidgetTester tester, AppState state) async {
  tester.view.physicalSize = const Size(390 * 2, 844 * 2);
  tester.view.devicePixelRatio = 2.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(WasalApp(
    state: state,
    fontFamily: 'NotoSans',
    fontFamilyFallback: const ['NotoSansArabic'],
  ));
  await tester.pumpAndSettle();
  // Decode the logo asset so it actually paints in the golden snapshot.
  await tester.runAsync(() async {
    await precacheImage(
      const AssetImage('assets/logo.png'),
      tester.element(find.byType(WasalApp)),
    );
  });
  await tester.pumpAndSettle();
}

void main() {
  setUpAll(_loadFonts);
  setUp(() => SharedPreferences.setMockInitialValues({}));

  testWidgets('login snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    await _pumpApp(tester, state);
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/01-login.png'));
  });

  testWidgets('signup snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    await _pumpApp(tester, state);
    await tester.tap(find.text('معندكش حساب؟'));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/08-signup.png'));
  });

  testWidgets('feed snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/02-feed.png'));
  });

  testWidgets('chats and conversation snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/03-chats.png'));

    await tester.tap(find.text('سارة أحمد'));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/04-conversation.png'));
  });

  testWidgets('alerts snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.notifications_none_rounded));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/05-alerts.png'));
  });

  testWidgets('profile snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/06-profile.png'));
  });

  testWidgets('post thread snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.textContaining('أول بوست').first);
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/09-post.png'));
  });

  testWidgets('english login snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    await state.setLang('en');
    await state.setDark(false);
    await _pumpApp(tester, state);
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/07-login-en.png'));
  });
}
