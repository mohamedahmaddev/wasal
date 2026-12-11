import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'group_screen.dart';
import '../api/api_client.dart';

/// The groups tab of the website, on the phone: the groups you are in, then
/// open groups to discover, with a search box over both.
class GroupsScreen extends StatefulWidget {
  const GroupsScreen({super.key});

  @override
  State<GroupsScreen> createState() => _GroupsScreenState();
}

class _GroupsScreenState extends State<GroupsScreen> {
  List<Map<String, dynamic>>? _mine;
  List<Map<String, dynamic>>? _discover;
  String? _error;
  bool _started = false;
  String _q = '';
  final _search = TextEditingController();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final rows = await api.groups(q: _q);
      if (!mounted) return;
      setState(() {
        _mine = rows.mine;
        _discover = rows.discover;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _open(Map<String, dynamic> group) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => GroupScreen(slug: '${group['slug']}', name: '${group['name']}')),
    );
    _load();
  }

  /// Starting a group from the phone: a name, an optional description and
  /// whether people walk in or ask first.
  Future<void> _newGroup() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final name = TextEditingController();
    final about = TextEditingController();
    var isPrivate = false;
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
              Text(t('newGroup'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
              const SizedBox(height: 14),
              TextField(
                controller: name,
                autofocus: true,
                decoration: InputDecoration(labelText: t('groupName'), border: const OutlineInputBorder()),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: about,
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
              const SizedBox(height: 6),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: busy
                      ? null
                      : () async {
                          final groupName = name.text.trim();
                          if (groupName.length < 3) return;
                          setSheet(() => busy = true);
                          try {
                            final group = await api.createGroup(
                              name: groupName,
                              description: about.text,
                              privacy: isPrivate ? 'private' : 'public',
                            );
                            if (!ctx.mounted) return;
                            Navigator.of(ctx).pop();
                            if (!mounted) return;
                            await _load();
                            await _open(group);
                          } catch (e) {
                            if (!mounted) return;
                            ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
                          } finally {
                            if (ctx.mounted) setSheet(() => busy = false);
                          }
                        },
                  child: busy
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                      : Text(t('create')),
                ),
              ),
            ],
          ),
        ),
      ),
    );

    name.dispose();
    about.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('groups')),
        actions: [
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh_rounded), tooltip: t('retry')),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _newGroup,
        icon: const Icon(Icons.add_rounded),
        label: Text(t('newGroup')),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 4, 14, 8),
            child: GlassCard(
              radius: 999,
              padding: const EdgeInsets.symmetric(horizontal: 14),
              child: TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  border: InputBorder.none,
                  hintText: t('search'),
                  icon: const Icon(Icons.search_rounded),
                ),
                onSubmitted: (v) {
                  _q = v;
                  _load();
                },
              ),
            ),
          ),
          Expanded(child: _body(t)),
        ],
      ),
    );
  }

  Widget _body(T t) {
    if (_error != null) return ErrorState(message: _error!, onRetry: _load);
    if (_mine == null) return const Center(child: CircularProgressIndicator());

    final mine = _mine!;
    final discover = _discover ?? const <Map<String, dynamic>>[];
    if (mine.isEmpty && discover.isEmpty) {
      return EmptyState(icon: Icons.groups_rounded, text: t('noGroups'));
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 112),
        children: [
          if (mine.isNotEmpty) ...[
            _SectionTitle(text: t('myGroups')),
            for (final g in mine) _GroupRow(group: g, onTap: () => _open(g)),
          ],
          if (discover.isNotEmpty) ...[
            _SectionTitle(text: t('discoverGroups')),
            for (final g in discover) _GroupRow(group: g, onTap: () => _open(g)),
          ],
        ],
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 10, 4, 8),
      child: Text(text, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
    );
  }
}

class _GroupRow extends StatelessWidget {
  const _GroupRow({required this.group, required this.onTap});

  final Map<String, dynamic> group;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;
    final name = '${group['name'] ?? ''}';
    final cover = group['cover'] as String?;
    final members = (group['members'] as num?)?.toInt() ?? 0;
    final isPrivate = group['privacy'] == 'private';
    final muted = scheme.onSurface.withValues(alpha: 0.62);

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(22),
        child: GlassCard(
          radius: 22,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          child: Row(
            children: [
              CircleAvatar(
                radius: 22,
                backgroundColor: scheme.primary.withValues(alpha: 0.18),
                backgroundImage: (cover != null && cover.isNotEmpty) ? NetworkImage(cover) : null,
                child: (cover == null || cover.isEmpty)
                    ? Icon(isPrivate ? Icons.lock_rounded : Icons.groups_rounded, size: 20, color: scheme.primary)
                    : null,
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800)),
                    const SizedBox(height: 3),
                    Row(
                      children: [
                        Text('$members ${t('membersLabel')}', style: TextStyle(fontSize: 12, color: muted)),
                        if (isPrivate) ...[
                          const SizedBox(width: 6),
                          Text('· ${t('privateGroup')}', style: TextStyle(fontSize: 12, color: muted)),
                        ],
                      ],
                    ),
                  ],
                ),
              ),
              Icon(Icons.chevron_left_rounded, color: muted),
            ],
          ),
        ),
      ),
    );
  }
}
