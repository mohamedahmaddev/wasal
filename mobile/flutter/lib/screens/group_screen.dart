import 'package:flutter/material.dart';
import 'package:share_plus/share_plus.dart';
import 'package:image_picker/image_picker.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'group_members_screen.dart';
import '../widgets/post_card.dart';
import '../api/api_client.dart';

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
  final _search = TextEditingController();
  String _q = '';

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
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final g = await api.group(widget.slug, q: _q);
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
      setState(() => _error = errorText(e));
    }
  }

  /// The owner edits the group from the phone: name, description, privacy.
  Future<void> _editGroup() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final group = _group ?? const <String, dynamic>{};
    final name = TextEditingController(text: '${group['name'] ?? ''}');
    final description = TextEditingController(text: '${group['description'] ?? ''}');
    var isPrivate = group['privacy'] == 'private';
    // Only offered when the server says this person decides it.
    final canSetVisibility = group['can_set_visibility'] == true;
    var openToAnyone = group['guest_view'] == true;
    var busy = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Padding(
          padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(t('edit'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
              const SizedBox(height: 12),
              InkWell(
                onTap: busy
                    ? null
                    : () async {
                        final picked = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 88, maxWidth: 2000);
                        if (picked == null) return;
                        setSheet(() => busy = true);
                        try {
                          final updated = await api.uploadGroupCover(widget.slug, picked.path);
                          if (!ctx.mounted) return;
                          setSheet(() => busy = false);
                          setState(() => _group = updated);
                          ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('changeCover'))));
                        } catch (e) {
                          if (!ctx.mounted) return;
                          setSheet(() => busy = false);
                          ScaffoldMessenger.of(ctx).showSnackBar(SnackBar(content: Text(errorText(e))));
                        }
                      },
                child: Container(
                  height: 90,
                  width: double.infinity,
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(14),
                    color: Theme.of(ctx).colorScheme.primary.withValues(alpha: 0.10),
                    image: (group['cover'] as String?) == null
                        ? null
                        : DecorationImage(image: NetworkImage('${group['cover']}'), fit: BoxFit.cover),
                  ),
                  child: Center(
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                      decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.45), borderRadius: BorderRadius.circular(999)),
                      child: Text(t('changeCover'), style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: name,
                decoration: InputDecoration(labelText: t('groupName'), border: const OutlineInputBorder()),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: description,
                maxLines: 3,
                decoration: InputDecoration(labelText: t('groupDesc'), border: const OutlineInputBorder()),
              ),
              const SizedBox(height: 10),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                value: isPrivate,
                onChanged: (v) => setSheet(() => isPrivate = v),
                title: Text(isPrivate ? t('privacyPrivate') : t('privacyPublic')),
                secondary: Icon(isPrivate ? Icons.lock_rounded : Icons.public_rounded),
              ),
              if (canSetVisibility)
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  value: openToAnyone,
                  onChanged: (v) => setSheet(() => openToAnyone = v),
                  title: Text(t('openToAnyone')),
                  subtitle: Text(t('openToAnyoneHint'), style: const TextStyle(fontSize: 12)),
                  secondary: Icon(openToAnyone ? Icons.public_rounded : Icons.group_rounded),
                ),
              const SizedBox(height: 6),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: busy
                      ? null
                      : () async {
                          final newName = name.text.trim();
                          if (newName.length < 3) return;
                          setSheet(() => busy = true);
                          try {
                            final updated = await api.updateGroup(widget.slug,
                                name: newName,
                                privacy: isPrivate ? 'private' : 'public',
                                description: description.text,
                                guestView: canSetVisibility ? openToAnyone : null);
                            if (!ctx.mounted) return;
                            Navigator.of(ctx).pop();
                            setState(() => _group = updated);
                          } catch (e) {
                            if (!ctx.mounted) return;
                            setSheet(() => busy = false);
                            ScaffoldMessenger.of(ctx).showSnackBar(SnackBar(content: Text(errorText(e))));
                          }
                        },
                  child: Text(t('save')),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// Deleting takes the group, its posts and its member list, so it asks first.
  Future<void> _deleteGroup() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('delete')),
        content: Text(t('deleteGroupSure')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('delete'))),
        ],
      ),
    );
    if (sure != true) return;
    try {
      await api.deleteGroup(widget.slug);
      if (!mounted) return;
      Navigator.of(context).pop();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
      appBar: AppBar(
        title: Text(name.isEmpty ? t('groups') : name),
        actions: [
          IconButton(
            icon: const Icon(Icons.share_rounded),
            tooltip: t('shareGroup'),
            onPressed: () {
              final link = '${AppScope.of(context).api.webBase}/groups/${widget.slug}';
              Share.share(link, subject: name);
            },
          ),
          IconButton(
            icon: const Icon(Icons.people_alt_rounded),
            tooltip: t('members'),
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => GroupMembersScreen(slug: widget.slug, name: name)),
            ),
          ),
          if (_group?['my_role'] == 'owner')
            PopupMenuButton<String>(
              onSelected: (v) => v == 'edit' ? _editGroup() : _deleteGroup(),
              itemBuilder: (ctx) => [
                PopupMenuItem(value: 'edit', child: Row(children: [const Icon(Icons.edit_rounded, size: 18), const SizedBox(width: 8), Text(t('edit'))])),
                PopupMenuItem(value: 'delete', child: Row(children: [const Icon(Icons.delete_outline_rounded, size: 18), const SizedBox(width: 8), Text(t('delete'))])),
              ],
            ),
        ],
      ),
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
        if (_canSee) ...[
          const SizedBox(height: 12),
          GlassCard(
            radius: 20,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
            child: Row(
              children: [
                Icon(Icons.search_rounded, size: 18, color: muted),
                const SizedBox(width: 6),
                Expanded(
                  child: TextField(
                    controller: _search,
                    textInputAction: TextInputAction.search,
                    decoration: InputDecoration(border: InputBorder.none, hintText: t('searchGroupPosts')),
                    onSubmitted: (value) {
                      setState(() => _q = value.trim());
                      _load();
                    },
                  ),
                ),
                if (_q.isNotEmpty)
                  IconButton(
                    onPressed: () {
                      _search.clear();
                      setState(() => _q = '');
                      _load();
                    },
                    icon: const Icon(Icons.close_rounded, size: 18),
                    tooltip: t('cancel'),
                  ),
              ],
            ),
          ),
          if (_q.isNotEmpty)
            Padding(
              padding: const EdgeInsetsDirectional.only(top: 8, start: 4),
              child: Text('${t('searchResultsFor')}: $_q', style: TextStyle(fontSize: 12, color: muted)),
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
            child: Center(child: Text(_q.isEmpty ? t('noPosts') : t('noGroupMatch'), style: TextStyle(color: muted))),
          )
        else
          for (final post in _posts) PostCard(post: post, onChanged: _load),
      ],
    );
  }
}
