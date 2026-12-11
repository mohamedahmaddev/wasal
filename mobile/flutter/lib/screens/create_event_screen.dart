import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'events_screen.dart';
import '../api/api_client.dart';

/// Make an event: a name, the details, where and when, and who can see it.
class CreateEventScreen extends StatefulWidget {
  const CreateEventScreen({super.key, this.event, this.initialDate});

  /// When set, the screen changes this event instead of making a new one.
  final EventItem? event;

  /// A day picked in the calendar, so a new event starts on it at 8pm.
  final DateTime? initialDate;

  @override
  State<CreateEventScreen> createState() => _CreateEventScreenState();
}

class _CreateEventScreenState extends State<CreateEventScreen> {
  final _title = TextEditingController();
  final _details = TextEditingController();
  final _place = TextEditingController();
  DateTime? _startsAt;
  DateTime? _endsAt;
  bool _private = false;
  bool _busy = false;

  bool get _editing => widget.event != null;

  @override
  void initState() {
    super.initState();
    final event = widget.event;
    if (event == null) {
      final day = widget.initialDate;
      if (day != null) _startsAt = day;
      return;
    }
    _title.text = event.title;
    _details.text = event.description ?? '';
    _place.text = event.place ?? '';
    _startsAt = event.startsAt?.toLocal();
    _endsAt = event.endsAt?.toLocal();
    _private = event.privacy == 'private';
  }

  @override
  void dispose() {
    _title.dispose();
    _details.dispose();
    _place.dispose();
    super.dispose();
  }

  Future<DateTime?> _pick(DateTime? current) async {
    final now = DateTime.now();
    final day = await showDatePicker(
      context: context,
      firstDate: now,
      lastDate: now.add(const Duration(days: 365)),
      initialDate: current ?? now.add(const Duration(days: 1)),
    );
    if (day == null || !mounted) return null;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(
        current ?? DateTime(day.year, day.month, day.day, 19),
      ),
    );
    if (time == null) return null;
    return DateTime(day.year, day.month, day.day, time.hour, time.minute);
  }

  Future<void> _submit() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);

    final title = _title.text.trim();
    if (title.isEmpty) {
      messenger.showSnackBar(SnackBar(content: Text(t('eventTitleLabel'))));
      return;
    }
    final startsAt = _startsAt;
    if (startsAt == null) {
      messenger.showSnackBar(SnackBar(content: Text(t('eventStarts'))));
      return;
    }

    setState(() => _busy = true);
    try {
      final existing = widget.event;
      final made = existing == null
          ? await state.api.createEvent(
              title: title,
              description: _details.text.trim(),
              place: _place.text.trim(),
              startsAt: startsAt,
              endsAt: _endsAt,
              privacy: _private ? 'private' : 'public',
            )
          : await state.api.updateEvent(
              existing.id,
              title: title,
              description: _details.text.trim(),
              place: _place.text.trim(),
              startsAt: startsAt,
              endsAt: _endsAt,
              privacy: _private ? 'private' : 'public',
            );
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(t(_editing ? 'eventUpdated' : 'eventCreated'))));
      navigator.pop<EventItem>(made);
    } catch (e) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
      setState(() => _busy = false);
    }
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
              title: _editing ? t('editEvent') : t('createEvent'),
              leading: IconButton(
                icon: const Icon(Icons.close_rounded),
                onPressed: () => Navigator.of(context).pop(),
              ),
            ),
          ),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                TextField(
                  controller: _title,
                  textInputAction: TextInputAction.next,
                  decoration: InputDecoration(labelText: t('eventTitleLabel')),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _details,
                  minLines: 3,
                  maxLines: 6,
                  decoration: InputDecoration(labelText: t('eventDetails')),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _place,
                  textInputAction: TextInputAction.next,
                  decoration: InputDecoration(
                    labelText: t('eventPlace'),
                    prefixIcon: const Icon(Icons.place_outlined, size: 18),
                  ),
                ),
                const SizedBox(height: 8),
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.schedule_rounded, size: 20),
                  title: Text(t('eventStarts')),
                  subtitle: Text(_startsAt == null ? '—' : eventWhen(_startsAt)),
                  onTap: () async {
                    final picked = await _pick(_startsAt);
                    if (picked != null && mounted) {
                      setState(() => _startsAt = picked);
                    }
                  },
                ),
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.schedule_outlined, size: 20),
                  title: Text(t('eventEnds')),
                  subtitle: Text(_endsAt == null ? '—' : eventWhen(_endsAt)),
                  trailing: _endsAt == null
                      ? null
                      : IconButton(
                          icon: const Icon(Icons.close_rounded, size: 18),
                          onPressed: () => setState(() => _endsAt = null),
                        ),
                  onTap: () async {
                    final picked = await _pick(_endsAt ?? _startsAt);
                    if (picked != null && mounted) {
                      setState(() => _endsAt = picked);
                    }
                  },
                ),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  value: _private,
                  onChanged: (on) => setState(() => _private = on),
                  title: Text(t('eventPrivate')),
                  secondary: const Icon(Icons.lock_outline, size: 20),
                ),
                const SizedBox(height: 16),
                FilledButton.icon(
                  onPressed: _busy ? null : _submit,
                  icon: const Icon(Icons.event_available_rounded, size: 18),
                  label: Text(t('createEvent')),
                  style: FilledButton.styleFrom(
                    backgroundColor: scheme.primary,
                    minimumSize: const Size.fromHeight(48),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
