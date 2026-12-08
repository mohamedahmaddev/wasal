import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../screens/post_screen.dart';
import '../theme.dart';
import '../strings.dart';
import 'common.dart';
import 'share_sheet.dart';
import 'post_menu.dart';
import '../screens/image_viewer_screen.dart';
import '../screens/profile_screen.dart';
import 'mentions.dart';
import 'post_menu.dart';
import 'reactions.dart';

class PostCard extends StatefulWidget {
  const PostCard({
    super.key,
    required this.post,
    this.onChanged,
    this.onDeleted,
  });

  final Post post;
  final VoidCallback? onChanged;
  final VoidCallback? onDeleted;

  @override
  State<PostCard> createState() => _PostCardState();
}

class _PostCardState extends State<PostCard> {
  bool _busy = false;
  bool _saved = false;

  Future<void> _toggleSave() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final before = _saved;
    setState(() => _saved = !before);
    try {
      final saved = await state.api.toggleSave(widget.post.id);
      if (!mounted) return;
      setState(() => _saved = saved);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(saved ? t('saved') : t('bookmark'))),
      );
    } catch (e) {
      if (!mounted) return;
      setState(() => _saved = before);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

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

  Future<void> _react(String emoji) async {
    final state = AppScope.of(context);
    try {
      final updated = await state.api.reactPost(widget.post.id, emoji);
      if (!mounted) return;
      setState(() => widget.post.reactions = updated);
      widget.onChanged?.call();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  Future<void> _confirmDelete() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('deletePost')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: Text(t('no')),
          ),
          FilledButton(
            onPressed: () => Navigator.of(ctx).pop(true),
            child: Text(t('yes')),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await state.api.deletePost(widget.post.id);
      if (!mounted) return;
      widget.onDeleted?.call();
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(t('saved'))));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final mine = widget.post.author?.username == state.me?.username;
    final scheme = Theme.of(context).colorScheme;
    final post = widget.post;
    final author = post.author;
    final muted = scheme.onSurface.withValues(alpha: 0.55);

    void open() => Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PostScreen(postId: post.id, initial: post),
      ),
    );

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
      child: GlassCard(
        radius: 26,
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 6),
        onTap: open,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                InkWell(
                  onTap: () {
                    final username = author?.username;
                    if (username == null || username.isEmpty) return;
                    Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => ProfileScreen(username: username),
                      ),
                    );
                  },
                  child: Avatar(author: author, size: 46),
                ),
                const SizedBox(width: 11),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: InkWell(
                              onTap: () {
                                final username = author?.username;
                                if (username == null || username.isEmpty)
                                  return;
                                Navigator.of(context).push(
                                  MaterialPageRoute(
                                    builder: (_) =>
                                        ProfileScreen(username: username),
                                  ),
                                );
                              },
                              child: Text(
                                author?.name ?? '—',
                                overflow: TextOverflow.ellipsis,
                                maxLines: 1,
                                style: Theme.of(context).textTheme.titleSmall,
                              ),
                            ),
                          ),
                          if (post.pinned) ...[
                            const SizedBox(width: 5),
                            Icon(
                              Icons.push_pin_rounded,
                              size: 13,
                              color: scheme.primary,
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 2),
                      Text(
                        '${ltr('@${author?.username ?? ''}')} · ${timeAgo(t, post.createdAt)}'
                        '${post.edited ? ' · ${t('edited')}' : ''}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(color: muted),
                      ),
                    ],
                  ),
                ),
                if (mine)
                  GlassIconButton(
                    icon: Icons.more_horiz_rounded,
                    size: 32,
                    onPressed: () => showPostMenu(
                      context,
                      widget.post,
                      onChanged: widget.onChanged,
                      onDeleted: widget.onDeleted,
                    ),
                    tooltip: t('delete'),
                  )
                else
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 9,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: scheme.primary.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(999),
                    ),
                    child: Text(
                      t('suggested'),
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w700,
                        color: scheme.primary,
                      ),
                    ),
                  ),
              ],
            ),
            if (post.body.trim().isNotEmpty) ...[
              const SizedBox(height: 12),
              MentionText(
                post.body,
                style: Theme.of(context).textTheme.bodyMedium
                    ?.copyWith(height: 1.62),
                onTapUser: (username) => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => ProfileScreen(username: username),
                  ),
                ),
              ),
            ],
            if (post.image != null && post.image!.isNotEmpty) ...[
              const SizedBox(height: 12),
              ClipRRect(
                borderRadius: BorderRadius.circular(18),
                child: InkWell(
                  onTap: () =>
                      openImage(context, post.image!, caption: post.body),
                  child: Image.network(
                    post.image!,
                    fit: BoxFit.cover,
                    width: double.infinity,
                    // Screen readers get the words of the post for the picture.
                    semanticLabel: post.body.trim().isEmpty
                        ? null
                        : post.body.trim(),
                    errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                  ),
                ),
              ),
            ],
            const SizedBox(height: 10),
            ReactionStrip(reactions: post.reactions, t: t, onPick: _react),
            const SizedBox(height: 4),
            Divider(color: scheme.onSurface.withValues(alpha: 0.07)),
            Row(
              children: [
                _Action(
                  label: t('like'),
                  icon: (post.reactions.mine != null || post.likedByMe)
                      ? Icons.favorite_rounded
                      : Icons.favorite_border_rounded,
                  count: post.reactions.total > 0
                      ? post.reactions.total
                      : post.likes,
                  active: post.reactions.mine != null || post.likedByMe,
                  activeColor: WasalColors.rose,
                  onTap: () => _react('❤️'),
                ),
                _Action(
                  label: t('comment'),
                  icon: Icons.mode_comment_outlined,
                  count: post.comments,
                  onTap: open,
                ),
                _Action(
                  label: t('share'),
                  icon: Icons.ios_share_rounded,
                  onTap: () => showWasalShareSheet(
                    context,
                    link: '$wasalWebBase/posts/${post.id}',
                    text: post.body,
                    onToast: (m) =>
                        ScaffoldMessenger.of(context)
                            .showSnackBar(SnackBar(content: Text(m))),
                  ),
                ),
                const Spacer(),
                _Action(
                  label: t('save'),
                  icon: _saved
                      ? Icons.bookmark_rounded
                      : Icons.bookmark_border_rounded,
                  active: _saved,
                  activeColor: scheme.primary,
                  onTap: _toggleSave,
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Compact icon + count control used along the bottom of a card. Reads as one
/// tappable pill with a soft tint when it is active.
class _Action extends StatelessWidget {
  const _Action({
    required this.icon,
    required this.onTap,
    this.count,
    this.active = false,
    this.activeColor,
    this.label,
  });

  final IconData icon;
  final VoidCallback onTap;
  final int? count;
  final bool active;
  final Color? activeColor;

  /// What the button does, for a screen reader. An icon on its own says nothing.
  final String? label;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final color = active
        ? (activeColor ?? scheme.primary)
        : scheme.onSurface.withValues(alpha: 0.62);
    return Semantics(
      button: true,
      label: label,
      child: Pressable(
        radius: 999,
        onTap: onTap,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(999),
            color: active ? color.withValues(alpha: 0.14) : Colors.transparent,
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 19, color: color),
              if (count != null && count! > 0) ...[
                const SizedBox(width: 6),
                Text(
                  count! > 999
                      ? '${(count! / 1000).toStringAsFixed(1)}k'
                      : '$count',
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    color: color,
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
