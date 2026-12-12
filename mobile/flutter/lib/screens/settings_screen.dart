import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:share_plus/share_plus.dart';

import '../app_state.dart';
import '../models.dart';
import '../app_version.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'two_factor_screen.dart';
import 'blocked_screen.dart';
import 'close_friends_screen.dart';
import 'follow_requests_screen.dart';
import 'muted_words_screen.dart';
import 'post_archive_screen.dart';
import 'story_archive_screen.dart';
import 'edit_profile_screen.dart';
import 'saved_screen.dart';
import '../api/api_client.dart';

/// The website's settings page, plus the phone-only preferences (theme, sounds,
/// permissions) that a browser keeps in localStorage.
class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  SettingsData? _data;
  bool _stepsHidden = false;
  List<String> _mutedNotifs = const [];
  bool _loading = true;
  String? _error;
  String? _busy;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    if (!mounted) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await AppScope.of(context).api.settings();
      var stepsHidden = false;
      var mutedNotifs = <String>[];
      try {
        mutedNotifs = await AppScope.of(context).api.notificationPrefs();
      } catch (_) {
        // The switches simply stay as they were; the page still works.
      }
      try {
        final steps = await AppScope.of(context).api.firstSteps();
        stepsHidden = steps['hidden'] == true;
      } catch (_) {
        // Without the flag the row stays hidden; nothing breaks.
      }
      if (!mounted) return;
      setState(() {
        _data = data;
        _stepsHidden = stepsHidden;
        _mutedNotifs = mutedNotifs;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = errorText(e);
      });
    }
  }

  /// Bring the first-steps card back to the home feed after it was hidden.
  Future<void> _restoreFirstSteps() async {
    final state = AppScope.of(context);
    try {
      await state.api.setFirstStepsHidden(false);
      if (!mounted) return;
      setState(() => _stepsHidden = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(T(state.lang)('firstStepsRestored'))));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  /// Turn one kind of notification on or off; the bell on the website follows.
  Future<void> _setNotif(String group, bool on) async {
    final state = AppScope.of(context);
    final before = List<String>.from(_mutedNotifs);
    setState(() {
      final rest = _mutedNotifs.where((g) => g != group).toList();
      _mutedNotifs = on ? rest : [...rest, group];
    });
    try {
      final saved = await state.api.setNotificationPrefs(_mutedNotifs);
      if (!mounted) return;
      setState(() => _mutedNotifs = saved);
    } catch (e) {
      if (!mounted) return;
      setState(() => _mutedNotifs = before);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Widget _toggleRow({required IconData icon, required String title, required bool value, required ValueChanged<bool> onChanged}) {
    return Row(
      children: [
        Icon(icon, size: 19),
        const SizedBox(width: 10),
        Expanded(child: Text(title, style: const TextStyle(fontWeight: FontWeight.w600))),
        Switch(value: value, onChanged: onChanged),
      ],
    );
  }

  Future<void> _savePrivacy({String? story, String? message, String? presence, bool? isPrivate}) async {
    final state = AppScope.of(context);
    final data = _data;
    if (data == null) return;

    final before = (data.storyPrivacy, data.messagePrivacy, data.presencePrivacy, data.isPrivate);
    setState(() {
      if (story != null) data.storyPrivacy = story;
      if (message != null) data.messagePrivacy = message;
      if (presence != null) data.presencePrivacy = presence;
      if (isPrivate != null) data.isPrivate = isPrivate;
      _busy = 'privacy';
    });

    try {
      await state.api.updateSettings(
        storyPrivacy: story,
        messagePrivacy: message,
        presencePrivacy: presence,
        isPrivate: isPrivate,
      );
    } catch (e) {
      if (!mounted) return;
      data.storyPrivacy = before.$1;
      data.messagePrivacy = before.$2;
      data.presencePrivacy = before.$3;
      data.isPrivate = before.$4;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  Future<void> _toggleClose(FollowerRow row) async {
    final state = AppScope.of(context);
    setState(() => _busy = 'close:${row.author.id}');
    try {
      final on = await state.api.toggleClose(row.author.username);
      if (!mounted) return;
      setState(() => row.close = on);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  /// Muting keeps someone's posts out of my feed and search; they are not told
  /// and their profile still opens, so it is not the same as a block.
  Future<void> _toggleMute(FollowerRow row) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    setState(() => _busy = 'mute:${row.author.id}');
    try {
      final on = await state.api.toggleMute(row.author.username);
      if (!mounted) return;
      setState(() {
        row.muted = on;
        final muted = _data?.muted;
        if (muted != null) {
          muted.removeWhere((a) => a.id == row.author.id);
          if (on) muted.add(row.author);
        }
      });
      messenger.showSnackBar(SnackBar(content: Text(t(on ? 'mutedDone' : 'unmutedDone'))));
    } catch (e) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  Future<void> _toggleHidden(FollowerRow row) async {
    final state = AppScope.of(context);
    setState(() => _busy = 'hidden:${row.author.id}');
    try {
      final on = await state.api.toggleHidden(row.author.username);
      if (!mounted) return;
      setState(() => row.hidden = on);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  Future<void> _unblock(Author author) async {
    final state = AppScope.of(context);
    setState(() => _busy = 'block:${author.id}');
    try {
      final blocked = await state.api.toggleBlock(author.username);
      if (!mounted) return;
      if (!blocked) {
        setState(() => _data?.blocked.removeWhere((a) => a.id == author.id));
      }
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  /// The admin hands out temporary passwords, so there has to be a way to put
  /// a real one in place. Same rule as the web: the old password comes first.
  Future<void> _changePassword() async {
    final t = T(AppScope.of(context).lang);
    final current = TextEditingController();
    final next = TextEditingController();
    final again = TextEditingController();
    final messenger = ScaffoldMessenger.of(context);

    final save = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('changePassword')),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: current, obscureText: true, decoration: InputDecoration(labelText: t('currentPassword'))),
            TextField(controller: next, obscureText: true, decoration: InputDecoration(labelText: t('newPassword'))),
            TextField(controller: again, obscureText: true, decoration: InputDecoration(labelText: t('newPasswordAgain'))),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(t('save'))),
        ],
      ),
    );

    if (save != true) return;
    if (next.text.length < 8) {
      messenger.showSnackBar(SnackBar(content: Text(t('passwordTooShort'))));
      return;
    }
    if (next.text != again.text) {
      messenger.showSnackBar(SnackBar(content: Text(t('passwordsDiffer'))));
      return;
    }

    try {
      await AppScope.of(context).api.changePassword(current: current.text, next: next.text);
      messenger.showSnackBar(SnackBar(content: Text(t('passwordChanged'))));
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _logout() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    await state.signOut();
    if (!mounted) return;
    Navigator.of(context).popUntil((route) => route.isFirst);
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('signedOut'))));
  }

  /// The phone is gone or someone else has the account: cut every device off.
  /// Everything the site holds about me, as a file I can keep or send on.
  Future<void> _exportData() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('myData')),
        content: Text(t('myDataBody')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('download'))),
        ],
      ),
    );
    if (sure != true) return;

    try {
      final data = await state.api.exportData();
      final name = state.me?.username ?? 'wasal';
      final file = File('${Directory.systemTemp.path}/wasal-$name.json');
      await file.writeAsString(const JsonEncoder.withIndent('  ').convert(data));
      await SharePlus.instance.share(ShareParams(
        files: [XFile(file.path, mimeType: 'application/json')],
        text: t('myData'),
      ));
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  /// Closing the account: the person goes, the conversations stay.
  Future<void> _deleteAccount() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final password = TextEditingController();
    final word = TextEditingController();
    final messenger = ScaffoldMessenger.of(context);

    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('deleteAccount')),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(t('deleteAccountBody'), style: Theme.of(ctx).textTheme.bodySmall),
            const SizedBox(height: 12),
            TextField(
              controller: password,
              obscureText: true,
              decoration: InputDecoration(labelText: t('password')),
            ),
            const SizedBox(height: 8),
            TextField(
              controller: word,
              decoration: InputDecoration(labelText: t('deleteAccountConfirm')),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('delete'))),
        ],
      ),
    );
    if (sure != true) return;

    if (word.text.trim() != 'حذف') {
      messenger.showSnackBar(SnackBar(content: Text(t('deleteAccountConfirm'))));
      return;
    }

    try {
      await state.api.deleteAccount(password.text);
      await state.signOut();
      if (!mounted) return;
      Navigator.of(context).popUntil((route) => route.isFirst);
      messenger.showSnackBar(SnackBar(content: Text(t('accountDeleted'))));
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _logoutEverywhere() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final sure = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(t('logoutEverywhere')),
        content: Text(t('logoutEverywhereBody')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(t('logoutEverywhere'))),
        ],
      ),
    );
    if (sure != true) return;
    await state.api.logoutEverywhere();
    await state.signOut();
    if (!mounted) return;
    Navigator.of(context).popUntil((route) => route.isFirst);
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('signedOut'))));
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final me = state.me;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            ScreenHeader(
              title: t('settings'),
              leading: GlassIconButton(
                icon: Icons.arrow_back_rounded,
                onPressed: () => Navigator.of(context).maybePop(),
                tooltip: t('cancel'),
              ),
              actions: [
                GlassIconButton(icon: Icons.refresh_rounded, onPressed: _load, tooltip: t('retry')),
              ],
            ),
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator())
                  : _error != null
                      ? ErrorState(message: _error!, onRetry: _load)
                      : ListView(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 40),
                          children: [
                            _identity(me, t),
                            _section(
                              t('account'),
                              Icons.person_outline_rounded,
                              [
                                _row(
                                  icon: Icons.edit_outlined,
                                  title: t('editProfile'),
                                  onTap: () async {
                                    final changed = await Navigator.of(context).push<bool>(
                                      MaterialPageRoute(builder: (_) => const EditProfileScreen()),
                                    );
                                    if (changed == true) _load();
                                  },
                                ),
                                if (_stepsHidden)
                                  _row(
                                    icon: Icons.auto_awesome_rounded,
                                    title: t('firstSteps'),
                                    onTap: _restoreFirstSteps,
                                  ),
                                _row(
                                  icon: Icons.lock_outline_rounded,
                                  title: t('changePassword'),
                                  onTap: _changePassword,
                                ),
                                _row(
                                  icon: Icons.bookmark_border_rounded,
                                  title: t('savedPosts'),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const SavedScreen()),
                                  ),
                                ),
                                _row(
                                  icon: Icons.phone_android_rounded,
                                  title: t('shareApp'),
                                  onTap: () => SharePlus.instance.share(ShareParams(
                                    text: '${t('shareAppText')} ${state.api.webBase}/mobile',
                                  )),
                                ),
                                if (me?.isAdmin == true)
                                  _row(
                                    icon: Icons.shield_outlined,
                                    title: t('adminPanel'),
                                    onTap: () async {
                                      await Clipboard.setData(ClipboardData(text: '${state.api.webBase}/admin'));
                                      if (!context.mounted) return;
                                      ScaffoldMessenger.of(context).showSnackBar(
                                        const SnackBar(content: Text('اتنسخ لينك لوحة الأدمن')),
                                      );
                                    },
                                  ),
                                _row(
                                  icon: Icons.person_add_alt_1_rounded,
                                  title: t('followRequests'),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const FollowRequestsScreen()),
                                  ),
                                ),
                                _row(
                                  icon: Icons.star_rounded,
                                  title: t('closeFriends'),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const CloseFriendsScreen()),
                                  ),
                                ),
                                _row(
                                  icon: Icons.block_rounded,
                                  title: t('blockedAccounts'),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const BlockedScreen()),
                                  ),
                                ),
                                _row(
                                  icon: Icons.volume_off_rounded,
                                  title: t('mutedWords'),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const MutedWordsScreen()),
                                  ),
                                ),
                                _row(
                                  icon: Icons.inventory_2_outlined,
                                  title: t('storyArchive'),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const StoryArchiveScreen()),
                                  ),
                                ),
                                _row(
                                  icon: Icons.archive_outlined,
                                  title: t('archiveTitle'),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => const PostArchiveScreen()),
                                  ),
                                ),
                                _row(
                                  icon: Icons.download_rounded,
                                  title: t('myData'),
                                  onTap: _exportData,
                                ),                                _row(
                                  icon: Icons.delete_forever_rounded,
                                  title: t('deleteAccount'),
                                  onTap: _deleteAccount,
                                ),
                                _row(
                                  icon: Icons.devices_rounded,
                                  title: t('logoutEverywhere'),
                                  onTap: _logoutEverywhere,
                                ),
                                _row(
                                  icon: Icons.logout_rounded,
                                  title: t('logout'),
                                  danger: true,
                                  onTap: _logout,
                                ),
                              ],
                            ),
                            _section(
                              t('notificationsLabel'),
                              Icons.notifications_none_rounded,
                              [
                                _toggleRow(
                                  icon: Icons.favorite_border_rounded,
                                  title: t('notifyLikes'),
                                  value: !_mutedNotifs.contains('likes'),
                                  onChanged: (on) => _setNotif('likes', on),
                                ),
                                _toggleRow(
                                  icon: Icons.chat_bubble_outline_rounded,
                                  title: t('notifyComments'),
                                  value: !_mutedNotifs.contains('comments'),
                                  onChanged: (on) => _setNotif('comments', on),
                                ),
                                _toggleRow(
                                  icon: Icons.person_add_alt_1_rounded,
                                  title: t('notifyFollows'),
                                  value: !_mutedNotifs.contains('follows'),
                                  onChanged: (on) => _setNotif('follows', on),
                                ),
                                _toggleRow(
                                  icon: Icons.tag_rounded,
                                  title: t('notifyTopics'),
                                  value: !_mutedNotifs.contains('topics'),
                                  onChanged: (on) => _setNotif('topics', on),
                                ),
                              ],
                            ),
                            _section(
                              t('appearance'),
                              Icons.palette_outlined,
                              [
                                _choices(
                                  label: t('theme'),
                                  icon: Icons.contrast_rounded,
                                  options: [
                                    (value: 'dark', label: t('themeDark'), icon: Icons.dark_mode_outlined),
                                    (value: 'light', label: t('themeLight'), icon: Icons.light_mode_outlined),
                                    (value: 'system', label: t('themeSystem'), icon: Icons.brightness_auto_outlined),
                                  ],
                                  selected: state.themeMode,
                                  onPick: state.setThemeMode,
                                ),
                                _choices(
                                  label: t('language'),
                                  icon: Icons.translate_rounded,
                                  options: [
                                    (value: 'ar', label: t('arabic'), icon: Icons.flag_outlined),
                                    (value: 'en', label: t('english'), icon: Icons.language_rounded),
                                  ],
                                  selected: state.lang,
                                  onPick: state.setLang,
                                ),
                                _switchRow(
                                  icon: Icons.volume_up_outlined,
                                  title: t('sounds'),
                                  subtitle: t('soundHint'),
                                  value: state.soundOn,
                                  onChanged: state.setSound,
                                ),
                              ],
                            ),
                            _section(
                              t('privacy'),
                              Icons.lock_outline_rounded,
                              [
                                _switchRow(
                                  icon: Icons.lock_rounded,
                                  title: t('privateAccount'),
                                  subtitle: t('privateAccountHint'),
                                  value: _data?.isPrivate ?? false,
                                  onChanged: (v) => _savePrivacy(isPrivate: v),
                                ),
                                _choices(
                                  label: t('storyPrivacy'),
                                  icon: Icons.auto_awesome_outlined,
                                  options: [
                                    (value: 'everyone', label: t('audienceEveryone'), icon: Icons.public_rounded),
                                    (value: 'followers', label: t('audienceFollowers'), icon: Icons.people_outline_rounded),
                                  ],
                                  selected: _data?.storyPrivacy ?? 'everyone',
                                  onPick: (v) => _savePrivacy(story: v),
                                ),
                                _choices(
                                  label: t('messagePrivacy'),
                                  icon: Icons.forum_outlined,
                                  options: [
                                    (value: 'everyone', label: t('audienceEveryone'), icon: Icons.public_rounded),
                                    (value: 'followers', label: t('audienceFollowers'), icon: Icons.people_outline_rounded),
                                    (value: 'off', label: t('messagesOff'), icon: Icons.block_rounded),
                                  ],
                                  selected: _data?.messagePrivacy ?? 'everyone',
                                  onPick: (v) => _savePrivacy(message: v),
                                ),
                                _row(
                                  icon: Icons.shield_rounded,
                                  title: '${t('twoFactor')}${(_data?.twoFactor ?? false) ? ' — ${t('twoFactorOn')}' : ''}',
                                  onTap: () async {
                                    await Navigator.of(context).push(
                                      MaterialPageRoute(builder: (_) => const TwoFactorScreen.manage()),
                                    );
                                    await _load();
                                  },
                                ),
                                _choices(
                                  label: t('presencePrivacy'),
                                  icon: Icons.circle_outlined,
                                  options: [
                                    (value: 'everyone', label: t('audienceEveryone'), icon: Icons.public_rounded),
                                    (value: 'followers', label: t('audienceFollowers'), icon: Icons.people_outline_rounded),
                                    (value: 'nobody', label: t('messagesOff'), icon: Icons.block_rounded),
                                  ],
                                  selected: _data?.presencePrivacy ?? 'everyone',
                                  onPick: (v) => _savePrivacy(presence: v),
                                ),
                              ],
                            ),
                            _followersSection(t),
                            _blockedSection(t),
                            _mutedSection(t),
                            _section(
                              t('permissions'),
                              Icons.verified_user_outlined,
                              [
                                Padding(
                                  padding: const EdgeInsets.fromLTRB(4, 6, 4, 2),
                                  child: Text(
                                    '${t('permissionsHint')} — لو رفضت إذن قبل كده، افتح إعدادات التطبيق من نظام الموبايل وفعّله.',
                                    style: Theme.of(context).textTheme.bodySmall?.copyWith(height: 1.5),
                                  ),
                                ),
                              ],
                            ),
                            _section(
                              t('about'),
                              Icons.info_outline_rounded,
                              [
                                _row(icon: Icons.tag_rounded, title: '${t('version')} $appVersion'),
                                _row(icon: Icons.timer_outlined, title: t('storyExpiryHint')),
                              ],
                            ),
                          ],
                        ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _identity(Author? me, T t) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: GlassCard(
        radius: 24,
        padding: const EdgeInsets.all(16),
        child: Row(
          children: [
            Avatar(author: me, size: 56),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(me?.name ?? '', style: Theme.of(context).textTheme.titleMedium),
                  const SizedBox(height: 2),
                  Text(ltr('@${me?.username ?? ''}'), style: Theme.of(context).textTheme.bodySmall),
                ],
              ),
            ),
            const AppLogo(size: 26),
          ],
        ),
      ),
    );
  }

  Widget _followersSection(T t) {
    final followers = _data?.followers ?? const <FollowerRow>[];
    return _section(
      t('storyAudienceList'),
      Icons.star_border_rounded,
      followers.isEmpty
          ? [
              Padding(
                padding: const EdgeInsets.fromLTRB(4, 6, 4, 4),
                child: Text(t('noFollowers'), style: Theme.of(context).textTheme.bodySmall),
              ),
            ]
          : [
              for (final row in followers)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 6),
                  child: Row(
                    children: [
                      Avatar(author: row.author, size: 38, ring: false),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(row.author.name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                            Text(ltr('@${row.author.username}'),
                                maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.bodySmall),
                          ],
                        ),
                      ),
                      _miniChip(
                        label: t('closeFriend'),
                        icon: Icons.star_rounded,
                        on: row.close,
                        busy: _busy == 'close:${row.author.id}',
                        onTap: () => _toggleClose(row),
                      ),
                      const SizedBox(width: 6),
                      _miniChip(
                        label: t('hiddenFrom'),
                        icon: Icons.visibility_off_rounded,
                        on: row.hidden,
                        busy: _busy == 'hidden:${row.author.id}',
                        onTap: () => _toggleHidden(row),
                      ),
                      const SizedBox(width: 6),
                      _miniChip(
                        label: t('muteUser'),
                        icon: Icons.notifications_off_rounded,
                        on: row.muted,
                        busy: _busy == 'mute:${row.author.id}',
                        onTap: () => _toggleMute(row),
                      ),
                    ],
                  ),
                ),
            ],
    );
  }

  Widget _mutedSection(T t) {
    final muted = _data?.muted ?? const <Author>[];
    return _section(
      t('mutedAccounts'),
      Icons.notifications_off_rounded,
      muted.isEmpty
          ? [
              Padding(
                padding: const EdgeInsets.fromLTRB(4, 6, 4, 4),
                child: Text(t('noMuted'), style: Theme.of(context).textTheme.bodySmall),
              ),
            ]
          : [
              for (final person in muted)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 6),
                  child: Row(
                    children: [
                      Avatar(author: person, size: 38, ring: false),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(person.name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                            Text(ltr('@${person.username}'),
                                maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.bodySmall),
                          ],
                        ),
                      ),
                      _miniChip(
                        label: t('unmuteUser'),
                        icon: Icons.notifications_active_rounded,
                        on: true,
                        busy: _busy == 'mute:${person.id}',
                        onTap: () => _toggleMute(FollowerRow(author: person, muted: true)),
                      ),
                    ],
                  ),
                ),
            ],
    );
  }

  Widget _blockedSection(T t) {
    final blocked = _data?.blocked ?? const <Author>[];
    return _section(
      t('blockedAccounts'),
      Icons.block_rounded,
      blocked.isEmpty
          ? [
              Padding(
                padding: const EdgeInsets.fromLTRB(4, 6, 4, 4),
                child: Text(t('noBlocked'), style: Theme.of(context).textTheme.bodySmall),
              ),
            ]
          : [
              for (final author in blocked)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 6),
                  child: Row(
                    children: [
                      Avatar(author: author, size: 38, ring: false),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(author.name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                            Text(ltr('@${author.username}'),
                                maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.bodySmall),
                          ],
                        ),
                      ),
                      TextButton(
                        onPressed: _busy == 'block:${author.id}' ? null : () => _unblock(author),
                        child: Text(t('unblock')),
                      ),
                    ],
                  ),
                ),
            ],
    );
  }

  Widget _section(String title, IconData icon, List<Widget> children) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: GlassCard(
        radius: 24,
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(icon, size: 18),
                const SizedBox(width: 8),
                Text(title, style: Theme.of(context).textTheme.titleSmall),
              ],
            ),
            const SizedBox(height: 8),
            ...children,
          ],
        ),
      ),
    );
  }

  Widget _row({required IconData icon, required String title, VoidCallback? onTap, bool danger = false}) {
    final color = danger ? Theme.of(context).colorScheme.error : null;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 12),
        child: Row(
          children: [
            Icon(icon, size: 19, color: color),
            const SizedBox(width: 10),
            Expanded(child: Text(title, style: TextStyle(fontWeight: FontWeight.w600, color: color))),
            if (onTap != null) Icon(Icons.chevron_left_rounded, size: 18, color: color ?? ink(context, 0.42)),
          ],
        ),
      ),
    );
  }

  Widget _switchRow({
    required IconData icon,
    required String title,
    String? subtitle,
    required bool value,
    required ValueChanged<bool> onChanged,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          Icon(icon, size: 19),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
                if (subtitle != null) Text(subtitle, style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
          ),
          Switch(value: value, onChanged: onChanged),
        ],
      ),
    );
  }

  Widget _choices({
    required String label,
    required IconData icon,
    required List<({String value, String label, IconData icon})> options,
    required String selected,
    required ValueChanged<String> onPick,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(icon, size: 18),
              const SizedBox(width: 8),
              Text(label, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5)),
            ],
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final option in options)
                GestureDetector(
                  onTap: () => onPick(option.value),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 170),
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(999),
                      gradient: selected == option.value ? WasalGradients.brand : null,
                      color: selected == option.value ? null : glassFill(context),
                      border: Border.all(color: selected == option.value ? Colors.transparent : glassLine(context)),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(option.icon, size: 14, color: selected == option.value ? Colors.white : ink(context, 0.75)),
                        const SizedBox(width: 6),
                        Text(option.label,
                            style: TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w700,
                                color: selected == option.value ? Colors.white : ink(context, 0.75))),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _miniChip({required String label, required IconData icon, required bool on, required bool busy, required VoidCallback onTap}) {
    return GestureDetector(
      onTap: busy ? null : onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 170),
        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 7),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(999),
          gradient: on ? WasalGradients.brand : null,
          color: on ? null : glassFill(context),
          border: Border.all(color: on ? Colors.transparent : glassLine(context)),
        ),
        child: busy
            ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 1.6, color: Colors.white))
            : Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(icon, size: 13, color: on ? Colors.white : ink(context, 0.75)),
                  const SizedBox(width: 4),
                  Text(label,
                      style: TextStyle(
                          fontSize: 11, fontWeight: FontWeight.w700, color: on ? Colors.white : ink(context, 0.75))),
                ],
              ),
      ),
    );
  }
}
