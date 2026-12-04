import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';

class AlertsScreen extends StatefulWidget {
  const AlertsScreen({super.key});

  @override
  State<AlertsScreen> createState() => _AlertsScreenState();
}

class _AlertsScreenState extends State<AlertsScreen> {
  List<AppAlert>? _items;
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
                        itemCount: _items!.length,
                        separatorBuilder: (_, __) => const Divider(height: 1),
                        itemBuilder: (context, i) {
                          final a = _items![i];
                          return ListTile(
                            leading: Icon(
                              a.read ? Icons.notifications_none_rounded : Icons.notifications_active_rounded,
                              color: a.read ? null : Theme.of(context).colorScheme.primary,
                            ),
                            title: Text(a.message),
                            subtitle: Text(timeAgo(t, a.createdAt)),
                            trailing: a.read
                                ? null
                                : Container(
                                    width: 8,
                                    height: 8,
                                    decoration: BoxDecoration(
                                      color: Theme.of(context).colorScheme.primary,
                                      shape: BoxShape.circle,
                                    ),
                                  ),
                          );
                        },
                      ),
                    ),
    );
  }
}
