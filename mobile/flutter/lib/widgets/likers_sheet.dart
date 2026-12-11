import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../screens/profile_screen.dart';
import '../strings.dart';
import '../theme.dart';
import 'common.dart';

/// The faces under a post, on the phone: who liked it, newest first. The
/// website shows the same list under the post itself.
Future<void> showLikersSheet(BuildContext context, {required int postId, required int count}) {
  final t = T(AppScope.of(context).lang);
  return _showPeople(
    context,
    title: t('likers'),
    count: count,
    empty: t('noLikers'),
    icon: Icons.favorite_rounded,
    color: WasalColors.rose,
    load: (api) => api.likers(postId),
  );
}

/// Who passed the post on, newest first. Same sheet, same rule as the likes.
Future<void> showRepostersSheet(BuildContext context, {required int postId, required int count}) {
  final t = T(AppScope.of(context).lang);
  return _showPeople(
    context,
    title: t('reposters'),
    count: count,
    empty: t('noReposters'),
    icon: Icons.repeat_rounded,
    color: Theme.of(context).colorScheme.primary,
    load: (api) => api.reposters(postId),
  );
}

Future<void> _showPeople(
  BuildContext context, {
  required String title,
  required int count,
  required String empty,
  required IconData icon,
  required Color color,
  required Future<List<Author>> Function(dynamic api) load,
}) {
  final t = T(AppScope.of(context).lang);
  return showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    backgroundColor: Theme.of(context).colorScheme.surface,
    builder: (_) => _PeopleSheet(title: title, count: count, empty: empty, icon: icon, color: color, load: load, t: t),
  );
}

class _PeopleSheet extends StatefulWidget {
  const _PeopleSheet({
    required this.title,
    required this.count,
    required this.empty,
    required this.icon,
    required this.color,
    required this.load,
    required this.t,
  });

  final String title;
  final int count;
  final String empty;
  final IconData icon;
  final Color color;
  final Future<List<Author>> Function(dynamic api) load;
  final T t;

  @override
  State<_PeopleSheet> createState() => _PeopleSheetState();
}

class _PeopleSheetState extends State<_PeopleSheet> {
  List<Author>? _people;
  bool _failed = false;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // The app's state lives above the navigator, so the sheet reads it once it
    // has its dependencies, not in initState.
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    try {
      final rows = await widget.load(AppScope.of(context).api);
      if (!mounted) return;
      setState(() {
        _people = rows;
        _failed = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final people = _people;

    return SafeArea(
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * 0.7),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 0, 20, 10),
              child: Row(
                children: [
                  Icon(widget.icon, size: 18, color: widget.color),
                  const SizedBox(width: 8),
                  Text(
                    '${widget.title} · ${widget.count}',
                    style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
                  ),
                ],
              ),
            ),
            if (_failed)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
                child: Column(
                  children: [
                    Text(widget.t('actionFailed'), style: TextStyle(color: scheme.onSurface.withValues(alpha: 0.7))),
                    const SizedBox(height: 10),
                    TextButton(onPressed: _load, child: Text(widget.t('retry'))),
                  ],
                ),
              )
            else if (people == null)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 28),
                child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4)),
              )
            else if (people.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
                child: Text(widget.empty, style: TextStyle(color: scheme.onSurface.withValues(alpha: 0.7))),
              )
            else
              Flexible(
                child: ListView.separated(
                  shrinkWrap: true,
                  padding: const EdgeInsets.only(bottom: 8),
                  itemCount: people.length,
                  separatorBuilder: (_, __) => Divider(
                    height: 1,
                    color: scheme.onSurface.withValues(alpha: 0.06),
                  ),
                  itemBuilder: (_, i) {
                    final person = people[i];
                    return ListTile(
                      leading: Avatar(author: person, size: 40, ring: false),
                      title: Text(person.name, maxLines: 1, overflow: TextOverflow.ellipsis),
                      subtitle: Text('@${person.username}', maxLines: 1, overflow: TextOverflow.ellipsis),
                      onTap: () {
                        Navigator.of(context).pop();
                        Navigator.of(context).push(
                          MaterialPageRoute(builder: (_) => ProfileScreen(username: person.username)),
                        );
                      },
                    );
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}
