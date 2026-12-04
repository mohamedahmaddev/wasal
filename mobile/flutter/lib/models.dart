int? _int(dynamic v) => v is int ? v : (v is num ? v.toInt() : int.tryParse('$v'));

DateTime? _date(dynamic v) => v is String ? DateTime.tryParse(v) : null;

String? _str(dynamic v) => v == null ? null : '$v';

class Author {
  const Author({required this.id, required this.name, required this.username, this.avatar, this.bio});

  final int id;
  final String name;
  final String username;
  final String? avatar;
  final String? bio;

  factory Author.fromJson(Map<String, dynamic> j) => Author(
        id: _int(j['id']) ?? 0,
        name: _str(j['name']) ?? '',
        username: _str(j['username']) ?? '',
        avatar: _str(j['avatar']),
        bio: _str(j['bio']),
      );
}

class Post {
  Post({
    required this.id,
    required this.body,
    this.image,
    this.author,
    this.likes = 0,
    this.comments = 0,
    this.likedByMe = false,
    this.pinned = false,
    this.edited = false,
    this.createdAt,
  });

  final int id;
  final String body;
  final String? image;
  final Author? author;
  int likes;
  int comments;
  bool likedByMe;
  final bool pinned;
  final bool edited;
  final DateTime? createdAt;

  factory Post.fromJson(Map<String, dynamic> j) => Post(
        id: _int(j['id']) ?? 0,
        body: _str(j['body']) ?? '',
        image: _str(j['image']),
        author: j['author'] is Map ? Author.fromJson(Map<String, dynamic>.from(j['author'] as Map)) : null,
        likes: _int(j['likes']) ?? 0,
        comments: _int(j['comments']) ?? 0,
        likedByMe: j['liked_by_me'] == true,
        pinned: j['pinned'] == true,
        edited: j['edited'] == true,
        createdAt: _date(j['created_at']),
      );
}

class Comment {
  Comment({
    required this.id,
    required this.postId,
    required this.body,
    this.parentId,
    this.replyTo,
    this.author,
    this.edited = false,
    this.createdAt,
  });

  final int id;
  final int postId;
  final String body;
  final int? parentId;

  /// Username of the comment this one answers, when it is a reply.
  final String? replyTo;
  final Author? author;
  final bool edited;
  final DateTime? createdAt;

  factory Comment.fromJson(Map<String, dynamic> j) => Comment(
        id: _int(j['id']) ?? 0,
        postId: _int(j['post_id']) ?? 0,
        body: _str(j['body']) ?? '',
        parentId: _int(j['parent_id']),
        replyTo: _str(j['reply_to']),
        author: j['author'] is Map ? Author.fromJson(Map<String, dynamic>.from(j['author'] as Map)) : null,
        edited: j['edited'] == true,
        createdAt: _date(j['created_at']),
      );
}

class Profile {
  Profile({required this.author, this.posts = 0, this.followers = 0, this.following = 0, this.isMe = false, this.followedByMe = false});

  final Author author;
  final int posts;
  final int followers;
  final int following;
  final bool isMe;
  bool followedByMe;

  factory Profile.fromJson(Map<String, dynamic> j) => Profile(
        author: Author.fromJson(j),
        posts: _int(j['posts']) ?? 0,
        followers: _int(j['followers']) ?? 0,
        following: _int(j['following']) ?? 0,
        isMe: j['is_me'] == true,
        followedByMe: j['followed_by_me'] == true,
      );
}

class AppAlert {
  AppAlert({required this.id, required this.message, this.url, this.read = false, this.createdAt});

  final String id;
  final String message;
  final String? url;
  bool read;
  final DateTime? createdAt;

  factory AppAlert.fromJson(Map<String, dynamic> j) => AppAlert(
        id: _str(j['id']) ?? '',
        message: _str(j['message']) ?? '',
        url: _str(j['url']),
        read: j['read'] == true,
        createdAt: _date(j['created_at']),
      );
}

class Conversation {
  Conversation({required this.partner, this.snippet, this.mine = false, this.at, this.unread = 0, this.online = false, this.presence});

  final Author partner;
  final bool online;
  final String? presence;
  final String? snippet;
  final bool mine;
  final DateTime? at;
  final int unread;

  factory Conversation.fromJson(Map<String, dynamic> j) {
    final last = j['last'] is Map ? Map<String, dynamic>.from(j['last'] as Map) : null;
    return Conversation(
      partner: Author.fromJson(Map<String, dynamic>.from(j['partner'] as Map)),
      online: (j['partner'] as Map)['online'] == true,
      presence: _str((j['partner'] as Map)['presence']),
      snippet: last == null ? null : _str(last['snippet']),
      mine: last?['mine'] == true,
      at: last == null ? null : _date(last['at']),
      unread: _int(j['unread']) ?? 0,
    );
  }
}

class ChatMessage {
  ChatMessage({
    required this.id,
    required this.body,
    required this.mine,
    this.image,
    this.audio,
    this.deleted = false,
    this.edited = false,
    this.read = false,
    this.clientId,
    this.createdAt,
    this.reactions = const [],
    this.replyToId,
    this.replySnippet,
  });

  final int id;
  final String body;
  final bool mine;
  final String? image;
  final String? audio;
  final bool deleted;
  final bool edited;
  bool read;
  final String? clientId;
  final DateTime? createdAt;
  final List<({int userId, String emoji})> reactions;
  final int? replyToId;
  final String? replySnippet;

  factory ChatMessage.fromJson(Map<String, dynamic> j) => ChatMessage(
        id: _int(j['id']) ?? 0,
        body: _str(j['body']) ?? '',
        mine: j['mine'] == true,
        image: _str(j['image']),
        audio: _str(j['audio']),
        deleted: j['deleted'] == true,
        edited: j['edited'] == true,
        read: j['read'] == true,
        clientId: _str(j['client_id']),
        createdAt: _date(j['created_at']),
        reactions: ((j['reactions'] as List?) ?? const [])
            .map((e) => (userId: (_int((e as Map)['user_id']) ?? 0), emoji: '${e['emoji']}'))
            .toList(),
        replyToId: _int(j['reply_to_id']),
        replySnippet: j['reply_to'] is Map ? _str((j['reply_to'] as Map)['snippet']) : null,
      );
}

class Challenge {
  const Challenge({required this.question, required this.token});

  final String question;
  final String token;
}

class PostPage {
  const PostPage({required this.posts, this.page = 1, this.hasMore = false});

  final List<Post> posts;
  final int page;
  final bool hasMore;
}
