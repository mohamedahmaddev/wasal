// Renders the real screens with real Arabic fonts and writes PNG snapshots.
// Run with: flutter test --update-goldens test/screens_test.dart
import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wasal_app/api/api_client.dart';
import 'package:wasal_app/app_state.dart';
import 'package:wasal_app/strings.dart';
import 'package:wasal_app/main.dart';
import 'package:wasal_app/models.dart';
import 'package:wasal_app/screens/settings_screen.dart';
import 'package:wasal_app/upload_queue.dart';
import 'package:wasal_app/screens/follow_requests_screen.dart';
import 'package:wasal_app/screens/close_friends_screen.dart';
import 'package:wasal_app/theme.dart';
import 'package:wasal_app/widgets/suggested_people.dart';
import 'package:wasal_app/widgets/trending_tags.dart';

const _fontDir = '/usr/share/fonts/truetype/noto';
const _iconFonts = [
  '/downloads/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
  '/downloads/flutter-dev/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
  '/opt/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
];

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
  await _loadFont('MaterialIcons', _iconFonts);
}

final _me = const Author(id: 1, name: 'محمد أحمد', username: 'mohamed', bio: 'بابني وصل وبتعلم كل يوم.');
final _sara = const Author(id: 2, name: 'سارة أحمد', username: 'sara_ahmed');
final _ali = const Author(id: 3, name: 'أحمد علي', username: 'ahmed_ali');

class _DemoApi extends ApiClient {
  /// Goldens that include the feed hide the next-event card: its
  /// countdown is relative to today, so it would go stale overnight.
  bool hideEvents = false;

  _DemoApi() : super(baseUrl: 'http://localhost/api/v1') {
    token = 'demo-token';
  }

  @override
  Future<Challenge> challenge() async => const Challenge(question: '4 + 5', token: 'demo');

  @override
  Future<Author> me() async => _me;

  @override
  Future<PostPage> feed({String sort = 'top', int page = 1, bool fromCacheOnly = false}) async => PostPage(
        posts: [
          Post(
            id: 4,
            body: 'اقتباس من التطبيق: الكلام ده فوق البوست الأصلي.',
            author: _me,
            reposts: 2,
            repostedByMe: true,
            repostOf: Post(
              id: 3,
              body: 'فكرة حلوة إن الواجهة عربية RTL من الأول، والإنجليزي اختياري.',
              author: _ali,
              likes: 5,
              createdAt: DateTime.now().subtract(const Duration(hours: 7)),
            ),
            createdAt: DateTime.now().subtract(const Duration(minutes: 1)),
          ),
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

  bool stepsHidden = false;

  @override
  Future<Map<String, dynamic>> firstSteps() async => {
        'hidden': stepsHidden,
        'done': 1,
        'total': 4,
        'complete': false,
        'steps': [
          {'key': 'photo', 'done': true},
          {'key': 'bio', 'done': false},
          {'key': 'people', 'done': false},
          {'key': 'post', 'done': false},
        ],
      };

  @override
  Future<void> setFirstStepsHidden(bool hidden) async {
    stepsHidden = hidden;
  }

  @override
  Future<PostPage> explore({int page = 1}) => feed(page: page);

  @override
  Future<({
    List<Author> users,
    List<Post> posts,
    List<({String name, int count})> hashtags,
    List<({String slug, String name, int count, String? subtitle})> groups,
    List<({String slug, String name, int count, String? subtitle})> pages,
    List<({int id, String title, String when, String? place})> events,
  })> search(String q) async => (
        users: [_ali],
        posts: [Post(id: 9, body: 'بوست في البحث', author: _ali)],
        hashtags: [(name: 'وصال', count: 3)],
        groups: [(slug: 'g1', name: 'جروب البحث', count: 2, subtitle: null)],
        pages: [(slug: 'p1', name: 'صفحة البحث', count: 5, subtitle: null)],
        events: [(id: 3, title: 'مناسبة في البحث', when: '2026-12-20T19:00:00+02:00', place: 'الزقازيق')],
      );

  String lastHashtagSort = 'latest';

  @override
  Future<PostPage> hashtagPosts(String name, {int page = 1, String sort = 'latest'}) {
    lastHashtagSort = sort;
    return Future.value(PostPage(posts: [Post(id: 11, body: 'بوست الهاشتاج', author: _ali)]));
  }

  @override
  Future<({bool following, int followers})> hashtagTag(String name) async => (following: false, followers: 4);

  bool lastProfileMedia = false;
  final List<String> profileSorts = [];

  @override
  Future<PostPage> profilePosts(String username, {int page = 1, bool media = false, bool top = false}) {
    if (top) profileSorts.add('top');
    lastProfileMedia = media;
    if (!media) return feed(page: page);
    return Future.value(PostPage(posts: [
      Post(id: 7, body: 'صورة من الوسائط', author: _me, image: 'https://example.test/a.jpg'),
      Post(id: 8, body: 'صورة تانية من الوسائط', author: _me, image: 'https://example.test/b.jpg'),
    ]));
  }

  Map<String, dynamic> _groupRow(String name, String slug, int members, String privacy) => {
        'id': slug.hashCode.abs(),
        'name': name,
        'slug': slug,
        'description': 'جروب للكلام الحر عن $name',
        'privacy': privacy,
        'cover': null,
        'owner': {'id': 3, 'name': 'أحمد علي', 'username': 'ahmed_ali', 'avatar': null},
        'members': members,
        'is_member': false,
        'my_role': null,
        'requested': false,
        'created_at': DateTime.now().toIso8601String(),
      };

  @override
  Future<({List<Map<String, dynamic>> mine, List<Map<String, dynamic>> discover})> groups({String q = ''}) async => (
        mine: [_groupRow('نادي الكتاب', 'books', 42, 'public')],
        discover: [_groupRow('عشاق العربيات', 'cars', 128, 'public'), _groupRow('شغل الحر', 'freelance', 64, 'private')],
      );

  Map<String, dynamic> _pageRow(String name, String slug, int followers, {bool following = false, bool mine = false}) => {
        'id': slug.hashCode.abs(),
        'name': name,
        'slug': slug,
        'category': 'business',
        'about': 'صفحة تجريبية للاختبار',
        'cover': null,
        'owner': {'id': 1, 'name': 'محمد', 'username': 'mohamed', 'avatar': null},
        'followers_count': followers,
        'following': following,
        'mine': mine,
      };

  @override
  Future<({List<Map<String, dynamic>> all, List<Map<String, dynamic>> mine, List<Map<String, dynamic>> owned})> pages({String q = '', String category = ''}) async => (
        all: [
          _pageRow('مطعم النيل', 'nile', 240),
          _pageRow('مكتبة القاهرة', 'cairo-books', 87, following: true),
        ],
        mine: [_pageRow('ورشة النجارة', 'workshop', 12, following: true, mine: true)],
        owned: <Map<String, dynamic>>[],
      );

  @override
  Future<Map<String, dynamic>> pageInfo(String slug) async =>
      _pageRow('مطعم النيل', slug, 240, following: true);

  @override
  Future<PostPage> pagePosts(String slug, {int page = 1}) async => const PostPage(posts: []);

  @override
  Future<bool> togglePageFollow(String slug) async => true;

  @override
  Future<({Map<String, dynamic> group, bool canSee, List<Post> posts, List<Author> members, List<Map<String, dynamic>> requests})> group(String slug, {String q = ''}) async => (
        group: {
          ..._groupRow(slug == 'books' ? 'نادي الكتاب' : 'عشاق العربيات', slug, 42, 'public'),
          'is_member': true,
          'my_role': 'member',
        },
        canSee: true,
        posts: (await feed()).posts,
        members: [_sara, _ali],
        requests: [
          {'id': 1, 'user': {'id': 2, 'name': 'سارة أحمد', 'username': 'sara_ahmed', 'avatar': null}, 'created_at': null},
        ],
      );

  @override
  @override
  Future<List<Map<String, dynamic>>> callHistory({bool missedOnly = false}) async => [
        {
          'id': 3,
          'kind': 'video',
          'status': 'missed',
          'outgoing': false,
          'seconds': null,
          'created_at': DateTime.now().subtract(const Duration(minutes: 12)).toIso8601String(),
          'other': {'id': 2, 'name': 'سارة أحمد', 'username': 'sara_ahmed', 'avatar': null},
        },
        {
          'id': 2,
          'kind': 'audio',
          'status': 'ended',
          'outgoing': true,
          'seconds': 183,
          'created_at': DateTime.now().subtract(const Duration(hours: 3)).toIso8601String(),
          'other': {'id': 3, 'name': 'علاء إسماعيل', 'username': 'alaa_ismail', 'avatar': null},
        },
      ];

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

  /// What the inbox search was asked for, so a test can check the box reached it.
  String lastChatSearch = '';

  @override
  Future<({List<({int id, String kind, String url, String? thumb, String at, bool mine})> rows, bool more})> chatMedia(
    String username, {
    int before = 0,
  }) async {
    if (before > 0) {
      return (rows: <({int id, String kind, String url, String? thumb, String at, bool mine})>[], more: false);
    }
    return (
      rows: [
        (id: 31, kind: 'image', url: 'https://example.test/a.jpg', thumb: 'https://example.test/a.jpg', at: '2026-12-09T18:00:00+02:00', mine: false),
        (id: 30, kind: 'video', url: 'https://example.test/b.mp4', thumb: null, at: '2026-12-08T12:00:00+02:00', mine: true),
        (id: 29, kind: 'image', url: 'https://example.test/c.jpg', thumb: 'https://example.test/c.jpg', at: '2026-12-07T09:00:00+02:00', mine: false),
      ],
      more: false,
    );
  }

  @override
  Future<List<({Author partner, List<({int id, String body, bool mine, String at})> messages})>> searchAllChats(String q) async {
    lastChatSearch = q;
    if (q.contains('مفيش')) return const [];
    return [
      (
        partner: _sara,
        messages: [
          (id: 11, body: 'الحجز يوم الخميس الساعة سبعة', mine: false, at: '2026-12-09T19:00:00+02:00'),
          (id: 12, body: 'الخميس مش مناسب، خليه الجمعة', mine: true, at: '2026-12-09T19:05:00+02:00'),
        ],
      ),
      (
        partner: _ali,
        messages: [
          (id: 13, body: 'الخميس بتاع الشغل', mine: false, at: '2026-12-08T10:00:00+02:00'),
        ],
      ),
    ];
  }

  @override
  Future<({List<ChatMessage> rows, bool hasMore})> messagesPage(
    String username, {
    int after = 0,
    int before = 0,
    int limit = 30,
  }) async =>
      (rows: await messages(username, after: after), hasMore: false);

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
        ChatMessage(
          id: 4,
          body: '📞 مكالمة فيديو فايتة',
          mine: true,
          createdAt: DateTime.now().subtract(const Duration(minutes: 3)),
        ),
      ];

  @override
  /// The last filter the alerts screen asked for, so a test can see the chip land.
  String? lastAlertsType;
  bool lastAlertsUnread = false;

  /// Where someone wrote @mohamed, for the mentions page.
  int mentionInboxCalls = 0;

  @override
  Future<({List<MentionRow> rows, bool more})> mentionInbox({int page = 1}) async {
    mentionInboxCalls++;
    return (
      rows: [
        MentionRow(
          kind: 'comment',
          postId: 12,
          commentId: 40,
          body: 'رأيك إيه يا @mohamed في الفكرة دي؟',
          author: _sara,
          createdAt: DateTime.now().subtract(const Duration(minutes: 20)),
        ),
        MentionRow(
          kind: 'post',
          postId: 11,
          body: 'قولت لـ @mohamed تيجي معانا بكرة',
          author: _me,
          createdAt: DateTime.now().subtract(const Duration(hours: 3)),
        ),
      ],
      more: false,
    );
  }

  /// The same two events, for the profile's events tab.
  @override
  Future<List<EventItem>> userEvents(String username) => events();

  /// Two events in this month, for the events screen and its month grid.
  @override
  Future<List<EventItem>> events({bool past = false}) async {
    if (hideEvents) return const [];
    final now = DateTime.now();
    return [
      EventItem(
        id: 1,
        title: 'عزومة على البحر',
        startsAt: DateTime(now.year, now.month, 24, 20),
        going: 12,
        interested: 3,
      ),
      EventItem(
        id: 2,
        title: 'قعدة نادي الكتاب',
        startsAt: DateTime(now.year, now.month, 12, 18),
        going: 5,
        interested: 1,
      ),
    ];
  }

  @override
  Future<List<AppAlert>> alerts({String? type, bool unread = false}) async {
    lastAlertsType = type;
    lastAlertsUnread = unread;
    return [
        AppAlert(
          id: 'a1',
          message: 'سارة أحمد عملت لايك على البوست بتاعك',
          createdAt: DateTime.now().subtract(const Duration(minutes: 3)),
          kind: 'like',
        ),
        AppAlert(
          id: 'a2',
          message: 'أحمد علي علّق على البوست بتاعك',
          createdAt: DateTime.now().subtract(const Duration(minutes: 40)),
          read: true,
          kind: 'comment',
        ),
      ];
  }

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
  Future<List<Comment>> comments(int postId, {String sort = 'oldest'}) async => [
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
  Future<List<StoryGroup>> stories() async => [
        StoryGroup(
          author: _me,
          isMe: true,
          stories: [
            Story(
              id: 11,
              body: 'يوم طويل ورجعنا بنكتب كود',
              createdAt: DateTime.now().subtract(const Duration(hours: 2)),
            ),
            Story(
              id: 12,
              body: 'الستوري بتختفي لوحدها بعد ٢٤ ساعة',
              createdAt: DateTime.now().subtract(const Duration(hours: 1)),
            ),
          ],
        ),
        StoryGroup(
          author: _sara,
          stories: [
            Story(
              id: 21,
              body: 'قهوة الصبح ☕',
              createdAt: DateTime.now().subtract(const Duration(minutes: 40)),
            ),
          ],
        ),
        StoryGroup(
          author: _ali,
          stories: [
            Story(
              id: 31,
              body: 'الطريق للشغل زحمة النهاردة',
              createdAt: DateTime.now().subtract(const Duration(minutes: 18)),
            ),
          ],
        ),
      ];

  @override
  Future<SettingsData> settings() async => SettingsData(
        storyPrivacy: 'everyone',
        messagePrivacy: 'followers',
        presencePrivacy: 'everyone',
        blocked: [_ali],
        muted: [_ali],
        followers: [
          FollowerRow(author: _sara, close: true, hidden: false),
          FollowerRow(author: _ali, close: false, hidden: true, muted: true),
        ],
      );

  @override
  Future<bool> toggleClose(String username) async => true;

  Future<bool> toggleMute(String username) async => false;

  @override
  Future<({int messages, int notifications, int missedCalls})> counts() async => (messages: 2, notifications: 1, missedCalls: 3);

  @override
  Future<void> markCallsSeen() async {}
}

/// A thread nobody has written in yet.
/// Two people waiting to follow a private account.
class _RequestsApi extends _DemoApi {
  final List<Author> _pending = [
    const Author(id: 951, name: 'هدى سالم', username: 'hoda'),
    const Author(id: 952, name: 'مصطفى كامل', username: 'mostafa'),
  ];
  final List<String> accepted = [];

  @override
  Future<List<Author>> followRequests() async => List.of(_pending);

  @override
  Future<void> acceptFollowRequest(String username) async {
    accepted.add(username);
    _pending.removeWhere((p) => p.username == username);
  }

  @override
  Future<void> rejectFollowRequest(String username) async {
    _pending.removeWhere((p) => p.username == username);
  }
}

/// Answers the two calls the feed footer makes, so a test can see the cards.
class _FooterApi extends _DemoApi {
  @override
  Future<List<Author>> suggestedUsers() async => const [
        Author(id: 901, name: 'ندى فتحي', username: 'nada'),
      ];

  @override
  Future<List<({String name, int count})>> trendingHashtags({String q = '', int limit = 20}) async =>
      const [(name: 'قهوة', count: 7)];
}

class _EmptyThreadApi extends _DemoApi {
  @override
  Future<List<ChatMessage>> messages(String username, {int after = 0}) async => const [];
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

  testWidgets('the feed shows the next event', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    expect(find.byKey(const ValueKey('next-event-card')), findsOneWidget);
    expect(find.text('أقرب مناسبة'), findsOneWidget);
  });

  testWidgets('the feed ends with people to follow and the tags in use', (tester) async {
    final state = AppState(api: _FooterApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    // The website puts these two cards under the last post; the app now does
    // the same, so a reader always has somewhere to go next.
    final list = find.byType(ListView).first;
    for (var i = 0; i < 14; i++) {
      await tester.drag(list, const Offset(0, -600));
      await tester.pump();
    }
    await tester.pumpAndSettle();

    expect(find.byType(SuggestedPeople), findsOneWidget);
    expect(find.byType(TrendingTags), findsOneWidget);
    expect(find.text('ندى فتحي'), findsOneWidget);

    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/36-feed-footer.png'));
  });

  testWidgets('a follow request can be answered from the app', (tester) async {
    final api = _RequestsApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;

    tester.view.physicalSize = const Size(390 * 2, 844 * 2);
    tester.view.devicePixelRatio = 2.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final theme = wasalTheme(
      Brightness.dark,
      fontFamily: 'NotoSans',
      fontFamilyFallback: const ['NotoSansArabic'],
    );

    await tester.pumpWidget(AppScope(
      state: state,
      child: MaterialApp(
        theme: theme,
        // The screen is transparent in the app, so the snapshot needs the
        // same background it sits on there.
        home: ColoredBox(
          color: WasalColors.darkSurface,
          child: const FollowRequestsScreen(),
        ),
      ),
    ));
    await tester.pumpAndSettle();

    expect(find.text('هدى سالم'), findsOneWidget);
    expect(find.text('مصطفى كامل'), findsOneWidget);

    await expectLater(find.byType(FollowRequestsScreen), matchesGoldenFile('goldens/37-follow-requests.png'));

    // Letting one in takes the row away and keeps the other.
    await tester.tap(find.text('قبول').first);
    await tester.pumpAndSettle();

    expect(api.accepted, ['hoda']);
    expect(find.text('هدى سالم'), findsNothing);
    expect(find.text('مصطفى كامل'), findsOneWidget);
  });

  testWidgets('feed snapshot', (tester) async {
    final state = AppState(api: _DemoApi()..hideEvents = true);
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

  testWidgets('the events month grid marks the days with something on them', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.explore_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.event_rounded));
    await tester.pumpAndSettle();

    // The list first: the grid is one tap away.
    expect(find.text('عزومة على البحر'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.calendar_month_rounded));
    await tester.pumpAndSettle();

    final now = DateTime.now();
    final key = 'event-day-${now.year}-${now.month.toString().padLeft(2, '0')}-24';
    expect(find.byKey(ValueKey(key)), findsOneWidget);
    // No pixel snapshot here: the rows print "بعد 14 يوم", which changes every
    // day, so a golden would go red on its own. The keys above hold the look
    // that matters (today's ring, the marked day), and 34/35 were removed for
    // the same reason.
  });

  testWidgets('the profile has a tab for the events someone hosts', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.person_outline_rounded).first);
    await tester.pumpAndSettle();
    // The pills sit at the bottom of the profile card, so bring them up first.
    await tester.ensureVisible(find.byKey(const ValueKey('profile-tab-events')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('profile-tab-events')));
    await tester.pumpAndSettle();

    // The rows are under the whole profile card.
    await tester.drag(find.byType(ListView).first, const Offset(0, -520));
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('profile-event-1')), findsOneWidget);
    // Same reason as the calendar above: the row prints a relative date.
  });

  testWidgets('calls history snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.call_outlined));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/12-calls.png'));
  });

  testWidgets('groups list snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.explore_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.groups_rounded));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/19-groups.png'));

    await tester.tap(find.text('نادي الكتاب'));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/20-group.png'));
  });

  testWidgets('pages list and page snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.explore_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.storefront_rounded));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/22-pages.png'));

    await tester.tap(find.text('مطعم النيل').first);
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/23-page.png'));
  });

  testWidgets('new group sheet snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.explore_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.groups_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.text('جروب جديد'));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/21-new-group.png'));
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

  testWidgets('the alerts chips narrow the list to one kind', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.notifications_none_rounded));
    await tester.pumpAndSettle();

    await tester.tap(find.text('لايكات'));
    await tester.pumpAndSettle();
    expect(api.lastAlertsType, 'like');

    await tester.tap(find.text('الكل'));
    await tester.pumpAndSettle();
    expect(api.lastAlertsType, isNull);
  });

  testWidgets('the mentions page lists where my name was written', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.notifications_none_rounded));
    await tester.pumpAndSettle();

    await tester.tap(find.byIcon(Icons.alternate_email_rounded));
    await tester.pumpAndSettle();

    expect(api.mentionInboxCalls, 1);
    expect(find.text('رأيك إيه يا @mohamed في الفكرة دي؟'), findsOneWidget);
    expect(find.text('ذكرك في تعليق'), findsOneWidget);
    expect(find.text('قولت لـ @mohamed تيجي معانا بكرة'), findsOneWidget);
    expect(find.text('ذكرك في بوست'), findsOneWidget);
  });

  testWidgets('mentions snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.notifications_none_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.alternate_email_rounded));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/33-mentions.png'));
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

  testWidgets('the profile media tab asks for the pictures only', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();

    expect(api.lastProfileMedia, isFalse);

    // The pills sit under the profile card, so a phone has to scroll to them.
    final mediaTab = find.byKey(const ValueKey('profile-tab-media'));
    final postsTab = find.byKey(const ValueKey('profile-tab-posts'));
    await tester.ensureVisible(mediaTab);
    await tester.pumpAndSettle();
    await tester.tap(mediaTab);
    await tester.pumpAndSettle();

    expect(api.lastProfileMedia, isTrue);
    // The wall sits under the same tall header, so scroll to the tile itself.
    final tile = find.byKey(const ValueKey('media-tile-7'));
    await tester.scrollUntilVisible(tile, 300, scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    expect(tile, findsOneWidget);
    // The media tab is a wall of pictures, not post cards.
    expect(find.text('صورة من الوسائط'), findsNothing);

    await tester.ensureVisible(postsTab);
    await tester.pumpAndSettle();
    await tester.tap(postsTab);
    await tester.pumpAndSettle();
    expect(api.lastProfileMedia, isFalse);
  });

  testWidgets('the profile posts tab can be read by most engaging', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();

    // Newest first until someone asks for the other reading.
    expect(api.profileSorts, isEmpty);

    final topChip = find.byKey(const ValueKey('profile-sort-top'));
    await tester.ensureVisible(topChip);
    await tester.pumpAndSettle();
    await tester.tap(topChip);
    await tester.pumpAndSettle();

    expect(api.profileSorts, ['top']);

    // The pictures half is always in date order, so the chips go with it.
    final mediaTab = find.byKey(const ValueKey('profile-tab-media'));
    await tester.ensureVisible(mediaTab);
    await tester.pumpAndSettle();
    await tester.tap(mediaTab);
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('profile-sort-top')), findsNothing);
  });

  testWidgets('profile sort snapshot', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();
    // The snapshot is of the pills under the profile card, so it is taken
    // where they are on screen rather than at the top of the profile.
    final topChip = find.byKey(const ValueKey('profile-sort-top'));
    await tester.ensureVisible(topChip);
    await tester.pumpAndSettle();
    await tester.tap(topChip);
    await tester.pumpAndSettle();
    // Lift the row clear of the floating nav bar so the snapshot shows it.
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -420));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/32-profile-sort.png'));
  });

  testWidgets('profile media tab snapshot', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();
    // The snapshot is of the two pills themselves, so it is taken where they
    // are on screen rather than at the top of the profile.
    final mediaTab = find.byKey(const ValueKey('profile-tab-media'));
    await tester.ensureVisible(mediaTab);
    await tester.pumpAndSettle();
    await tester.tap(mediaTab);
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.byKey(const ValueKey('media-tile-7')),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/26-profile-media.png'));
  });

  testWidgets('the search tabs narrow the results to one kind', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.search_rounded).first);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).first, 'وصال');
    await tester.pump(const Duration(milliseconds: 600));
    await tester.pumpAndSettle();

    expect(find.text('بوست في البحث'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('search-tab-people')));
    await tester.pumpAndSettle();
    expect(find.text('بوست في البحث'), findsNothing);

    await tester.tap(find.byKey(const ValueKey('search-tab-posts')));
    await tester.pumpAndSettle();
    expect(find.text('بوست في البحث'), findsOneWidget);
  });

  testWidgets('search tabs snapshot', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.search_rounded).first);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).first, 'وصال');
    await tester.pump(const Duration(milliseconds: 600));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/27-search-tabs.png'));
  });

  testWidgets('a hashtag sorts by newest or by most liked', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.search_rounded).first);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).first, 'وصال');
    await tester.pump(const Duration(milliseconds: 600));
    await tester.pumpAndSettle();

    await tester.tap(find.textContaining('#وصال').first);
    await tester.pumpAndSettle();
    expect(api.lastHashtagSort, 'latest');

    await tester.tap(find.byKey(const ValueKey('hashtag-sort-top')));
    await tester.pumpAndSettle();
    expect(api.lastHashtagSort, 'top');
    expect(find.text('بوست الهاشتاج'), findsOneWidget);
  });

  testWidgets('the media wall opens a gallery you can swipe', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();
    final mediaTab = find.byKey(const ValueKey('profile-tab-media'));
    await tester.ensureVisible(mediaTab);
    await tester.pumpAndSettle();
    await tester.tap(mediaTab);
    await tester.pumpAndSettle();

    final tile = find.byKey(const ValueKey('media-tile-7'));
    await tester.scrollUntilVisible(tile, 300, scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    await tester.tap(tile);
    await tester.pumpAndSettle();

    expect(find.text('1/2'), findsOneWidget);
    // The app is RTL, so the next picture is a swipe towards the start.
    await tester.fling(find.byType(PageView), const Offset(320, 0), 1200);
    await tester.pumpAndSettle();
    expect(find.text('2/2'), findsOneWidget);
  });

  testWidgets('media gallery snapshot', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();
    final mediaTab = find.byKey(const ValueKey('profile-tab-media'));
    await tester.ensureVisible(mediaTab);
    await tester.pumpAndSettle();
    await tester.tap(mediaTab);
    await tester.pumpAndSettle();
    final tile = find.byKey(const ValueKey('media-tile-7'));
    await tester.scrollUntilVisible(tile, 300, scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    await tester.tap(tile);
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/29-media-gallery.png'));
  });

  testWidgets('hashtag sort snapshot', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.search_rounded).first);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).first, 'وصال');
    await tester.pump(const Duration(milliseconds: 600));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('#وصال').first);
    await tester.pumpAndSettle();

    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/28-hashtag-sort.png'));
  });

  testWidgets('post thread snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    // The repost sits on top now, so the older post needs a scroll to be built.
    final target = find.textContaining('أول بوست من تطبيق');
    await tester.scrollUntilVisible(target, 250, scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    await tester.tap(target.first);
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/09-post.png'));
  });

  testWidgets('story rings snapshot', (tester) async {
    final state = AppState(api: _DemoApi()..hideEvents = true);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/10-stories-bar.png'));

    await tester.tap(find.text('sara_ahmed'));
    // The viewer closes itself when the last story ends, so never settle here.
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/11-story-viewer.png'));
    await tester.tap(find.byIcon(Icons.close_rounded));
    await tester.pumpAndSettle();
  });

  testWidgets('settings snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.person_outline_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.text('الإعدادات'));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/12-settings.png'));
  });

  testWidgets('story composer snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.text('ستوري جديد'));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/13-story-compose.png'));
  });

  testWidgets('light theme feed snapshot', (tester) async {
    final state = AppState(api: _DemoApi()..hideEvents = true);
    await state.load();
    state.me = _me;
    await state.setThemeMode('light');
    await _pumpApp(tester, state);
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/14-feed-light.png'));
  });

  testWidgets('light theme conversation snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await state.setThemeMode('light');
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.text('سارة أحمد'));
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/15-conversation-light.png'));
  });

  testWidgets('typing folds the chat actions into send', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.text('سارة أحمد'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'رسالة طويلة شوية عشان أشوف الخانة بتكبر إزاي وهي بتتكتب');
    await tester.pumpAndSettle();
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/16-chat-typing.png'));
  });

  testWidgets('a background upload shows as a pending bar', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.text('سارة أحمد'));
    await tester.pumpAndSettle();
    // One upload that never finishes, so the bar stays on screen.
    UploadQueue.instance.add(
      label: 'رسالة صوتية · بيرفع…',
      run: () => Completer<void>().future,
    );
    await tester.pump(const Duration(milliseconds: 300));
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/17-upload-bar.png'));
    for (final task in UploadQueue.instance.tasks.toList()) {
      UploadQueue.instance.dismiss(task);
    }
    await tester.pumpAndSettle();
  });

  testWidgets('share sheet snapshot', (tester) async {
    final state = AppState(api: _DemoApi()..hideEvents = true);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.more_horiz_rounded).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text(T(state.lang)('share')));
    await tester.pumpAndSettle();

    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/18-share-sheet.png'));
  });

  testWidgets('english login snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    await state.setLang('en');
    await state.setDark(false);
    await _pumpApp(tester, state);
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/07-login-en.png'));
  });
  testWidgets('the first-steps card lists what is left and hides on request', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    expect(find.text('خطواتك الأولى'), findsOneWidget);
    expect(find.text('تابع ٣ ناس يعنولك'), findsOneWidget);

    await tester.tap(find.byIcon(Icons.close));
    await tester.pumpAndSettle();

    expect(find.text('خطواتك الأولى'), findsNothing);
    expect((state.api as _DemoApi).stepsHidden, isTrue);
  });

  testWidgets('an empty thread offers openers he can tap', (tester) async {
    final state = AppState(api: _EmptyThreadApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.text('سارة أحمد'));
    await tester.pumpAndSettle();

    expect(find.text('لسه مفيش رسايل بينكم'), findsOneWidget);
    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/24-first-message.png'));

    await tester.tap(find.text('إزيك؟ 👋'));
    await tester.pumpAndSettle();
    // The chip drops its words into the box; sending is still his call.
    expect(find.text('إزيك؟ 👋'), findsNWidgets(2));
  });

  testWidgets('picking a feed order is saved for the next visit', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);
    await tester.pumpAndSettle();

    await tester.tap(find.text('الأحدث'));
    await tester.pumpAndSettle();

    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString('feed_sort'), 'latest');
  });

  testWidgets('the inbox search finds a word in every conversation', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.manage_search_rounded));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'الخميس');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();

    // The server was asked, not just the loaded threads.
    expect(api.lastChatSearch, 'الخميس');
    // Both people come back, each with the messages that matched.
    expect(find.text('سارة أحمد'), findsOneWidget);
    expect(find.text('أحمد علي'), findsOneWidget);
    expect(find.text('الحجز يوم الخميس الساعة سبعة'), findsOneWidget);
    expect(find.text('الخميس بتاع الشغل'), findsOneWidget);
  });

  testWidgets('the inbox search waits for two letters', (tester) async {
    final api = _DemoApi();
    final state = AppState(api: api);
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.manage_search_rounded));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'خ');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();

    expect(find.text('اكتب حرفين على الأقل'), findsOneWidget);
    expect(api.lastChatSearch, isEmpty);
  });

  testWidgets('inbox search snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.manage_search_rounded));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'الخميس');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();

    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/30-chat-search-all.png'));
  });

  testWidgets('a chat opens its photos and videos on one page', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.text('سارة أحمد'));
    await tester.pumpAndSettle();

    await tester.tap(find.byIcon(Icons.more_vert_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.text('وسائط المحادثة'));
    await tester.pumpAndSettle();

    // The three things that were shared, the video told apart from the photos.
    expect(find.text('فيديو'), findsOneWidget);
    expect(find.text('3'), findsOneWidget);
  });

  testWidgets('chat media snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    await tester.tap(find.byIcon(Icons.forum_outlined));
    await tester.pumpAndSettle();
    await tester.tap(find.text('سارة أحمد'));
    await tester.pumpAndSettle();

    await tester.tap(find.byIcon(Icons.more_vert_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.text('وسائط المحادثة'));
    await tester.pumpAndSettle();

    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/31-chat-media.png'));
  });

  testWidgets('close friends snapshot', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    tester.state<NavigatorState>(find.byType(Navigator)).push(
      MaterialPageRoute(builder: (_) => const CloseFriendsScreen()),
    );
    await tester.pumpAndSettle();

    // The two followers the demo account has, one of them already a close friend.
    expect(find.text('سارة أحمد'), findsOneWidget);
    expect(find.text('أحمد علي'), findsOneWidget);
    expect(find.byIcon(Icons.star_rounded), findsOneWidget);

    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/30-close-friends.png'));

    // One tap puts the other one in the list too.
    await tester.tap(find.byKey(const ValueKey('close-toggle-ahmed_ali')));
    await tester.pumpAndSettle();
    expect(find.text('بقى في المقربين.'), findsOneWidget);
    expect(find.byIcon(Icons.star_rounded), findsNWidgets(2));
  });

  testWidgets('the muted list lets one back in', (tester) async {
    final state = AppState(api: _DemoApi());
    await state.load();
    state.me = _me;
    await _pumpApp(tester, state);

    tester.state<NavigatorState>(find.byType(Navigator)).push(
      MaterialPageRoute(builder: (_) => const SettingsScreen()),
    );
    await tester.pumpAndSettle();

    // The muted section sits under the blocked one; scroll it into view.
    await tester.dragUntilVisible(
      find.text('الحسابات المكتومة'),
      find.byType(Scrollable).first,
      const Offset(0, -240),
    );
    await tester.pumpAndSettle();
    expect(find.text('أحمد علي'), findsWidgets);

    await expectLater(find.byType(WasalApp), matchesGoldenFile('goldens/31-muted-accounts.png'));

    // One tap on «إلغاء الكتم» puts his posts back in the feed.
    await tester.tap(find.text('إلغاء الكتم').last);
    await tester.pumpAndSettle();
    expect(find.text('رجّعته تاني.'), findsOneWidget);
  });
}
