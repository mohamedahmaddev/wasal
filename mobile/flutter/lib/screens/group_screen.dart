import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../widgets/post_card.dart';

/// One group: who runs it, who is in it, and its wall. A public group's wall
/// is open; a private one shows nothing until you are a member.
class GroupScreen extends StatefulWidget {
  const GroupScreen({super.key, required this.slug, this.name = ''});

  final String slug;
  final String name;

  @override
  State<GroupScreen> createState() => _GroupScreenState();
}

class _GroupScreenState extends State<GroupScreen> {
  Map<String, dynamic>? _group;
  List<Post> _posts = const [];
  List<Author> _members = const [];
  List<Map<String, dynamic>> _requests = const [];
  bool _canSee = false;
  String? _error;
  bool _busy = false;
  bool _started = false;
  final _composer = TextEditingController();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  @override
  void dispose() {
    _composer.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final g = await api.group(widget.slug);
      if (!mounted) return;
      setState(() {
        _group = g.group;
        _canSee = g.canSee;
        _posts = g.posts;
        _members = g.members;
        _requests = g.requests;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = '$e');
    }
  }

  Future<void> _toggleMembership() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final isMember = _group?['is_member'] == true;
    setState(() => _busy = true);
    try {
      final res = isMember ? await api.leaveGroup(widget.slug) : await api.joinGroup(widget.slug);
      if (!mounted) return;
      setState(() => _group = res.group);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(res.message.isEmpty ? t('joinGroup') : res.message)));
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _answer(Map<String, dynamic> row, bool approve) async {
    final api = AppScope.of(context).api;
    final id = (row['id'] as num?)?.toInt();
    if (id == null) return;
    setState(() => _busy = true);
    try {
      final message = await api.answerGroupRequest(widget.slug, id, approve: approve);
      if (!mounted) return;
      if (message.isNotEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      }
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _post() async {
    final body = _composer.text.trim();
    if (body.isEmpty) return;
    final api = AppScope.of(context).api;
    setState(() => _busy = true);
    try {
      final post = await api.postToGroup(widget.slug, body);
      if (!mounted) return;
      _composer.clear();
      setState(() => _posts = [post, ..._posts]);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final name = (_group?['name'] as String?) ?? widget.name;
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(title: Text(name.isEmpty ? t('groups') : name)),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _group == null
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(onRefresh: _load, child: _body(t)),
    );
  }

  Widget _body(T t) {
    final scheme = Theme.of(context).colorScheme;
    final muted = scheme.onSurface.withValues(alpha: 0.62);
    final g = _group!;
    final isMember = g['is_member'] == true;
    final isOwner = g['my_role'] == 'owner';
    final requested = g['requested'] == true;
    final isPrivate = g['privacy'] == 'private';
    final members = (g['members'] as num?)?.toInt() ?? 0;
    final description = (g['description'] as String?) ?? '';

    return ListView(
      padding: const EdgeInsets.fromLTRB(14, 6, 14, 112),
      children: [
        GlassCard(
          radius: 24,
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  CircleAvatar(
                    radius: 26,
                    backgroundColor: scheme.primary.withValues(alpha: 0.18),
                    child: Icon(isPrivate ? Icons.lock_rounded : Icons.groups_rounded, color: scheme.primary),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('${g['name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
                        const SizedBox(height: 3),
                        Text(
                          '$members ${t('membersLabel')}${isPrivate ? ' · ${t('privateGroup')}' : ''}',
                          style: TextStyle(fontSize: 12, color: muted),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (description.isNotEmpty) ...[
                const SizedBox(height: 12),
                Text(description, style: TextStyle(fontSize: 13, color: muted)),
              ],
              if (!isOwner) ...[
                const SizedBox(height: 14),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton.icon(
                    onPressed: _busy || requested ? null : _toggleMembership,
                    icon: Icon(isMember ? Icons.logout_rounded : Icons.group_add_rounded, size: 18),
                    label: Text(isMember ? t('leaveGroup') : (requested ? t('groupRequested') : t('joinGroup'))),
                  ),
                ),
              ],
              if (_members.isNotEmpty) ...[
                const SizedBox(height: 14),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final m in _members.take(8))
                      CircleAvatar(
                        radius: 15,
                        backgroundColor: scheme.primary.withValues(alpha: 0.16),
                        backgroundImage: (m.avatar != null && m.avatar!.isNotEmpty) ? NetworkImage(m.avatar!) : null,
                        child: (m.avatar == null || m.avatar!.isEmpty)
                            ? Text(m.name.isEmpty ? '?' : m.name.substring(0, 1), style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800))
                            : null,
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),
        if (_requests.isNotEmpty) ...[
          const SizedBox(height: 12),
          GlassCard(
            radius: 20,
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(t('joinRequests'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                const SizedBox(height: 4),
                for (final row in _requests)
                  Builder(builder: (context) {
                    final user = Map<String, dynamic>.from((row['user'] as Map?) ?? const {});
                    final who = '${user['name'] ?? user['username'] ?? ''}';
                    return Padding(
                      padding: const EdgeInsets.symmetric(vertical: 2),
                      child: Row(
                        children: [
                          Expanded(child: Text(who, maxLines: 1, overflow: TextOverflow.ellipsis)),
                          TextButton(
                            style: TextButton.styleFrom(minimumSize: const Size(64, 40), padding: const EdgeInsets.symmetric(horizontal: 8)),
                            onPressed: _busy ? null : () => _answer(row, false),
                            child: Text(t('reject')),
                          ),
                          const SizedBox(width: 6),
                          FilledButton.tonal(
                            style: FilledButton.styleFrom(minimumSize: const Size(84, 40), padding: const EdgeInsets.symmetric(horizontal: 10)),
                            onPressed: _busy ? null : () => _answer(row, true),
                            child: Text(t('approve')),
                          ),
                        ],
                      ),
                    );
                  }),
              ],
            ),
          ),
        ],
        if (isMember) ...[
          const SizedBox(height: 12),
          GlassCard(
            radius: 20,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _composer,
                    minLines: 1,
                    maxLines: 4,
                    decoration: InputDecoration(border: InputBorder.none, hintText: t('groupPostHint')),
                  ),
                ),
                IconButton.filled(
                  onPressed: _busy ? null : _post,
                  icon: const Icon(Icons.send_rounded, size: 18),
                  tooltip: t('send'),
                ),
              ],
            ),
          ),
        ],
        const SizedBox(height: 12),
        if (!_canSee)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 26, horizontal: 10),
            child: Column(
              children: [
                Icon(Icons.lock_outline_rounded, size: 34, color: muted),
                const SizedBox(height: 8),
                Text(t('privateGroup'), style: TextStyle(color: muted)),
              ],
            ),
          )
        else if (_posts.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 26),
            child: Center(child: Text(t('noPosts'), style: TextStyle(color: muted))),
          )
        else
          for (final post in _posts) PostCard(post: post, onChanged: _load),
      ],
    );
  }
}
