import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../screens/post_screen.dart';
import '../theme.dart';
import '../strings.dart';
import 'common.dart';
import 'likers_sheet.dart';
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
    } catch (_) {
      if (!mounted) return;
      setState(() => _saved = before);
      // The same words a failed repost uses: the person does not need to read
      // the exception, only that it did not go through.
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('actionFailed'))));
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

  /// Repost it, or take my repost back. The website keeps the same count.
  Future<void> _toggleRepost() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    try {
      final res = await state.api.toggleRepost(widget.post.id);
      if (!mounted) return;
      setState(() {
        widget.post.reposts = res.count;
        widget.post.repostedByMe = res.reposted;
      });
      widget.onChanged?.call();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(t('actionFailed'))),
      );
    }
  }

  Future<void> _vote(int optionId) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final poll = await AppScope.of(context).api.votePoll(
        widget.post.id,
        optionId,
      );
      if (!mounted) return;
      setState(() => widget.post.poll = poll);
      widget.onChanged?.call();
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(e.message)));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
            if (post.repostOf != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Row(
                  children: [
                    Icon(Icons.repeat_rounded, size: 15, color: scheme.primary),
                    const SizedBox(width: 6),
                    Flexible(
                      child: Text(
                        '${author?.name ?? ''} · ${t('repostedBy')}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w600,
                          color: scheme.primary,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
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
                                style: ashenIfGone(context, author?.gone ?? false,
                                    Theme.of(context).textTheme.titleSmall),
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
                    post.image!, headers: ApiClient.imageHeaders,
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
            if (post.poll != null) ...[
              const SizedBox(height: 12),
              _PollBox(poll: post.poll!, t: t, onVote: _vote),
            ],
            if (post.repostOf != null) ...[
              const SizedBox(height: 12),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  border: Border.all(
                    color: scheme.onSurface.withValues(alpha: 0.12),
                  ),
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Avatar(author: post.repostOf!.author, size: 26),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            post.repostOf!.author?.name ?? '—',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: ashenIfGone(context, post.repostOf!.author?.gone ?? false,
                                const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                            )),
                          ),
                        ),
                      ],
                    ),
                    if (post.repostOf!.body.trim().isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text(
                        post.repostOf!.body,
                        maxLines: 6,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodyMedium,
                      ),
                    ],
                    if (post.repostOf!.image != null &&
                        post.repostOf!.image!.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(12),
                        child: Image.network(
                          post.repostOf!.image!, headers: ApiClient.imageHeaders,
                          fit: BoxFit.cover,
                          width: double.infinity,
                          errorBuilder: (_, __, ___) =>
                              const SizedBox.shrink(),
                        ),
                      ),
                    ],
                  ],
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
                  onCountTap: post.likes > 0
                      ? () => showLikersSheet(context, postId: post.id, count: post.likes)
                      : null,
                ),
                _Action(
                  label: t('comment'),
                  icon: Icons.mode_comment_outlined,
                  count: post.comments,
                  onTap: open,
                ),
                _Action(
                  label: t('repost'),
                  icon: Icons.repeat_rounded,
                  count: post.reposts,
                  active: post.repostedByMe,
                  activeColor: scheme.primary,
                  onTap: _toggleRepost,
                  onCountTap: post.reposts > 0
                      ? () => showRepostersSheet(context, postId: post.id, count: post.reposts)
                      : null,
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
    this.onCountTap,
  });

  final IconData icon;
  final VoidCallback onTap;
  final int? count;
  final bool active;
  final Color? activeColor;

  /// What the button does, for a screen reader. An icon on its own says nothing.
  final String? label;

  /// Tapping the number does something of its own: the like count opens the
  /// list of who liked the post.
  final VoidCallback? onCountTap;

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
                GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: onCountTap,
                  child: Text(
                    count! > 999
                        ? '${(count! / 1000).toStringAsFixed(1)}k'
                        : '$count',
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                      color: color,
                    ),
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

/// The question under a post: answers to tap before voting, bars after.
class _PollBox extends StatelessWidget {
  const _PollBox({required this.poll, required this.t, required this.onVote});

  final PostPoll poll;
  final T t;
  final ValueChanged<int> onVote;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final muted = scheme.onSurface.withValues(alpha: 0.6);
    final showResults = poll.closed || poll.voted;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final option in poll.options)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: showResults
                ? _PollResult(
                    option: option,
                    mine: poll.myOption == option.id,
                    scheme: scheme,
                  )
                : OutlinedButton(
                    onPressed: () => onVote(option.id),
                    style: OutlinedButton.styleFrom(
                      alignment: AlignmentDirectional.centerStart,
                      padding: const EdgeInsets.symmetric(
                        horizontal: 14,
                        vertical: 12,
                      ),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(14),
                      ),
                    ),
                    child: Text(
                      option.label,
                      textAlign: TextAlign.start,
                      style: const TextStyle(height: 1.3),
                    ),
                  ),
          ),
        Row(
          children: [
            Icon(Icons.bar_chart_rounded, size: 15, color: muted),
            const SizedBox(width: 6),
            Text(
              '${poll.totalVotes} ${t('votes')}',
              style: TextStyle(fontSize: 12, color: muted),
            ),
            if (poll.voted && !poll.closed) ...[
              const SizedBox(width: 8),
              Flexible(
                child: Text(
                  '· ${t('change_vote')}',
                  style: TextStyle(fontSize: 12, color: muted),
                ),
              ),
            ],
            if (poll.closed) ...[
              const SizedBox(width: 8),
              Text(
                '· ${t('poll_closed')}',
                style: TextStyle(fontSize: 12, color: muted),
              ),
            ],
          ],
        ),
      ],
    );
  }
}

/// One answer after the vote, with its share drawn behind the words.
class _PollResult extends StatelessWidget {
  const _PollResult({
    required this.option,
    required this.mine,
    required this.scheme,
  });

  final PollOption option;
  final bool mine;
  final ColorScheme scheme;

  @override
  Widget build(BuildContext context) {
    final share = (option.percent / 100).clamp(0.0, 1.0);
    final muted = scheme.onSurface.withValues(alpha: 0.6);

    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: mine
              ? scheme.primary
              : scheme.onSurface.withValues(alpha: 0.18),
        ),
      ),
      child: Stack(
        children: [
          Positioned.fill(
            child: FractionallySizedBox(
              alignment: AlignmentDirectional.centerStart,
              widthFactor: share,
              child: ColoredBox(color: scheme.primary.withValues(alpha: 0.18)),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            child: Row(
              children: [
                if (mine) ...[
                  Icon(Icons.check_rounded, size: 16, color: scheme.primary),
                  const SizedBox(width: 6),
                ],
                Expanded(
                  child: Text(option.label, style: const TextStyle(height: 1.3)),
                ),
                Text(
                  '${option.percent}%',
                  style: TextStyle(fontSize: 12, color: muted),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
