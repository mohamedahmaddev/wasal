import 'package:flutter/material.dart';

import '../models.dart';
import '../strings.dart';
import '../theme.dart';

const reactionEmojis = ['❤️', '👍', '😂', '😮', '😢'];

/// The reaction strip under a post or comment: the emojis already used with
/// their counts, plus a button that opens the picker. Tapping a chip toggles
/// that emoji; tapping the counts shows who reacted.
class ReactionStrip extends StatelessWidget {
  const ReactionStrip({
    super.key,
    required this.reactions,
    required this.t,
    required this.onPick,
    this.compact = false,
  });

  final Reactions reactions;
  final T t;
  final Future<void> Function(String emoji) onPick;
  final bool compact;

  void _showPeople(BuildContext context) {
    if (reactions.people.isEmpty) return;
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: GlassCard(
            radius: 26,
            padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 6),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(14, 4, 14, 8),
                  child: Row(
                    children: [
                      Text(t('reactedBy'), style: Theme.of(ctx).textTheme.titleSmall),
                      const Spacer(),
                      Text('${reactions.total}', style: Theme.of(ctx).textTheme.bodySmall),
                    ],
                  ),
                ),
                Flexible(
                  child: ListView.builder(
                    shrinkWrap: true,
                    itemCount: reactions.people.length,
                    itemBuilder: (c, i) {
                      final p = reactions.people[i];
                      return ListTile(
                        dense: true,
                        leading: Text(p.emoji, style: const TextStyle(fontSize: 18)),
                        title: Text(p.name.isEmpty ? p.username : p.name),
                        subtitle: p.username.isEmpty ? null : Text('@${p.username}'),
                      );
                    },
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openPicker(BuildContext context) async {
    final picked = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: GlassCard(
            radius: 30,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: [
                for (final emoji in reactionEmojis)
                  InkWell(
                    borderRadius: BorderRadius.circular(24),
                    onTap: () => Navigator.of(ctx).pop(emoji),
                    child: Padding(
                      padding: const EdgeInsets.all(8),
                      child: Text(emoji, style: const TextStyle(fontSize: 28)),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
    if (picked != null) await onPick(picked);
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final entries = reactions.counts.entries.toList();

    return Row(
      children: [
        if (entries.isNotEmpty)
          Expanded(
            child: InkWell(
              borderRadius: BorderRadius.circular(20),
              onTap: () => _showPeople(context),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Wrap(
                  spacing: 6,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    for (final e in entries)
                      InkWell(
                        borderRadius: BorderRadius.circular(14),
                        onTap: () => onPick(e.key),
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: reactions.mine == e.key
                                ? scheme.primary.withValues(alpha: 0.18)
                                : scheme.onSurface.withValues(alpha: 0.06),
                            borderRadius: BorderRadius.circular(14),
                          ),
                          child: Text('${e.key} ${e.value}', style: const TextStyle(fontSize: 13)),
                        ),
                      ),
                    Text(
                      '${reactions.total}',
                      style: Theme.of(context)
                          .textTheme
                          .bodySmall
                          ?.copyWith(color: scheme.onSurface.withValues(alpha: 0.6)),
                    ),
                  ],
                ),
              ),
            ),
          )
        else
          const Spacer(),
        if (!compact)
          IconButton(
            visualDensity: VisualDensity.compact,
            tooltip: t('react'),
            onPressed: () => _openPicker(context),
            icon: Icon(
              reactions.mine == null ? Icons.add_reaction_outlined : Icons.add_reaction_rounded,
              color: reactions.mine == null ? null : scheme.primary,
            ),
          ),
      ],
    );
  }
}
