import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';

/// One page: its cover, who runs it, a follow button, and its posts.
class PageScreen extends StatefulWidget {
  const PageScreen({super.key, required this.slug, this.name = ''});

  final String slug;
  final String name;

  @override
  State<PageScreen> createState() => _PageScreenState();
}

class _PageScreenState extends State<PageScreen> {
  Map<String, dynamic>? _page;
  String? _error;
  bool _busy = false;
  bool _started = false;
  final _listKey = GlobalKey<PostListViewState>();
  final _composer = TextEditingController();
  bool _posting = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final page = await api.pageInfo(widget.slug);
      if (!mounted) return;
      setState(() {
        _page = page;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = '$e');
    }
  }

  @override
  void dispose() {
    _composer.dispose();
    super.dispose();
  }

  /// The page's owner writes a post from the phone; it shows up at the top.
  Future<void> _post() async {
    final body = _composer.text.trim();
    if (body.isEmpty) return;
    final api = AppScope.of(context).api;
    setState(() => _posting = true);
    try {
      await api.postToPage(widget.slug, body);
      if (!mounted) return;
      _composer.clear();
      _listKey.currentState?.reload();
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('تم النشر ✅')));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => _posting = false);
    }
  }

  Future<void> _toggleFollow() async {
    final api = AppScope.of(context).api;
    setState(() => _busy = true);
    try {
      final following = await api.togglePageFollow(widget.slug);
      if (!mounted) return;
      setState(() {
        _page = {
          ...?_page,
          'following': following,
          'followers_count': ((_page?['followers_count'] as num?)?.toInt() ?? 0) + (following ? 1 : -1),
        };
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final name = (_page?['name'] as String?) ?? widget.name;
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(title: Text(name.isEmpty ? t('pages') : name)),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _page == null
              ? const Center(child: CircularProgressIndicator())
              : PostListView(
                  key: _listKey,
                  header: _header(t),
                  emptyIcon: Icons.storefront_rounded,
                  load: (page) => AppScope.of(context).api.pagePosts(widget.slug, page: page),
                ),
    );
  }

  Widget _header(T t) {
    final page = _page ?? const <String, dynamic>{};
    final cover = page['cover'] as String?;
    final about = (page['about'] as String?) ?? '';
    final category = (page['category'] as String?) ?? '';
    final followers = (page['followers_count'] as num?)?.toInt() ?? 0;
    final following = page['following'] == true;
    final mine = page['mine'] == true;
    final muted = Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.62);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(20),
          child: SizedBox(
            height: 140,
            width: double.infinity,
            child: cover == null
                ? Container(color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.12))
                : Image.network(cover, fit: BoxFit.cover),
          ),
        ),
        const SizedBox(height: 12),
        Text('${page['name'] ?? ''}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
        const SizedBox(height: 4),
        Text('$category · $followers ${t('followers')}', style: TextStyle(fontSize: 12, color: muted)),
        if (about.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text(about),
        ],
        const SizedBox(height: 12),
        if (!mine)
          SizedBox(
            width: double.infinity,
            child: following
                ? OutlinedButton.icon(
                    onPressed: _busy ? null : _toggleFollow,
                    icon: const Icon(Icons.check_rounded),
                    label: Text(t('following')),
                  )
                : FilledButton.icon(
                    onPressed: _busy ? null : _toggleFollow,
                    icon: const Icon(Icons.add_rounded),
                    label: Text(t('follow')),
                  ),
          ),
        if (mine) ...[
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _composer,
                  minLines: 1,
                  maxLines: 4,
                  decoration: InputDecoration(
                    hintText: 'اكتب بوست للصفحة...',
                    border: const OutlineInputBorder(),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(
                onPressed: _posting ? null : _post,
                icon: const Icon(Icons.send_rounded),
              ),
            ],
          ),
        ],
        const SizedBox(height: 16),
        Divider(color: Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.12)),
        const SizedBox(height: 6),
      ],
    );
  }
}
