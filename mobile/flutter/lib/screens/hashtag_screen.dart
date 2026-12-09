import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';

/// One hashtag's feed, the same list the website shows at /hashtags/{name},
/// with a way to follow the topic so its posts reach the latest feed.
class HashtagScreen extends StatefulWidget {
  const HashtagScreen({super.key, required this.name});

  final String name;

  @override
  State<HashtagScreen> createState() => _HashtagScreenState();
}

class _HashtagScreenState extends State<HashtagScreen> {
  bool? _following;
  int _followers = 0;
  bool _busy = false;
  bool _started = false;

  /// Newest first, or the ones people liked most.
  String _sort = 'latest';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _loadTag();
  }

  Future<void> _loadTag() async {
    try {
      final tag = await AppScope.of(context).api.hashtagTag(widget.name);
      if (!mounted) return;
      setState(() {
        _following = tag.following;
        _followers = tag.followers;
      });
    } catch (_) {
      // The posts still load without the tag row; the button just stays hidden.
    }
  }

  Future<void> _toggle() async {
    if (_busy) return;
    final state = AppScope.of(context);
    setState(() => _busy = true);
    try {
      final res = await state.api.followHashtag(widget.name);
      if (!mounted) return;
      setState(() {
        _following = res.following;
        _followers = res.followers;
      });
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(T(state.lang)('actionFailed'))),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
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
              title: '#${widget.name}',
              actions: [
                if (_following != null)
                  TextButton.icon(
                    onPressed: _busy ? null : _toggle,
                    icon: Icon(
                      _following! ? Icons.check_rounded : Icons.add_rounded,
                      size: 18,
                    ),
                    label: Text(
                      _following!
                          ? '${t('following')} · $_followers'
                          : '${t('follow')} · $_followers',
                    ),
                    style: TextButton.styleFrom(
                      foregroundColor: _following! ? scheme.primary : null,
                    ),
                  ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 8, 14, 4),
            child: Row(
              children: [
                _SortTab(
                  key: const ValueKey('hashtag-sort-latest'),
                  label: t('latestPosts'),
                  active: _sort == 'latest',
                  onTap: () => setState(() => _sort = 'latest'),
                ),
                const SizedBox(width: 8),
                _SortTab(
                  key: const ValueKey('hashtag-sort-top'),
                  label: t('topPosts'),
                  active: _sort == 'top',
                  onTap: () => setState(() => _sort = 'top'),
                ),
              ],
            ),
          ),
          Expanded(
            child: PostListView(
              key: ValueKey('hashtag-$_sort'),
              load: (page) => state.api.hashtagPosts(widget.name, page: page, sort: _sort),
              emptyIcon: Icons.tag_rounded,
            ),
          ),
        ],
      ),
    );
  }
}

/// One of the two sort pills on a hashtag: newest, or most liked.
class _SortTab extends StatelessWidget {
  const _SortTab({super.key, required this.label, required this.active, required this.onTap});

  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(13),
        onTap: active ? null : onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(13),
            gradient: active ? WasalGradients.brand : null,
            color: active ? null : scheme.onSurface.withValues(alpha: 0.06),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w700,
              color: active ? Colors.white : scheme.onSurface.withValues(alpha: 0.72),
            ),
          ),
        ),
      ),
    );
  }
}
