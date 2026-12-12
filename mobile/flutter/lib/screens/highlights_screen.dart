import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'story_viewer_screen.dart';
import '../api/api_client.dart';

/// The row of pins on a profile. Each one opens its stories; the owner also
/// gets a "new" button that goes to the archive to build another.
class HighlightsRow extends StatelessWidget {
  const HighlightsRow({
    super.key,
    required this.highlights,
    required this.isMe,
    required this.onOpen,
    required this.onAdd,
    this.onChanged,
  });

  final List<Highlight> highlights;
  final bool isMe;
  final void Function(Highlight) onOpen;
  final VoidCallback onAdd;

  /// Called after a pin is deleted, so the profile can reload its row.
  final VoidCallback? onChanged;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    if (highlights.isEmpty && !isMe) return const SizedBox.shrink();

    return SizedBox(
      height: 96,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 4),
        children: [
          if (isMe) _Pin(label: t('newHighlight'), onTap: onAdd, child: const Icon(Icons.add_rounded, size: 26)),
          for (final highlight in highlights)
            _Pin(
              label: highlight.title,
              onTap: () => onOpen(highlight),
              onLongPress: isMe ? () => _ownerMenu(context, highlight, onChanged) : null,
              child: highlight.cover == null || highlight.cover!.isEmpty
                  ? const DecoratedBox(
                      decoration: BoxDecoration(gradient: WasalGradients.brand),
                      child: SizedBox.expand(),
                    )
                  : Image.network(highlight.cover!, headers: ApiClient.imageHeaders, fit: BoxFit.cover),
            ),
        ],
      ),
    );
  }
}

/// Long-press on my own pin: change the cover, or delete the highlight. The app
/// could create highlights but never take one down again.
Future<void> _ownerMenu(BuildContext context, Highlight highlight, VoidCallback? onChanged) async {
  final app = AppScope.of(context);
  final t = T(app.lang);
  final messenger = ScaffoldMessenger.of(context);

  final action = await showModalBottomSheet<String>(
    context: context,
    builder: (sheet) => SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          ListTile(
            leading: const Icon(Icons.image_outlined),
            title: Text(t('changeCover')),
            onTap: () => Navigator.of(sheet).pop('cover'),
          ),
          ListTile(
            leading: Icon(Icons.delete_outline_rounded, color: Theme.of(sheet).colorScheme.error),
            title: Text(t('delete'), style: TextStyle(color: Theme.of(sheet).colorScheme.error)),
            onTap: () => Navigator.of(sheet).pop('delete'),
          ),
        ],
      ),
    ),
  );

  if (action == 'cover' && context.mounted) {
    await _pickCover(context, highlight);
    return;
  }

  if (action != 'delete' || !context.mounted) return;

  final sure = await showDialog<bool>(
    context: context,
    builder: (dialog) => AlertDialog(
      title: Text(t('deleteHighlight')),
      content: Text(highlight.title),
      actions: [
        TextButton(onPressed: () => Navigator.of(dialog).pop(false), child: Text(t('cancel'))),
        TextButton(
          onPressed: () => Navigator.of(dialog).pop(true),
          child: Text(t('delete'), style: TextStyle(color: Theme.of(dialog).colorScheme.error)),
        ),
      ],
    ),
  );

  if (sure != true) return;

  try {
    await app.api.deleteHighlight(highlight.id);
    onChanged?.call();
    messenger.showSnackBar(SnackBar(content: Text(t('highlightDeleted'))));
  } catch (e) {
    messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
  }
}

/// Long-press on my own pin: choose which of its stories is the cover.
Future<void> _pickCover(BuildContext context, Highlight highlight) async {
  final app = AppScope.of(context);
  final t = T(app.lang);
  final messenger = ScaffoldMessenger.of(context);
  StoryGroup group;
  try {
    group = await app.api.highlight(highlight.id);
  } catch (e) {
    messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    return;
  }
  if (!context.mounted) return;
  final picked = await showModalBottomSheet<int>(
    context: context,
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(t('pickCover'), style: Theme.of(ctx).textTheme.titleMedium),
            const SizedBox(height: 12),
            SizedBox(
              height: 110,
              child: ListView(
                scrollDirection: Axis.horizontal,
                children: [
                  for (final story in group.stories)
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: InkWell(
                        onTap: () => Navigator.of(ctx).pop(story.id),
                        child: AspectRatio(
                          aspectRatio: 9 / 14,
                          child: ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: story.image == null || story.image!.isEmpty
                                ? const DecoratedBox(decoration: BoxDecoration(gradient: WasalGradients.brand))
                                : Image.network(story.image!, headers: ApiClient.imageHeaders, fit: BoxFit.cover),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
  if (picked == null) return;
  try {
    await app.api.setHighlightCover(highlight.id, picked);
    messenger.showSnackBar(SnackBar(content: Text(t('coverChanged'))));
  } catch (e) {
    messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
  }
}

class _Pin extends StatelessWidget {
  const _Pin({required this.label, required this.onTap, required this.child, this.onLongPress});

  final String label;
  final VoidCallback onTap;
  final VoidCallback? onLongPress;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 6),
      child: InkWell(
        onTap: onTap,
        onLongPress: onLongPress,
        borderRadius: BorderRadius.circular(40),
        child: SizedBox(
          width: 74,
          child: Column(
            children: [
              Container(
                width: 62,
                height: 62,
                padding: const EdgeInsets.all(2),
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  border: Border.all(color: scheme.primary.withValues(alpha: 0.55), width: 2),
                ),
                child: ClipOval(child: SizedBox.expand(child: child)),
              ),
              const SizedBox(height: 6),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Opens one pin: the same full-screen player the story bar uses, fed with the
/// highlight's own stories.
class HighlightViewerScreen extends StatefulWidget {
  const HighlightViewerScreen({super.key, required this.id, this.title = ''});

  final int id;
  final String title;

  @override
  State<HighlightViewerScreen> createState() => _HighlightViewerScreenState();
}

class _HighlightViewerScreenState extends State<HighlightViewerScreen> {
  StoryGroup? _group;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final group = await AppScope.of(context).api.highlight(widget.id);
      if (!mounted) return;
      setState(() => _group = group);
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    if (_error != null) {
      return Scaffold(
        backgroundColor: Colors.transparent,
        appBar: AppBar(title: Text(widget.title.isEmpty ? t('highlights') : widget.title)),
        body: ErrorState(message: _error!, onRetry: _load),
      );
    }
    final group = _group;
    if (group == null) {
      return const Scaffold(backgroundColor: Colors.transparent, body: Center(child: CircularProgressIndicator()));
    }
    return StoryViewerScreen(groups: [group]);
  }
}

/// Build a pin: my expired stories, tick a few, give it a name.
class HighlightsArchiveScreen extends StatefulWidget {
  const HighlightsArchiveScreen({super.key});

  @override
  State<HighlightsArchiveScreen> createState() => _HighlightsArchiveScreenState();
}

class _HighlightsArchiveScreenState extends State<HighlightsArchiveScreen> {
  List<Story>? _stories;
  String? _error;
  final Set<int> _picked = {};
  final _titleCtrl = TextEditingController();
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _titleCtrl.dispose();
    super.dispose();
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

  Future<void> _create() async {
    final t = T(AppScope.of(context).lang);
    final title = _titleCtrl.text.trim();
    if (title.isEmpty || _picked.isEmpty || _saving) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('pickStories'))));
      return;
    }
    setState(() => _saving = true);
    try {
      await AppScope.of(context).api.createHighlight(title, _picked.toList());
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } catch (e) {
      if (!mounted) return;
      setState(() => _saving = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final stories = _stories;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('newHighlight')),
        actions: [
          TextButton(
            onPressed: _saving ? null : _create,
            child: _saving
                ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                : Text(t('save')),
          ),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : stories == null
              ? const Center(child: CircularProgressIndicator())
              : stories.isEmpty
                  ? EmptyState(icon: Icons.archive_outlined, text: t('archiveEmpty'))
                  : ListView(
                      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                      children: [
                        GlassCard(
                          child: TextField(
                            controller: _titleCtrl,
                            maxLength: 40,
                            textInputAction: TextInputAction.done,
                            decoration: InputDecoration(
                              labelText: t('highlightName'),
                              counterText: '',
                              border: InputBorder.none,
                            ),
                          ),
                        ),
                        const SizedBox(height: 12),
                        Text(t('pickStories'), style: Theme.of(context).textTheme.bodySmall),
                        const SizedBox(height: 8),
                        GridView.count(
                          crossAxisCount: 3,
                          shrinkWrap: true,
                          physics: const NeverScrollableScrollPhysics(),
                          mainAxisSpacing: 8,
                          crossAxisSpacing: 8,
                          childAspectRatio: 0.66,
                          children: [
                            for (final story in stories)
                              GestureDetector(
                                onTap: () => setState(() {
                                  if (!_picked.remove(story.id)) _picked.add(story.id);
                                }),
                                child: Stack(
                                  fit: StackFit.expand,
                                  children: [
                                    ClipRRect(
                                      borderRadius: BorderRadius.circular(16),
                                      child: (story.image ?? '').isEmpty
                                          ? const DecoratedBox(
                                              decoration: BoxDecoration(gradient: WasalGradients.brand),
                                            )
                                          : Image.network(story.image!, headers: ApiClient.imageHeaders, fit: BoxFit.cover),
                                    ),
                                    if (_picked.contains(story.id))
                                      DecoratedBox(
                                        decoration: BoxDecoration(
                                          borderRadius: BorderRadius.circular(16),
                                          border: Border.all(color: Theme.of(context).colorScheme.primary, width: 3),
                                          color: Colors.black.withValues(alpha: 0.25),
                                        ),
                                        child: const Align(
                                          alignment: AlignmentDirectional.topEnd,
                                          child: Padding(
                                            padding: EdgeInsets.all(6),
                                            child: Icon(Icons.check_circle_rounded, color: Colors.white, size: 22),
                                          ),
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                          ],
                        ),
                      ],
                    ),
    );
  }
}
