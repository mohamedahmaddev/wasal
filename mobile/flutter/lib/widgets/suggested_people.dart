import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import 'common.dart';
import '../api/api_client.dart';

/// People to follow, offered under an empty feed so a new account has somewhere
/// to go instead of a dead end.
class SuggestedPeople extends StatefulWidget {
  const SuggestedPeople({super.key, this.titleKey = 'whoToFollow'});

  /// Under an empty feed this reads "start by following people"; at the end of
  /// a full feed the same card reads "people you may know".
  final String titleKey;

  @override
  State<SuggestedPeople> createState() => _SuggestedPeopleState();
}

class _SuggestedPeopleState extends State<SuggestedPeople> {
  List<Author>? _people;
  final Set<int> _followed = {};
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
      final rows = await AppScope.of(context).api.suggestedUsers();
      if (!mounted) return;
      setState(() => _people = rows);
    } catch (_) {
      if (!mounted) return;
      setState(() => _people = const []);
    }
  }

  Future<void> _follow(Author person) async {
    final state = AppScope.of(context);
    setState(() => _followed.add(person.id));
    try {
      await state.api.follow(person.username);
      await state.refreshCounts();
    } catch (e) {
      if (!mounted) return;
      setState(() => _followed.remove(person.id));
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final people = _people;
    if (people == null || people.isEmpty) return const SizedBox.shrink();

    final scheme = Theme.of(context).colorScheme;

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
      child: GlassCard(
        radius: 22,
        padding: const EdgeInsets.fromLTRB(14, 12, 14, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(Icons.person_add_alt_1_rounded, size: 18, color: scheme.primary),
                const SizedBox(width: 8),
                Text(t(widget.titleKey), style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
              ],
            ),
            const SizedBox(height: 4),
            for (final person in people)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Row(
                  children: [
                    Avatar(author: person, size: 38, ring: false),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(person.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5)),
                          Text('@${person.username}', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 11.5, color: scheme.onSurface.withValues(alpha: 0.55))),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    TextButton.icon(
                      onPressed: _followed.contains(person.id) ? null : () => _follow(person),
                      icon: Icon(_followed.contains(person.id) ? Icons.check_rounded : Icons.add_rounded, size: 16),
                      label: Text(_followed.contains(person.id) ? t('followingLabel') : t('followLabel')),
                      style: TextButton.styleFrom(
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        minimumSize: const Size(0, 34),
                        visualDensity: VisualDensity.compact,
                      ),
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}
