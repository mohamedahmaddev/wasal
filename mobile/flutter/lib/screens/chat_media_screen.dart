import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'image_viewer_screen.dart';
import '../api/api_client.dart';

/// Every photo and video one conversation carries, newest first. A picture
/// someone sent weeks ago should not have to be found by scrolling the thread.
class ChatMediaScreen extends StatefulWidget {
  const ChatMediaScreen({super.key, required this.partner});

  final Author partner;

  @override
  State<ChatMediaScreen> createState() => _ChatMediaScreenState();
}

class _ChatMediaScreenState extends State<ChatMediaScreen> {
  final _scroll = ScrollController();
  final List<({int id, String kind, String url, String? thumb, String at, bool mine})> _rows = [];
  bool _loading = true;
  bool _more = false;
  String? _error;
  bool _started = false;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_more && !_loading && _scroll.position.extentAfter < 400) _load();
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    final before = _rows.isEmpty ? 0 : _rows.last.id;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final page = await api.chatMedia(widget.partner.username, before: before);
      if (!mounted) return;
      setState(() {
        _rows.addAll(page.rows);
        _more = page.more;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = errorText(e);
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(title: Text(t('chatMedia'))),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _loading && _rows.isEmpty
              ? const Center(child: CircularProgressIndicator())
              : _rows.isEmpty
                  ? EmptyState(icon: Icons.photo_library_outlined, text: t('chatMediaEmpty'))
                  : Column(
                      children: [
                        Padding(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
                          child: Row(
                            children: [
                              Avatar(author: widget.partner, size: 30),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Text(
                                  widget.partner.name,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: Theme.of(context).textTheme.titleSmall,
                                ),
                              ),
                              Text(
                                '${_rows.length}',
                                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                      color: scheme.onSurface.withValues(alpha: 0.55),
                                    ),
                              ),
                            ],
                          ),
                        ),
                        Expanded(
                          child: GridView.builder(
                            controller: _scroll,
                            padding: const EdgeInsets.fromLTRB(14, 0, 14, 24),
                            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                              crossAxisCount: 3,
                              mainAxisSpacing: 8,
                              crossAxisSpacing: 8,
                            ),
                            itemCount: _rows.length,
                            itemBuilder: (context, i) => _tile(context, t, _rows[i]),
                          ),
                        ),
                        if (_loading) const LinearProgressIndicator(minHeight: 2),
                      ],
                    ),
    );
  }

  Widget _tile(
    BuildContext context,
    T t,
    ({int id, String kind, String url, String? thumb, String at, bool mine}) row,
  ) {
    final isVideo = row.kind == 'video';
    final images = _rows.where((r) => r.kind == 'image').map((r) => r.url).toList();

    return GlassCard(
      radius: 14,
      padding: EdgeInsets.zero,
      onTap: () {
        if (isVideo) {
          final uri = Uri.tryParse(row.url);
          if (uri != null) launchUrl(uri, mode: LaunchMode.externalApplication);
          return;
        }
        Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => ImageViewerScreen(
              url: row.url,
              lang: AppScope.of(context).lang,
              urls: images,
              captions: List<String?>.filled(images.length, null),
            ),
          ),
        );
      },
      child: Stack(
        fit: StackFit.expand,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(14),
            child: row.thumb != null
                ? Image.network(row.thumb!, headers: ApiClient.imageHeaders, fit: BoxFit.cover, errorBuilder: (_, __, ___) => _placeholder(isVideo))
                : _placeholder(isVideo),
          ),
          if (isVideo)
            Align(
              alignment: AlignmentDirectional.bottomStart,
              child: Container(
                margin: const EdgeInsets.all(6),
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                decoration: BoxDecoration(
                  color: Colors.black.withValues(alpha: 0.55),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.play_arrow_rounded, size: 13, color: Colors.white),
                    Text(
                      t('video'),
                      style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.w700),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }

  /// What a tile shows while the picture loads, or when it cannot: a movie
  /// reel for a video, a photo mark for a picture.
  Widget _placeholder(bool isVideo) => ColoredBox(
        color: WasalColors.darkSurface,
        child: Center(
          child: Icon(isVideo ? Icons.movie_outlined : Icons.photo_outlined, size: 26, color: Colors.white54),
        ),
      );
}
