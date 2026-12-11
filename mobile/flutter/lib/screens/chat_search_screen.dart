import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// Search inside one conversation. Typing asks the server for the messages that
/// contain the words, so it finds messages that are older than what the thread
/// has loaded on screen.
class ChatSearchScreen extends StatefulWidget {
  const ChatSearchScreen({super.key, required this.partner});

  final Author partner;

  @override
  State<ChatSearchScreen> createState() => _ChatSearchScreenState();
}

class _ChatSearchScreenState extends State<ChatSearchScreen> {
  final _ctrl = TextEditingController();
  Timer? _timer;
  int _seq = 0;
  bool _busy = false;
  String? _error;
  List<({int id, String body, bool mine, String at})>? _rows;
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
        _rows = null;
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
      final rows = await AppScope.of(context).api.searchChat(widget.partner.username, q);
      if (!mounted || mine != _seq) return;
      setState(() {
        _rows = rows;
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
    final rows = _rows;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(title: Text(t('searchChat'))),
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
                  hintText: t('chatSearchHint'),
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
                : rows == null
                    ? Center(
                        child: Padding(
                          padding: const EdgeInsets.all(24),
                          child: Text(
                            _short ? t('searchShort') : t('chatSearchHint'),
                            textAlign: TextAlign.center,
                            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                                  color: scheme.onSurface.withValues(alpha: 0.6),
                                ),
                          ),
                        ),
                      )
                    : rows.isEmpty
                        ? EmptyState(icon: Icons.search_off_rounded, text: t('chatNoResults'))
                        : ListView.separated(
                            padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                            itemCount: rows.length,
                            separatorBuilder: (_, __) => const SizedBox(height: 8),
                            itemBuilder: (context, index) {
                              final row = rows[index];
                              return GlassCard(
                                radius: 18,
                                padding: const EdgeInsets.all(12),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(row.body, style: Theme.of(context).textTheme.bodyMedium),
                                    const SizedBox(height: 4),
                                    Text(
                                      '${row.mine ? '${t('you')} · ' : ''}$_pretty(row.at)',
                                      style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                            fontSize: 11,
                                            color: scheme.onSurface.withValues(alpha: 0.55),
                                          ),
                                    ),
                                  ],
                                ),
                              );
                            },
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
