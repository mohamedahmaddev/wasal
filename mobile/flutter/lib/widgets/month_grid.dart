import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';

String _two(int value) => value.toString().padLeft(2, '0');

String _dayKey(DateTime at) =>
    '${at.year.toString().padLeft(4, '0')}-${_two(at.month)}-${_two(at.day)}';

/// One box per day for a month, with a dot on the days that have an event.
///
/// The week starts on Saturday, the way it does on the website, and a day
/// without anything on it is not tappable: there is nothing to open.
class MonthGrid extends StatelessWidget {
  const MonthGrid({
    super.key,
    required this.month,
    required this.events,
    required this.day,
    required this.onMonth,
    required this.onDay,
  });

  final DateTime month;
  final List<EventItem> events;
  final String? day;
  final ValueChanged<DateTime> onMonth;
  final ValueChanged<String> onDay;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;
    final daysInMonth = DateTime(month.year, month.month + 1, 0).day;
    // DateTime.saturday is 6; the grid starts there.
    final offset = (DateTime(month.year, month.month).weekday - DateTime.saturday) % 7;

    final counts = <String, int>{};
    for (final event in events) {
      final at = event.startsAt?.toLocal();
      if (at == null) continue;
      counts[_dayKey(at)] = (counts[_dayKey(at)] ?? 0) + 1;
    }

    final today = _dayKey(DateTime.now());

    return GlassCard(
      radius: 20,
      padding: const EdgeInsets.all(12),
      child: Column(
        children: [
          Row(
            children: [
              IconButton(
                onPressed: () => onMonth(DateTime(month.year, month.month - 1)),
                icon: const Icon(Icons.chevron_right_rounded, size: 20),
                tooltip: t('previousMonth'),
                visualDensity: VisualDensity.compact,
              ),
              Expanded(
                child: Text(
                  '${_two(month.month)}/${month.year}',
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                ),
              ),
              IconButton(
                onPressed: () => onMonth(DateTime(month.year, month.month + 1)),
                icon: const Icon(Icons.chevron_left_rounded, size: 20),
                tooltip: t('nextMonth'),
                visualDensity: VisualDensity.compact,
              ),
            ],
          ),
          Row(
            children: [
              for (final label in const ['س', 'ح', 'ن', 'ث', 'ر', 'خ', 'ج'])
                Expanded(
                  child: Text(
                    label,
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 10,
                      color: scheme.onSurface.withValues(alpha: 0.5),
                    ),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 4),
          GridView.count(
            crossAxisCount: 7,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            childAspectRatio: 1.05,
            children: [
              for (var i = 0; i < offset; i++) const SizedBox.shrink(),
              for (var d = 1; d <= daysInMonth; d++)
                Builder(
                  builder: (context) {
                    final key = _dayKey(DateTime(month.year, month.month, d));
                    final count = counts[key] ?? 0;
                    final picked = day == key;
                    final isToday = key == today;
                    return InkWell(
                      key: ValueKey('event-day-$key'),
                      borderRadius: BorderRadius.circular(10),
                      onTap: count == 0 ? null : () => onDay(key),
                      child: Container(
                        margin: const EdgeInsets.all(1),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(10),
                          color: picked ? scheme.primary.withValues(alpha: 0.18) : null,
                          border: isToday ? Border.all(color: scheme.primary) : null,
                        ),
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Text(
                              '$d',
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: isToday || picked ? FontWeight.w800 : FontWeight.w500,
                                color: isToday ? scheme.primary : null,
                              ),
                            ),
                            SizedBox(
                              height: 6,
                              child: count == 0
                                  ? null
                                  : Container(
                                      width: 5,
                                      height: 5,
                                      decoration: BoxDecoration(
                                        shape: BoxShape.circle,
                                        color: scheme.primary,
                                      ),
                                    ),
                            ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
            ],
          ),
        ],
      ),
    );
  }
}
