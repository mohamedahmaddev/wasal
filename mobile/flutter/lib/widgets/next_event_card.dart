import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../screens/event_screen.dart';
import '../screens/events_screen.dart' show eventWhen, eventCountdown;
import '../strings.dart';
import '../theme.dart';

/// One line about the next public event, at the top of the feed.
///
/// Events have a page of their own, and someone who never leaves the feed never
/// sees it. This is the smallest thing that puts one in front of them, and it
/// stays out of the way when there is nothing coming up.
class NextEventCard extends StatefulWidget {
  const NextEventCard({super.key});

  @override
  State<NextEventCard> createState() => _NextEventCardState();
}

class _NextEventCardState extends State<NextEventCard> {
  EventItem? _event;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    try {
      final rows = await AppScope.of(context).api.events();
      if (!mounted) return;
      setState(() => _event = rows.isEmpty ? null : rows.first);
    } catch (_) {
      // A decoration must never be the reason the feed fails to open.
      if (!mounted) return;
      setState(() => _event = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final event = _event;
    if (event == null) return const SizedBox.shrink();

    final t = T(AppScope.of(context).lang);
    final left = eventCountdown(t, event.startsAt);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
      child: GestureDetector(
        key: const ValueKey('next-event-card'),
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => EventScreen(event: event)),
        ),
        child: GlassCard(
          radius: 20,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            child: Row(
              children: [
                Icon(Icons.event_available_rounded, color: Theme.of(context).colorScheme.primary),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(t('nextEvent'), style: Theme.of(context).textTheme.bodySmall),
                      Text(
                        event.title,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontWeight: FontWeight.w700),
                      ),
                      Text(
                        left.isEmpty ? eventWhen(event.startsAt) : '${eventWhen(event.startsAt)} · $left',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
                const Icon(Icons.chevron_left_rounded),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
