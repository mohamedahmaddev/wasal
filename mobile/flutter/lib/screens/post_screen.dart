import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';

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
  bool _loading = true;
  bool _sending = false;
  String? _error;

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
    _input.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final post = await api.post(widget.postId);
      final comments = await api.comments(widget.postId);
      if (!mounted) return;
      setState(() {
        _post = post;
        _comments = comments;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = '$e';
      });
    }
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
    setState(() => _sending = true);
    try {
      final res = await AppScope.of(context).api.addComment(widget.postId, body);
      if (!mounted) return;
      setState(() {
        _comments = [..._comments, res.comment];
        _post?.comments = res.count;
        _input.clear();
        _sending = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _sending = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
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
        _comments = _comments.where((c) => c.id != comment.id && c.parentId != comment.id).toList();
        _post?.comments = count;
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final me = AppScope.of(context).me;
    final post = _post;
    final scheme = Theme.of(context).colorScheme;
    final roots = _comments.where((c) => c.parentId == null).toList();

    final mine = post?.author?.username == AppScope.of(context).me?.username;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('comments')),
        actions: [
          if (mine)
            IconButton(
              onPressed: _deletePost,
              icon: const Icon(Icons.delete_outline_rounded),
              tooltip: t('delete'),
            ),
        ],
      ),
      body: Column(
          children: [
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator())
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
                                                    style: const TextStyle(fontWeight: FontWeight.w700)),
                                                Text('${ltr('@${post.author?.username ?? ''}')} · ${timeAgo(t, post.createdAt)}',
                                                    style: Theme.of(context).textTheme.bodySmall),
                                              ],
                                            ),
                                          ),
                                        ],
                                      ),
                                      if (post.body.trim().isNotEmpty) ...[
                                        const SizedBox(height: 12),
                                        Text(post.body, style: Theme.of(context).textTheme.bodyLarge),
                                      ],
                                      if (post.image != null && post.image!.isNotEmpty) ...[
                                        const SizedBox(height: 12),
                                        ClipRRect(
                                          borderRadius: BorderRadius.circular(14),
                                          child: Image.network(post.image!,
                                              fit: BoxFit.cover,
                                              errorBuilder: (_, __, ___) => const SizedBox.shrink()),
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
                                        ],
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            if (roots.isEmpty)
                              Padding(
                                padding: const EdgeInsets.all(24),
                                child: Center(child: Text(t('noPosts'))),
                              )
                            else
                              ...roots.map((c) {
                                final replies = _comments.where((r) => r.parentId == c.id).toList();
                                return _CommentTile(
                                  comment: c,
                                  replies: replies,
                                  onDelete: c.author?.username == me?.username ? () => _deleteComment(c) : null,
                                );
                              }),
                          ],
                        ),
            ),
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
                child: Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _input,
                        minLines: 1,
                        maxLines: 4,
                        textInputAction: TextInputAction.send,
                        onSubmitted: (_) => _send(),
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
              ),
            ),
      ],
      ),
    );
  }
}

class _CommentTile extends StatelessWidget {
  const _CommentTile({required this.comment, this.replies = const [], this.onDelete});

  final Comment comment;
  final List<Comment> replies;
  final VoidCallback? onDelete;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Avatar(author: comment.author, size: 34),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Text(comment.author?.name ?? '—', style: const TextStyle(fontWeight: FontWeight.w600)),
                        const SizedBox(width: 6),
                        Text(timeAgo(t, comment.createdAt), style: Theme.of(context).textTheme.bodySmall),
                        if (comment.edited) ...[
                          const SizedBox(width: 6),
                          Text(t('edited'), style: Theme.of(context).textTheme.bodySmall),
                        ],
                        const Spacer(),
                        if (onDelete != null)
                          InkWell(
                            onTap: onDelete,
                            child: Padding(
                              padding: const EdgeInsets.all(4),
                              child: Icon(Icons.delete_outline_rounded,
                                  size: 18, color: Theme.of(context).colorScheme.error),
                            ),
                          ),
                      ],
                    ),
                    const SizedBox(height: 2),
                    Text(comment.body),
                  ],
                ),
              ),
            ],
          ),
          ...replies.map((r) => Padding(
                padding: const EdgeInsetsDirectional.only(start: 44, top: 8),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Avatar(author: r.author, size: 28),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Text(r.author?.name ?? '—', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                              const SizedBox(width: 6),
                              Text(timeAgo(t, r.createdAt), style: Theme.of(context).textTheme.bodySmall),
                            ],
                          ),
                          Text(r.body),
                        ],
                      ),
                    ),
                  ],
                ),
              )),
        ],
      ),
    );
  }
}
