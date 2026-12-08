import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'create_event_screen.dart';
import 'events_screen.dart';
import 'profile_screen.dart';

/// One event: when, where, and the two answers I can give.
class EventScreen extends StatefulWidget {
  const EventScreen({super.key, required this.event});

  final EventItem event;

  @override
  State<EventScreen> createState() => _EventScreenState();
}

class _EventScreenState extends State<EventScreen> {
  late EventItem _event = widget.event;
  bool _busy = false;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _refresh();
  }

  /// Open with what the server knows now: who is coming, and the counts.
  Future<void> _refresh() async {
    try {
      final fresh = await AppScope.of(context).api.event(_event.id);
      if (!mounted || fresh == null) return;
      setState(() => _event = fresh);
    } catch (_) {
      // Keep what we already have; the screen still works.
    }
  }

  /// The host can take the event down for everyone.
  Future<void> _delete() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);

    final yes = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(t('deleteEvent')),
        content: Text(t('deleteEventBody')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(t('cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text(t('delete')),
          ),
        ],
      ),
    );
    if (yes != true) return;

    try {
      await state.api.deleteEvent(_event.id);
      messenger.showSnackBar(SnackBar(content: Text(t('eventDeleted'))));
      navigator.pop(true);
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  Future<void> _answer(String status) async {
    if (_busy) return;
    setState(() => _busy = true);
    final api = AppScope.of(context).api;
    final messenger = ScaffoldMessenger.of(context);
    try {
      final updated = await api.joinEvent(_event.id, status);
      if (!mounted) return;
      if (updated != null) setState(() => _event = updated);
    } catch (e) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _off() async {
    if (_busy) return;
    setState(() => _busy = true);
    final api = AppScope.of(context).api;
    final messenger = ScaffoldMessenger.of(context);
    try {
      final updated = await api.leaveEvent(_event.id);
      if (!mounted) return;
      if (updated != null) setState(() => _event = updated);
    } catch (e) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Pick friends who follow me and are not coming yet, and ask them.
  Future<void> _invite() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final username = state.me?.username;
    if (username == null) return;

    List<Author> friends;
    try {
      friends = await state.api.connections(username, 'followers');
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text('$e')));
      return;
    }
    if (!mounted) return;

    final sent = <int>{};
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (sheetContext, setSheetState) => SafeArea(
          child: ListView(
            shrinkWrap: true,
            padding: const EdgeInsets.all(16),
            children: [
              Text(t('inviteToEvent'),
                  style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 8),
              if (friends.isEmpty)
                Padding(
                  padding: const EdgeInsets.all(12),
                  child: Text(t('inviteFriendsBody')),
                ),
              for (final friend in friends)
                ListTile(
                  leading: CircleAvatar(
                    backgroundImage: friend.avatar == null
                        ? null
                        : NetworkImage(friend.avatar!),
                    child: friend.avatar == null
                        ? const Icon(Icons.person_outline)
                        : null,
                  ),
                  title: Text(friend.name),
                  subtitle: Text(
                    '@${friend.username}',
                    textDirection: TextDirection.ltr,
                  ),
                  trailing: sent.contains(friend.id)
                      ? const Icon(Icons.check_circle_outline)
                      : TextButton(
                          onPressed: () async {
                            try {
                              await state.api.inviteToEvent(_event.id, friend.id);
                              setSheetState(() => sent.add(friend.id));
                              messenger.showSnackBar(
                                SnackBar(content: Text(t('inviteSent'))),
                              );
                            } catch (e) {
                              messenger.showSnackBar(
                                SnackBar(content: Text('$e')),
                              );
                            }
                          },
                          child: Text(t('inviteShort')),
                        ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;
    final event = _event;
    final cover = event.cover;
    final muted = scheme.onSurface.withValues(alpha: 0.6);

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(
            bottom: false,
            child: ScreenHeader(
              title: event.title,
              actions: [
                if (_event.host != null && _event.host!.id == state.me?.id)
                  IconButton(
                    tooltip: t('editEvent'),
                    icon: const Icon(Icons.edit_outlined),
                    onPressed: () async {
                      final changed = await Navigator.of(context).push<EventItem>(
                        MaterialPageRoute(builder: (_) => CreateEventScreen(event: _event)),
                      );
                      if (changed != null && mounted) setState(() => _event = changed);
                    },
                  ),
                IconButton(
                  tooltip: t('shareEvent'),
                  icon: const Icon(Icons.ios_share_rounded),
                  onPressed: () async {
                    final site = state.api.baseUrl.replaceFirst(RegExp(r'/api/v1/?$'), '');
                    await Clipboard.setData(ClipboardData(text: '$site/events/${event.id}'));
                    if (!mounted) return;
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(content: Text(t('linkCopied'))),
                    );
                  },
                ),
                if (event.host != null && event.host!.id == state.me?.id)
                  IconButton(
                    tooltip: t('deleteEvent'),
                    icon: const Icon(Icons.delete_outline_rounded),
                    onPressed: _delete,
                  ),
              ],
            ),
          ),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (cover != null)
                  ClipRRect(
                    borderRadius: BorderRadius.circular(18),
                    child: Image.network(
                      cover,
                      height: 180,
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => const SizedBox.shrink(),
                    ),
                  ),
                const SizedBox(height: 14),
                Text(
                  event.title,
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Icon(Icons.schedule_rounded, size: 16, color: muted),
                    const SizedBox(width: 8),
                    Text(
                      '${eventWhen(event.startsAt)}'
                      '${eventCountdown(T(AppScope.of(context).lang), event.startsAt).isEmpty ? '' : ' · ${eventCountdown(T(AppScope.of(context).lang), event.startsAt)}'}',
                      style: TextStyle(color: muted),
                    ),
                  ],
                ),
                if (event.place != null) ...[
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Icon(Icons.place_outlined, size: 16, color: muted),
                      const SizedBox(width: 8),
                      Expanded(child: Text(event.place!, style: TextStyle(color: muted))),
                    ],
                  ),
                ],
                if (event.host != null) ...[
                  const SizedBox(height: 8),
                  InkWell(
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) =>
                            ProfileScreen(username: event.host!.username),
                      ),
                    ),
                    child: Row(
                      children: [
                        Icon(Icons.person_outline, size: 16, color: muted),
                        const SizedBox(width: 8),
                        Text(
                          '${t('hostedBy')} ${event.host!.name}',
                          style: TextStyle(color: muted),
                        ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 12),
                Text(
                  '${event.going} ${t('goingCount')} · ${event.interested} ${t('interestedCount')}',
                  style: TextStyle(color: scheme.primary, fontWeight: FontWeight.w600),
                ),
                if (event.people.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  Text(
                    t('eventPeople'),
                    style: Theme.of(context).textTheme.titleSmall,
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final person in event.people)
                        Chip(
                          avatar: CircleAvatar(
                            backgroundImage: person.author.avatar == null
                                ? null
                                : NetworkImage(person.author.avatar!),
                            child: person.author.avatar == null
                                ? const Icon(Icons.person_outline, size: 14)
                                : null,
                          ),
                          label: Text(person.author.name),
                        ),
                    ],
                  ),
                ],
                if ((event.description ?? '').isNotEmpty) ...[
                  const SizedBox(height: 16),
                  Text(event.description!, style: const TextStyle(height: 1.7)),
                ],
                const SizedBox(height: 20),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        onPressed: _busy ? null : () => _answer('going'),
                        icon: const Icon(Icons.check_rounded, size: 18),
                        label: Text(
                          event.myStatus == 'going' ? t('imGoing') : t('imGoing'),
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: _busy ? null : () => _answer('interested'),
                        icon: const Icon(Icons.favorite_border_rounded, size: 18),
                        label: Text(t('imInterested')),
                      ),
                    ),
                  ],
                ),
                if (event.myStatus != null) ...[
                  const SizedBox(height: 10),
                  TextButton.icon(
                    onPressed: _busy ? null : _off,
                    icon: const Icon(Icons.close_rounded, size: 18),
                    label: Text(t('takeMeOff')),
                  ),
                  TextButton.icon(
                    onPressed: _busy ? null : _invite,
                    icon: const Icon(Icons.person_add_alt_1_outlined, size: 18),
                    label: Text(t('inviteToEvent')),
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
