import 'package:flutter/material.dart';

import '../app_state.dart';
import '../screens/hashtag_screen.dart';
import '../screens/hashtags_screen.dart';
import '../strings.dart';

/// The tags people are using most, as a strip above the explore feed.
/// It hides itself when there is nothing to show, so an empty list costs no space.
class TrendingTags extends StatefulWidget {
  const TrendingTags({super.key});

  @override
  State<TrendingTags> createState() => _TrendingTagsState();
}

class _TrendingTagsState extends State<TrendingTags> {
  List<({String name, int count})> _tags = const [];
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
      final rows = await AppScope.of(context).api.trendingHashtags();
      if (!mounted) return;
      setState(() => _tags = rows);
    } catch (_) {
      // A trending strip is decoration: if it cannot load, the feed still shows.
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_tags.isEmpty) return const SizedBox.shrink();
    final t = T(AppScope.of(context).lang);
    final muted = Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.6);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 8, 6),
          child: Row(
            children: [
              Expanded(
                child: Text(t('hashtags'), style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: muted)),
              ),
              TextButton(
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => const HashtagsScreen()),
                ),
                style: TextButton.styleFrom(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  minimumSize: Size.zero,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                child: Text(t('allHashtags'), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
              ),
            ],
          ),
        ),
        SizedBox(
          height: 40,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            itemCount: _tags.length,
            separatorBuilder: (_, __) => const SizedBox(width: 8),
            itemBuilder: (context, i) {
              final tag = _tags[i];
              return ActionChip(
                label: Text('#${tag.name} · ${tag.count}'),
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => HashtagScreen(name: tag.name)),
                ),
              );
            },
          ),
        ),
      ],
    );
  }
}
