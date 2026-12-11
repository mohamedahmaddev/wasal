import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';

/// The older wordings of a post, on the phone. The website shows the same list
/// under the post itself once the author has edited it.
Future<void> showRevisionsSheet(BuildContext context, {required int postId}) {
  final t = T(AppScope.of(context).lang);
  return showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    backgroundColor: Theme.of(context).colorScheme.surface,
    builder: (_) => _RevisionsSheet(postId: postId, t: t),
  );
}

class _RevisionsSheet extends StatefulWidget {
  const _RevisionsSheet({required this.postId, required this.t});

  final int postId;
  final T t;

  @override
  State<_RevisionsSheet> createState() => _RevisionsSheetState();
}

class _RevisionsSheetState extends State<_RevisionsSheet> {
  List<PostRevision>? _rows;
  bool _failed = false;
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
      final rows = await AppScope.of(context).api.revisions(widget.postId);
      if (!mounted) return;
      setState(() {
        _rows = rows;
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
    final rows = _rows;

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
                  Icon(Icons.history_rounded, size: 18, color: scheme.primary),
                  const SizedBox(width: 8),
                  Text(
                    widget.t('oldVersions'),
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
            else if (rows == null)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 28),
                child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4)),
              )
            else if (rows.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
                child: Text(widget.t('noOldVersions'), style: TextStyle(color: scheme.onSurface.withValues(alpha: 0.7))),
              )
            else
              Flexible(
                child: ListView.separated(
                  shrinkWrap: true,
                  padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
                  itemCount: rows.length,
                  separatorBuilder: (_, __) => Divider(
                    height: 18,
                    color: scheme.onSurface.withValues(alpha: 0.06),
                  ),
                  itemBuilder: (_, i) {
                    final rev = rows[i];
                    final at = rev.at;
                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (at != null)
                          Text(
                            timeAgo(widget.t, at),
                            style: TextStyle(fontSize: 12, color: scheme.onSurface.withValues(alpha: 0.6)),
                          ),
                        const SizedBox(height: 4),
                        Text(rev.body, style: const TextStyle(fontSize: 14, height: 1.5)),
                      ],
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
