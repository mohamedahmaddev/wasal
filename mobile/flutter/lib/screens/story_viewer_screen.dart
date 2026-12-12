import 'package:flutter/material.dart';
import 'package:video_player/video_player.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import '../widgets/story_bar.dart';
import '../api/api_client.dart';

/// Full-screen story player: tap right to move on, left to go back, swipe the
/// whole page for the next person. Photos hold for five seconds, videos play
/// to the end, and the owner can delete what they are watching.
class StoryViewerScreen extends StatefulWidget {
  const StoryViewerScreen({super.key, required this.groups, this.startGroup = 0});

  final List<StoryGroup> groups;
  final int startGroup;

  @override
  State<StoryViewerScreen> createState() => _StoryViewerScreenState();
}

class _StoryViewerScreenState extends State<StoryViewerScreen> with SingleTickerProviderStateMixin {
  late final List<StoryGroup> _groups = List.of(widget.groups);
  late final AnimationController _timer = AnimationController(vsync: this, duration: const Duration(seconds: 5));
  VideoPlayerController? _video;
  late int _gi = widget.startGroup.clamp(0, widget.groups.isEmpty ? 0 : widget.groups.length - 1);
  int _si = 0;
  bool _deleting = false;
  bool _sendingReply = false;
  /// What I put on each story I am looking at, so the row shows it as chosen.
  final Map<int, String?> _reactions = {};
  final _replyCtrl = TextEditingController();
  final _replyFocus = FocusNode();
  DateTime? _pressAt;
  Offset? _pressPos;

  StoryGroup get _group => _groups[_gi];
  Story get _story => _group.stories[_si];

  @override
  void initState() {
    super.initState();
    _timer.addStatusListener((status) {
      if (status == AnimationStatus.completed) _next();
    });
    WidgetsBinding.instance.addPostFrameCallback((_) => _start());
  }

  @override
  void dispose() {
    _timer.dispose();
    _replyCtrl.dispose();
    _replyFocus.dispose();
    _disposeVideo();
    super.dispose();
  }

  void _disposeVideo() {
    final old = _video;
    _video = null;
    if (old != null) {
      old.removeListener(_onVideoTick);
      old.dispose();
    }
  }

  /// Finger down pauses the story; a short tap is what moves between stories.
  void _holdStart(TapDownDetails details) {
    _pressAt = DateTime.now();
    _pressPos = details.localPosition;
    _timer.stop();
    _video?.pause();
  }

  void _holdEnd(TapUpDetails details) {
    final started = _pressAt;
    final from = _pressPos;
    _pressAt = null;
    _pressPos = null;
    final heldMs = started == null ? 0 : DateTime.now().difference(started).inMilliseconds;
    final moved = from == null ? 0.0 : (details.localPosition - from).distance;

    // A hold (or a drag) just resumes where it stopped.
    if (heldMs > 250 || moved > 24) {
      _resume();
      return;
    }

    final width = MediaQuery.of(context).size.width;
    if (details.localPosition.dx < width * 0.32) {
      _previous();
    } else {
      _next();
    }
  }

  void _resume() {
    if (!mounted) return;
    final video = _video;
    if (video != null && video.value.isInitialized) {
      video.play();
      return;
    }
    _timer.forward();
  }

  void _start() {
    if (!mounted || _groups.isEmpty) return;
    _disposeVideo();
    _timer.reset();
    final group = _group;
    final story = _story;

    // Watching the ring means the whole person's set is seen.
    SeenStories.mark(group.stories.map((s) => s.id));

    // The server keeps the real count, so the owner can see who watched.
    // A failed call must never stop the story from playing.
    _recordView(story);

    if (story.isVideo) {
      _loadVideo(story);
    } else {
      _timer.forward();
    }
    setState(() {});
  }

  Future<void> _loadVideo(Story story) async {
    final url = story.video;
    if (url == null || url.isEmpty) return;

    final controller = VideoPlayerController.networkUrl(Uri.parse(url));
    _video = controller;

    try {
      await controller.initialize();
      if (!mounted || _video != controller) return;
      await controller.setLooping(false);
      controller.addListener(_onVideoTick);
      await controller.play();
      setState(() {});
    } catch (_) {
      // A broken clip should not trap the viewer: move on after the still time.
      if (!mounted) return;
      _timer.forward();
    }
  }

  void _onVideoTick() {
    final controller = _video;
    if (controller == null || !controller.value.isInitialized) return;
    final position = controller.value.position;
    final duration = controller.value.duration;
    if (duration > Duration.zero && position >= duration - const Duration(milliseconds: 120)) {
      _next();
      return;
    }
    if (mounted) setState(() {});
  }

  void _next() {
    if (!mounted) return;
    if (_si + 1 < _group.stories.length) {
      setState(() => _si++);
      _start();
      return;
    }
    if (_gi + 1 < _groups.length) {
      setState(() {
        _gi++;
        _si = 0;
      });
      _start();
      return;
    }
    Navigator.of(context).maybePop();
  }

  void _previous() {
    if (!mounted) return;
    if (_si > 0) {
      setState(() => _si--);
      _start();
      return;
    }
    if (_gi > 0) {
      setState(() {
        _gi--;
        _si = _groups[_gi].stories.length - 1;
      });
      _start();
      return;
    }
    _start();
  }

  Future<void> _recordView(Story story) async {
    final api = AppScope.of(context).api;
    try {
      final count = await api.recordStoryView(story.id);
      if (!mounted) return;
      if (_group.isMe) setState(() => story.views = count);
    } catch (_) {
      // Offline or rate limited: the story still plays.
    }
  }

  Future<void> _sendReply() async {
    final text = _replyCtrl.text.trim();
    if (text.isEmpty || _sendingReply) return;

    final state = AppScope.of(context);
    final t = T(state.lang);
    setState(() => _sendingReply = true);
    try {
      await state.api.replyToStory(_story.id, text);
      if (!mounted) return;
      _replyCtrl.clear();
      _replyFocus.unfocus();
      setState(() => _sendingReply = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('storyReplySent'))));
    } catch (e) {
      if (!mounted) return;
      setState(() => _sendingReply = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _showViewers() async {
    final api = AppScope.of(context).api;
    final t = T(AppScope.of(context).lang);

    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: const Color(0xFF15161A),
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (sheetContext) => FutureBuilder<List<StoryViewer>>(
        future: api.storyViewers(_story.id),
        builder: (context, snap) {
          final viewers = snap.data;
          return SafeArea(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    '${t('storyViewersTitle')} · ${viewers?.length ?? _story.views ?? 0}',
                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15),
                  ),
                  const SizedBox(height: 8),
                  if (snap.connectionState != ConnectionState.done)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 18),
                      child: Center(child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white70)),
                    )
                  else if (viewers == null || viewers.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 18),
                      child: Text(t('storyNoViewers'), style: const TextStyle(color: Colors.white70)),
                    )
                  else
                    Flexible(
                      child: ListView.separated(
                        shrinkWrap: true,
                        itemCount: viewers.length,
                        separatorBuilder: (_, __) => const SizedBox(height: 10),
                        itemBuilder: (context, i) {
                          final viewer = viewers[i];
                          return Row(
                            children: [
                              Avatar(author: viewer.author, size: 38),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(viewer.author.name,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700)),
                                    if (viewer.viewedAt != null)
                                      Text(timeAgo(t, viewer.viewedAt),
                                          style: const TextStyle(color: Colors.white54, fontSize: 11.5)),
                                  ],
                                ),
                              ),
                              if (viewer.reaction != null)
                                Text(viewer.reaction!, style: const TextStyle(fontSize: 18)),
                            ],
                          );
                        },
                      ),
                    ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Future<void> _delete() async {
    final t = T(AppScope.of(context).lang);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(t('deleteStory')),
        actions: [
          TextButton(onPressed: () => Navigator.of(dialogContext).pop(false), child: Text(t('no'))),
          FilledButton(onPressed: () => Navigator.of(dialogContext).pop(true), child: Text(t('yes'))),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    final state = AppScope.of(context);
    setState(() => _deleting = true);
    try {
      await state.api.deleteStory(_story.id);
      final group = _groups[_gi];
      group.stories.removeAt(_si);
      if (group.stories.isEmpty) {
        _groups.removeAt(_gi);
      } else if (_si >= group.stories.length) {
        _si = group.stories.length - 1;
      }
      if (!mounted) return;
      setState(() => _deleting = false);
      if (_groups.isEmpty) {
        Navigator.of(context).maybePop();
      } else {
        if (_gi >= _groups.length) _gi = _groups.length - 1;
        _start();
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('storyDeleted'))));
      }
    } catch (e) {
      if (!mounted) return;
      setState(() => _deleting = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  double get _progress {
    if (_story.isVideo) {
      final controller = _video;
      if (controller != null && controller.value.isInitialized && controller.value.duration > Duration.zero) {
        final ratio = controller.value.position.inMilliseconds / controller.value.duration.inMilliseconds;
        return ratio.clamp(0.0, 1.0);
      }
      return 0;
    }
    return _timer.value;
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);

    if (_groups.isEmpty) {
      return const Scaffold(backgroundColor: Colors.black);
    }

    return Scaffold(
      backgroundColor: Colors.black,
      body: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: _holdStart,
        onTapUp: _holdEnd,
        child: Stack(
          fit: StackFit.expand,
          children: [
            Center(child: _media(t)),
            // Scrims so white text stays readable on any photo.
            const IgnorePointer(
              child: DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    stops: [0, 0.22, 0.72, 1],
                    colors: [Color(0xCC000000), Color(0x22000000), Color(0x22000000), Color(0xCC000000)],
                  ),
                ),
              ),
            ),
            SafeArea(
              child: Column(
                children: [
                  _bars(),
                  _header(t),
                  const Spacer(),
                  // A text-only story already shows its words in the middle.
                  if (_story.body.trim().isNotEmpty && (_story.image != null || _story.isVideo)) _caption(),
                  if (!_group.isMe) _reactionRow(t),
                  if (!_group.isMe) _replyBar(t),
                  const SizedBox(height: 12),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _media(T t) {
    if (_story.isVideo) {
      final controller = _video;
      if (controller != null && controller.value.isInitialized) {
        return AspectRatio(
          aspectRatio: controller.value.aspectRatio == 0 ? 9 / 16 : controller.value.aspectRatio,
          child: VideoPlayer(controller),
        );
      }
      return const Center(child: CircularProgressIndicator(color: Colors.white));
    }

    final image = _story.image;
    if (image == null || image.isEmpty) {
      return Container(
        padding: const EdgeInsets.all(28),
        alignment: Alignment.center,
        child: Text(
          _story.body,
          textAlign: TextAlign.center,
          style: const TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w800, height: 1.4),
        ),
      );
    }

    return Image.network(
      image, headers: ApiClient.imageHeaders,
      fit: BoxFit.contain,
      loadingBuilder: (context, child, progress) =>
          progress == null ? child : const Center(child: CircularProgressIndicator(color: Colors.white)),
      errorBuilder: (_, __, ___) => Center(
        child: Text(t('error'), style: const TextStyle(color: Colors.white70)),
      ),
    );
  }

  Widget _bars() {
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
      child: Row(
        children: [
          for (var i = 0; i < _group.stories.length; i++)
            Expanded(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 2),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(999),
                  child: LinearProgressIndicator(
                    value: i < _si ? 1 : (i == _si ? _progress : 0),
                    minHeight: 3,
                    backgroundColor: Colors.white24,
                    valueColor: const AlwaysStoppedAnimation(Colors.white),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _header(T t) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 4, 8, 4),
      child: Row(
        children: [
          Avatar(author: _group.author, size: 38),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  _group.isMe ? t('myStory') : _group.author.name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 14.5),
                ),
                Text(
                  timeAgo(t, _story.createdAt),
                  style: const TextStyle(color: Colors.white70, fontSize: 11.5),
                ),
              ],
            ),
          ),
          if (_group.isMe)
            TextButton.icon(
              onPressed: _showViewers,
              style: TextButton.styleFrom(foregroundColor: Colors.white, padding: const EdgeInsets.symmetric(horizontal: 8)),
              icon: const Icon(Icons.visibility_rounded, size: 18),
              label: Text(
                '${_story.views ?? 0}',
                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
              ),
            ),
          if (_group.isMe)
            IconButton(
              onPressed: _deleting ? null : _delete,
              tooltip: t('delete'),
              icon: _deleting
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Icon(Icons.delete_outline_rounded, color: Colors.white),
            ),
          IconButton(
            onPressed: () => Navigator.of(context).maybePop(),
            tooltip: t('cancel'),
            icon: const Icon(Icons.close_rounded, color: Colors.white),
          ),
        ],
      ),
    );
  }

  /// One tap says more than typing: the emoji row under someone else's story.
  Future<void> _react(String emoji) async {
    final api = AppScope.of(context).api;
    try {
      final res = await api.reactToStory(_story.id, emoji);
      if (!mounted) return;
      setState(() => _reactions[_story.id] = res.emoji);
    } catch (_) {
      // A missed tap is not worth interrupting the story for.
    }
  }

  Widget _reactionRow(T t) {
    const emojis = ['❤️', '😂', '😮', '😢', '👏'];
    final mine = _reactions[_story.id];

    return GestureDetector(
      onTapDown: (_) {},
      onTapUp: (_) {},
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          for (final emoji in emojis)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 3),
              child: Material(
                color: mine == emoji ? Colors.white24 : Colors.white10,
                shape: const StadiumBorder(),
                child: InkWell(
                  customBorder: const StadiumBorder(),
                  onTap: () => _react(emoji),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                    child: Text(emoji, style: const TextStyle(fontSize: 18)),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  /// The reply box under someone else's story. Its own gestures are absorbed
  /// so typing never counts as a tap on the story.
  Widget _replyBar(T t) {
    return GestureDetector(
      onTapDown: (_) {},
      onTapUp: (_) {},
      child: Container(
        margin: const EdgeInsets.fromLTRB(14, 6, 14, 4),
        padding: const EdgeInsets.fromLTRB(14, 2, 4, 2),
        decoration: BoxDecoration(
          color: Colors.white10,
          borderRadius: BorderRadius.circular(999),
          border: Border.all(color: Colors.white24),
        ),
        child: Row(
          children: [
            Expanded(
              child: TextField(
                controller: _replyCtrl,
                focusNode: _replyFocus,
                textInputAction: TextInputAction.send,
                onSubmitted: (_) => _sendReply(),
                style: const TextStyle(color: Colors.white, fontSize: 14),
                cursorColor: Colors.white,
                decoration: InputDecoration(
                  hintText: t('storyReplyHint'),
                  hintStyle: const TextStyle(color: Colors.white54, fontSize: 14),
                  border: InputBorder.none,
                  isDense: true,
                  contentPadding: const EdgeInsets.symmetric(vertical: 12),
                ),
              ),
            ),
            IconButton(
              onPressed: _sendingReply ? null : _sendReply,
              tooltip: t('send'),
              icon: _sendingReply
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Icon(Icons.send_rounded, color: Colors.white, size: 20),
            ),
          ],
        ),
      ),
    );
  }

  Widget _caption() {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(18, 10, 18, 4),
      child: Text(
        _story.body,
        textAlign: TextAlign.center,
        style: const TextStyle(color: Colors.white, fontSize: 15, height: 1.45, fontWeight: FontWeight.w600),
      ),
    );
  }
}
