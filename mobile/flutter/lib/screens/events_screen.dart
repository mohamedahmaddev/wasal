import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import '../widgets/month_grid.dart';
import 'create_event_screen.dart';
import 'event_screen.dart';
import '../api/api_client.dart';

String _two(int value) => value.toString().padLeft(2, '0');

/// "12/12 · 19:30" — short, and the same in both languages.
String eventWhen(DateTime? at) {
  if (at == null) return '';
  final local = at.toLocal();
  return '${local.day}/${local.month} · ${_two(local.hour)}:${_two(local.minute)}';
}

/// "بعد 6 ساعات" / "in 6 h" — how long is left before it starts.
String eventCountdown(T t, DateTime? at) {
  if (at == null) return '';
  final left = at.toLocal().difference(DateTime.now());
  if (left.isNegative) return '';
  if (left.inMinutes < 60) return '${t('countdownIn')} ${left.inMinutes} ${t('minutesShort')}';
  if (left.inHours < 24) return '${t('countdownIn')} ${left.inHours} ${t('hoursShort')}';
  return '${t('countdownIn')} ${left.inDays} ${t('daysShort')}';
}

/// What is coming up on وصال.
class EventsScreen extends StatefulWidget {
  const EventsScreen({super.key});

  @override
  State<EventsScreen> createState() => _EventsScreenState();
}

class _EventsScreenState extends State<EventsScreen> {
  List<EventItem>? _events;
  String? _error;
  bool _started = false;
  bool _past = false;

  /// The month grid, and the one day picked inside it. The list below answers
  /// "what is next"; the grid answers "what is on the 24th".
  bool _calendar = false;
  DateTime _month = DateTime(DateTime.now().year, DateTime.now().month);
  String? _day;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    try {
      final rows = await AppScope.of(context).api.events(past: _past);
      if (!mounted) return;
      setState(() {
        _events = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  /// The events I answered first, then everything else.
  List<Widget> _sections(BuildContext context, T t, ColorScheme scheme) {
    var events = _events ?? const <EventItem>[];

    // A day picked in the grid narrows the list to that day.
    if (_day != null) {
      final picked = _day!;
      events = events.where((event) {
        final at = event.startsAt?.toLocal();
        return at != null && _key(at) == picked;
      }).toList();

      if (events.isEmpty) {
        return [
          Padding(
            padding: const EdgeInsets.only(top: 24),
            child: Text(
              t('noEventsThatDay'),
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
        ];
      }
    }

    // What already happened is one plain list: nobody is "going" any more.
    if (_past) {
      return [
        for (final event in events) _card(context, t, scheme, event),
      ];
    }

    final mine = events.where((event) => event.myStatus != null).toList();
    final rest = events.where((event) => event.myStatus == null).toList();

    Widget heading(String label) => Padding(
      padding: const EdgeInsets.only(bottom: 10, top: 6),
      child: Text(label, style: Theme.of(context).textTheme.titleSmall),
    );

    return [
      if (mine.isNotEmpty) heading(t('myEvents')),
      for (final event in mine) _card(context, t, scheme, event),
      if (rest.isNotEmpty) heading(t('allEvents')),
      for (final event in rest) _card(context, t, scheme, event),
    ];
  }

  Widget _card(BuildContext context, T t, ColorScheme scheme, EventItem event) {
    final cover = event.cover;
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: scheme.onSurface.withValues(alpha: 0.05),
        borderRadius: BorderRadius.circular(18),
        child: InkWell(
          borderRadius: BorderRadius.circular(18),
          onTap: () async {
            await Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => EventScreen(event: event)),
            );
            if (mounted) _load();
          },
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: cover == null
                      ? Container(
                          width: 64,
                          height: 64,
                          color: scheme.primary.withValues(alpha: 0.15),
                          child: const Icon(Icons.event_rounded, size: 26),
                        )
                      : Image.network(
                          cover, headers: ApiClient.imageHeaders,
                          width: 64,
                          height: 64,
                          fit: BoxFit.cover,
                          errorBuilder: (_, _, _) =>
                              const SizedBox(width: 64, height: 64),
                        ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        event.title,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '${eventWhen(event.startsAt)}'
                        '${eventCountdown(t, event.startsAt).isEmpty ? '' : ' · ${eventCountdown(t, event.startsAt)}'}',
                        style: TextStyle(
                          fontSize: 12,
                          color: scheme.onSurface.withValues(alpha: 0.6),
                        ),
                      ),
                      if (event.place != null) ...[
                        const SizedBox(height: 2),
                        Text(
                          event.place!,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            fontSize: 12,
                            color: scheme.onSurface.withValues(alpha: 0.6),
                          ),
                        ),
                      ],
                      const SizedBox(height: 6),
                      Text(
                        '${event.going} ${t('goingCount')} · ${event.interested} ${t('interestedCount')}'
                        '${event.comments > 0 ? ' · ${event.comments} ${t('commentsCount')}' : ''}',
                        style: TextStyle(fontSize: 12, color: scheme.primary),
                      ),
                    ],
                  ),
                ),
                const Icon(Icons.chevron_left_rounded, size: 18),
              ],
            ),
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

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(
            bottom: false,
            child: ScreenHeader(
              title: t('events'),
              actions: [
                IconButton(
                  tooltip: t('calendar'),
                  icon: Icon(
                    _calendar
                        ? Icons.view_list_rounded
                        : Icons.calendar_month_rounded,
                  ),
                  onPressed: () => setState(() {
                    _calendar = !_calendar;
                    _day = null;
                  }),
                ),
                IconButton(
                  tooltip: t('createEvent'),
                  icon: const Icon(Icons.add_circle_outline_rounded),
                  onPressed: () async {
                    final made = await Navigator.of(context).push<EventItem>(
                      MaterialPageRoute(
                        builder: (_) => CreateEventScreen(
                          initialDate: _day == null ? null : _dateOf(_day!),
                        ),
                      ),
                    );
                    if (!mounted) return;
                    if (made != null) {
                      await Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => EventScreen(event: made),
                        ),
                      );
                    }
                    if (mounted) _load();
                  },
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 0),
            child: SegmentedButton<bool>(
              segments: [
                ButtonSegment(
                  value: false,
                  icon: const Icon(Icons.event_available_outlined, size: 18),
                  label: Text(t('eventsUpcoming')),
                ),
                ButtonSegment(
                  value: true,
                  icon: const Icon(Icons.archive_outlined, size: 18),
                  label: Text(t('eventsPast')),
                ),
              ],
              selected: {_past},
              showSelectedIcon: false,
              onSelectionChanged: (selection) {
                setState(() {
                  _past = selection.first;
                  _events = null;
                  _error = null;
                });
                _load();
              },
            ),
          ),
          if (_calendar && _events != null && _events!.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
              child: MonthGrid(
                month: _month,
                events: _events!,
                day: _day,
                onMonth: (next) => setState(() {
                  _month = next;
                  _day = null;
                }),
                onDay: (key) => setState(() => _day = _day == key ? null : key),
              ),
            ),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : _events == null
                ? const Center(child: CircularProgressIndicator())
                : _events!.isEmpty
                ? EmptyState(
                    icon: Icons.event_outlined,
                    text: t('noEvents'),
                  )
                : RefreshIndicator(
                    onRefresh: _load,
                    child: ListView(
                      padding: const EdgeInsets.all(16),
                      children: _sections(context, t, scheme),
                    ),
                  ),
          ),
        ],
      ),
    );
  }
}

/// "2026-12-24" - the shape the month grid keys its days by.
String _key(DateTime at) =>
    '${at.year.toString().padLeft(4, '0')}-${_two(at.month)}-${_two(at.day)}';

/// The day behind a grid key, at the time an event usually starts.
DateTime? _dateOf(String key) {
  final parts = key.split('-');
  if (parts.length != 3) return null;
  final year = int.tryParse(parts[0]);
  final month = int.tryParse(parts[1]);
  final day = int.tryParse(parts[2]);
  if (year == null || month == null || day == null) return null;
  return DateTime(year, month, day, 20);
}
