import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:http_parser/http_parser.dart';

import '../models.dart';

class ApiException implements Exception {
  ApiException(this.status, this.message);

  final int status;
  final String message;

  bool get isAuth => status == 401;

  @override
  String toString() => message;
}

/// Thin client for the wasal mobile API (`/api/v1`).
class ApiClient {
  ApiClient({String? baseUrl, this.token}) : baseUrl = baseUrl ?? defaultBaseUrl;

  static const defaultBaseUrl = String.fromEnvironment(
    'WASAL_API',
    defaultValue: 'https://wasal-45zl.onrender.com/api/v1',
  );

  final String baseUrl;
  String? token;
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
      return <String, dynamic>{'message': text};
    }
  }

  Never _fail(http.Response res, dynamic body) {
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
    throw ApiException(res.statusCode, message);
  }

  Future<dynamic> _get(String path, {Map<String, String>? query}) async {
    final res = await _http.get(_uri(path, query), headers: _headers()).timeout(const Duration(seconds: 30));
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

  Future<dynamic> _delete(String path) async {
    final res = await _http.delete(_uri(path), headers: _headers()).timeout(const Duration(seconds: 30));
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return decoded;
  }

  Future<dynamic> _post(String path, {Map<String, dynamic>? body, Map<String, String>? query}) async {
    final res = await _http
        .post(_uri(path, query), headers: _headers(json: true), body: jsonEncode(body ?? const {}))
        .timeout(const Duration(seconds: 30));
    final decoded = _decode(res);
    if (res.statusCode >= 400) _fail(res, decoded);
    return decoded;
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
    token = '${body['token']}';
    return Author.fromJson(Map<String, dynamic>.from(body['user'] as Map));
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

  Future<void> logout() async {
    try {
      await _post('/auth/logout');
    } on ApiException {
      // an expired token still means this device is signed out
    }
    token = null;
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

  Future<PostPage> feed({String sort = 'top', int page = 1}) =>
      _get('/feed', query: {'sort': sort, 'page': '$page'}).then(_posts);

  Future<PostPage> explore({int page = 1}) =>
      _get('/explore', query: {'page': '$page'}).then(_posts);

  Future<PostPage> profilePosts(String username, {int page = 1}) =>
      _get('/users/$username/posts', query: {'page': '$page'}).then(_posts);

  Future<Post> post(int id) async =>
      Post.fromJson(Map<String, dynamic>.from((await _get('/posts/$id') as Map)['data'] as Map));

  Future<Post> createPostWithImage(String body, String filePath) async {
    final res = Map<String, dynamic>.from(
      await _multipart('/posts', body.trim().isEmpty ? const {} : {'body': body}, filePath: filePath) as Map,
    );
    return Post.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  Future<Post> createPost(String body) async =>
      Post.fromJson(Map<String, dynamic>.from((await _post('/posts', body: {'body': body}) as Map)['data'] as Map));

  Future<({bool liked, int count})> like(int id) async {
    final body = Map<String, dynamic>.from(await _post('/posts/$id/like') as Map);
    return (liked: body['liked'] == true, count: (body['count'] as num?)?.toInt() ?? 0);
  }

  Future<List<Comment>> comments(int postId) async {
    final body = Map<String, dynamic>.from(await _get('/posts/$postId/comments') as Map);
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

  Future<({List<Author> users, List<Post> posts, List<({String name, int count})> hashtags})> search(String q) async {
    final body = Map<String, dynamic>.from(await _get('/search', query: {'q': q}) as Map);
    return (
      users: ((body['users'] as List?) ?? const []).map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
      posts: ((body['posts'] as List?) ?? const []).map((e) => Post.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
      hashtags: ((body['hashtags'] as List?) ?? const [])
          .map((e) => (name: '${(e as Map)['name']}', count: ((e['posts'] as num?) ?? 0).toInt()))
          .toList(),
    );
  }

  Future<PostPage> saved({int page = 1}) => _get('/saved', query: {'page': '$page'}).then(_posts);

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

  Future<bool> follow(String username) async {
    final body = Map<String, dynamic>.from(await _post('/users/$username/follow') as Map);
    return body['following'] == true;
  }

  Future<({int messages, int notifications})> counts() async {
    final body = Map<String, dynamic>.from(await _get('/counts') as Map);
    return (
      messages: (body['messages'] as num?)?.toInt() ?? 0,
      notifications: (body['notifications'] as num?)?.toInt() ?? 0,
    );
  }

  Future<List<AppAlert>> alerts() async {
    final body = Map<String, dynamic>.from(await _get('/notifications') as Map);
    return ((body['data'] as List?) ?? const [])
        .map((e) => AppAlert.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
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

  Future<List<ChatMessage>> messages(String username, {int after = 0}) async {
    final body = Map<String, dynamic>.from(
      await _get('/chats/$username/messages', query: after > 0 ? {'after': '$after'} : null) as Map,
    );
    return ((body['data'] as List?) ?? const [])
        .map((e) => ChatMessage.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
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

  Future<ChatMessage> send(String username, String body, {required String clientId, int? replyToId}) async {
    final res = Map<String, dynamic>.from(await _post(
      '/chats/$username/messages',
      body: {
        'body': body,
        'client_id': clientId,
        if (replyToId != null) 'reply_to_id': replyToId,
      },
    ) as Map);
    return ChatMessage.fromJson(Map<String, dynamic>.from(res['data'] as Map));
  }

  void close() => _http.close();
}
