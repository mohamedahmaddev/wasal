int? _int(dynamic v) =>
    v is int ? v : (v is num ? v.toInt() : int.tryParse('$v'));

DateTime? _date(dynamic v) => v is String ? DateTime.tryParse(v) : null;

String? _str(dynamic v) => v == null ? null : '$v';

class Author {
  const Author({
    required this.id,
    required this.name,
    required this.username,
    this.avatar,
    this.bio,
    this.isAdmin = false,
    this.gone = false,
  });

  final int id;
  final String name;
  final String username;
  final String? avatar;
  final String? bio;
  final bool isAdmin;

  /// Blocked one way or the other: the name is drawn ashen, not normal.
  final bool gone;

  factory Author.fromJson(Map<String, dynamic> j) => Author(
    id: _int(j['id']) ?? 0,
    name: _str(j['name']) ?? '',
    username: _str(j['username']) ?? '',
    avatar: _str(j['avatar']),
    bio: _str(j['bio']),
    isAdmin: j['is_admin'] == true,
    gone: j['gone'] == true,
  );
}

/// Who reacted and with what, for one post or comment.
class ReactionPerson {
  ReactionPerson({this.name = '', this.username = '', this.emoji = ''});

  final String name;
  final String username;
  final String emoji;

  factory ReactionPerson.fromJson(Map<String, dynamic> j) => ReactionPerson(
    name: _str(j['name']) ?? '',
    username: _str(j['username']) ?? '',
    emoji: _str(j['emoji']) ?? '',
  );
}

class Reactions {
  const Reactions({
    this.counts = const {},
    this.total = 0,
    this.mine,
    this.people = const [],
  });

  final Map<String, int> counts;
  final int total;
  final String? mine;
  final List<ReactionPerson> people;

  bool get isEmpty => total == 0;

  factory Reactions.fromJson(dynamic raw) {
    if (raw is! Map) return Reactions();
    final counts = <String, int>{};
    final rawCounts = raw['counts'];
    if (rawCounts is Map) {
      rawCounts.forEach((k, v) => counts['$k'] = _int(v) ?? 0);
    }
    final people = <ReactionPerson>[];
    final rawPeople = raw['people'];
    if (rawPeople is List) {
      for (final p in rawPeople) {
        if (p is Map)
          people.add(ReactionPerson.fromJson(Map<String, dynamic>.from(p)));
      }
    }
    return Reactions(
      counts: counts,
      total: _int(raw['total']) ?? 0,
      mine: _str(raw['mine']),
      people: people,
    );
  }
}

/// Something coming up on وصال: a date, a place and who said yes.
/// Someone who answered an event, and how they answered.
class EventPerson {
  EventPerson({required this.author, required this.status});

  final Author author;
  final String status;

  factory EventPerson.fromJson(Map<String, dynamic> j) => EventPerson(
    author: Author.fromJson(j),
    status: _str(j['status']) ?? 'going',
  );
}

/// Something someone said on an event page.
class EventComment {
  EventComment({
    required this.id,
    required this.body,
    this.createdAt,
    this.mine = false,
    this.user,
  });

  final int id;
  final String body;
  final DateTime? createdAt;
  final bool mine;
  final Author? user;

  factory EventComment.fromJson(Map<String, dynamic> json) => EventComment(
        id: (json['id'] as num?)?.toInt() ?? 0,
        body: (json['body'] ?? '').toString(),
        createdAt: DateTime.tryParse((json['created_at'] ?? '').toString())?.toLocal(),
        mine: json['mine'] == true,
        user: json['user'] is Map
            ? Author.fromJson(Map<String, dynamic>.from(json['user'] as Map))
            : null,
      );
}

class EventItem {
  EventItem({
    required this.id,
    required this.title,
    this.description,
    this.place,
    this.startsAt,
    this.endsAt,
    this.cover,
    this.host,
    this.going = 0,
    this.interested = 0,
    this.comments = 0,
    this.myStatus,
    this.people = const [],
    this.privacy = 'public',
  });

  final int id;
  final String title;
  final String? description;
  final String? place;
  final DateTime? startsAt;
  final DateTime? endsAt;
  final String? cover;
  final Author? host;
  int going;
  int interested;
  int comments;
  String? myStatus;
  List<EventPerson> people;
  final String privacy;

  factory EventItem.fromJson(Map<String, dynamic> j) => EventItem(
    id: _int(j['id']) ?? 0,
    title: _str(j['title']) ?? '',
    privacy: _str(j['privacy']) ?? 'public',
    description: _str(j['description']),
    place: _str(j['place']),
    startsAt: _date(j['starts_at']),
    endsAt: _date(j['ends_at']),
    cover: _str(j['cover']),
    host: j['host'] is Map
        ? Author.fromJson(Map<String, dynamic>.from(j['host'] as Map))
        : null,
    going: _int(j['going']) ?? 0,
    interested: _int(j['interested']) ?? 0,
    comments: _int(j['comments']) ?? 0,
    myStatus: _str(j['my_status']),
    people: j['people'] is List
        ? (j['people'] as List)
              .whereType<Map>()
              .map((row) => EventPerson.fromJson(Map<String, dynamic>.from(row)))
              .toList()
        : const [],
  );
}

/// Someone who opened my profile, and when they last did.
class Visitor {
  Visitor({required this.user, this.seenOn});

  final Author user;
  final DateTime? seenOn;

  factory Visitor.fromJson(Map<String, dynamic> j) => Visitor(
    user: Author.fromJson(Map<String, dynamic>.from(j['user'] as Map)),
    seenOn: _date(j['seen_at']),
  );
}

/// One answer on a post's poll.
class PollOption {
  PollOption({
    required this.id,
    required this.label,
    this.votes = 0,
    this.percent = 0,
  });

  final int id;
  final String label;
  int votes;
  int percent;

  factory PollOption.fromJson(Map<String, dynamic> j) => PollOption(
    id: _int(j['id']) ?? 0,
    label: _str(j['label']) ?? '',
    votes: _int(j['votes']) ?? 0,
    percent: _int(j['percent']) ?? 0,
  );
}

/// The question under a post, with what people answered so far.
class PostPoll {
  PostPoll({
    required this.id,
    this.options = const [],
    this.totalVotes = 0,
    this.myOption,
    this.closed = false,
    this.endsAt,
  });

  final int id;
  List<PollOption> options;
  int totalVotes;
  int? myOption;
  bool closed;
  final DateTime? endsAt;

  bool get voted => myOption != null;

  factory PostPoll.fromJson(Map<String, dynamic> j) => PostPoll(
    id: _int(j['id']) ?? 0,
    options: (j['options'] as List? ?? const [])
        .whereType<Map>()
        .map((o) => PollOption.fromJson(Map<String, dynamic>.from(o)))
        .toList(),
    totalVotes: _int(j['total_votes']) ?? 0,
    myOption: _int(j['my_option']),
    closed: j['closed'] == true,
    endsAt: _date(j['ends_at']),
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
    this.canDelete = false,
    this.createdAt,
    this.reactions = const Reactions(),
    this.savedByMe = false,
    this.poll,
    this.reposts = 0,
    this.repostedByMe = false,
    this.views = 0,
    this.repostOf,
    this.repostOfId,
  });

  final int id;
  String body;
  final String? image;
  final Author? author;
  int likes;
  int comments;
  bool likedByMe;
  Reactions reactions;
  bool savedByMe;
  PostPoll? poll;
  bool pinned;
  final bool edited;

  /// The author, or the admin of the group it was written in: the menu offers
  /// delete only when the server says it applies.
  final bool canDelete;

  final DateTime? createdAt;

  /// How many people reposted this post, and whether I am one of them.
  int reposts;
  bool repostedByMe;

  /// How many people opened the post, counted once per person per day.
  int views;

  /// The post this one carries, when this row is a repost.
  Post? repostOf;
  int? repostOfId;

  factory Post.fromJson(Map<String, dynamic> j) => Post(
    id: _int(j['id']) ?? 0,
    body: _str(j['body']) ?? '',
    image: _str(j['image']),
    author: j['author'] is Map
        ? Author.fromJson(Map<String, dynamic>.from(j['author'] as Map))
        : null,
    likes: _int(j['likes']) ?? 0,
    comments: _int(j['comments']) ?? 0,
    likedByMe: j['liked_by_me'] == true,
    pinned: j['pinned'] == true,
    edited: j['edited'] == true,
    canDelete: j['can_delete'] == true,
    createdAt: _date(j['created_at']),
    reactions: Reactions.fromJson(j['reactions']),
    savedByMe: j['saved_by_me'] == true,
    poll: j['poll'] is Map
        ? PostPoll.fromJson(Map<String, dynamic>.from(j['poll'] as Map))
        : null,
    reposts: _int(j['reposts']) ?? 0,
    repostedByMe: j['reposted_by_me'] == true,
    repostOfId: _int(j['repost_of_id']),
    views: _int(j['views']) ?? 0,
    repostOf: j['repost_of'] is Map
        ? Post.fromJson(Map<String, dynamic>.from(j['repost_of'] as Map))
        : null,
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
    this.pinned = false,
    this.createdAt,
    this.reactions = const Reactions(),
  });

  final int id;
  final int postId;
  String body;
  final int? parentId;

  /// Username of the comment this one answers, when it is a reply.
  final String? replyTo;
  final Author? author;
  final bool edited;

  /// The post's owner stuck this comment at the top of the thread.
  bool pinned;
  final DateTime? createdAt;
  Reactions reactions;

  factory Comment.fromJson(Map<String, dynamic> j) => Comment(
    id: _int(j['id']) ?? 0,
    postId: _int(j['post_id']) ?? 0,
    body: _str(j['body']) ?? '',
    parentId: _int(j['parent_id']),
    replyTo: _str(j['reply_to']),
    author: j['author'] is Map
        ? Author.fromJson(Map<String, dynamic>.from(j['author'] as Map))
        : null,
    edited: j['edited'] == true,
    pinned: j['pinned'] == true,
    createdAt: _date(j['created_at']),
    reactions: Reactions.fromJson(j['reactions']),
  );
}

class Profile {
  Profile({
    required this.author,
    this.posts = 0,
    this.followers = 0,
    this.following = 0,
    this.isMe = false,
    this.followedByMe = false,
    this.requestedByMe = false,
    this.isPrivate = false,
    this.canViewPosts = true,
    this.canMessage = true,
    this.blockedByMe = false,
    this.mutual = 0,
  });

  final Author author;
  final int posts;
  final int followers;
  final int following;
  final bool isMe;
  bool followedByMe;
  bool requestedByMe;
  final bool isPrivate;
  final bool canViewPosts;
  final bool canMessage;
  bool blockedByMe;
  final int mutual;

  factory Profile.fromJson(Map<String, dynamic> j) => Profile(
    author: Author.fromJson(j),
    posts: _int(j['posts']) ?? 0,
    followers: _int(j['followers']) ?? 0,
    following: _int(j['following']) ?? 0,
    isMe: j['is_me'] == true,
    mutual: (j['mutual'] as num?)?.toInt() ?? 0,
    followedByMe: j['followed_by_me'] == true,
    requestedByMe: j['requested_by_me'] == true,
    isPrivate: j['is_private'] == true,
    canViewPosts: j['can_view_posts'] != false,
    canMessage: j['can_message'] != false,
    blockedByMe: j['blocked_by_me'] == true,
  );
}

/// One place someone wrote @my_name: a post or a comment.
class MentionRow {
  const MentionRow({
    required this.kind,
    required this.postId,
    this.commentId,
    required this.body,
    required this.author,
    this.createdAt,
  });

  /// 'post' or 'comment'.
  final String kind;
  final int postId;
  final int? commentId;
  final String body;
  final Author author;
  final DateTime? createdAt;

  bool get inPost => kind == 'post';

  factory MentionRow.fromJson(Map<String, dynamic> j) => MentionRow(
    kind: _str(j['kind']) ?? 'post',
    postId: _int(j['post_id']) ?? 0,
    commentId: _int(j['comment_id']),
    body: _str(j['body']) ?? '',
    author: Author.fromJson(Map<String, dynamic>.from((j['author'] as Map?) ?? const {})),
    createdAt: DateTime.tryParse(_str(j['created_at']) ?? ''),
  );
}

class AppAlert {
  AppAlert({
    required this.id,
    required this.message,
    this.url,
    this.read = false,
    this.createdAt,
    this.kind,
    this.actor,
    this.others = 0,
  });

  final String id;
  final String message;
  final String? url;
  bool read;
  final DateTime? createdAt;

  /// like, comment, reply, repost, reaction or follow; null on older rows.
  final String? kind;

  /// Who did it, when the row knows. Null on older rows.
  final Author? actor;

  /// How many more people did the same thing on the same post.
  final int others;

  factory AppAlert.fromJson(Map<String, dynamic> j) => AppAlert(
    id: _str(j['id']) ?? '',
    message: _str(j['message']) ?? '',
    url: _str(j['url']),
    read: j['read'] == true,
    createdAt: _date(j['created_at']),
    kind: _str(j['kind']),
    actor: j['actor'] is Map<String, dynamic>
        ? Author.fromJson(j['actor'] as Map<String, dynamic>)
        : null,
    others: _int(j['others']) ?? 0,
  );
}

class Conversation {
  Conversation({
    required this.partner,
    this.snippet,
    this.mine = false,
    this.at,
    this.unread = 0,
    this.online = false,
    this.presence,
    this.muted = false,
    this.pinned = false,
    this.archived = false,
  });

  final Author partner;
  final bool online;
  final String? presence;
  final String? snippet;
  final bool mine;
  final DateTime? at;
  final int unread;
  final bool muted;
  final bool pinned;
  final bool archived;

  factory Conversation.fromJson(Map<String, dynamic> j) {
    final last = j['last'] is Map
        ? Map<String, dynamic>.from(j['last'] as Map)
        : null;
    return Conversation(
      partner: Author.fromJson(Map<String, dynamic>.from(j['partner'] as Map)),
      online: (j['partner'] as Map)['online'] == true,
      presence: _str((j['partner'] as Map)['presence']),
      snippet: last == null ? null : _str(last['snippet']),
      mine: last?['mine'] == true,
      at: last == null ? null : _date(last['at']),
      unread: _int(j['unread']) ?? 0,
      muted: j['muted'] == true,
      pinned: j['pinned'] == true,
      archived: j['archived'] == true,
    );
  }
}

class ChatMessage {
  ChatMessage({
    required this.id,
    required this.body,
    required this.mine,
    this.image,
    this.video,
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
  final String? video;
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
    video: _str(j['video']),
    audio: _str(j['audio']),
    deleted: j['deleted'] == true,
    edited: j['edited'] == true,
    read: j['read'] == true,
    clientId: _str(j['client_id']),
    createdAt: _date(j['created_at']),
    reactions: ((j['reactions'] as List?) ?? const [])
        .map(
          (e) => (
            userId: (_int((e as Map)['user_id']) ?? 0),
            emoji: '${e['emoji']}',
          ),
        )
        .toList(),
    replyToId: _int(j['reply_to_id']),
    replySnippet: j['reply_to'] is Map
        ? _str((j['reply_to'] as Map)['snippet'])
        : null,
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

/// One story: a photo, a short video, or a line of text, alive for 24 hours.
class Story {
  Story({
    required this.id,
    this.image,
    this.video,
    this.body = '',
    this.audience,
    this.createdAt,
    this.views,
  });

  final int id;
  final String? image;
  final String? video;
  final String body;
  final String? audience;
  final DateTime? createdAt;

  /// How many people watched, for my own stories only.
  int? views;

  bool get isVideo => (video ?? '').isNotEmpty;

  factory Story.fromJson(Map<String, dynamic> j) => Story(
    id: _int(j['id']) ?? 0,
    image: _str(j['image']),
    video: _str(j['video']),
    body: _str(j['body']) ?? '',
    audience: _str(j['audience']),
    createdAt: _date(j['created_at']),
    views: _int(j['views']),
  );
}

/// One person who watched one of my stories.
class StoryViewer {
  StoryViewer({required this.author, this.viewedAt, this.reaction});

  final Author author;
  final DateTime? viewedAt;

  /// The emoji they left on the story, when they left one.
  final String? reaction;

  factory StoryViewer.fromJson(Map<String, dynamic> j) => StoryViewer(
    author: Author.fromJson(j),
    viewedAt: _date(j['viewed_at']),
    reaction: j['reaction'] as String?,
  );
}

/// A pin on a profile: a name and a few stories that stay after the 24 hour
/// ring is gone. [cover] is the newest story's thumbnail.
class Highlight {
  Highlight({
    required this.id,
    required this.title,
    this.count = 0,
    this.cover,
  });

  final int id;
  final String title;
  final int count;
  final String? cover;

  factory Highlight.fromJson(Map<String, dynamic> j) => Highlight(
    id: _int(j['id']) ?? 0,
    title: _str(j['title']) ?? '',
    count: _int(j['count']) ?? 0,
    cover: _str(j['cover']),
  );
}

/// Everyone's stories for one person, which is one ring in the bar.
class StoryGroup {
  StoryGroup({required this.author, required this.stories, this.isMe = false});

  final Author author;
  final List<Story> stories;
  final bool isMe;

  factory StoryGroup.fromJson(Map<String, dynamic> j) => StoryGroup(
    author: Author.fromJson(Map<String, dynamic>.from(j['author'] as Map)),
    isMe: j['is_me'] == true,
    stories: ((j['stories'] as List?) ?? const [])
        .map((e) => Story.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList(),
  );
}

/// A follower on the settings page, with the two lists they can be on.
class FollowerRow {
  FollowerRow({required this.author, this.close = false, this.hidden = false, this.muted = false});

  final Author author;
  bool close;
  bool hidden;
  bool muted;

  factory FollowerRow.fromJson(Map<String, dynamic> j) => FollowerRow(
    author: Author.fromJson(j),
    close: j['close'] == true,
    hidden: j['hidden'] == true,
    muted: j['muted'] == true,
  );
}

/// Everything the settings screen shows, in one round trip.
class SettingsData {
  SettingsData({
    this.storyPrivacy = 'everyone',
    this.messagePrivacy = 'everyone',
    this.presencePrivacy = 'everyone',
    this.isPrivate = false,
    this.twoFactor = false,
    List<Author>? blocked,
    List<Author>? muted,
    List<FollowerRow>? followers,
  }) : blocked = blocked ?? [],
       muted = muted ?? [],
       followers = followers ?? [];

  String storyPrivacy;
  String messagePrivacy;
  String presencePrivacy;
  bool isPrivate;

  /// The second step at sign-in is on for this account.
  bool twoFactor;
  List<Author> blocked;
  List<Author> muted;
  List<FollowerRow> followers;

  factory SettingsData.fromJson(Map<String, dynamic> j) => SettingsData(
    storyPrivacy: _str(j['story_privacy']) ?? 'everyone',
    messagePrivacy: _str(j['message_privacy']) ?? 'everyone',
    presencePrivacy: _str(j['presence_privacy']) ?? 'everyone',
    isPrivate: j['is_private'] == true,
    twoFactor: j['two_factor'] == true,
    blocked: ((j['blocked'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList(),
    muted: ((j['muted'] as List?) ?? const [])
        .map((e) => Author.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList(),
    followers: ((j['followers'] as List?) ?? const [])
        .map((e) => FollowerRow.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList(),
  );
}
