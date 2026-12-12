import 'package:flutter/material.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:share_plus/share_plus.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../widgets/post_menu.dart';
import 'edit_profile_screen.dart';
import 'event_screen.dart';
import 'events_screen.dart' show eventWhen, eventCountdown;
import 'saved_screen.dart';
import 'chat_screen.dart';
import 'connections_screen.dart';
import 'visitors_screen.dart';
import 'settings_screen.dart';
import 'feed_screen.dart';
import 'highlights_screen.dart';
import 'story_viewer_screen.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, this.username});

  final String? username;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  Profile? _profile;
  List<Highlight> _highlights = const [];
  StoryGroup? _stories;
  String? _error;

  /// Which half of the profile is on screen: what they wrote, or the pictures.
  String _tab = 'posts';

  /// How the posts half is read: what they just said, or what got the most back.
  /// The pictures tab has no use for it, so it always stays in date order.
  bool _top = false;

  String _target = '';
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _target = widget.username ?? AppScope.of(context).me?.username ?? '';
    _load();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final profile = await api.profile(_target);
      // The pins are decoration next to the profile itself: if their call
      // fails, the profile still opens instead of showing an error page.
      List<Highlight> highlights = const [];
      try {
        highlights = await api.highlights(_target);
      } catch (_) {}
      // The stories ring is the same kind of decoration: a failed call just
      // means the avatar has no ring, not that the profile is broken.
      StoryGroup? stories;
      try {
        final group = await api.userStories(_target);
        if (group.stories.isNotEmpty) stories = group;
      } catch (_) {}
      if (!mounted) return;
      setState(() {
        _profile = profile;
        _highlights = highlights;
        _stories = stories;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      // A handle that no longer exists is a missing person, not a broken app.
      final t = T(AppScope.of(context).lang);
      final gone = e is ApiException && e.status == 404;
      setState(() => _error = gone ? t('accountGoneHint') : errorText(e));
    }
  }

  /// Blocking hides the person from everything here; unblocking gives it back.
  Future<void> _toggleBlock(Profile profile) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    if (!profile.blockedByMe) {
      final sure = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(t('blockAccount')),
          content: Text(t('blockAccountHint')),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('cancel'))),
            FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('blockAccount'))),
          ],
        ),
      );
      if (sure != true) return;
    }

    try {
      final blocked = await state.api.toggleBlock(profile.author.username);
      if (!mounted) return;
      setState(() => profile.blockedByMe = blocked);
      messenger.showSnackBar(SnackBar(content: Text(blocked ? t('blocked') : t('unblocked'))));
    } catch (e) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _toggleFollow() async {
    final profile = _profile;
    if (profile == null || profile.isMe) return;
    final api = AppScope.of(context).api;
    try {
      final state = await api.follow(profile.author.username);
      if (!mounted) return;
      setState(() {
        profile.followedByMe = state == 'following';
        profile.requestedByMe = state == 'requested';
      });
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  /// My profile link as a code someone can scan.
  void _showCode(AppState state, T t, String username) {
    final site = state.api.baseUrl.replaceFirst(RegExp(r'/api/v1/?$'), '');
    final link = '$site/@$username';
    showModalBottomSheet<void>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(t('profileCode'), style: Theme.of(ctx).textTheme.titleMedium),
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16)),
                child: QrImageView(data: link, size: 200, backgroundColor: Colors.white),
              ),
              const SizedBox(height: 10),
              Directionality(
                textDirection: TextDirection.ltr,
                child: SelectableText(link, style: Theme.of(ctx).textTheme.bodySmall),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _reportProfile() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final profile = _profile;
    if (profile == null || profile.isMe) return;
    final category = await pickReportCategory(context);
    if (category == null) return;
    try {
      await state.api.reportUser(profile.author.username, category: category);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('reportSent'))));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final profile = _profile;

    if (_error != null) {
      return Scaffold(
        backgroundColor: Colors.transparent,
        appBar: AppBar(title: Text(t('profile'))),
        body: ErrorState(message: _error!, onRetry: _load),
      );
    }
    if (profile == null) {
      return Scaffold(
        backgroundColor: Colors.transparent,
        appBar: AppBar(title: Text(t('profile'))),
        body: const Center(child: CircularProgressIndicator()),
      );
    }

    // One header for all three tabs, built once so a tab switch does
    // not rebuild the whole profile card.
    final header = _ProfileHeader(
        profile: profile,
        tab: _tab,
        onTab: (value) => setState(() => _tab = value),
        top: _top,
        onSort: (value) => setState(() => _top = value),
        stories: _stories,
        onOpenStories: _stories == null
            ? null
            : () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => StoryViewerScreen(groups: [_stories!])),
                ),
        onEdit: () async {
          final changed = await Navigator.of(context).push<bool>(
            MaterialPageRoute(builder: (_) => const EditProfileScreen()),
          );
          if (changed == true) _load();
        },
        onToggleFollow: _toggleFollow,
        highlights: _highlights,
        onOpenHighlight: (highlight) => Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => HighlightViewerScreen(id: highlight.id, title: highlight.title)),
        ),
        onAddHighlight: () async {
          final created = await Navigator.of(context).push<bool>(
            MaterialPageRoute(builder: (_) => const HighlightsArchiveScreen()),
          );
          if (created == true) _load();
        },
        onHighlightsChanged: _load,
        settings: profile.isMe ? _settingsCard(state, t) : null,
    );

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(profile.isMe ? t('profile') : profile.author.name),
        actions: [
          if (profile.isMe)
            IconButton(
              onPressed: () => _showCode(state, t, profile.author.username),
              icon: const Icon(Icons.qr_code_2_rounded),
              tooltip: t('profileCode'),
            ),
          if (profile.isMe)
            IconButton(
              onPressed: () async {
                final changed = await Navigator.of(context).push<bool>(
                  MaterialPageRoute(builder: (_) => const EditProfileScreen()),
                );
                if (changed == true) _load();
              },
              icon: const Icon(Icons.edit_outlined),
              tooltip: t('editProfile'),
            ),
          if (!profile.isMe)
            IconButton(
              onPressed: () => _toggleBlock(profile),
              icon: Icon(profile.blockedByMe ? Icons.lock_open_rounded : Icons.block_rounded),
              tooltip: profile.blockedByMe ? t('unblock') : t('blockAccount'),
            ),
          if (!profile.isMe && profile.canMessage)
            IconButton(
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => ChatScreen(partner: profile.author)),
              ),
              icon: const Icon(Icons.chat_bubble_outline_rounded),
              tooltip: t('sendMessage'),
            ),
          if (!profile.isMe)
            IconButton(
              onPressed: _reportProfile,
              icon: const Icon(Icons.flag_outlined),
              tooltip: t('reportAccount'),
            ),
          IconButton(
            onPressed: () {
              final base = state.api.baseUrl.replaceAll(RegExp(r'/api/v1$'), '');
              final url = '$base/@${profile.author.username}';
              SharePlus.instance.share(ShareParams(text: '${t('shareProfileText')} $url'));
            },
            icon: const Icon(Icons.ios_share_rounded),
            tooltip: t('shareProfile'),
          ),
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh_rounded), tooltip: t('retry')),
        ],
      ),
      body: _tab == 'events'
          ? _ProfileEvents(
              key: const ValueKey('profile-events'),
              username: profile.author.username,
              header: header,
            )
          : PostListView(
        // A fresh list per tab: the media tab is a different question, not a
        // filter over the posts already on screen.
        key: ValueKey('profile-$_tab-$_top'),
        load: (page) => !profile.canViewPosts
            ? Future.value(const PostPage(posts: []))
            : state.api.profilePosts(
                profile.author.username,
                page: page,
                media: _tab == 'media',
                top: _top,
              ),
        emptyIcon: !profile.canViewPosts
            ? Icons.lock_outline_rounded
            : (_tab == 'media' ? Icons.photo_library_outlined : Icons.dynamic_feed_rounded),
        emptyExtra: !profile.canViewPosts
            ? Text(t('postsArePrivate'))
            : (_tab == 'media' ? Text(t('noPictures')) : null),
        grid: _tab == 'media',
        header: header,
      ),
    );
  }

  Widget _settingsCard(AppState state, T t) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: GlassCard(
        radius: 22,
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
        child: Column(
          children: [
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.bookmark_border_rounded),
              title: Text(t('savedPosts')),
              trailing: const Icon(Icons.chevron_left_rounded),
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const SavedScreen()),
              ),
            ),
            Divider(height: 1, color: ink(context, 0.10)),
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.settings_outlined),
              title: Text(t('settings')),
              trailing: const Icon(Icons.chevron_left_rounded),
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const SettingsScreen()),
              ),
            ),
            Divider(height: 1, color: ink(context, 0.10)),
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(Icons.logout_rounded, color: Theme.of(context).colorScheme.error),
              title: Text(t('logout'), style: TextStyle(color: Theme.of(context).colorScheme.error)),
              onTap: () async {
                await state.signOut();
                if (!mounted) return;
                ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('signedOut'))));
              },
            ),
          ],
        ),
      ),
    );
  }
}

/// Profile identity card: a gradient cover band, the avatar breaking out of it,
/// then name, bio, stats and the follow control.
class _ProfileHeader extends StatelessWidget {
  const _ProfileHeader({
    required this.profile,
    required this.tab,
    required this.onTab,
    required this.top,
    required this.onSort,
    required this.onEdit,
    required this.onToggleFollow,
    required this.highlights,
    required this.onOpenHighlight,
    required this.onAddHighlight,
    required this.onHighlightsChanged,
    required this.stories,
    required this.onOpenStories,
    this.settings,
  });

  final Profile profile;
  final String tab;
  final ValueChanged<String> onTab;
  final bool top;
  final ValueChanged<bool> onSort;
  final VoidCallback onEdit;
  final VoidCallback onToggleFollow;
  final List<Highlight> highlights;
  final void Function(Highlight) onOpenHighlight;
  final VoidCallback onAddHighlight;
  final VoidCallback onHighlightsChanged;

  /// Their current stories, when they have any: the avatar wears a ring and
  /// opens the player, like the rings on the feed.
  final StoryGroup? stories;
  final VoidCallback? onOpenStories;
  final Widget? settings;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 6, 14, 4),
      child: Column(
        children: [
          GlassCard(
            radius: 28,
            child: Column(
              children: [
                ClipRRect(
                  borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
                  child: Container(
                    height: 92,
                    width: double.infinity,
                    decoration: const BoxDecoration(gradient: WasalGradients.brand),
                    child: Align(
                      alignment: AlignmentDirectional.topStart,
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Icon(Icons.auto_awesome_rounded, size: 18, color: Colors.white.withValues(alpha: 0.55)),
                      ),
                    ),
                  ),
                ),
                Transform.translate(
                  offset: const Offset(0, -34),
                  child: Column(
                    children: [
                      Container(
                        padding: const EdgeInsets.all(3),
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: Theme.of(context).brightness == Brightness.dark
                              ? const Color(0xFF141221)
                              : Colors.white,
                        ),
                        child: _AvatarWithStories(
                          author: profile.author,
                          stories: stories,
                          onTap: onOpenStories,
                        ),
                      ),
                      const SizedBox(height: 10),
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Flexible(child: Text(profile.author.name, style: ashenIfGone(context, profile.blockedByMe, Theme.of(context).textTheme.titleLarge))),
                          if (profile.isPrivate) ...[
                            const SizedBox(width: 6),
                            Tooltip(
                              message: t('privateAccount'),
                              child: Icon(Icons.lock_outline_rounded, size: 16, color: scheme.onSurface.withValues(alpha: 0.55)),
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 2),
                      Text(
                        ltr('@${profile.author.username}'),
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                              color: scheme.onSurface.withValues(alpha: 0.55),
                            ),
                      ),
                      if ((profile.author.bio ?? '').isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 24),
                          child: Text(
                            profile.author.bio!,
                            textAlign: TextAlign.center,
                            style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontSize: 13.5),
                          ),
                        ),
                      ],
                      if (profile.mutual > 0) ...[
                        const SizedBox(height: 6),
                        Text(
                          t('mutualFollow').replaceAll(':n', '${profile.mutual}'),
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.primary),
                        ),
                      ],
                      if (profile.isMe && ((profile.author.bio ?? '').isEmpty || (profile.author.avatar ?? '').isEmpty)) ...[
                        const SizedBox(height: 12),
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: InkWell(
                            borderRadius: BorderRadius.circular(16),
                            onTap: onEdit,
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(16),
                                border: Border.all(color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.35)),
                              ),
                              child: Row(
                                children: [
                                  Icon(Icons.auto_fix_high_rounded, size: 20, color: Theme.of(context).colorScheme.primary),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(t('profileNudgeTitle'), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                                        Text(t('profileNudgeBody'), style: Theme.of(context).textTheme.bodySmall),
                                      ],
                                    ),
                                  ),
                                  const Icon(Icons.chevron_left_rounded, size: 18),
                                ],
                              ),
                            ),
                          ),
                        ),
                      ],
                      const SizedBox(height: 14),
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 16),
                        child: Container(
                          padding: const EdgeInsets.symmetric(vertical: 10),
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(18),
                            color: scheme.onSurface.withValues(alpha: 0.05),
                          ),
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                            children: [
                              _Stat(value: profile.posts, label: t('posts')),
                              Container(width: 1, height: 26, color: scheme.onSurface.withValues(alpha: 0.08)),
                              InkWell(
                                borderRadius: BorderRadius.circular(12),
                                onTap: () => Navigator.of(context).push(MaterialPageRoute(
                                  builder: (_) => ConnectionsScreen(username: profile.author.username, kind: 'followers'),
                                )),
                                child: _Stat(value: profile.followers, label: t('followers')),
                              ),
                              Container(width: 1, height: 26, color: scheme.onSurface.withValues(alpha: 0.08)),
                              InkWell(
                                borderRadius: BorderRadius.circular(12),
                                onTap: () => Navigator.of(context).push(MaterialPageRoute(
                                  builder: (_) => ConnectionsScreen(username: profile.author.username, kind: 'following'),
                                )),
                                child: _Stat(value: profile.following, label: t('followingCount')),
                              ),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 14),
                      if (profile.isMe)
                        Padding(
                          padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                          child: Material(
                            color: scheme.onSurface.withValues(alpha: 0.05),
                            borderRadius: BorderRadius.circular(16),
                            child: InkWell(
                              borderRadius: BorderRadius.circular(16),
                              onTap: () => Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => const VisitorsScreen(),
                                ),
                              ),
                              child: Padding(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 14,
                                  vertical: 12,
                                ),
                                child: Row(
                                  children: [
                                    const Icon(
                                      Icons.visibility_outlined,
                                      size: 18,
                                    ),
                                    const SizedBox(width: 10),
                                    Expanded(
                                      child: Text(
                                        t('profileVisitors'),
                                        style: const TextStyle(
                                          fontWeight: FontWeight.w600,
                                        ),
                                      ),
                                    ),
                                    const Icon(
                                      Icons.chevron_left_rounded,
                                      size: 18,
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        ),
                      if (profile.isMe)
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: SizedBox(
                            width: double.infinity,
                            child: FilledButton.icon(
                              onPressed: onEdit,
                              icon: const Icon(Icons.edit_outlined, size: 18),
                              label: Text(t('editProfile')),
                            ),
                          ),
                        )
                      else
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: SizedBox(
                            width: double.infinity,
                            child: profile.followedByMe
                                ? OutlinedButton.icon(
                                    onPressed: onToggleFollow,
                                    icon: const Icon(Icons.check_rounded, size: 18),
                                    label: Text(t('following')),
                                  )
                                : profile.requestedByMe
                                    ? OutlinedButton.icon(
                                        onPressed: onToggleFollow,
                                        icon: const Icon(Icons.schedule_rounded, size: 18),
                                        label: Text(t('requestSent')),
                                      )
                                    : FilledButton.icon(
                                        onPressed: onToggleFollow,
                                        icon: const Icon(Icons.person_add_alt_1_rounded, size: 18),
                                        label: Text(t('follow')),
                                      ),
                          ),
                        ),
                      const SizedBox(height: 6),
                    ],
                  ),
                ),
              ],
            ),
          ),
          if (highlights.isNotEmpty || profile.isMe)
            Padding(
              padding: const EdgeInsets.only(top: 10),
              child: HighlightsRow(
                highlights: highlights,
                isMe: profile.isMe,
                onOpen: onOpenHighlight,
                onAdd: onAddHighlight,
                onChanged: onHighlightsChanged,
              ),
            ),
          if (settings != null) settings!,
          Padding(
            padding: const EdgeInsets.only(top: 12),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                _ProfileTab(
                  key: const ValueKey('profile-tab-posts'),
                  label: t('posts'),
                  active: tab == 'posts',
                  onTap: () => onTab('posts'),
                ),
                const SizedBox(width: 8),
                _ProfileTab(
                  key: const ValueKey('profile-tab-media'),
                  label: t('media'),
                  active: tab == 'media',
                  onTap: () => onTab('media'),
                ),
                const SizedBox(width: 8),
                _ProfileTab(
                  key: const ValueKey('profile-tab-events'),
                  label: t('events'),
                  active: tab == 'events',
                  onTap: () => onTab('events'),
                ),
              ],
            ),
          ),
          // Two ways to read the same list. The pictures half keeps its date
          // order, so these only show up on the posts half.
          if (tab == 'posts')
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  _ProfileTab(
                    key: const ValueKey('profile-sort-latest'),
                    label: t('latestPosts'),
                    active: !top,
                    small: true,
                    onTap: () => onSort(false),
                  ),
                  const SizedBox(width: 8),
                  _ProfileTab(
                    key: const ValueKey('profile-sort-top'),
                    label: t('mostEngaging'),
                    active: top,
                    small: true,
                    onTap: () => onSort(true),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// One of the two pills under the profile card: posts or pictures.
class _ProfileTab extends StatelessWidget {
  const _ProfileTab({
    super.key,
    required this.label,
    required this.active,
    required this.onTap,
    this.small = false,
  });

  final String label;
  final bool active;
  final VoidCallback onTap;

  /// The sort pills sit under the two tabs, a size down so they read as a
  /// second level rather than a third tab.
  final bool small;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: active ? null : onTap,
        child: Container(
          padding: EdgeInsets.symmetric(horizontal: small ? 14 : 22, vertical: small ? 6 : 9),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(small ? 11 : 14),
            gradient: active ? WasalGradients.brand : null,
            color: active ? null : scheme.onSurface.withValues(alpha: 0.06),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: small ? 11.5 : 13,
              fontWeight: FontWeight.w700,
              color: active ? Colors.white : scheme.onSurface.withValues(alpha: 0.72),
            ),
          ),
        ),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.value, required this.label});

  final int value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Text('$value', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
        const SizedBox(height: 2),
        Text(
          label,
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.55),
              ),
        ),
      ],
    );
  }
}

/// The avatar on a profile wears a gradient ring when that person has stories
/// up, and tapping it opens them, the same way the rings on the feed work.
class _AvatarWithStories extends StatelessWidget {
  const _AvatarWithStories({required this.author, required this.stories, this.onTap});

  final Author author;
  final StoryGroup? stories;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final group = stories;
    if (group == null) return Avatar(author: author, size: 84, ring: false);

    return Semantics(
      button: true,
      label: group.author.name,
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(3),
          decoration: const BoxDecoration(shape: BoxShape.circle, gradient: WasalGradients.brand),
          child: Avatar(author: author, size: 84, ring: false),
        ),
      ),
    );
  }
}


/// The events one person is hosting, under the same profile header. It is not
/// a PostListView: an event is a different row, not a post.
class _ProfileEvents extends StatefulWidget {
  const _ProfileEvents({super.key, required this.username, required this.header});

  final String username;
  final Widget header;

  @override
  State<_ProfileEvents> createState() => _ProfileEventsState();
}

class _ProfileEventsState extends State<_ProfileEvents> {
  List<EventItem>? _events;
  bool _failed = false;

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // The API lives on an inherited widget, so it is only reachable here.
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    try {
      final rows = await AppScope.of(context).api.userEvents(widget.username);
      if (!mounted) return;
      setState(() {
        _events = rows;
        _failed = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final rows = _events;

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: EdgeInsets.zero,
        children: [
          widget.header,
          if (_failed)
            Padding(
              padding: const EdgeInsets.all(16),
              child: Text(t('noEvents'), textAlign: TextAlign.center),
            )
          else if (rows == null)
            const Padding(
              padding: EdgeInsets.all(32),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (rows.isEmpty)
            Padding(
              padding: const EdgeInsets.all(28),
              child: Text(t('noEvents'), textAlign: TextAlign.center),
            )
          else
            for (final event in rows) _row(context, t, event),
          const SizedBox(height: 24),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, T t, EventItem event) {
    final left = eventCountdown(t, event.startsAt);
    final when = left.isEmpty ? eventWhen(event.startsAt) : '${eventWhen(event.startsAt)} · $left';
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
      child: GlassCard(
        radius: 22,
        child: ListTile(
          key: ValueKey('profile-event-${event.id}'),
          leading: const Icon(Icons.event_rounded),
          title: Text(event.title, maxLines: 1, overflow: TextOverflow.ellipsis),
          subtitle: Text(when, maxLines: 1, overflow: TextOverflow.ellipsis),
          trailing: const Icon(Icons.chevron_left_rounded),
          onTap: () => Navigator.of(context).push(
            MaterialPageRoute(builder: (_) => EventScreen(event: event)),
          ),
        ),
      ),
    );
  }
}
