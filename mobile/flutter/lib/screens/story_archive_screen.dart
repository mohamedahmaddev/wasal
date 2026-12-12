import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'story_viewer_screen.dart';
import '../api/api_client.dart';

/// The stories I posted, after they left the ring at the top of the feed.
/// They are still mine: I can watch one again, see how many people saw it,
/// or delete it for good.
class StoryArchiveScreen extends StatefulWidget {
  const StoryArchiveScreen({super.key});

  @override
  State<StoryArchiveScreen> createState() => _StoryArchiveScreenState();
}

class _StoryArchiveScreenState extends State<StoryArchiveScreen> {
  List<Story>? _stories;
  String? _error;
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
      final rows = await AppScope.of(context).api.archivedStories();
      if (!mounted) return;
      setState(() {
        _stories = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  /// Open the viewer on the story that was tapped, and keep the rest of the
  /// archive behind it so swiping still walks through them.
  void _open(int index) {
    final me = AppScope.of(context).me;
    final rows = _stories;
    if (me == null || rows == null || rows.isEmpty) return;

    final ordered = <Story>[
      ...rows.sublist(index),
      ...rows.sublist(0, index),
    ];

    Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => StoryViewerScreen(
        groups: [StoryGroup(author: me, stories: ordered, isMe: true)],
      ),
    ));
  }

  Future<void> _delete(Story story) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('deleteStory')),
        content: Text(t('archiveDeleteConfirm')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('delete'))),
        ],
      ),
    );
    if (sure != true) return;

    try {
      await state.api.deleteStory(story.id);
      if (!mounted) return;
      setState(() => _stories = (_stories ?? const <Story>[]).where((s) => s.id != story.id).toList());
      messenger.showSnackBar(SnackBar(content: Text(t('deleted'))));
    } catch (_) {
      if (mounted) messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;
    final rows = _stories;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: t('storyArchive'))),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : rows == null
                    ? const Center(child: CircularProgressIndicator())
                    : rows.isEmpty
                        ? EmptyState(icon: Icons.inventory_2_outlined, text: t('noArchivedStories'))
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: GridView.builder(
                              padding: const EdgeInsets.all(8),
                              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                                crossAxisCount: 3,
                                crossAxisSpacing: 6,
                                mainAxisSpacing: 6,
                                childAspectRatio: 0.68,
                              ),
                              itemCount: rows.length,
                              itemBuilder: (context, i) {
                                final story = rows[i];
                                return _Tile(
                                  story: story,
                                  viewsLabel: '${story.views ?? 0} ${t('storyViews')}',
                                  onTap: () => _open(i),
                                  onLongPress: () => _delete(story),
                                  scheme: scheme,
                                );
                              },
                            ),
                          ),
          ),
        ],
      ),
    );
  }
}

class _Tile extends StatelessWidget {
  const _Tile({
    required this.story,
    required this.viewsLabel,
    required this.onTap,
    required this.onLongPress,
    required this.scheme,
  });

  final Story story;
  final String viewsLabel;
  final VoidCallback onTap;
  final VoidCallback onLongPress;
  final ColorScheme scheme;

  @override
  Widget build(BuildContext context) {
    final body = story.body.trim();
    final image = story.image;

    return InkWell(
      onTap: onTap,
      onLongPress: onLongPress,
      borderRadius: BorderRadius.circular(12),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(12),
        child: Stack(
          fit: StackFit.expand,
          children: [
            if (image != null && image.isNotEmpty)
              Image.network(image, headers: ApiClient.imageHeaders, fit: BoxFit.cover)
            else
              DecoratedBox(
                decoration: const BoxDecoration(gradient: WasalGradients.brand),
                child: Padding(
                  padding: const EdgeInsets.all(8),
                  child: Align(
                    alignment: Alignment.center,
                    child: Text(
                      body,
                      maxLines: 4,
                      overflow: TextOverflow.ellipsis,
                      textAlign: TextAlign.center,
                      style: const TextStyle(color: Colors.white, fontSize: 12),
                    ),
                  ),
                ),
              ),
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
                color: Colors.black.withValues(alpha: 0.45),
                child: Row(
                  children: [
                    const Icon(Icons.visibility_rounded, size: 12, color: Colors.white),
                    const SizedBox(width: 4),
                    Expanded(
                      child: Text(
                        viewsLabel,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(color: Colors.white, fontSize: 10),
                      ),
                    ),
                    if (story.isVideo) const Icon(Icons.videocam_rounded, size: 12, color: Colors.white),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
