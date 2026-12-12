import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'mentions_screen.dart';
import 'people_screen.dart';
import '../api/api_client.dart';

class AlertsScreen extends StatefulWidget {
  const AlertsScreen({super.key});

  @override
  State<AlertsScreen> createState() => _AlertsScreenState();
}

class _AlertsScreenState extends State<AlertsScreen> {
  List<AppAlert>? _items;
  String? _error;

  /// The bell can be narrowed to one kind of activity, like the web page.
  String? _type;
  bool _unreadOnly = false;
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
      final rows = await state.api.alerts(type: _type, unread: _unreadOnly);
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

  Future<void> _markAll() async {
    final state = AppScope.of(context);
    try {
      await state.api.readAlerts();
      if (!mounted) return;
      setState(() {
        _items = (_items ?? [])
            .map(
              (a) => AppAlert(
                id: a.id,
                message: a.message,
                url: a.url,
                read: true,
                createdAt: a.createdAt,
                kind: a.kind,
                actor: a.actor,
                others: a.others,
              ),
            )
            .toList();
      });
      await state.refreshCounts();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Widget _emptyAlerts(T t) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            EmptyState(
              icon: Icons.notifications_none_rounded,
              text: t('noAlerts'),
            ),
            const SizedBox(height: 6),
            Text(
              t('followFromPeople'),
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

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('alerts')),
        actions: [
          // The bell forgets a mention in an hour; the mentions page keeps it.
          IconButton(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => const MentionsScreen()),
            ),
            icon: const Icon(Icons.alternate_email_rounded),
            tooltip: t('mentions'),
          ),
          IconButton(
            onPressed: _markAll,
            icon: const Icon(Icons.done_all_rounded),
            tooltip: t('markAllRead'),
          ),
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded),
            tooltip: t('retry'),
          ),
        ],
      ),
      body: Column(
        children: [
          _filters(t),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : _items == null
                ? const Center(child: CircularProgressIndicator())
                : _items!.isEmpty
                ? _emptyAlerts(t)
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
                          padding: const EdgeInsets.symmetric(
                            horizontal: 12,
                            vertical: 12,
                          ),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Container(
                                width: 40,
                                height: 40,
                                clipBehavior: Clip.antiAlias,
                                decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(14),
                                  gradient: a.read
                                      ? null
                                      : WasalGradients.brand,
                                  color: a.read
                                      ? scheme.onSurface.withValues(alpha: 0.07)
                                      : null,
                                ),
                                // The face of whoever did it, so the bell reads
                                // at a glance; the bell icon stays as a fallback.
                                child: (a.actor?.avatar ?? '').isNotEmpty
                                    ? Image.network(
                                        a.actor!.avatar!, headers: ApiClient.imageHeaders,
                                        fit: BoxFit.cover,
                                        width: 40,
                                        height: 40,
                                        errorBuilder: (_, __, ___) => Icon(
                                          a.read
                                              ? Icons.notifications_none_rounded
                                              : Icons
                                                    .notifications_active_rounded,
                                          size: 20,
                                          color: a.read
                                              ? scheme.onSurface.withValues(
                                                  alpha: 0.55,
                                                )
                                              : scheme.onSurface,
                                        ),
                                      )
                                    : Icon(
                                        a.read
                                            ? Icons.notifications_none_rounded
                                            : Icons
                                                  .notifications_active_rounded,
                                        size: 20,
                                        color: a.read
                                            ? scheme.onSurface.withValues(
                                                alpha: 0.55,
                                              )
                                            : scheme.onSurface,
                                      ),
                              ),
                              const SizedBox(width: 12),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      a.message,
                                      style: Theme.of(context)
                                          .textTheme
                                          .bodyMedium
                                          ?.copyWith(
                                            fontWeight: a.read
                                                ? FontWeight.w400
                                                : FontWeight.w600,
                                          ),
                                    ),
                                    const SizedBox(height: 4),
                                    Row(
                                      children: [
                                        Text(
                                          timeAgo(t, a.createdAt),
                                          style: Theme.of(context)
                                              .textTheme
                                              .bodySmall
                                              ?.copyWith(
                                                color: scheme.onSurface
                                                    .withValues(alpha: 0.5),
                                              ),
                                        ),
                                        // The same news from a crowd stays
                                        // one row, with a count beside it.
                                        if (a.others > 0) ...[
                                          const SizedBox(width: 6),
                                          Text(
                                            '+${a.others}',
                                            style: Theme.of(context)
                                                .textTheme
                                                .bodySmall
                                                ?.copyWith(
                                                  color: scheme.primary,
                                                  fontWeight: FontWeight.w700,
                                                ),
                                          ),
                                        ],
                                      ],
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
          ),
        ],
      ),
    );
  }

  /// One row of chips: كل الإشعارات، لايكات، تعليقات… plus «غير المقروءة».
  Widget _filters(T t) {
    final scheme = Theme.of(context).colorScheme;
    final kinds = <(String?, String)>[
      (null, 'all'),
      ('like', 'notifLikes'),
      ('comment', 'notifComments'),
      ('reply', 'notifReplies'),
      ('repost', 'notifReposts'),
      ('reaction', 'notifReactions'),
      ('follow', 'notifFollows'),
      ('event', 'notifEvents'),
      ('topic', 'notifTopics'),
      ('mention', 'notifMentions'),
    ];

    Widget chip({
      required bool on,
      required String label,
      required VoidCallback onTap,
    }) => GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(999),
          gradient: on ? WasalGradients.brand : null,
          border: Border.all(
            color: scheme.onSurface.withValues(alpha: on ? 0 : 0.14),
          ),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 12.5,
            fontWeight: on ? FontWeight.w700 : FontWeight.w500,
            color: on ? Colors.white : scheme.onSurface.withValues(alpha: 0.75),
          ),
        ),
      ),
    );

    return SizedBox(
      height: 48,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 8),
        children: [
          for (final k in kinds) ...[
            chip(
              on: _type == k.$1,
              label: t(k.$2),
              onTap: () {
                setState(() => _type = k.$1);
                _load();
              },
            ),
            const SizedBox(width: 8),
          ],
          chip(
            on: _unreadOnly,
            label: t('notifUnread'),
            onTap: () {
              setState(() => _unreadOnly = !_unreadOnly);
              _load();
            },
          ),
        ],
      ),
    );
  }
}
