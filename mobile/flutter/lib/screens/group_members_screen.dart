import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// Everyone in a group, with the role each one holds. The owner promotes and
/// demotes; an admin can only hand their own badge back. Any member invites.
class GroupMembersScreen extends StatefulWidget {
  const GroupMembersScreen({super.key, required this.slug, this.name = ''});

  final String slug;
  final String name;

  @override
  State<GroupMembersScreen> createState() => _GroupMembersScreenState();
}

class _GroupMembersScreenState extends State<GroupMembersScreen> {
  List<Map<String, dynamic>>? _members;
  bool _canManage = false;
  bool _isOwner = false;
  String? _error;
  bool _started = false;
  String _busy = '';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final rows = await api.groupMembers(widget.slug);
      if (!mounted) return;
      setState(() {
        _members = rows.members;
        _canManage = rows.canManage;
        _isOwner = rows.isOwner;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _invite() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final username = TextEditingController();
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
              Text(t('inviteMember'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
              const SizedBox(height: 14),
              TextField(
                controller: username,
                autofocus: true,
                decoration: InputDecoration(labelText: t('username'), border: const OutlineInputBorder()),
              ),
              const SizedBox(height: 14),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: busy
                      ? null
                      : () async {
                          final handle = username.text.trim();
                          if (handle.isEmpty) return;
                          setSheet(() => busy = true);
                          try {
                            final message = await api.inviteToGroup(widget.slug, handle);
                            if (!ctx.mounted) return;
                            Navigator.of(ctx).pop();
                            if (message.isNotEmpty) {
                              ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
                            }
                            await _load();
                          } catch (e) {
                            if (!ctx.mounted) return;
                            setSheet(() => busy = false);
                            ScaffoldMessenger.of(ctx).showSnackBar(SnackBar(content: Text(errorText(e))));
                          }
                        },
                  child: Text(t('invite')),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _setRole(Map<String, dynamic> row, String role) async {
    final api = AppScope.of(context).api;
    final username = '${_user(row)['username'] ?? ''}';
    setState(() => _busy = username);
    try {
      final message = await api.setGroupRole(widget.slug, username, role);
      if (!mounted) return;
      if (message.isNotEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      }
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = '');
    }
  }

  Future<void> _remove(Map<String, dynamic> row) async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final username = '${_user(row)['username'] ?? ''}';
    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('removeMember')),
        content: Text(t('removeMemberSure')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('delete'))),
        ],
      ),
    );
    if (sure != true) return;
    setState(() => _busy = username);
    try {
      final message = await api.removeGroupMember(widget.slug, username);
      if (!mounted) return;
      if (message.isNotEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      }
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = '');
    }
  }

  Map<String, dynamic> _user(Map<String, dynamic> row) =>
      row['user'] is Map ? Map<String, dynamic>.from(row['user'] as Map) : const <String, dynamic>{};

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(widget.name.isEmpty ? t('members') : '${t('members')} · ${widget.name}'),
        actions: [
          IconButton(onPressed: _invite, icon: const Icon(Icons.person_add_alt_1_rounded), tooltip: t('inviteMember')),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _members == null
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(onRefresh: _load, child: _list(t)),
    );
  }

  Widget _list(T t) {
    final rows = _members ?? const <Map<String, dynamic>>[];
    final muted = Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.6);

    if (rows.isEmpty) {
      return ListView(children: [
        const SizedBox(height: 80),
        Center(child: Text(t('noMembers'), style: TextStyle(color: muted))),
      ]);
    }

    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      itemCount: rows.length,
      separatorBuilder: (_, __) => const SizedBox(height: 8),
      itemBuilder: (context, i) {
        final row = rows[i];
        final user = _user(row);
        final role = '${row['role'] ?? 'member'}';
        final username = '${user['username'] ?? ''}';
        final mine = row['me'] == true;
        final avatar = user['avatar'] as String?;
        final canTouch = _canManage && !mine && role != 'owner' && (_isOwner || role == 'member');

        return GlassCard(
          padding: const EdgeInsets.all(10),
          child: Row(
            children: [
              ClipOval(
                child: SizedBox(
                  width: 40,
                  height: 40,
                  child: avatar == null
                      ? Container(
                          color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.12),
                          child: const Icon(Icons.person_rounded, size: 20),
                        )
                      : Image.network(avatar, headers: ApiClient.imageHeaders, fit: BoxFit.cover),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${user['name'] ?? username}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    Text('@$username', style: TextStyle(fontSize: 12, color: muted)),
                  ],
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: Theme.of(context).colorScheme.primary.withValues(alpha: role == 'member' ? 0.08 : 0.18),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  role == 'owner' ? t('owner') : (role == 'admin' ? t('admin') : t('member')),
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700),
                ),
              ),
              if (canTouch)
                _busy == username
                    ? const Padding(
                        padding: EdgeInsets.all(8),
                        child: SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)),
                      )
                    : PopupMenuButton<String>(
                        onSelected: (v) {
                          if (v == 'remove') {
                            _remove(row);
                          } else {
                            _setRole(row, v);
                          }
                        },
                        itemBuilder: (ctx) => [
                          if (_isOwner && role == 'member')
                            PopupMenuItem(value: 'admin', child: Text(t('makeAdmin'))),
                          if (role == 'admin')
                            PopupMenuItem(value: 'member', child: Text(t('makeMember'))),
                          PopupMenuItem(value: 'remove', child: Text(t('removeMember'))),
                        ],
                      ),
            ],
          ),
        );
      },
    );
  }
}
