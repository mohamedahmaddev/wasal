import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';

/// The four small things that make a new account feel alive: a photo, a line
/// about yourself, a few people to follow and a first post. The website shows
/// the same checklist from the same endpoint, so both stay in step.
class FirstStepsCard extends StatefulWidget {
  const FirstStepsCard({super.key, this.version = 0, this.onWritePost, this.onFindPeople, this.onOpenProfile});

  /// Bumped by the feed after a post lands, so the card re-reads its steps.
  final int version;

  final VoidCallback? onWritePost;
  final VoidCallback? onFindPeople;
  final VoidCallback? onOpenProfile;

  @override
  State<FirstStepsCard> createState() => _FirstStepsCardState();
}

class _FirstStepsCardState extends State<FirstStepsCard> {
  Map<String, dynamic>? _data;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  @override
  void didUpdateWidget(covariant FirstStepsCard oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.version != widget.version) _load();
  }

  Future<void> _load() async {
    try {
      final data = await AppScope.of(context).api.firstSteps();
      if (!mounted) return;
      setState(() => _data = data);
    } catch (_) {
      if (!mounted) return;
      setState(() => _data = null);
    }
  }

  Future<void> _hide() async {
    setState(() => _data = null);
    try {
      await AppScope.of(context).api.setFirstStepsHidden(true);
    } catch (_) {
      // Hiding is a convenience: if it does not stick, the card simply returns.
    }
  }

  IconData _icon(String key) => switch (key) {
        'photo' => Icons.add_a_photo_outlined,
        'bio' => Icons.edit_outlined,
        'people' => Icons.people_outline_rounded,
        _ => Icons.send_rounded,
      };

  String _label(T t, String key) => switch (key) {
        'photo' => t('stepPhoto'),
        'bio' => t('stepBio'),
        'people' => t('stepPeople'),
        _ => t('stepPost'),
      };

  void _open(String key) {
    switch (key) {
      case 'people':
        widget.onFindPeople?.call();
      case 'post':
        widget.onWritePost?.call();
      default:
        widget.onOpenProfile?.call();
    }
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    if (data == null || data['hidden'] == true || data['complete'] == true) {
      return const SizedBox.shrink();
    }

    final steps = (data['steps'] as List?) ?? const [];
    if (steps.isEmpty) return const SizedBox.shrink();

    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;
    final done = (data['done'] as num?)?.toInt() ?? 0;
    final total = (data['total'] as num?)?.toInt() ?? steps.length;
    final hint = t('firstStepsHint').replaceAll('{done}', '$done').replaceAll('{total}', '$total');

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 8, 14, 4),
      child: GlassCard(
        radius: 22,
        padding: const EdgeInsets.fromLTRB(14, 12, 8, 10),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(Icons.auto_awesome_rounded, size: 18, color: scheme.primary),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    t('firstSteps'),
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
                IconButton(
                  onPressed: _hide,
                  icon: const Icon(Icons.close, size: 18),
                  tooltip: t('hideLabel'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
            Text(
              hint,
              style: TextStyle(fontSize: 11.5, color: scheme.onSurface.withValues(alpha: 0.6)),
            ),
            const SizedBox(height: 6),
            for (final raw in steps)
              if (raw is Map)
                Builder(builder: (context) {
                  final step = Map<String, dynamic>.from(raw);
                  final key = (step['key'] ?? '').toString();
                  final isDone = step['done'] == true;
                  return InkWell(
                    onTap: isDone ? null : () => _open(key),
                    borderRadius: BorderRadius.circular(12),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: 7, horizontal: 4),
                      child: Row(
                        children: [
                          Container(
                            width: 28,
                            height: 28,
                            decoration: BoxDecoration(
                              color: scheme.onSurface.withValues(alpha: 0.06),
                              shape: BoxShape.circle,
                            ),
                            child: Icon(
                              isDone ? Icons.check_rounded : _icon(key),
                              size: 16,
                              color: isDone ? WasalColors.mint : scheme.onSurface.withValues(alpha: 0.6),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Text(
                              _label(t, key),
                              style: TextStyle(
                                fontSize: 13.5,
                                fontWeight: isDone ? FontWeight.w400 : FontWeight.w600,
                                color: isDone ? scheme.onSurface.withValues(alpha: 0.45) : null,
                                decoration: isDone ? TextDecoration.lineThrough : null,
                              ),
                            ),
                          ),
                          if (!isDone) Icon(Icons.chevron_left_rounded, size: 18, color: scheme.onSurface.withValues(alpha: 0.35)),
                        ],
                      ),
                    ),
                  );
                }),
          ],
        ),
      ),
    );
  }
}
