import 'package:flutter/material.dart';

import '../app_state.dart';
import '../calls/call_manager.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// Call history on the phone: the same list the website shows, with a redial
/// button on every row. A tap on the phone or camera icon rings that person
/// straight away through [CallManager].
class CallsScreen extends StatefulWidget {
  const CallsScreen({super.key});

  @override
  State<CallsScreen> createState() => _CallsScreenState();
}

class _CallsScreenState extends State<CallsScreen> {
  List<Map<String, dynamic>>? _items;
  String? _error;
  bool _missedOnly = false;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    final scope = AppScope.of(context);
    final api = scope.api;
    try {
      final rows = await api.callHistory(missedOnly: _missedOnly);
      // Looking at the list clears the tab's badge, here and on the server.
      try {
        await api.markCallsSeen();
        await scope.refreshCounts();
      } catch (_) {}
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

  void _filter(bool missed) {
    if (_missedOnly == missed) return;
    setState(() {
      _missedOnly = missed;
      _items = null;
    });
    _load();
  }

  String _label(Map<String, dynamic> row, T t) {
    final status = (row['status'] as String?) ?? '';
    final outgoing = row['outgoing'] == true;
    final seconds = (row['seconds'] as num?)?.toInt();
    final video = row['kind'] == 'video';
    final kindWord = video ? 'فيديو' : 'صوتية';
    switch (status) {
      case 'missed':
        return outgoing ? t('noAnswer') : t('missed');
      case 'declined':
        return outgoing ? 'اترفضت' : 'انت رفضتها';
      case 'ended':
        if (seconds != null) {
          final m = (seconds ~/ 60).toString().padLeft(2, '0');
          final s = (seconds % 60).toString().padLeft(2, '0');
          return 'مكالمة $kindWord · $m:$s';
        }
        return t('callEnded');
      case 'ringing':
      case 'accepted':
        return 'شغالة دلوقتي';
      default:
        return status;
    }
  }

  String _when(Map<String, dynamic> row) {
    final raw = row['created_at'] as String?;
    final at = raw == null ? null : DateTime.tryParse(raw)?.toLocal();
    if (at == null) return '';
    final diff = DateTime.now().difference(at);
    if (diff.inMinutes < 1) return 'الآن';
    if (diff.inMinutes < 60) return 'منذ ${diff.inMinutes} د';
    if (diff.inHours < 24) return 'منذ ${diff.inHours} س';
    if (diff.inDays < 7) return 'منذ ${diff.inDays} ي';
    return '${at.day}/${at.month}';
  }

  Future<void> _ring(Map<String, dynamic> row, String kind) async {
    final other = Map<String, dynamic>.from((row['other'] as Map?) ?? const {});
    final username = other['username'] as String?;
    if (username == null || username.isEmpty) return;
    final manager = CallManager.of(AppScope.of(context).api);
    await manager.dial(
      username,
      kind: kind,
      name: (other['name'] as String?) ?? username,
      avatar: other['avatar'] as String?,
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('calls')),
        actions: [
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh_rounded), tooltip: t('retry')),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 4, 14, 8),
            child: Row(
              children: [
                _FilterChip(label: t('all'), on: !_missedOnly, onTap: () => _filter(false)),
                const SizedBox(width: 8),
                _FilterChip(label: t('missed'), on: _missedOnly, onTap: () => _filter(true)),
              ],
            ),
          ),
          Expanded(child: _body(t)),
        ],
      ),
    );
  }

  Widget _body(T t) {
    if (_error != null) return ErrorState(message: _error!, onRetry: _load);
    if (_items == null) return const Center(child: CircularProgressIndicator());
    if (_items!.isEmpty) return EmptyState(icon: Icons.call_outlined, text: t('noCalls'));

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 112),
        itemCount: _items!.length,
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (context, i) {
          final row = _items![i];
          final other = Map<String, dynamic>.from((row['other'] as Map?) ?? const {});
          final name = (other['name'] as String?) ?? (other['username'] as String?) ?? '';
          final avatar = other['avatar'] as String?;
          final outgoing = row['outgoing'] == true;
          final bad = row['status'] == 'missed' || row['status'] == 'declined';
          final muted = Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.62);

          return GlassCard(
            radius: 22,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            child: Row(
              children: [
                CircleAvatar(
                  radius: 22,
                  backgroundColor: Theme.of(context).colorScheme.primary.withValues(alpha: 0.18),
                  backgroundImage: (avatar != null && avatar.isNotEmpty) ? NetworkImage(avatar) : null,
                  child: (avatar == null || avatar.isEmpty)
                      ? Text(name.isEmpty ? '?' : name.substring(0, 1), style: const TextStyle(fontWeight: FontWeight.w800))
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
                          Icon(outgoing ? Icons.call_made_rounded : Icons.call_received_rounded, size: 13, color: bad ? const Color(0xFFFB7185) : muted),
                          const SizedBox(width: 4),
                          Flexible(
                            child: Text(
                              _label(row, t),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(fontSize: 12, color: bad ? const Color(0xFFFB7185) : muted),
                            ),
                          ),
                          const SizedBox(width: 6),
                          Text('· ${_when(row)}', style: TextStyle(fontSize: 12, color: muted)),
                        ],
                      ),
                    ],
                  ),
                ),
                IconButton(
                  onPressed: () => _ring(row, 'audio'),
                  icon: const Icon(Icons.call_rounded),
                  tooltip: t('calls'),
                ),
                IconButton(
                  onPressed: () => _ring(row, 'video'),
                  icon: const Icon(Icons.videocam_rounded),
                  tooltip: 'فيديو',
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _FilterChip extends StatelessWidget {
  const _FilterChip({required this.label, required this.on, required this.onTap});

  final String label;
  final bool on;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(999),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        decoration: BoxDecoration(
          color: on ? scheme.primary : scheme.onSurface.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(999),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 13,
            fontWeight: FontWeight.w700,
            color: on ? Colors.white : scheme.onSurface.withValues(alpha: 0.75),
          ),
        ),
      ),
    );
  }
}
