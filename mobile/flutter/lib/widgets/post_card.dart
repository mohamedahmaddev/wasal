import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../screens/post_screen.dart';
import '../strings.dart';
import 'common.dart';

class PostCard extends StatefulWidget {
  const PostCard({super.key, required this.post, this.onChanged});

  final Post post;
  final VoidCallback? onChanged;

  @override
  State<PostCard> createState() => _PostCardState();
}

class _PostCardState extends State<PostCard> {
  bool _busy = false;

  Future<void> _like() async {
    if (_busy) return;
    setState(() => _busy = true);
    final api = AppScope.of(context).api;
    final before = widget.post.likedByMe;
    setState(() {
      widget.post.likedByMe = !before;
      widget.post.likes += before ? -1 : 1;
    });
    try {
      final res = await api.like(widget.post.id);
      if (!mounted) return;
      setState(() {
        widget.post.likedByMe = res.liked;
        widget.post.likes = res.count;
      });
      widget.onChanged?.call();
    } on ApiException {
      if (!mounted) return;
      setState(() {
        widget.post.likedByMe = before;
        widget.post.likes += before ? 1 : -1;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;
    final post = widget.post;
    final author = post.author;

    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => PostScreen(postId: post.id, initial: post)),
        ),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(14, 12, 14, 6),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Avatar(author: author),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Flexible(
                              child: Text(
                                author?.name ?? '—',
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontWeight: FontWeight.w700),
                              ),
                            ),
                            if (post.pinned) ...[
                              const SizedBox(width: 6),
                              Icon(Icons.push_pin_rounded, size: 14, color: scheme.primary),
                            ],
                          ],
                        ),
                        Text(
                          '${ltr('@${author?.username ?? ''}')} · ${timeAgo(t, post.createdAt)}'
                          '${post.edited ? ' · ${t('edited')}' : ''}',
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                color: scheme.onSurface.withValues(alpha: 0.6),
                              ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (post.body.trim().isNotEmpty) ...[
                const SizedBox(height: 10),
                Text(post.body),
              ],
              if (post.image != null && post.image!.isNotEmpty) ...[
                const SizedBox(height: 10),
                ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: Image.network(
                    post.image!,
                    fit: BoxFit.cover,
                    errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                  ),
                ),
              ],
              const SizedBox(height: 4),
              Row(
                children: [
                  TextButton.icon(
                    onPressed: _like,
                    icon: Icon(
                      post.likedByMe ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                      size: 20,
                      color: post.likedByMe ? const Color(0xFFFB7185) : null,
                    ),
                    label: Text('${post.likes}'),
                  ),
                  TextButton.icon(
                    onPressed: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => PostScreen(postId: post.id, initial: post)),
                    ),
                    icon: const Icon(Icons.mode_comment_outlined, size: 19),
                    label: Text('${post.comments}'),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
