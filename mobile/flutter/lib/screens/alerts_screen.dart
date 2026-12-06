import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';

class AlertsScreen extends StatefulWidget {
  const AlertsScreen({super.key});

  @override
  State<AlertsScreen> createState() => _AlertsScreenState();
}

class _AlertsScreenState extends State<AlertsScreen> {
  List<AppAlert>? _items;
  String? _error;
  Timer? _poll;

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
    // Until push notifications land, the list and the badge refresh quietly.
    _poll = Timer.periodic(const Duration(seconds: 15), (_) {
      _load();
      AppScope.of(context).refreshCounts();
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    final state = AppScope.of(context);
    try {
      final rows = await state.api.alerts();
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

  Future<void> _markAll() async {
    final state = AppScope.of(context);
    try {
      await state.api.readAlerts();
      if (!mounted) return;
      setState(() {
        _items = (_items ?? []).map((a) => AppAlert(id: a.id, message: a.message, url: a.url, read: true, createdAt: a.createdAt)).toList();
      });
      await state.refreshCounts();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('alerts')),
        actions: [
          IconButton(onPressed: _markAll, icon: const Icon(Icons.done_all_rounded), tooltip: t('markAllRead')),
          IconButton(onPressed: _load, icon: const Icon(Icons.refresh_rounded), tooltip: t('retry')),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _items == null
              ? const Center(child: CircularProgressIndicator())
              : _items!.isEmpty
                  ? EmptyState(icon: Icons.notifications_none_rounded, text: t('noAlerts'))
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.separated(
                        padding: const EdgeInsets.fromLTRB(14, 6, 14, 112),
                        itemCount: _items!.length,
                        separatorBuilder: (_, __) => const SizedBox(height: 10),
                        itemBuilder: (context, i) {
                          final a = _items![i];
                          final scheme = Theme.of(context).colorScheme;
                          return GlassCard(
                            radius: 22,
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Container(
                                  width: 40,
                                  height: 40,
                                  decoration: BoxDecoration(
                                    borderRadius: BorderRadius.circular(14),
                                    gradient: a.read ? null : WasalGradients.brand,
                                    color: a.read ? scheme.onSurface.withValues(alpha: 0.07) : null,
                                  ),
                                  child: Icon(
                                    a.read ? Icons.notifications_none_rounded : Icons.notifications_active_rounded,
                                    size: 20,
                                    color: a.read ? scheme.onSurface.withValues(alpha: 0.55) : scheme.onSurface,
                                  ),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        a.message,
                                        style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                                              fontWeight: a.read ? FontWeight.w400 : FontWeight.w600,
                                            ),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        timeAgo(t, a.createdAt),
                                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                              color: scheme.onSurface.withValues(alpha: 0.5),
                                            ),
                                      ),
                                    ],
                                  ),
                                ),
                                if (!a.read)
                                  Container(
                                    margin: const EdgeInsets.only(top: 6),
                                    width: 8,
                                    height: 8,
                                    decoration: const BoxDecoration(
                                      gradient: WasalGradients.brand,
                                      shape: BoxShape.circle,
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
