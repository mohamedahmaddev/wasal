import 'dart:async';
import 'dart:convert';
import 'dart:io' show Platform;

import 'package:http/http.dart' as http;
import 'package:http_parser/http_parser.dart';

import '../local_cache.dart';
import '../models.dart';

/// Thrown by [ApiClient.login] when the account has a second step on: the app
/// must show the code screen and trade the challenge in.
class TwoFactorChallenge implements Exception {
  TwoFactorChallenge(this.challenge);

  final String challenge;
}

class ApiException implements Exception {
  ApiException(this.status, this.message);

  final int status;
  final String message;

  bool get isAuth => status == 401;

  /// The host answered, but not with anything the app can use: a 5xx, a
  /// gateway page or a timeout. Screens show this instead of raw HTML.
  bool get isServerDown => status == 0 || status >= 500;

  @override
  String toString() => message;
}

/// The line shown when a failure is technical (a socket error, a bad payload)
/// rather than something the server explained. The app sets it in the reader's
/// language, so an English screen never answers in Arabic.
String _plainError = 'حصلت مشكلة، جرّب تاني.';

void setPlainError(String text) {
  if (text.trim().isNotEmpty) _plainError = text;
}

/// What to show a person when something fails: the server's own words when it
/// answered with a message, and one plain line when the failure is technical,
/// never a Dart exception printed at them.
String errorText(Object e, {String? fallback}) =>
    e is ApiException ? e.message : (fallback ?? _plainError);

/// Thin client for the wasal mobile API (`/api/v1`).
class ApiClient {
  ApiClient({String? baseUrl, String? token}) : baseUrl = baseUrl ?? defaultBaseUrl {
    this.token = token;
  }

  /// Called once when the server says the token is no longer good (a password
  /// change or "sign out everywhere" from another device). The app drops the
  /// token and goes back to the sign-in screen instead of showing errors on
  /// every screen until it is restarted.
  void Function()? onAuthLost;

  static const defaultBaseUrl = String.fromEnvironment(
    'WASAL_API',
    // No dead host baked in as the default: the app talks to the live site
    // unless a build passes --dart-define=WASAL_API for somewhere else.
    defaultValue: 'https://wasal.alwaysdata.net/api/v1',
  );

  /// Kept in sync with the app language so transport errors read naturally.
  static String lang = 'ar';

  static String get serverDownText => lang == 'en'
      ? 'Wasal is not reachable right now. Try again in a moment.'
      : 'السيرفر مش متاح دلوقتي. جرّب تاني بعد لحظة.';

  static String get offlineText => lang == 'en'
      ? 'No internet connection. Check your network and try again.'
      : 'مفيش اتصال بالإنترنت. اتأكد من الشبكة وجرّب تاني.';

  final String baseUrl;

  /// The site root, for links the phone opens itself (the calendar file).
  String get webBase => baseUrl.replaceFirst(RegExp(r'/api/v1/?$'), '');
  /// Mirrors the signed-in session for the places that fetch a picture with
  /// plain Image.network, which cannot read the client object.
  static String? currentToken;

  String? _token;

  String? get token => _token;

  set token(String? value) {
    _token = value;
    currentToken = value;
  }

  /// The header a picture request carries, so a file link is judged against
  /// the person holding it instead of standing alone.
  static Map<String, String> get imageHeaders {
    final t = currentToken;
    return (t == null || t.isEmpty) ? const {} : {'Authorization': 'Bearer $t'};
  }
  final http.Client _http = http.Client();

  Map<String, String> _headers({bool json = false}) => {
        'Accept': 'application/json',
        if (json) 'Content-Type': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Uri _uri(String path, [Map<String, String>? query]) =>
      Uri.parse('$baseUrl$path').replace(queryParameters: (query == null || query.isEmpty) ? null : query);

  dynamic _decode(http.Response res) {
    final text = utf8.decode(res.bodyBytes, allowMalformed: true);
    if (text.isEmpty) return <String, dynamic>{};
    try {
      return jsonDecode(text);
    } catch (_) {
      // Not JSON: a gateway page or a proxy error. Never shown to the user.
      return <String, dynamic>{'raw': text};
    }
  }

  Never _fail(http.Response res, dynamic body) {
    if (res.statusCode == 401 && token != null) onAuthLost?.call();
    if (res.statusCode >= 500) throw ApiException(res.statusCode, serverDownText);
    var message = 'HTTP ${res.statusCode}';
    if (body is Map) {
      final m = body['message'];
      if (m is String && m.trim().isNotEmpty) message = m;
      final errors = body['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) message = '${first.first}';
      }
    }
    // An HTML error page (proxy, gateway, host) is never shown as-is.
    if (message.startsWith('HTTP ') || message.trimLeft().startsWith('<')) {
      throw ApiException(res.statusCode, serverDownText);
    }
    throw ApiException(res.statusCode, message);
  }

  Future<http.Response> _send(Future<http.Response> Function() call) async {
    try {
      return await call().timeout(const Duration(seconds: 45));
    } on Exception {
      throw ApiException(0, offlineText);
    }
  }

  /// A free host that is waking up answers 502/503 for a moment. One quiet
  /// retry saves the user from seeing a gateway page at all.
  bool _gateway(int status) => status == 502 || status == 503 || status == 504;

  Future<dynamic> _get(String path, {Map<String, String>? query}) async {
    var res = await _send(() => _http.get(_uri(path, query), headers: _headers()));
    if (_gateway(res.statusCode)) {
      await Future<void>.delayed(const Duration(seconds: 3));
      res = await _send(() => _http.get(_uri(path, query), headers: _headers()));
    }
    final body = _decode(res);
    if (res.statusCode >= 400) _fail(res, body);
    return body;
  }

  /// Multipart upload: the only way to send a post or message with a picture.
  Future<dynamic> _multipart(String path, Map<String, String> fields, {String field = 'image', required String filePath}) async {
    final req = http.MultipartRequest('POST', _uri(path))
      ..headers.addAll(_headers())
      ..fields.addAll(fields);
    final name = filePath.split('/').last;
    final ext = name.contains('.') ? name.split('.').last.toLowerCase() : 'jpg';
    final mime = ext == 'png' ? 'png' : (ext == 'gif' ? 'gif' : (ext == 'webp' ? 'webp' : 'jpeg'));
    req.files.add(await http.MultipartFile.fromPath(field, filePath, filename: name, contentType: MediaType('image', mime)));

    final streamed = await req.send().timeout(const Duration(seconds: 60));
    final res = await http.Response.fromStream(streamed);
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return decoded;
  }

  Future<dynamic> _multipartMulti(String path, Map<String, String> fields, Map<String, String> files) async {
    final req = http.MultipartRequest('POST', _uri(path))
      ..headers.addAll(_headers())
      ..fields.addAll(fields);
    for (final entry in files.entries) {
      final name = entry.value.split('/').last;
      final ext = name.contains('.') ? name.split('.').last.toLowerCase() : 'jpg';
      final mime = ext == 'png' ? 'png' : (ext == 'gif' ? 'gif' : (ext == 'webp' ? 'webp' : 'jpeg'));
      req.files.add(await http.MultipartFile.fromPath(entry.key, entry.value, filename: name, contentType: MediaType('image', mime)));
    }
    final streamed = await req.send().timeout(const Duration(seconds: 60));
    final res = await http.Response.fromStream(streamed);
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return decoded;
  }

  Future<dynamic> _delete(String path, {Map<String, dynamic>? body}) async {
    final res = await _http
        .delete(_uri(path),
            headers: _headers(json: body != null), body: body == null ? null : jsonEncode(body))
        .timeout(const Duration(seconds: 30));
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return decoded;
  }

  Future<dynamic> _put(String path, {Map<String, dynamic>? body}) async {
    final res = await _send(() => _http.put(_uri(path),
        headers: _headers(json: true), body: jsonEncode(body ?? const {})));
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return decoded;
  }

  Future<dynamic> _post(String path, {Map<String, dynamic>? body, Map<String, String>? query}) async {
    final res = await _send(() => _http.post(_uri(path, query),
        headers: _headers(json: true), body: jsonEncode(body ?? const {})));
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return decoded;
  }

  /// Everything the site holds about me, for the phone to save or share.
  Future<Map<String, dynamic>> exportData() async {
    final body = Map<String, dynamic>.from(await _get('/me/export') as Map);
    return Map<String, dynamic>.from(body['data'] as Map);
  }

  /// Closing the account for good. The password is asked for again, so a phone
  /// left unlocked cannot wipe someone's account.
  Future<void> deleteAccount(String password) async {
    await _delete('/me', body: {'password': password});
  }

  Future<Challenge> challenge() async {
    final body = Map<String, dynamic>.from(await _get('/auth/challenge') as Map);
    return Challenge(question: '${body['question'] ?? ''}', token: '${body['challenge'] ?? ''}');
  }

  Future<Author> login({
    required String login,
    required String password,
    required String challenge,
    required int captcha,
    String deviceName = 'wasal-flutter',
  }) async {
    final body = Map<String, dynamic>.from(await _post('/auth/login', body: {
      'login': login,
      'password': password,
      'challenge': challenge,
      'captcha': captcha,
      'device_name': deviceName,
    }) as Map);

    // The password was right but the account asks for a code: no token yet.
    if (body['two_factor'] == true) {
      throw TwoFactorChallenge('${body['challenge']}');
    }

    token = '${body['token']}';
    return Author.fromJson(Map<String, dynamic>.from(body['user'] as Map));
  }

  /// Second step at sign-in: the challenge from [login] plus a code (or one of
  /// the recovery codes) is what turns into a token.
  Future<Author> twoFactor({required String challenge, required String code}) async {
    final body = Map<String, dynamic>.from(await _post('/auth/two-factor', body: {
      'challenge': challenge,
      'code': code,
    }) as Map);
    token = '${body['token']}';
    return Author.fromJson(Map<String, dynamic>.from(body['user'] as Map));
  }

  /// Start a two-step setup: the secret and the otpauth link the app draws.
  Future<({String secret, String otpauth})> twoFactorSetup() async {
    final body = Map<String, dynamic>.from(await _post('/settings/two-factor') as Map);
    final data = Map<String, dynamic>.from(body['data'] as Map);
    return (secret: '${data['secret']}', otpauth: '${data['otpauth']}');
  }

  Future<List<String>> twoFactorConfirm(String code) async {
    final body = Map<String, dynamic>.from(
        await _post('/settings/two-factor/confirm', body: {'code': code}) as Map);
    final data = Map<String, dynamic>.from(body['data'] as Map);
    return (data['recovery_codes'] as List).map((e) => '$e').toList();
  }

  /// Off needs the password; the server hands back a fresh token for this phone.
  Future<void> twoFactorDisable(String password) async {
    final body = Map<String, dynamic>.from(
        await _delete('/settings/two-factor', body: {'password': password}) as Map);
    if (body['token'] != null) token = '${body['token']}';
  }

  Future<List<String>> twoFactorRecoveryCodes(String password) async {
    final body = Map<String, dynamic>.from(await _post('/settings/two-factor/recovery-codes',
        body: {'password': password}) as Map);
    final data = Map<String, dynamic>.from(body['data'] as Map);
    return (data['recovery_codes'] as List).map((e) => '$e').toList();
  }

  Future<Author> register({
    required String name,
    required String username,
    required String email,
    required String password,
    required String challenge,
    required int captcha,
  }) async {
    final body = Map<String, dynamic>.from(await _post('/auth/register', body: {
      'name': name,
      'username': username,
      'email': email,
      'password': password,
      'challenge': challenge,
      'captcha': captcha,
      'device_name': 'wasal-flutter',
    }) as Map);
    token = '${body['token']}';
    return Author.fromJson(Map<String, dynamic>.from(body['user'] as Map));
  }

  Future<Author> me() async {
    final body = Map<String, dynamic>.from(await _get('/me') as Map);
    final user = body['data'] is Map ? Map<String, dynamic>.from(body['data'] as Map) : body;
    return Author.fromJson(user);
  }

  /// Cuts off every device: all tokens for this account stop working.
  Future<void> logoutEverywhere() async {
    try {
      await _post('/auth/logout-all');
    } on ApiException {
      // The tokens are gone server-side either way; the app still signs out.
    }
  }

  Future<void> logout() async {
    try {
      await _post('/auth/logout');
    } on ApiException {
      // an expired token still means this device is signed out
    }
    token = null;
  }

  /// Where to send this phone's notifications while the app is closed.
  Future<void> registerDevice(String pushToken) async {
    try {
      await _post('/devices', body: {
        'token': pushToken,
        'platform': Platform.isIOS ? 'ios' : 'android',
      });
    } on ApiException {
      // Push is a bonus: a failed registration never blocks the app.
    }
  }

  Future<void> forgetDevice(String pushToken) async {
    try {
      await _send(() => _http.delete(_uri('/devices'),
          headers: _headers(json: true), body: jsonEncode({'token': pushToken})));
    } on ApiException {
      // The server drops dead tokens on its own.
    }
  }

  PostPage _posts(dynamic body) {
    final map = Map<String, dynamic>.from(body as Map);
    return PostPage(
      posts: ((map['data'] as List?) ?? const [])
          .map((e) => Post.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList(),
      page: (map['page'] as num?)?.toInt() ?? 1,
      hasMore: map['has_more'] == true,
    );
  }

  /// Page one of a feed is kept on the device, so opening the app shows the
  /// last feed instantly instead of a skeleton while the free host wakes up.
  Future<PostPage> feed({String sort = 'top', int page = 1, bool fromCacheOnly = false}) async {
    final key = 'feed_${sort}_$page';

    if (page == 1 && fromCacheOnly) {
      final raw = await LocalCache.loadRaw(key);
      if (raw == null) return const PostPage(posts: []);
      try {
        return _posts(jsonDecode(raw));
      } catch (_) {
        return const PostPage(posts: []);
      }
    }

    final body = await _get('/feed', query: {'sort': sort, 'page': '$page'});
    if (page == 1) {
      try {
        await LocalCache.saveRaw(key, jsonEncode(body));
      } catch (_) {
        // A cache write must never fail the request.
      }
    }
    return _posts(body);
  }

  Future<PostPage> explore({int page = 1}) =>
      _get('/explore', query: {'page': '$page'}).then(_posts);

  /// Their posts. `media: true` asks for the pictures only, which is the
  /// profile's media tab.
  Future<PostPage> profilePosts(String username, {int page = 1, bool media = false, bool top = false}) =>
      _get('/users/$username/posts', query: {
        'page': '$page',
        if (media) 'media': '1',
        // The pictures stay in date order on the website too, so 'top' only
        // ever reaches the posts list.
        if (top && !media) 'sort': 'top',
      }).then(_posts);

  Future<Post> post(int id) async =>
      Post.fromJson(Map<String, dynamic>.from((await _get('/posts/$id') as Map)['data'] as Map));

  Future<Post> createPostWithImage(String body, String filePath) async {
    final res = Map<String, dynamic>.from(
      await _multipart('/posts', body.trim().isEmpty ? const {} : {'body': body}, filePath: filePath) as Map,
    );
    return Post.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  Future<Post> createPost(
    String body, {
    List<String> pollOptions = const [],
  }) async => Post.fromJson(
    Map<String, dynamic>.from(
      (await _post(
        '/posts',
        body: {
          'body': body,
          if (pollOptions.length >= 2) 'poll_options': pollOptions,
        },
      ) as Map)['data'] as Map,
    ),
  );

  Future<({bool liked, int count})> like(int id) async {
    final body = Map<String, dynamic>.from(await _post('/posts/$id/like') as Map);
    return (liked: body['liked'] == true, count: (body['count'] as num?)?.toInt() ?? 0);
  }

  Future<Reactions> reactPost(int postId, String emoji) async {
    final body = Map<String, dynamic>.from(
      await _post('/posts/$postId/react', body: {'emoji': emoji}) as Map,
    );
    return Reactions.fromJson(body);
  }

  Future<Reactions> reactComment(int postId, int commentId, String emoji) async {
    final body = Map<String, dynamic>.from(
      await _post('/posts/$postId/comments/$commentId/react', body: {'emoji': emoji}) as Map,
    );
    return Reactions.fromJson(body);
  }

  Future<Post> updatePost(int postId, String body) async {
    final res = Map<String, dynamic>.from(
      await _put('/posts/$postId', body: {'body': body}) as Map,
    );
    return Post.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  Future<Comment> updateComment(int postId, int commentId, String body) async {
    final res = Map<String, dynamic>.from(
      await _put('/posts/$postId/comments/$commentId', body: {'body': body}) as Map,
    );
    return Comment.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  /// Reposts a post, or takes my repost back. A caption turns it into a quote.
  Future<({bool reposted, int count})> toggleRepost(int id, {String? caption}) async {
    final body = Map<String, dynamic>.from(
      await _post('/posts/$id/repost', body: {
        if (caption != null && caption.trim().isNotEmpty) 'body': caption.trim(),
      }) as Map,
    );
    return (reposted: body['reposted'] == true, count: (body['count'] as num?)?.toInt() ?? 0);
  }

  Future<bool> hidePost(int postId) async {
    final res = Map<String, dynamic>.from(await _post('/posts/$postId/hide') as Map);
    return res['hidden'] == true;
  }

  Future<void> reportPost(int postId, {String category = 'other', String? reason}) async {
    await _post('/posts/$postId/report', body: {'category': category, 'reason': reason});
  }

  Future<List<({String body, DateTime? at})>> postRevisions(int postId) async {
    final body = Map<String, dynamic>.from(await _get('/posts/$postId/revisions') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) {
          final row = Map<String, dynamic>.from(e as Map);
          final at = row['at'] == null ? null : DateTime.tryParse(row['at'].toString());
          return (body: (row['body'] ?? '').toString(), at: at);
        })
        .toList();
  }

  Future<void> reportComment(int commentId, {String category = 'other', String? reason}) async {
    await _post('/comments/$commentId/report', body: {'category': category, 'reason': reason});
  }

  Future<void> reportUser(String username, {String category = 'other', String? reason}) async {
    await _post('/users/$username/report', body: {'category': category, 'reason': reason});
  }

  Future<List<Author>> mentions(String q) async {
    final body = Map<String, dynamic>.from(
      await _get('/mentions', query: {'q': q}) as Map,
    );
    return ((body['data'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<List<Comment>> comments(int postId, {String sort = 'oldest'}) async {
    final body = Map<String, dynamic>.from(
      await _get('/posts/$postId/comments', query: {'sort': sort}) as Map,
    );
    return ((body['data'] as List?) ?? const [])
        .map((e) => Comment.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<({Comment comment, int count})> addComment(int postId, String body, {int? parentId}) async {
    final res = Map<String, dynamic>.from(await _post('/posts/$postId/comments',
        body: {'body': body, if (parentId != null) 'parent_id': parentId}) as Map);
    return (
      comment: Comment.fromJson(Map<String, dynamic>.from(res['data'] as Map)),
      count: (res['count'] as num?)?.toInt() ?? 0,
    );
  }

  Future<void> deletePost(int id) async {
    await _delete('/posts/$id');
  }

  Future<int> deleteComment(int postId, int commentId) async {
    final body = Map<String, dynamic>.from(await _delete('/posts/$postId/comments/$commentId') as Map);
    return (body['count'] as num?)?.toInt() ?? 0;
  }

  Future<void> deleteMessage(String username, int messageId) async {
    await _delete('/chats/$username/messages/$messageId');
  }

  Future<({
    List<Author> users,
    List<Post> posts,
    List<({String name, int count})> hashtags,
    List<({String slug, String name, int count, String? subtitle})> groups,
    List<({String slug, String name, int count, String? subtitle})> pages,
    List<({int id, String title, String when, String? place})> events,
  })> search(String q) async {
    final body = Map<String, dynamic>.from(await _get('/search', query: {'q': q}) as Map);
    return (
      users: ((body['users'] as List?) ?? const []).map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
      posts: ((body['posts'] as List?) ?? const []).map((e) => Post.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
      hashtags: ((body['hashtags'] as List?) ?? const [])
          .map((e) => (name: '${(e as Map)['name']}', count: ((e['posts'] as num?) ?? 0).toInt()))
          .toList(),
      groups: ((body['groups'] as List?) ?? const [])
          .map((e) => (
                slug: '${(e as Map)['slug']}',
                name: '${e['name']}',
                count: ((e['members'] as num?) ?? 0).toInt(),
                subtitle: e['privacy'] == 'private' ? 'خاص' : null,
              ))
          .toList(),
      pages: ((body['pages'] as List?) ?? const [])
          .map((e) => (
                slug: '${(e as Map)['slug']}',
                name: '${e['name']}',
                count: ((e['followers'] as num?) ?? 0).toInt(),
                subtitle: e['category'] == null ? null : '${e['category']}',
              ))
          .toList(),
      events: ((body['events'] as List?) ?? const [])
          .map((e) => (
                id: ((e as Map)['id'] as num?)?.toInt() ?? 0,
                title: '${e['title']}',
                when: '${e['starts_at'] ?? ''}',
                place: e['place'] == null ? null : '${e['place']}',
              ))
          .toList(),
    );
  }

  /// Pin or unpin a comment on my own post (the post's owner only).
  Future<bool> pinComment(int commentId) async {
    final body = Map<String, dynamic>.from(await _post('/comments/$commentId/pin') as Map);
    return body['pinned'] == true;
  }

  /// Pin or unpin my own post at the top of my profile.
  Future<bool> pinPost(int id) async {
    final body = Map<String, dynamic>.from(await _post('/posts/$id/pin') as Map);
    return body['pinned'] == true;
  }

  /// Everyone who liked a post, for the sheet under the post.
  Future<List<Author>> postLikers(int id) async {
    final body = Map<String, dynamic>.from(await _get('/posts/$id/likes') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// Takes my post off my profile, or puts it back. Nothing is deleted.
  Future<bool> archivePost(int id) async {
    final body = Map<String, dynamic>.from(await _post('/posts/$id/archive') as Map);
    return body['archived'] == true;
  }

  /// The posts I took off my profile, newest archive first.
  Future<List<Post>> archivedPosts() async => _posts(await _get('/posts/archive')).posts;

  Future<PostPage> saved({int page = 1, String q = ''}) =>
      _get('/saved', query: {'page': '$page', if (q.trim().isNotEmpty) 'q': q.trim()}).then(_posts);

  /// One hashtag's posts, paged like the feed. `sort: 'top'` is the most liked.
  Future<PostPage> hashtagPosts(String name, {int page = 1, String sort = 'latest'}) =>
      _get('/hashtags/${Uri.encodeComponent(name)}', query: {
        'page': '$page',
        if (sort == 'top') 'sort': 'top',
      }).then(_posts);

  /// The topics I follow, so the hashtag list can put them first.
  Future<List<({String name, int count})>> followedHashtags() async {
    final body = Map<String, dynamic>.from(await _get('/hashtags') as Map);

    return ((body['following'] as List?) ?? const []).map((e) {
      final m = Map<String, dynamic>.from(e as Map);
      return (name: '${m['name']}', count: (m['posts'] as num?)?.toInt() ?? 0);
    }).toList();
  }

  /// The tag itself: whether I follow it, and how many people do.
  Future<({bool following, int followers})> hashtagTag(String name) async {
    final body = Map<String, dynamic>.from(
      await _get('/hashtags/${Uri.encodeComponent(name)}', query: {'page': '1'}) as Map,
    );
    final tag = body['tag'];
    if (tag is! Map) return (following: false, followers: 0);

    return (
      following: tag['following'] == true,
      followers: (tag['followers'] as num?)?.toInt() ?? 0,
    );
  }

  /// Follows a topic so its posts reach the latest feed, or stops following it.
  Future<({bool following, int followers})> followHashtag(String name) async {
    final body = Map<String, dynamic>.from(
      await _post('/hashtags/${Uri.encodeComponent(name)}/follow') as Map,
    );

    return (
      following: body['following'] == true,
      followers: (body['followers'] as num?)?.toInt() ?? 0,
    );
  }

  /// The tags people are using most, for the Explore row.
  Future<List<({String name, int count})>> trendingHashtags({String q = '', int limit = 20}) async {
    final query = <String, String>{
      if (q.trim().isNotEmpty) 'q': q.trim(),
      if (limit != 20) 'limit': '$limit',
    };
    final body = Map<String, dynamic>.from(
      await _get('/hashtags', query: query.isEmpty ? null : query) as Map,
    );
    return ((body['hashtags'] as List?) ?? const [])
        .map((e) => (name: '${(e as Map)['name']}', count: (e['posts'] as num?)?.toInt() ?? 0))
        .toList();
  }

  /// What is coming up, soonest first.
  Future<List<EventItem>> events({bool past = false}) async {
    final body = Map<String, dynamic>.from(
      await _get('/events', query: past ? {'past': '1'} : null) as Map,
    );
    return (body['data'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => EventItem.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  /// The events one person is hosting: the profile's third tab.
  Future<List<EventItem>> userEvents(String username) async {
    final body = Map<String, dynamic>.from(await _get('/users/$username/events') as Map);
    return (body['data'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => EventItem.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  /// Say I am going, or only interested, and get the event back with counts.
  Future<EventItem?> joinEvent(int id, String status) async {
    final body = Map<String, dynamic>.from(
      await _post('/events/$id/join', body: {'status': status}) as Map,
    );
    final data = body['data'];
    return data is Map
        ? EventItem.fromJson(Map<String, dynamic>.from(data))
        : null;
  }

  /// Ask a friend to come to an event; they hear about it in the bell.
  Future<bool> inviteToEvent(int eventId, int userId) async {
    final body = Map<String, dynamic>.from(
      await _post('/events/$eventId/invite', body: {'user_id': userId}) as Map,
    );
    return body['ok'] == true;
  }

  /// The people I muted: their posts stay out of my feed and search, their
  /// profile still opens and they are never told.
  Future<List<Author>> mutedUsers() async {
    final body = Map<String, dynamic>.from(await _get('/me/muted') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// The people I blocked, so I can let one back in.
  Future<List<Author>> blockedUsers() async {
    final body = Map<String, dynamic>.from(await _get('/me/blocked') as Map);
    return (body['data'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => Author.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  /// The words this person never wants to run into, the same list the website keeps.
  Future<List<({int id, String word})>> mutedWords() async {
    final body = Map<String, dynamic>.from(await _get('/muted-words') as Map);
    return (body['data'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => (id: (row['id'] as num).toInt(), word: '${row['word']}'))
        .toList();
  }

  Future<void> addMutedWord(String word) async {
    await _post('/muted-words', body: {'word': word});
  }

  Future<void> removeMutedWord(int id) async {
    await _delete('/muted-words/$id');
  }

  /// The conversation on an event page.
  Future<List<EventComment>> eventComments(int eventId) async {
    final body = Map<String, dynamic>.from(await _get('/events/$eventId/comments') as Map);
    return (body['data'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => EventComment.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  /// Say something on the event page.
  Future<EventComment?> addEventComment(int eventId, String text) async {
    final body = Map<String, dynamic>.from(
      await _post('/events/$eventId/comments', body: {'body': text}) as Map,
    );
    final data = body['data'];
    return data is Map ? EventComment.fromJson(Map<String, dynamic>.from(data)) : null;
  }

  /// Take back a comment I wrote.
  Future<bool> deleteEventComment(int eventId, int commentId) async {
    final body = Map<String, dynamic>.from(
      await _delete('/events/$eventId/comments/$commentId') as Map,
    );
    return body['ok'] == true;
  }

  Future<EventItem?> event(int id) async {
    final body = Map<String, dynamic>.from(await _get('/events/$id') as Map);
    final data = body['data'];
    return data is Map
        ? EventItem.fromJson(Map<String, dynamic>.from(data))
        : null;
  }

  /// Make an event; whoever makes it is coming to it.
  Future<EventItem?> createEvent({
    required String title,
    String? description,
    String? place,
    required DateTime startsAt,
    DateTime? endsAt,
    String privacy = 'public',
  }) async {
    final body = Map<String, dynamic>.from(
      await _post('/events', body: {
        'title': title,
        if (description != null && description.isNotEmpty) 'description': description,
        if (place != null && place.isNotEmpty) 'place': place,
        'starts_at': startsAt.toUtc().toIso8601String(),
        if (endsAt != null) 'ends_at': endsAt.toUtc().toIso8601String(),
        'privacy': privacy,
      }) as Map,
    );
    final data = body['data'];
    return data is Map
        ? EventItem.fromJson(Map<String, dynamic>.from(data))
        : null;
  }

  /// The host changes an event after making it.
  Future<EventItem?> updateEvent(
    int id, {
    required String title,
    String? description,
    String? place,
    required DateTime startsAt,
    DateTime? endsAt,
    String privacy = 'public',
  }) async {
    final body = Map<String, dynamic>.from(
      await _put('/events/$id', body: {
        'title': title,
        if (description != null && description.isNotEmpty) 'description': description,
        if (place != null && place.isNotEmpty) 'place': place,
        'starts_at': startsAt.toUtc().toIso8601String(),
        if (endsAt != null) 'ends_at': endsAt.toUtc().toIso8601String(),
        'privacy': privacy,
      }) as Map,
    );
    final data = body['data'];
    return data is Map ? EventItem.fromJson(Map<String, dynamic>.from(data)) : null;
  }

  /// The host picks a cover picture for the event; the server crops it to the
  /// 16:9 band, the same way the website does.
  Future<EventItem?> setEventCover(int id, String filePath) async {
    final body = Map<String, dynamic>.from(
      await _multipart('/events/$id/cover', const {}, filePath: filePath) as Map,
    );
    final data = body['data'];
    return data is Map ? EventItem.fromJson(Map<String, dynamic>.from(data)) : null;
  }

  /// The host can take the event down for everyone.
  Future<void> deleteEvent(int id) async {
    await _delete('/events/$id');
  }

  Future<EventItem?> leaveEvent(int id) async {
    final body = Map<String, dynamic>.from(
      await _post('/events/$id/leave') as Map,
    );
    final data = body['data'];
    return data is Map
        ? EventItem.fromJson(Map<String, dynamic>.from(data))
        : null;
  }

  /// Who came by my profile, newest visit first.
  Future<List<Visitor>> visitors() async {
    final body = Map<String, dynamic>.from(await _get('/visitors') as Map);
    return (body['data'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => Visitor.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  /// Pick an answer on a post's poll; the server sends the fresh counts back.
  Future<PostPoll?> votePoll(int postId, int optionId) async {
    final body = Map<String, dynamic>.from(
      await _post('/posts/$postId/poll/vote', body: {'option': optionId})
          as Map,
    );
    final data = body['data'];
    return data is Map
        ? PostPoll.fromJson(Map<String, dynamic>.from(data))
        : null;
  }

  Future<bool> toggleSave(int id) async {
    final body = Map<String, dynamic>.from(await _post('/posts/$id/save') as Map);
    return body['saved'] == true;
  }

  Future<Author> updateMe({String? name, String? bio, String? avatarPath, String? coverPath}) async {
    final files = <String, String>{
      if (avatarPath != null) 'avatar': avatarPath,
      if (coverPath != null) 'cover': coverPath,
    };
    final fields = <String, String>{
      if (name != null) 'name': name,
      if (bio != null) 'bio': bio,
    };
    final body = Map<String, dynamic>.from(await _multipartMulti('/me/update', fields, files) as Map);
    return Author.fromJson(Map<String, dynamic>.from(body['data'] as Map));
  }

  Future<Profile> profile(String username) async =>
      Profile.fromJson(Map<String, dynamic>.from((await _get('/users/$username') as Map)['data'] as Map));

  /// Replace the password, after proving the old one. The API answers 422 when
  /// the current password is wrong.
  Future<void> changePassword({required String current, required String next}) async {
    await _post('/settings/password', body: {
      'current_password': current,
      'password': next,
      'password_confirmation': next,
    });
  }

  /// Everyone else on the platform, most followed first, with an optional search.
  Future<List<Author>> people({String q = ''}) async {
    final body = Map<String, dynamic>.from(
      await _get('/people', query: q.trim().isEmpty ? null : {'q': q.trim()}) as Map,
    );
    return ((body['users'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// Who follows this person (`followers`) or who they follow (`following`).
  Future<List<Author>> connections(String username, String kind) async {
    final body = Map<String, dynamic>.from(await _get('/users/$username/$kind') as Map);
    return ((body['users'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// Ask the admin for a new password when the old one is gone.
  Future<String> requestPasswordReset(String login) async {
    final body = Map<String, dynamic>.from(await _post('/auth/password-request', body: {'login': login}) as Map);
    return (body['message'] as String?) ?? '';
  }

  /// People to follow, for an account that has not followed anyone yet.
  /// Who liked this post, newest first: the faces the website shows under it.
  Future<List<Author>> likers(int postId) async {
    final body = Map<String, dynamic>.from(await _get('/posts/$postId/likes') as Map);
    return ((body['data'] as List?) ?? const [])
        .where((e) => e is Map)
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<List<Author>> reposters(int postId) async {
    final body = Map<String, dynamic>.from(await _get('/posts/$postId/reposters') as Map);
    return ((body['data'] as List?) ?? const [])
        .where((e) => e is Map)
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<List<Author>> suggestedUsers() async {
    final body = Map<String, dynamic>.from(await _get('/users/suggested') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<void> completeOnboarding() async {
    await _post('/onboarding/complete');
  }

  /// Which notification kinds he muted; the website writes the same list.
  Future<List<String>> notificationPrefs() async {
    final body = Map<String, dynamic>.from(await _get('/me/notification-prefs') as Map);
    return ((body['muted'] as List?) ?? const []).map((e) => e.toString()).toList();
  }

  Future<List<String>> setNotificationPrefs(List<String> muted) async {
    final body = Map<String, dynamic>.from(await _put('/me/notification-prefs', body: {'muted': muted}) as Map);
    return ((body['muted'] as List?) ?? const []).map((e) => e.toString()).toList();
  }

  /// The first-steps checklist the home feed shows to a new account.
  Future<Map<String, dynamic>> firstSteps() async {
    final body = Map<String, dynamic>.from(await _get('/me/first-steps') as Map);
    return Map<String, dynamic>.from((body['data'] as Map?) ?? const {});
  }

  /// Hide the checklist for good; the website writes the same flag.
  Future<void> setFirstStepsHidden(bool hidden) async {
    await _put('/me/first-steps/hidden', body: {'hidden': hidden});
  }

  /// 'following', 'requested' when the account is private and the ask is
  /// pending, or 'none' when a follow or a pending request was cancelled.
  Future<String> follow(String username) async {
    final body = Map<String, dynamic>.from(await _post('/users/$username/follow') as Map);
    return (body['state'] as String?) ?? (body['following'] == true ? 'following' : 'none');
  }

  /// The asks waiting on my private account.
  Future<List<Author>> followRequests() async {
    final body = Map<String, dynamic>.from(await _get('/follow-requests') as Map);
    return ((body['users'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// Answer a request: yes lets them follow, no removes the ask.
  Future<void> answerFollowRequest(String username, {required bool accept}) async {
    await _post('/follow-requests/$username/${accept ? 'accept' : 'reject'}');
  }

  /// Let them in: they become a follower straight away.
  Future<void> acceptFollowRequest(String username) async {
    await _post('/follow-requests/${Uri.encodeComponent(username)}/accept');
  }

  /// Turn them down: the request disappears and they are not told.
  Future<void> rejectFollowRequest(String username) async {
    await _post('/follow-requests/${Uri.encodeComponent(username)}/reject');
  }

  Future<({int messages, int notifications, int missedCalls})> counts() async {
    final body = Map<String, dynamic>.from(await _get('/counts') as Map);
    return (
      messages: (body['messages'] as num?)?.toInt() ?? 0,
      notifications: (body['notifications'] as num?)?.toInt() ?? 0,
      missedCalls: (body['missed_calls'] as num?)?.toInt() ?? 0,
    );
  }

  /// The calls tab was opened: the server forgets the missed calls it was counting.
  Future<void> markCallsSeen() async {
    await _post('/calls/seen');
  }

  Future<List<AppAlert>> alerts({String? type, bool unread = false}) async {
    final body = Map<String, dynamic>.from(await _get('/notifications', query: {
      if (type != null) 'type': type,
      if (unread) 'unread': '1',
    }) as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => AppAlert.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// Everywhere someone wrote @my_name: posts and comments, newest first.
  Future<({List<MentionRow> rows, bool more})> mentionInbox({int page = 1}) async {
    final body = Map<String, dynamic>.from(await _get('/me/mentions', query: {'page': '$page'}) as Map);
    final rows = ((body['data'] as List?) ?? const [])
        .map((e) => MentionRow.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();

    return (rows: rows, more: body['has_more'] == true);
  }

  Future<void> readAlerts() async {
    await _post('/notifications/read');
  }

  Future<List<Conversation>> conversations() async {
    final body = Map<String, dynamic>.from(await _get('/chats') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => Conversation.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<List<ChatMessage>> messages(String username, {int after = 0}) async =>
      (await messagesPage(username, after: after)).rows;

  /// Messages in this one conversation whose text contains [q], newest first.
  Future<List<({int id, String body, bool mine, String at})>> searchChat(String username, String q) async {
    final body = Map<String, dynamic>.from(
      await _get('/chats/$username/search', query: {'q': q}) as Map,
    );
    return ((body['data'] as List?) ?? const []).map((e) {
      final row = Map<String, dynamic>.from(e as Map);
      return (
        id: (row['id'] as num?)?.toInt() ?? 0,
        body: (row['body'] as String?) ?? '',
        mine: row['mine'] == true,
        at: (row['at'] as String?) ?? '',
      );
    }).toList();
  }

  /// The same search, across every conversation. Each group is one person and
  /// the messages that matched with them, newest first.
  Future<List<({Author partner, List<({int id, String body, bool mine, String at})> messages})>> searchAllChats(String q) async {
    final body = Map<String, dynamic>.from(
      await _get('/chats/search', query: {'q': q}) as Map,
    );
    return ((body['data'] as List?) ?? const []).map((e) {
      final row = Map<String, dynamic>.from(e as Map);
      final partner = Author.fromJson(Map<String, dynamic>.from(row['partner'] as Map));
      final messages = ((row['messages'] as List?) ?? const []).map((m) {
        final message = Map<String, dynamic>.from(m as Map);
        return (
          id: (message['id'] as num?)?.toInt() ?? 0,
          body: (message['body'] as String?) ?? '',
          mine: message['mine'] == true,
          at: (message['at'] as String?) ?? '',
        );
      }).toList();
      return (partner: partner, messages: messages);
    }).toList();
  }

  /// The photos and videos shared in one conversation, newest first.
  Future<({List<({int id, String kind, String url, String? thumb, String at, bool mine})> rows, bool more})> chatMedia(
    String username, {
    int before = 0,
  }) async {
    final body = Map<String, dynamic>.from(
      await _get('/chats/$username/media', query: {if (before > 0) 'before': '$before'}) as Map,
    );
    final rows = ((body['data'] as List?) ?? const []).map((e) {
      final row = Map<String, dynamic>.from(e as Map);
      return (
        id: (row['id'] as num?)?.toInt() ?? 0,
        kind: (row['kind'] as String?) ?? 'image',
        url: (row['url'] as String?) ?? '',
        thumb: row['thumb'] as String?,
        at: (row['at'] as String?) ?? '',
        mine: row['mine'] == true,
      );
    }).toList();
    return (rows: rows, more: body['more'] == true);
  }

  /// One page of a conversation: the newest [limit] messages unless [after] or
  /// [before] is given. [hasMore] says whether older messages are waiting.
  Future<({List<ChatMessage> rows, bool hasMore})> messagesPage(
    String username, {
    int after = 0,
    int before = 0,
    int limit = 30,
  }) async {
    final query = <String, String>{'limit': '$limit'};
    if (after > 0) query['after'] = '$after';
    if (before > 0) query['before'] = '$before';
    final body = Map<String, dynamic>.from(
      await _get('/chats/$username/messages', query: query) as Map,
    );
    final rows = ((body['data'] as List?) ?? const [])
        .map((e) => ChatMessage.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
    return (rows: rows, hasMore: body['has_more'] == true);
  }

  Future<ChatMessage> react(String username, int messageId, String emoji) async {
    final res = Map<String, dynamic>.from(
      await _post('/chats/$username/messages/$messageId/react', body: {'emoji': emoji}) as Map,
    );
    return ChatMessage.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  Future<void> typing(String username) async {
    await _post('/chats/$username/typing');
  }

  Future<bool> isTyping(String username) async {
    final body = Map<String, dynamic>.from(await _get('/chats/$username/typing') as Map);
    return body['typing'] == true;
  }

  Future<ChatMessage> sendImage(String username, String filePath, {required String clientId, String? caption}) async {
    final res = Map<String, dynamic>.from(
      await _multipart('/chats/$username/messages',
          {'client_id': clientId, if (caption != null && caption.isNotEmpty) 'body': caption},
          filePath: filePath) as Map,
    );
    return ChatMessage.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  Future<ChatMessage> sendVideo(String username, String filePath, {required String clientId, String? caption}) async {
    final name = filePath.split('/').last;
    final ext = name.contains('.') ? name.split('.').last.toLowerCase() : 'mp4';
    final mime = ext == 'webm' ? 'webm' : (ext == 'mov' ? 'quicktime' : 'mp4');
    final req = http.MultipartRequest('POST', _uri('/chats/$username/messages'))
      ..headers.addAll(_headers())
      ..fields['client_id'] = clientId;
    if (caption != null && caption.trim().isNotEmpty) req.fields['body'] = caption.trim();
    req.files.add(await http.MultipartFile.fromPath('video', filePath, filename: name, contentType: MediaType('video', mime)));
    final streamed = await req.send().timeout(const Duration(seconds: 150));
    final res = await http.Response.fromStream(streamed);
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return ChatMessage.fromJson(Map<String, dynamic>.from((decoded as Map)['data'] as Map));
  }

  Future<ChatMessage> sendAudio(String username, String filePath, {required String clientId}) async {
    final name = filePath.split('/').last;
    final ext = name.contains('.') ? name.split('.').last.toLowerCase() : 'm4a';
    final mime = ext == 'wav' ? 'wav' : (ext == 'ogg' ? 'ogg' : 'mp4');
    final req = http.MultipartRequest('POST', _uri('/chats/$username/messages'))
      ..headers.addAll(_headers())
      ..fields['client_id'] = clientId;
    req.files.add(await http.MultipartFile.fromPath('audio', filePath, filename: name, contentType: MediaType('audio', mime)));
    final streamed = await req.send().timeout(const Duration(seconds: 90));
    final res = await http.Response.fromStream(streamed);
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return ChatMessage.fromJson(Map<String, dynamic>.from((decoded as Map)['data'] as Map));
  }

  Future<ChatMessage> send(
    String username,
    String body, {
    required String clientId,
    int? replyToId,
    int? forwardOf,
  }) async {
    final res = Map<String, dynamic>.from(await _post(
      '/chats/$username/messages',
      body: {
        'body': body,
        'client_id': clientId,
        if (replyToId != null) 'reply_to_id': replyToId,
        if (forwardOf != null) 'forward_of': forwardOf,
      },
    ) as Map);
    return ChatMessage.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  Future<List<StoryGroup>> stories() async {
    final body = Map<String, dynamic>.from(await _get('/stories') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => StoryGroup.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<StoryGroup> userStories(String username) async => StoryGroup.fromJson(
        Map<String, dynamic>.from((await _get('/users/$username/stories') as Map)['data'] as Map),
      );

  /// A quick emoji on a story. The same emoji again takes it back, and the
  /// answer says which one is on now.
  Future<({String? emoji, int count})> reactToStory(int storyId, String emoji) async {
    final body = Map<String, dynamic>.from(
      await _post('/stories/$storyId/react', body: {'emoji': emoji}) as Map,
    );

    return (emoji: body['emoji'] as String?, count: (body['count'] as num?)?.toInt() ?? 0);
  }

  /// The pins on someone's profile: a name and a cover for each.
  Future<List<Highlight>> highlights(String username) async {
    final body = Map<String, dynamic>.from(await _get('/users/$username/highlights') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => Highlight.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// One highlight with its stories, ready for the full-screen player.
  Future<StoryGroup> highlight(int id) async {
    final body = Map<String, dynamic>.from(await _get('/highlights/$id') as Map);
    return StoryGroup(
      author: Author.fromJson(Map<String, dynamic>.from(body['author'] as Map)),
      stories: ((body['stories'] as List?) ?? const [])
          .map((e) => Story.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList(),
      isMe: true,
    );
  }

  /// My expired stories: the pool a highlight is built from.
  Future<List<Story>> archivedStories() async {
    final body = Map<String, dynamic>.from(await _get('/me/stories/archive') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => Story.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<Highlight> createHighlight(String title, List<int> storyIds) async {
    final body = Map<String, dynamic>.from(
      await _post('/highlights', body: {'title': title, 'story_ids': storyIds}) as Map,
    );
    return Highlight.fromJson(Map<String, dynamic>.from(body['highlight'] as Map));
  }

  Future<void> setHighlightCover(int id, int storyId) async {
    await _put('/highlights/$id/cover', body: {'story_id': storyId});
  }

  Future<bool> chatMuted(String username) async {
    final body = Map<String, dynamic>.from(await _get('/chats/$username/mute') as Map);
    return body['muted'] == true;
  }

  Future<void> setChatMuted(String username, bool muted) async {
    if (muted) {
      await _put('/chats/$username/mute');
    } else {
      await _delete('/chats/$username/mute');
    }
  }

  Future<void> setChatArchived(String username, bool archived) async {
    if (archived) {
      await _put('/chats/$username/archive');
    } else {
      await _delete('/chats/$username/archive');
    }
  }

  Future<bool> chatPinned(String username) async {
    final body = Map<String, dynamic>.from(await _get('/chats/$username/pin') as Map);
    return body['pinned'] == true;
  }

  Future<void> setChatPinned(String username, bool pinned) async {
    if (pinned) {
      await _put('/chats/$username/pin');
    } else {
      await _delete('/chats/$username/pin');
    }
  }

  /// The unsent post, shared with the website. Null when there is none.
  Future<String?> postDraft() async {
    final body = Map<String, dynamic>.from(await _get('/drafts/post') as Map);
    final draft = body['draft'];
    if (draft is! Map) return null;
    return draft['body'] as String?;
  }

  Future<void> savePostDraft(String text) async {
    await _put('/drafts/post', body: {'body': text});
  }

  Future<void> deleteHighlight(int id) async {
    await _delete('/highlights/$id');
  }

  /// Publishes a story. Either a picture, a short video, or text on its own.
  Future<Story> createStory({String? body, String? imagePath, String? videoPath, String audience = 'everyone'}) async {
    final req = http.MultipartRequest('POST', _uri('/stories'))..headers.addAll(_headers());
    final text = body?.trim() ?? '';
    if (text.isNotEmpty) req.fields['body'] = text;
    req.fields['audience'] = audience;

    if (imagePath != null) {
      final name = imagePath.split('/').last;
      final ext = name.contains('.') ? name.split('.').last.toLowerCase() : 'jpg';
      final mime = ext == 'png' ? 'png' : (ext == 'gif' ? 'gif' : (ext == 'webp' ? 'webp' : 'jpeg'));
      req.files.add(await http.MultipartFile.fromPath('image', imagePath, filename: name, contentType: MediaType('image', mime)));
    }

    if (videoPath != null) {
      final name = videoPath.split('/').last;
      final ext = name.contains('.') ? name.split('.').last.toLowerCase() : 'mp4';
      final mime = ext == 'webm' ? 'webm' : (ext == 'mov' ? 'quicktime' : 'mp4');
      req.files.add(await http.MultipartFile.fromPath('video', videoPath, filename: name, contentType: MediaType('video', mime)));
    }

    final streamed = await req.send().timeout(const Duration(seconds: 150));
    final res = await http.Response.fromStream(streamed);
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return Story.fromJson(Map<String, dynamic>.from((decoded as Map)['data'] as Map));
  }

  Future<void> deleteStory(int id) async {
    await _delete('/stories/$id');
  }

  /// Tells the server this story was watched, so the owner sees who saw it.
  Future<int> recordStoryView(int id) async {
    final body = Map<String, dynamic>.from(await _post('/stories/$id/view') as Map);
    return (body['views'] as num?)?.toInt() ?? 0;
  }

  /// Only the owner gets this list; anyone else is refused.
  Future<List<StoryViewer>> storyViewers(int id) async {
    final body = Map<String, dynamic>.from(await _get('/stories/$id/viewers') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => StoryViewer.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  /// A reply to a story is delivered to the author as a chat message.
  Future<void> replyToStory(int id, String body) async {
    await _post('/stories/$id/reply', body: {'body': body});
  }

  Future<SettingsData> settings() async =>
      SettingsData.fromJson(Map<String, dynamic>.from((await _get('/settings') as Map)['data'] as Map));

  Future<void> updateSettings({
    String? storyPrivacy,
    String? messagePrivacy,
    String? presencePrivacy,
    bool? isPrivate,
  }) async {
    await _post('/settings', body: {
      if (storyPrivacy != null) 'story_privacy': storyPrivacy,
      if (messagePrivacy != null) 'message_privacy': messagePrivacy,
      if (presencePrivacy != null) 'presence_privacy': presencePrivacy,
      if (isPrivate != null) 'is_private': isPrivate,
    });
  }

  Future<bool> toggleClose(String username) async =>
      Map<String, dynamic>.from(await _post('/settings/close/$username') as Map)['on'] == true;

  Future<bool> toggleHidden(String username) async =>
      Map<String, dynamic>.from(await _post('/settings/hidden/$username') as Map)['on'] == true;

  Future<bool> toggleMute(String username) async =>
      Map<String, dynamic>.from(await _post('/settings/mute/$username') as Map)['muted'] == true;

  Future<bool> toggleBlock(String username) async =>
      Map<String, dynamic>.from(await _post('/users/$username/block') as Map)['blocked'] == true;

  // ---- calls -------------------------------------------------------------
  // The server only carries the ring, the answer and the ICE candidates; the
  // sound and the video go straight between the two phones.

  Future<List<Map<String, dynamic>>> iceServers() async {
    final body = Map<String, dynamic>.from(await _get('/calls/ice') as Map);
    return ((body['ice_servers'] as List?) ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
  }

  /// Call history: who rang whom, how it ended and how long it lasted.
  Future<List<Map<String, dynamic>>> callHistory({bool missedOnly = false}) async {
    final body = Map<String, dynamic>.from(
      await _get('/calls', query: missedOnly ? {'filter': 'missed'} : null) as Map,
    );
    return ((body['calls'] as List?) ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
  }

  Future<Map<String, dynamic>> startCall({required String to, required String kind, required Map<String, dynamic> offer}) async {
    final body = Map<String, dynamic>.from(await _post('/calls', body: {'to': to, 'kind': kind, 'offer': offer}) as Map);
    return Map<String, dynamic>.from(body['call'] as Map);
  }

  Future<Map<String, dynamic>> answerCall(int id, Map<String, dynamic> answer) async {
    final body = Map<String, dynamic>.from(await _post('/calls/$id/answer', body: {'answer': answer}) as Map);
    return Map<String, dynamic>.from(body['call'] as Map);
  }

  Future<void> declineCall(int id) async => await _post('/calls/$id/decline');

  Future<void> endCall(int id) async => await _post('/calls/$id/end');

  Future<void> sendCallCandidate(int id, Map<String, dynamic> candidate) async =>
      await _post('/calls/$id/ice', body: {'candidate': candidate});

  Future<List<Map<String, dynamic>>> callCandidates(int id, {int after = 0}) async {
    final body = Map<String, dynamic>.from(await _get('/calls/$id/ice', query: {'after': '$after'}) as Map);
    return ((body['candidates'] as List?) ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
  }

  Future<Map<String, dynamic>> showCall(int id) async {
    final body = Map<String, dynamic>.from(await _get('/calls/$id') as Map);
    return Map<String, dynamic>.from(body['call'] as Map);
  }

  Future<List<Map<String, dynamic>>> pendingCalls() async {
    final body = Map<String, dynamic>.from(await _get('/calls/pending') as Map);
    return ((body['calls'] as List?) ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
  }

  // ---- groups ------------------------------------------------------------
  // The same groups the website has: my groups, open ones to discover, a wall
  // of posts, and joining or leaving.

  Future<({List<Map<String, dynamic>> mine, List<Map<String, dynamic>> discover})> groups({String q = ''}) async {
    final body = Map<String, dynamic>.from(
      await _get('/groups', query: q.trim().isEmpty ? null : {'q': q.trim()}) as Map,
    );
    List<Map<String, dynamic>> rows(String key) => ((body[key] as List?) ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    return (mine: rows('mine'), discover: rows('groups'));
  }

  /// Pages: the brand and business pages the website has, for the phone.
  Future<({List<Map<String, dynamic>> all, List<Map<String, dynamic>> mine, List<Map<String, dynamic>> owned})> pages({String q = '', String category = ''}) async {
    final body = Map<String, dynamic>.from(await _get('/pages', query: {
      if (q.trim().isNotEmpty) 'q': q.trim(),
      if (category.isNotEmpty) 'category': category,
    }) as Map);
    List<Map<String, dynamic>> rows(String key) => ((body[key] as List?) ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    return (all: rows('data'), mine: rows('mine'), owned: rows('owned'));
  }

  Future<Map<String, dynamic>> pageInfo(String slug) async {
    final body = Map<String, dynamic>.from(await _get('/pages/$slug') as Map);
    return Map<String, dynamic>.from(body['page'] as Map);
  }

  Future<PostPage> pagePosts(String slug, {int page = 1}) async {
    final body = Map<String, dynamic>.from(await _get('/pages/$slug', query: {'page': '$page'}) as Map);
    return PostPage(
      posts: ((body['posts'] as List?) ?? const [])
          .map((e) => Post.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList(),
      page: page,
      hasMore: body['has_more'] == true,
    );
  }

  /// Follow and unfollow are one button in the app, like the website's toggle.
  Future<Map<String, dynamic>> updatePage(String slug, {required String name, required String category, String about = '', bool? guestView}) async {
    final payload = <String, dynamic>{'name': name, 'category': category};
    if (guestView != null) payload['guest_view'] = guestView;
    final trimmed = about.trim();
    if (trimmed.isNotEmpty) payload['about'] = trimmed;
    final res = Map<String, dynamic>.from(await _put('/pages/$slug', body: payload) as Map);
    return Map<String, dynamic>.from(res['page'] as Map);
  }

  Future<void> deletePage(String slug) async {
    await _delete('/pages/$slug');
  }

  /// The owner writes on their page from the phone.
  Future<Post> postToPage(String slug, String body) async {
    final res = Map<String, dynamic>.from(await _post('/pages/$slug/posts', body: {'body': body}) as Map);
    return Post.fromJson(Map<String, dynamic>.from(res['post'] as Map));
  }

  Future<bool> togglePageFollow(String slug) async {
    final body = Map<String, dynamic>.from(await _post('/pages/$slug/follow') as Map);
    return body['following'] == true;
  }

  Future<Map<String, dynamic>> createPage({required String name, required String category, String about = ''}) async {
    final body = Map<String, dynamic>.from(await _post('/pages', body: {
      'name': name,
      'category': category,
      if (about.trim().isNotEmpty) 'about': about.trim(),
    }) as Map);
    return Map<String, dynamic>.from(body['page'] as Map);
  }

  Future<({Map<String, dynamic> group, bool canSee, List<Post> posts, List<Author> members, List<Map<String, dynamic>> requests})> group(String slug, {String q = ''}) async {
    final body = Map<String, dynamic>.from(
      await _get('/groups/$slug', query: q.trim().isEmpty ? null : {'q': q.trim()}) as Map,
    );
    return (
      group: Map<String, dynamic>.from(body['group'] as Map),
      canSee: body['can_see'] == true,
      posts: ((body['posts'] as List?) ?? const [])
          .map((e) => Post.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList(),
      members: ((body['members'] as List?) ?? const [])
          .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList(),
      requests: ((body['requests'] as List?) ?? const [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList(),
    );
  }

  /// The owner's queue: people waiting to get into a private group.
  Future<List<Map<String, dynamic>>> groupRequests(String slug) async {
    final body = Map<String, dynamic>.from(await _get('/groups/$slug/requests') as Map);
    return ((body['requests'] as List?) ?? const [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
  }

  Future<String> answerGroupRequest(String slug, int id, {required bool approve}) async {
    final body = Map<String, dynamic>.from(
      await _post('/groups/$slug/requests/$id/${approve ? 'approve' : 'reject'}') as Map,
    );
    return (body['message'] as String?) ?? '';
  }

  Future<Map<String, dynamic>> createGroup({required String name, String description = '', String privacy = 'public'}) async {
    final body = Map<String, dynamic>.from(await _post('/groups', body: {
      'name': name,
      'description': description.trim().isEmpty ? null : description.trim(),
      'privacy': privacy,
    }) as Map);
    return Map<String, dynamic>.from(body['group'] as Map);
  }

  /// Joining returns the group as it now stands, plus what to tell the person.
  /// The owner renames or re-scopes the group from the phone. The slug stays put.
  Future<Map<String, dynamic>> updateGroup(String slug, {required String name, required String privacy, String description = '', bool? guestView}) async {
    final payload = <String, dynamic>{'name': name, 'privacy': privacy};
    if (guestView != null) payload['guest_view'] = guestView;
    final trimmed = description.trim();
    if (trimmed.isNotEmpty) payload['description'] = trimmed;
    final res = Map<String, dynamic>.from(await _put('/groups/$slug', body: payload) as Map);
    return Map<String, dynamic>.from(res['group'] as Map);
  }

  Future<void> deleteGroup(String slug) async {
    await _delete('/groups/$slug');
  }

  /// The owner swaps the page cover from the phone; the server crops it to the 16:9 band.
  Future<Map<String, dynamic>> uploadPageCover(String slug, String filePath) async {
    final res = Map<String, dynamic>.from(await _multipart('/pages/$slug/cover', const {}, filePath: filePath) as Map);
    return Map<String, dynamic>.from(res['page'] as Map);
  }

  /// The owner swaps the group cover from the phone; the server crops it to the 16:9 band.
  Future<Map<String, dynamic>> uploadGroupCover(String slug, String filePath) async {
    final res = Map<String, dynamic>.from(await _multipart('/groups/$slug/cover', const {}, filePath: filePath) as Map);
    return Map<String, dynamic>.from(res['group'] as Map);
  }

  /// Who is in the group, with the role each one holds and whether I can manage them.
  Future<({List<Map<String, dynamic>> members, bool canManage, bool isOwner})> groupMembers(String slug) async {
    final body = Map<String, dynamic>.from(await _get('/groups/$slug/members') as Map);
    return (
      members: ((body['members'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList(),
      canManage: body['can_manage'] == true,
      isOwner: body['is_owner'] == true,
    );
  }

  Future<String> inviteToGroup(String slug, String username) async {
    final body = Map<String, dynamic>.from(await _post('/groups/$slug/invite', body: {'username': username}) as Map);
    return '${body['message'] ?? ''}';
  }

  Future<String> setGroupRole(String slug, String username, String role) async {
    final body = Map<String, dynamic>.from(await _post('/groups/$slug/members/$username/role', body: {'role': role}) as Map);
    return '${body['message'] ?? ''}';
  }

  Future<String> removeGroupMember(String slug, String username) async {
    final body = Map<String, dynamic>.from(await _delete('/groups/$slug/members/$username') as Map);
    return '${body['message'] ?? ''}';
  }

  Future<({Map<String, dynamic> group, String message})> joinGroup(String slug) async {
    final body = Map<String, dynamic>.from(await _post('/groups/$slug/join') as Map);
    return (group: Map<String, dynamic>.from(body['group'] as Map), message: (body['message'] as String?) ?? '');
  }

  Future<({Map<String, dynamic> group, String message})> leaveGroup(String slug) async {
    final body = Map<String, dynamic>.from(await _post('/groups/$slug/leave') as Map);
    return (group: Map<String, dynamic>.from(body['group'] as Map), message: (body['message'] as String?) ?? '');
  }

  Future<Post> postToGroup(String slug, String body) async {
    final res = Map<String, dynamic>.from(await _post('/groups/$slug/posts', body: {'body': body}) as Map);
    return Post.fromJson(Map<String, dynamic>.from(res['post'] as Map));
  }

  void close() => _http.close();
}
