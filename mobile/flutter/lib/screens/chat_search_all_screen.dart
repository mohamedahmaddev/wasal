import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'chat_screen.dart';
import '../api/api_client.dart';

/// Search every conversation at once. The chats list only knows the last line
/// of each conversation, so the words are looked for on the server, which
/// finds messages that are older than what the phone has loaded.
class ChatSearchAllScreen extends StatefulWidget {
  const ChatSearchAllScreen({super.key});

  @override
  State<ChatSearchAllScreen> createState() => _ChatSearchAllScreenState();
}

class _ChatSearchAllScreenState extends State<ChatSearchAllScreen> {
  final _ctrl = TextEditingController();
  Timer? _timer;
  int _seq = 0;
  bool _busy = false;
  String? _error;
  List<({Author partner, List<({int id, String body, bool mine, String at})> messages})>? _groups;
  bool _short = false;

  @override
  void dispose() {
    _timer?.cancel();
    _ctrl.dispose();
    super.dispose();
  }

  void _onChanged(String value) {
    _timer?.cancel();
    final q = value.trim();
    if (q.length < 2) {
      setState(() {
        _groups = null;
        _short = q.isNotEmpty;
        _busy = false;
        _error = null;
      });
      return;
    }
    _timer = Timer(const Duration(milliseconds: 300), () => _run(q));
  }

  Future<void> _run(String q) async {
    final mine = ++_seq;
    setState(() {
      _busy = true;
      _error = null;
      _short = false;
    });
    try {
      final groups = await AppScope.of(context).api.searchAllChats(q);
      if (!mounted || mine != _seq) return;
      setState(() {
        _groups = groups;
        _busy = false;
      });
    } catch (e) {
      if (!mounted || mine != _seq) return;
      setState(() {
        _busy = false;
        _error = errorText(e);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;
    final groups = _groups;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(title: Text(t('searchAllChats'))),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
            child: GlassCard(
              radius: 22,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
              child: TextField(
                controller: _ctrl,
                autofocus: true,
                textInputAction: TextInputAction.search,
                onChanged: _onChanged,
                decoration: InputDecoration(
                  hintText: t('searchAllChatsHint'),
                  border: InputBorder.none,
                  icon: const Icon(Icons.search_rounded, size: 20),
                ),
              ),
            ),
          ),
          if (_busy) const LinearProgressIndicator(minHeight: 2),
          Expanded(
            child: _error != null
                ? ErrorState(message: t('searchFailed'), onRetry: () => _run(_ctrl.text.trim()))
                : groups == null
                    ? Center(
                        child: Padding(
                          padding: const EdgeInsets.all(24),
                          child: Text(
                            _short ? t('searchShort') : t('searchAllChatsHint'),
                            textAlign: TextAlign.center,
                            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                                  color: scheme.onSurface.withValues(alpha: 0.6),
                                ),
                          ),
                        ),
                      )
                    : groups.isEmpty
                        ? EmptyState(icon: Icons.search_off_rounded, text: t('chatNoResults'))
                        : ListView.separated(
                            padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                            itemCount: groups.length,
                            separatorBuilder: (_, __) => const SizedBox(height: 10),
                            itemBuilder: (context, index) => _groupCard(context, t, scheme, groups[index]),
                          ),
          ),
        ],
      ),
    );
  }

  /// One person, and the messages with them that matched. Tapping anywhere in
  /// the card opens the conversation so the message can be read in context.
  Widget _groupCard(
    BuildContext context,
    T t,
    ColorScheme scheme,
    ({Author partner, List<({int id, String body, bool mine, String at})> messages}) group,
  ) {
    return GlassCard(
      radius: 20,
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
      onTap: () => Navigator.of(context).push(
        MaterialPageRoute(builder: (_) => ChatScreen(partner: group.partner)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Avatar(author: group.partner, size: 34),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  group.partner.name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: Theme.of(context).textTheme.titleSmall,
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                decoration: BoxDecoration(
                  color: scheme.onSurface.withValues(alpha: 0.08),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  '${group.messages.length}',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11, fontWeight: FontWeight.w700),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          for (final row in group.messages)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(row.body, style: Theme.of(context).textTheme.bodyMedium),
                  const SizedBox(height: 2),
                  Text(
                    '${row.mine ? '${t('you')} · ' : ''}${_pretty(row.at)}',
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                          fontSize: 11,
                          color: scheme.onSurface.withValues(alpha: 0.55),
                        ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  /// The server sends ISO times; show the day and the clock, not the raw string.
  String _pretty(String iso) {
    final parsed = DateTime.tryParse(iso)?.toLocal();
    if (parsed == null) return iso;
    String two(int n) => n.toString().padLeft(2, '0');
    return '${parsed.year}-${two(parsed.month)}-${two(parsed.day)} · ${two(parsed.hour)}:${two(parsed.minute)}';
  }
}
