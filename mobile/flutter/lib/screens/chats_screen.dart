import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'chat_screen.dart';
import 'chat_search_all_screen.dart';
import 'people_screen.dart';
import '../api/api_client.dart';

class ChatsScreen extends StatefulWidget {
  const ChatsScreen({super.key});

  @override
  State<ChatsScreen> createState() => _ChatsScreenState();
}

class _ChatsScreenState extends State<ChatsScreen> {
  List<Conversation>? _items;
  String? _error;
  final _search = TextEditingController();
  String _q = '';

  bool _started = false;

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
      final rows = await api.conversations();
      if (!mounted) return;
      setState(() {
        _items = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  /// The people whose name or handle contains what was typed. The whole list is
  /// already on the device, so the box narrows it without another request.
  List<Conversation> _matching() {
    final all = _items ?? const <Conversation>[];
    if (_q.isEmpty) return all;
    final needle = _q.toLowerCase();
    return all
        .where(
          (c) =>
              c.partner.name.toLowerCase().contains(needle) ||
              c.partner.username.toLowerCase().contains(needle),
        )
        .toList();
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('chats')),
        actions: [
          IconButton(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => const ChatSearchAllScreen()),
            ),
            icon: const Icon(Icons.manage_search_rounded),
            tooltip: t('searchAllChats'),
          ),
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded),
            tooltip: t('retry'),
          ),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _items == null
          ? const Center(child: CircularProgressIndicator())
          : Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(14, 4, 14, 6),
                  child: GlassCard(
                    radius: 22,
                    padding: const EdgeInsets.symmetric(
                      horizontal: 14,
                      vertical: 4,
                    ),
                    child: TextField(
                      controller: _search,
                      textInputAction: TextInputAction.search,
                      onChanged: (v) => setState(() => _q = v.trim()),
                      decoration: InputDecoration(
                        hintText: t('searchChats'),
                        border: InputBorder.none,
                        icon: const Icon(Icons.search_rounded, size: 20),
                      ),
                    ),
                  ),
                ),
                Expanded(child: _buildList(context, t, scheme)),
              ],
            ),
    );
  }

  Widget _emptyChats(BuildContext context, T t) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            EmptyState(icon: Icons.forum_outlined, text: t('noChats')),
            const SizedBox(height: 6),
            Text(
              t('startFromPeople'),
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodySmall,
            ),
            const SizedBox(height: 14),
            FilledButton.icon(
              onPressed: () => Navigator.of(
                context,
              ).push(MaterialPageRoute(builder: (_) => const PeopleScreen())),
              icon: const Icon(Icons.people_outline_rounded),
              label: Text(t('findPeople')),
            ),
          ],
        ),
      ),
    );
  }

  /// Putting a conversation away keeps it out of the main list until it is
  /// brought back or the other person writes something new, like the website.
  Future<void> _restore(Conversation c) async {
    final api = AppScope.of(context).api;
    try {
      await api.setChatArchived(c.partner.username, false);
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Widget _buildList(BuildContext context, T t, ColorScheme scheme) {
    final rows = _matching();
    if (rows.isEmpty) {
      // Nobody to talk to yet is not a dead end: the people list is one tap away.
      if (_q.isNotEmpty) {
        return EmptyState(icon: Icons.forum_outlined, text: t('noChatMatch'));
      }
      return _emptyChats(context, t);
    }

    final open = rows.where((c) => !c.archived).toList();
    final archived = rows.where((c) => c.archived).toList();

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 112),
        children: [
          for (final c in open) ...[
            _row(context, t, scheme, c),
            const SizedBox(height: 10),
          ],
          if (archived.isNotEmpty) ...[
            const SizedBox(height: 6),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 4),
              child: Row(
                children: [
                  Icon(
                    Icons.archive_outlined,
                    size: 16,
                    color: scheme.onSurface.withValues(alpha: 0.6),
                  ),
                  const SizedBox(width: 6),
                  Text(
                    '${t('archivedChats')} (${archived.length})',
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ],
              ),
            ),
            for (final c in archived) ...[
              Stack(
                children: [
                  _row(context, t, scheme, c),
                  PositionedDirectional(
                    top: 2,
                    end: 2,
                    child: IconButton(
                      tooltip: t('unarchiveChat'),
                      iconSize: 18,
                      onPressed: () => _restore(c),
                      icon: const Icon(Icons.unarchive_outlined),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
            ],
          ],
        ],
      ),
    );
  }

  Widget _row(BuildContext context, T t, ColorScheme scheme, Conversation c) {
    return GlassCard(
      radius: 22,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
      onTap: () async {
        await Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => ChatScreen(partner: c.partner)),
        );
        _load();
      },
      child: Row(
        children: [
          Stack(
            children: [
              Avatar(author: c.partner, size: 48),
              if (c.online)
                Positioned(
                  bottom: 1,
                  right: 1,
                  child: Container(
                    width: 13,
                    height: 13,
                    decoration: BoxDecoration(
                      color: WasalColors.mint,
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: const Color(0xFF141221),
                        width: 2,
                      ),
                    ),
                  ),
                ),
            ],
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        c.partner.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: ashenIfGone(context, c.partner.gone,
                            Theme.of(context).textTheme.titleSmall),
                      ),
                    ),
                    Text(
                      timeAgo(t, c.at),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        color: scheme.onSurface.withValues(alpha: 0.5),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 3),
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        c.snippet ?? '',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                          fontSize: 13,
                          color: c.unread > 0
                              ? scheme.onSurface.withValues(alpha: 0.9)
                              : scheme.onSurface.withValues(alpha: 0.55),
                          fontWeight: c.unread > 0
                              ? FontWeight.w600
                              : FontWeight.w400,
                        ),
                      ),
                    ),
                    if (c.pinned)
                      Padding(
                        padding: const EdgeInsetsDirectional.only(start: 6),
                        child: Icon(
                          Icons.push_pin_rounded,
                          size: 15,
                          color: scheme.onSurface.withValues(alpha: 0.5),
                        ),
                      ),
                    if (c.muted)
                      Padding(
                        padding: const EdgeInsetsDirectional.only(start: 6),
                        child: Icon(
                          Icons.notifications_off_outlined,
                          size: 15,
                          color: scheme.onSurface.withValues(alpha: 0.45),
                        ),
                      ),
                    if (c.unread > 0)
                      Container(
                        margin: const EdgeInsetsDirectional.only(start: 8),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 8,
                          vertical: 2.5,
                        ),
                        decoration: BoxDecoration(
                          gradient: WasalGradients.brand,
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Text(
                          '${c.unread}',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 11,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
