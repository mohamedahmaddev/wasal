import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'chat_screen.dart';

class ChatsScreen extends StatefulWidget {
  const ChatsScreen({super.key});

  @override
  State<ChatsScreen> createState() => _ChatsScreenState();
}

class _ChatsScreenState extends State<ChatsScreen> {
  List<Conversation>? _items;
  String? _error;

  bool _started = false;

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
      final rows = await api.conversations();
      if (!mounted) return;
      setState(() {
        _items = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = '$e');
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('chats')),
        actions: [
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh_rounded), tooltip: t('retry')),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _items == null
              ? const Center(child: CircularProgressIndicator())
              : _items!.isEmpty
                  ? EmptyState(icon: Icons.forum_outlined, text: t('noChats'))
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.separated(
                        padding: const EdgeInsets.fromLTRB(14, 6, 14, 112),
                        itemCount: _items!.length,
                        separatorBuilder: (_, __) => const SizedBox(height: 10),
                        itemBuilder: (context, i) {
                          final c = _items![i];
                          final scheme = Theme.of(context).colorScheme;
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
                                            border: Border.all(color: const Color(0xFF141221), width: 2),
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
                                              style: Theme.of(context).textTheme.titleSmall,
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
                                                    fontWeight: c.unread > 0 ? FontWeight.w600 : FontWeight.w400,
                                                  ),
                                            ),
                                          ),
                                          if (c.pinned)
                                            Padding(
                                              padding: const EdgeInsetsDirectional.only(start: 6),
                                              child: Icon(Icons.push_pin_rounded, size: 15, color: scheme.onSurface.withValues(alpha: 0.5)),
                                            ),
                                          if (c.muted)
                                            Padding(
                                              padding: const EdgeInsetsDirectional.only(start: 6),
                                              child: Icon(Icons.notifications_off_outlined, size: 15, color: scheme.onSurface.withValues(alpha: 0.45)),
                                            ),
                                          if (c.unread > 0)
                                            Container(
                                              margin: const EdgeInsetsDirectional.only(start: 8),
                                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2.5),
                                              decoration: BoxDecoration(
                                                gradient: WasalGradients.brand,
                                                borderRadius: BorderRadius.circular(999),
                                              ),
                                              child: Text(
                                                '${c.unread}',
                                                style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w800),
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
                        },
                      ),
                    ),
    );
  }
}
