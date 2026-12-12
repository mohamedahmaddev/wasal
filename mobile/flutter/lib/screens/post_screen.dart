import 'package:flutter/material.dart';

import '../app_state.dart';
import '../api/api_client.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../widgets/mentions.dart';
import '../widgets/post_menu.dart';
import '../widgets/reactions.dart';
import 'image_viewer_screen.dart';
import 'profile_screen.dart';

class PostScreen extends StatefulWidget {
  const PostScreen({super.key, required this.postId, this.initial});

  final int postId;
  final Post? initial;

  @override
  State<PostScreen> createState() => _PostScreenState();
}

class _PostScreenState extends State<PostScreen> {
  final _input = TextEditingController();
  Post? _post;
  List<Comment> _comments = const [];
  String _sort = 'oldest';
  MentionFinder? _mentionFinder;
  bool _loading = true;
  bool _commentsLoading = true;
  bool _sending = false;
  String? _error;
  // The post itself is a private account's: the server answers 403 and the
  // screen says why instead of showing a network error.
  bool _locked = false;
  Comment? _replyTo;

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _post = widget.initial;
    _load();
  }

  @override
  void dispose() {
    _mentionFinder?.dispose();
    _input.dispose();
    super.dispose();
  }

  /// The post is already on screen when the feed hands it over, so only the
  /// comments need to load; without it both requests go out together.
  void _watchMentions(String value) {
    _mentionFinder ??= MentionFinder(AppScope.of(context).api)..onChanged = () {
      if (mounted) setState(() {});
    };
    _mentionFinder!.query(mentionPrefix(value, _input.selection.baseOffset));
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    setState(() {
      _loading = _post == null;
      _commentsLoading = true;
      _error = null;
      _locked = false;
    });

    // Both requests go out together. The post keeps its own error, read the
    // moment the future exists, so a 403 on it does not surface as an unhandled
    // exception while the comments are still loading.
    var postLocked = false;
    final postFuture = (_post == null ? api.post(widget.postId) : Future.value(_post!))
        .then<Post?>((post) => post)
        .catchError((Object e) {
      if (e is ApiException && e.status == 403) postLocked = true;
      return null;
    });

    try {
      final comments = await api.comments(widget.postId, sort: _sort);
      if (!mounted) return;
      setState(() {
        _comments = comments;
        _commentsLoading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _commentsLoading = false;
        _loading = false;
        if (e is ApiException && e.status == 403) {
          _locked = true;
        } else {
          _error = errorText(e);
        }
      });
      return;
    }

    final post = await postFuture;
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (post != null) {
        _post = post;
      } else if (postLocked) {
        _locked = true;
      }
    });
  }

  Future<void> _like() async {
    final post = _post;
    if (post == null) return;
    final api = AppScope.of(context).api;
    setState(() {
      post.likedByMe = !post.likedByMe;
      post.likes += post.likedByMe ? 1 : -1;
    });
    try {
      final res = await api.like(post.id);
      if (!mounted) return;
      setState(() {
        post.likedByMe = res.liked;
        post.likes = res.count;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        post.likedByMe = !post.likedByMe;
        post.likes += post.likedByMe ? 1 : -1;
      });
    }
  }

  Future<void> _send() async {
    final body = _input.text.trim();
    if (body.isEmpty || _sending) return;
    final parent = _replyTo;
    setState(() => _sending = true);
    try {
      final res = await AppScope.of(context).api.addComment(widget.postId, body, parentId: parent?.id);
      if (!mounted) return;
      setState(() {
        _comments = [..._comments, res.comment];
        _post?.comments = res.count;
        _input.clear();
        _replyTo = null;
        _sending = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _sending = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _deletePost() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('deletePost')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('no'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('yes'))),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await state.api.deletePost(widget.postId);
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _reactComment(Comment comment, String emoji) async {
    final api = AppScope.of(context).api;
    try {
      final updated = await api.reactComment(widget.postId, comment.id, emoji);
      if (!mounted) return;
      setState(() => comment.reactions = updated);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _editComment(Comment comment) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final controller = TextEditingController(text: comment.body);
    final body = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('editComment')),
        content: TextField(controller: controller, minLines: 2, maxLines: 6, autofocus: true),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(controller.text.trim()), child: Text(t('save'))),
        ],
      ),
    );
    if (body == null || body.isEmpty) return;
    try {
      final updated = await state.api.updateComment(widget.postId, comment.id, body);
      if (!mounted) return;
      setState(() => comment.body = updated.body);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  /// Who liked the post: a sheet with a face and a name per person.
  Future<void> _showLikers(Post post) async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    await showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (ctx) => SizedBox(
        height: 380,
        child: FutureBuilder<List<Author>>(
          future: api.postLikers(post.id),
          builder: (ctx, snap) {
            if (snap.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            final rows = snap.data ?? const <Author>[];
            if (rows.isEmpty) return Center(child: Text(t('noLikes')));
            return ListView.builder(
              itemCount: rows.length,
              itemBuilder: (ctx, i) {
                final u = rows[i];
                return ListTile(
                  leading: Avatar(author: u, size: 36),
                  title: Text(u.name),
                  subtitle: Text('@${u.username}', textDirection: TextDirection.ltr),
                  onTap: () {
                    Navigator.of(ctx).pop();
                    _openProfile(u.username);
                  },
                );
              },
            );
          },
        ),
      ),
    );
  }

  void _openProfile(String? username) {
    if (username == null || username.isEmpty) return;
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => ProfileScreen(username: username)));
  }

  Future<void> _deleteComment(Comment comment) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('deleteComment')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('no'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('yes'))),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final count = await state.api.deleteComment(widget.postId, comment.id);
      if (!mounted) return;
      setState(() {
        final gone = <int>{comment.id};
        var grew = true;
        while (grew) {
          grew = false;
          for (final c in _comments) {
            if (c.parentId != null && gone.contains(c.parentId) && gone.add(c.id)) grew = true;
          }
        }
        _comments = _comments.where((c) => !gone.contains(c.id)).toList();
        _post?.comments = count;
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  /// Pin a comment to the top of my own post, or take the pin off.
  Future<void> _pinComment(Comment comment) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    try {
      final pinned = await state.api.pinComment(comment.id);
      if (!mounted) return;
      setState(() => comment.pinned = pinned);
      // Reload so the pinned comment really moves to the top, the same order the API returns.
      final rows = await state.api.comments(widget.postId, sort: _sort);
      if (!mounted) return;
      setState(() => _comments = rows);
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(pinned ? t('pinnedDone') : t('unpinnedDone'))));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _reportComment(Comment comment) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final category = await pickReportCategory(context);
    if (category == null) return;
    try {
      await state.api.reportComment(comment.id, category: category);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('reportSent'))));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final me = AppScope.of(context).me;
    final post = _post;
    final scheme = Theme.of(context).colorScheme;
    final tree = <int?, List<Comment>>{};
    for (final c in _comments) {
      tree.putIfAbsent(c.parentId, () => <Comment>[]).add(c);
    }
    final roots = tree[null] ?? const <Comment>[];

    final mine = post?.author?.username == AppScope.of(context).me?.username;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('comments')),
        actions: [
          PopupMenuButton<String>(
            icon: const Icon(Icons.sort_rounded),
            tooltip: t('sortComments'),
            onSelected: (value) {
              setState(() => _sort = value);
              _load();
            },
            itemBuilder: (ctx) => [
              PopupMenuItem(value: 'newest', child: Text(t('sortNewest'))),
              PopupMenuItem(value: 'oldest', child: Text(t('sortOldest'))),
              PopupMenuItem(value: 'relevant', child: Text(t('sortRelevant'))),
              PopupMenuItem(value: 'most_engagement', child: Text(t('sortMost'))),
              PopupMenuItem(value: 'least_engagement', child: Text(t('sortLeast'))),
            ],
          ),
          if (post != null)
            IconButton(
              onPressed: () => showPostMenu(
                context,
                post,
                onChanged: () => setState(() {}),
                onDeleted: () => Navigator.of(context).maybePop(),
              ),
              icon: const Icon(Icons.more_horiz_rounded),
              tooltip: t('delete'),
            ),
        ],
      ),
      body: Column(
          children: [
            Expanded(
              child: (_loading && post == null)
                  ? const Center(child: CircularProgressIndicator())
                  : _locked
                      ? EmptyState(icon: Icons.lock_outline_rounded, text: t('postsArePrivate'))
                      : _error != null
                      ? ErrorState(message: _error!, onRetry: _load)
                      : ListView(
                          padding: const EdgeInsets.only(bottom: 16),
                          children: [
                            if (post != null)
                              Card(
                                margin: const EdgeInsets.all(14),
                                child: Padding(
                                  padding: const EdgeInsets.all(16),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Avatar(author: post.author),
                                          const SizedBox(width: 10),
                                          Expanded(
                                            child: Column(
                                              crossAxisAlignment: CrossAxisAlignment.start,
                                              children: [
                                                Text(post.author?.name ?? '—',
                                                    style: ashenIfGone(context, post.author?.gone ?? false,
                                                        const TextStyle(fontWeight: FontWeight.w700))),
                                                Text('${ltr('@${post.author?.username ?? ''}')} · ${timeAgo(t, post.createdAt)}',
                                                    style: Theme.of(context).textTheme.bodySmall),
                                              ],
                                            ),
                                          ),
                                        ],
                                      ),
                                      if (post.body.trim().isNotEmpty) ...[
                                        const SizedBox(height: 12),
                                        MentionText(
                                          post.body,
                                          style: Theme.of(context).textTheme.bodyLarge,
                                          onTapUser: _openProfile,
                                        ),
                                      ],
                                      if (post.image != null && post.image!.isNotEmpty) ...[
                                        const SizedBox(height: 12),
                                        ClipRRect(
                                          borderRadius: BorderRadius.circular(14),
                                          child: InkWell(
                                            onTap: () => openImage(context, post.image!, caption: post.body),
                                            child: Image.network(post.image!, headers: ApiClient.imageHeaders,
                                                fit: BoxFit.cover,
                                                errorBuilder: (_, __, ___) => const SizedBox.shrink()),
                                          ),
                                        ),
                                      ],
                                      const SizedBox(height: 8),
                                      Row(
                                        children: [
                                          TextButton.icon(
                                            onPressed: _like,
                                            icon: Icon(
                                              post.likedByMe ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                                              size: 20,
                                              color: post.likedByMe ? WasalColors.rose : null,
                                            ),
                                            label: Text('${post.likes}'),
                                          ),
                                          const SizedBox(width: 8),
                                          Icon(Icons.mode_comment_outlined, size: 18, color: scheme.onSurface),
                                          const SizedBox(width: 6),
                                          Text('${post.comments}'),
                                          if (post.views > 0) ...[
                                            const SizedBox(width: 12),
                                            Icon(Icons.visibility_outlined, size: 18, color: scheme.onSurface),
                                            const SizedBox(width: 6),
                                            Text('${post.views}'),
                                          ],
                                        ],
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            if (post != null && post.likes > 0)
                              Padding(
                                padding: const EdgeInsetsDirectional.only(start: 14, end: 14),
                                child: InkWell(
                                  borderRadius: BorderRadius.circular(12),
                                  onTap: () => _showLikers(post),
                                  child: Padding(
                                    padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
                                    child: Row(
                                      children: [
                                        Icon(Icons.favorite_rounded, size: 15, color: scheme.primary),
                                        const SizedBox(width: 6),
                                        Text(
                                          '${t('likedBy')} ${post.likes}',
                                          style: Theme.of(context).textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600),
                                        ),
                                        const SizedBox(width: 4),
                                        Icon(Icons.chevron_left_rounded, size: 16, color: scheme.onSurface.withValues(alpha: 0.5)),
                                      ],
                                    ),
                                  ),
                                ),
                              ),
                            if (_commentsLoading)
                              // The post is readable at once; the replies fill
                              // in underneath while they load.
                              const Padding(
                                padding: EdgeInsets.fromLTRB(18, 8, 18, 0),
                                child: Column(
                                  children: [
                                    ShimmerBox(height: 54, radius: 16),
                                    SizedBox(height: 10),
                                    ShimmerBox(height: 54, radius: 16),
                                    SizedBox(height: 10),
                                    ShimmerBox(height: 54, radius: 16),
                                  ],
                                ),
                              )
                            else if (roots.isEmpty)
                              Padding(
                                padding: const EdgeInsets.all(24),
                                child: Center(child: Text(t('noPosts'))),
                              )
                            else
                              ...roots.map((c) => _CommentNode(
                                    comment: c,
                                    tree: tree,
                                    depth: 0,
                                    me: me?.username,
                                    canPin: me != null && _post?.author?.username == me.username,
                                    onDelete: _deleteComment,
                                    onEdit: _editComment,
                                    onPin: _pinComment,
                                    onReact: _reactComment,
                                    onOpenProfile: _openProfile,
                                    onReply: (target) => setState(() => _replyTo = target),
                                    onReport: _reportComment,
                                  )),
                          ],
                        ),
            ),
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    if (_replyTo != null)
                      Container(
                        margin: const EdgeInsets.only(bottom: 6),
                        padding: const EdgeInsetsDirectional.only(start: 12, end: 4),
                        decoration: BoxDecoration(
                          color: scheme.surfaceContainerHighest.withValues(alpha: 0.6),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Row(
                          children: [
                            Icon(Icons.reply_rounded, size: 16, color: scheme.primary),
                            const SizedBox(width: 6),
                            Expanded(
                              child: Text(
                                '${t('replyingTo')} @${_replyTo!.author?.username ?? ''}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: Theme.of(context).textTheme.bodySmall,
                              ),
                            ),
                            IconButton(
                              visualDensity: VisualDensity.compact,
                              icon: const Icon(Icons.close_rounded, size: 16),
                              onPressed: () => setState(() => _replyTo = null),
                            ),
                          ],
                        ),
                      ),
                    if (_mentionFinder != null && _mentionFinder!.people.isNotEmpty)
                      MentionBar(
                        people: _mentionFinder!.people,
                        t: t,
                        onPick: (author) {
                          insertMention(_input, author.username);
                          _mentionFinder!.query(null);
                          setState(() {});
                        },
                      ),
                    Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _input,
                        minLines: 1,
                        maxLines: 4,
                        textInputAction: TextInputAction.send,
                        onSubmitted: (_) => _send(),
                        onChanged: _watchMentions,
                        decoration: InputDecoration(hintText: t('writeComment')),
                      ),
                    ),
                    const SizedBox(width: 8),
                    IconButton.filled(
                      onPressed: _sending ? null : _send,
                      icon: _sending
                          ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                          : const Icon(Icons.send_rounded),
                    ),
                    ],
                    ),
                  ],
                ),
              ),
            ),
      ],
      ),
    );
  }
}

class _CommentNode extends StatelessWidget {
  const _CommentNode({
    required this.comment,
    required this.tree,
    required this.depth,
    required this.me,
    this.canPin = false,
    required this.onDelete,
    required this.onEdit,
    required this.onPin,
    required this.onReact,
    required this.onOpenProfile,
    required this.onReply,
    required this.onReport,
  });

  final Comment comment;
  final Map<int?, List<Comment>> tree;
  final int depth;
  final String? me;
  final bool canPin;
  final Future<void> Function(Comment) onDelete;
  final Future<void> Function(Comment) onEdit;
  final Future<void> Function(Comment) onPin;
  final Future<void> Function(Comment, String) onReact;
  final void Function(String?) onOpenProfile;
  final void Function(Comment) onReply;
  final Future<void> Function(Comment) onReport;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;
    final children = tree[comment.id] ?? const <Comment>[];
    // Past three levels the thread stops indenting so the text keeps its width.
    final indent = depth < 3 ? 34.0 : 10.0;
    final avatarSize = depth == 0 ? 34.0 : 28.0;
    final isMine = me != null && comment.author?.username == me;

    return Padding(
      padding: EdgeInsetsDirectional.only(start: depth == 0 ? 16 : indent, end: 16, top: depth == 0 ? 6 : 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              InkWell(
                onTap: () => onOpenProfile(comment.author?.username),
                child: Avatar(author: comment.author, size: avatarSize),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Container(
                  padding: const EdgeInsets.fromLTRB(10, 8, 10, 8),
                  decoration: BoxDecoration(
                    color: scheme.surfaceContainerHighest.withValues(alpha: depth == 0 ? 0.45 : 0.32),
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: InkWell(
                              onTap: () => onOpenProfile(comment.author?.username),
                              child: Text(comment.author?.name ?? '—',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: ashenIfGone(context, comment.author?.gone ?? false,
                                      const TextStyle(fontWeight: FontWeight.w600, fontSize: 13))),
                            ),
                          ),
                          const SizedBox(width: 6),
                          Text(timeAgo(t, comment.createdAt), style: Theme.of(context).textTheme.bodySmall),
                          if (comment.edited) ...[
                            const SizedBox(width: 6),
                            Text(t('edited'), style: Theme.of(context).textTheme.bodySmall),
                          ],
                          if (comment.pinned) ...[
                            const SizedBox(width: 6),
                            Icon(Icons.push_pin_rounded, size: 13, color: scheme.primary),
                            const SizedBox(width: 2),
                            Text(t('pinned'),
                                style: TextStyle(fontSize: 11, color: scheme.primary, fontWeight: FontWeight.w700)),
                          ],
                          const Spacer(),
                          if (canPin && comment.parentId == null)
                            InkWell(
                              onTap: () => onPin(comment),
                              child: Padding(
                                padding: const EdgeInsets.all(4),
                                child: Icon(
                                  comment.pinned ? Icons.push_pin : Icons.push_pin_outlined,
                                  size: 16,
                                  color: comment.pinned ? scheme.primary : scheme.onSurfaceVariant,
                                ),
                              ),
                            ),
                          if (isMine) ...[
                            InkWell(
                              onTap: () => onEdit(comment),
                              child: Padding(
                                padding: const EdgeInsets.all(4),
                                child: Icon(Icons.edit_outlined, size: 16, color: scheme.onSurfaceVariant),
                              ),
                            ),
                            InkWell(
                              onTap: () => onDelete(comment),
                              child: Padding(
                                padding: const EdgeInsets.all(4),
                                child: Icon(Icons.delete_outline_rounded, size: 16, color: scheme.error),
                              ),
                            ),
                          ] else
                            InkWell(
                              onTap: () => onReport(comment),
                              child: Padding(
                                padding: const EdgeInsets.all(4),
                                child: Icon(Icons.flag_outlined, size: 15, color: scheme.onSurfaceVariant),
                              ),
                            ),
                        ],
                      ),
                      if (comment.replyTo != null && comment.replyTo!.isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 2),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(Icons.subdirectory_arrow_left_rounded, size: 12, color: scheme.primary),
                              const SizedBox(width: 3),
                              Text('@${comment.replyTo}',
                                  style: TextStyle(fontSize: 11, color: scheme.primary, fontWeight: FontWeight.w600)),
                            ],
                          ),
                        ),
                      const SizedBox(height: 2),
                      MentionText(
                        comment.body,
                        style: const TextStyle(fontSize: 14, height: 1.45),
                        onTapUser: onOpenProfile,
                      ),
                      const SizedBox(height: 2),
                      ReactionStrip(
                        reactions: comment.reactions,
                        t: t,
                        compact: true,
                        onPick: (emoji) => onReact(comment, emoji),
                      ),
                      InkWell(
                        onTap: () => onReply(comment),
                        borderRadius: BorderRadius.circular(8),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(vertical: 2, horizontal: 2),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(Icons.reply_rounded, size: 14, color: scheme.onSurfaceVariant),
                              const SizedBox(width: 4),
                              Text(t('reply'),
                                  style: TextStyle(fontSize: 12, color: scheme.onSurfaceVariant, fontWeight: FontWeight.w600)),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
          ...children.map((child) => _CommentNode(
                comment: child,
                tree: tree,
                depth: depth + 1,
                me: me,
                canPin: false,
                onDelete: onDelete,
                onEdit: onEdit,
                onPin: onPin,
                onReact: onReact,
                onOpenProfile: onOpenProfile,
                onReply: onReply,
                onReport: onReport,
              )),
        ],
      ),
    );
  }
}
