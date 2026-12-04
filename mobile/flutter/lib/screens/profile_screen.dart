import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'edit_profile_screen.dart';
import 'saved_screen.dart';
import 'feed_screen.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, this.username});

  final String? username;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  Profile? _profile;
  String? _error;
  final _listKey = GlobalKey<PostListViewState>();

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
      if (!mounted) return;
      setState(() {
        _profile = profile;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = '$e');
    }
  }

  Future<void> _toggleFollow() async {
    final profile = _profile;
    if (profile == null || profile.isMe) return;
    final api = AppScope.of(context).api;
    try {
      final following = await api.follow(profile.author.username);
      if (!mounted) return;
      setState(() {
        profile.followedByMe = following;
      });
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final profile = _profile;
    final scheme = Theme.of(context).colorScheme;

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

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(profile.isMe ? t('profile') : profile.author.name),
        actions: [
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
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh_rounded), tooltip: t('retry')),
        ],
      ),
      body: PostListView(
        key: _listKey,
        load: (page) => state.api.profilePosts(profile.author.username, page: page),
        header: Column(
          children: [
            const SizedBox(height: 8),
            Avatar(author: profile.author, size: 92),
            const SizedBox(height: 10),
            Text(profile.author.name, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
            Text(ltr('@${profile.author.username}'),
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: scheme.onSurface.withValues(alpha: 0.6))),
            if ((profile.author.bio ?? '').isNotEmpty) ...[
              const SizedBox(height: 6),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 32),
                child: Text(profile.author.bio!, textAlign: TextAlign.center),
              ),
            ],
            const SizedBox(height: 14),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                _Stat(value: profile.posts, label: t('posts')),
                _Stat(value: profile.followers, label: t('followers')),
                _Stat(value: profile.following, label: t('followingCount')),
              ],
            ),
            const SizedBox(height: 12),
            if (!profile.isMe)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 24),
                child: profile.followedByMe
                    ? OutlinedButton.icon(
                        onPressed: _toggleFollow,
                        icon: const Icon(Icons.check_rounded),
                        label: Text(t('following')),
                      )
                    : FilledButton.icon(
                        onPressed: _toggleFollow,
                        icon: const Icon(Icons.person_add_alt_1_rounded),
                        label: Text(t('follow')),
                      ),
              ),
            if (profile.isMe) _settingsCard(state, t),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }

  Widget _settingsCard(AppState state, T t) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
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
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.translate_rounded),
                title: Text(t('language')),
                trailing: SegmentedButton<String>(
                  showSelectedIcon: false,
                  style: const ButtonStyle(visualDensity: VisualDensity.compact),
                  segments: [
                    ButtonSegment(value: 'ar', label: Text(t('arabic'))),
                    ButtonSegment(value: 'en', label: Text(t('english'))),
                  ],
                  selected: {state.lang},
                  onSelectionChanged: (v) => state.setLang(v.first),
                ),
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                secondary: const Icon(Icons.dark_mode_outlined),
                title: Text(t('darkMode')),
                value: state.dark,
                onChanged: state.setDark,
              ),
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
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 18),
      child: Column(
        children: [
          Text('$value', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
          Text(label, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
    );
  }
}
