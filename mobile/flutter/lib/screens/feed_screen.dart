import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../widgets/post_card.dart';
import 'search_screen.dart';

/// Scrollable, paginated list of posts. Owns loading, error and refresh state.
class PostListView extends StatefulWidget {
  const PostListView({super.key, required this.load, this.header, this.emptyIcon = Icons.dynamic_feed_rounded});

  final Future<PostPage> Function(int page) load;
  final Widget? header;
  final IconData emptyIcon;

  @override
  State<PostListView> createState() => PostListViewState();
}

class PostListViewState extends State<PostListView> {
  final _scroll = ScrollController();
  final List<Post> _posts = [];
  bool _loading = true;
  bool _loadingMore = false;
  bool _hasMore = false;
  int _page = 1;
  String? _error;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_onScroll);
    _reload();
  }

  @override
  void dispose() {
    _scroll.removeListener(_onScroll);
    _scroll.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (!_scroll.hasClients || _loadingMore || !_hasMore) return;
    if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 320) _loadMore();
  }

  Future<void> _reload() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final page = await widget.load(1);
      if (!mounted) return;
      setState(() {
        _posts
          ..clear()
          ..addAll(page.posts);
        _page = page.page;
        _hasMore = page.hasMore;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = '$e';
      });
    }
  }

  Future<void> _loadMore() async {
    setState(() => _loadingMore = true);
    try {
      final page = await widget.load(_page + 1);
      if (!mounted) return;
      setState(() {
        _posts.addAll(page.posts.where((p) => !_posts.any((e) => e.id == p.id)));
        _page = page.page;
        _hasMore = page.hasMore;
        _loadingMore = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loadingMore = false);
    }
  }

  Future<void> reload() => _reload();

  void prepend(Post post) {
    setState(() => _posts.insert(0, post));
    if (_scroll.hasClients) _scroll.jumpTo(0);
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);

    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) return ErrorState(message: _error!, onRetry: _reload);

    return RefreshIndicator(
      onRefresh: _reload,
      child: ListView.builder(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.only(bottom: 24),
        itemCount: _posts.length + (widget.header != null ? 1 : 0) + (_loadingMore ? 1 : 0) + (_posts.isEmpty ? 1 : 0),
        itemBuilder: (context, index) {
          var i = index;
          if (widget.header != null) {
            if (i == 0) return widget.header!;
            i -= 1;
          }
          if (_posts.isEmpty) {
            return SizedBox(
              height: MediaQuery.of(context).size.height * 0.6,
              child: EmptyState(icon: widget.emptyIcon, text: t('noPosts')),
            );
          }
          if (i >= _posts.length) {
            return const Padding(
              padding: EdgeInsets.all(16),
              child: Center(child: CircularProgressIndicator()),
            );
          }
          final post = _posts[i];
          return PostCard(
            post: post,
            onDeleted: () => setState(() => _posts.removeWhere((p) => p.id == post.id)),
          );
        },
      ),
    );
  }
}

class FeedScreen extends StatefulWidget {
  const FeedScreen({super.key});

  @override
  State<FeedScreen> createState() => _FeedScreenState();
}

class _FeedScreenState extends State<FeedScreen> {
  final _listKey = GlobalKey<PostListViewState>();
  String _sort = 'top';

  Future<void> _compose() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final controller = TextEditingController();
    String? imagePath;
    final created = await showModalBottomSheet<Post>(
      context: context,
      isScrollControlled: true,
      builder: (sheetContext) {
        bool busy = false;
        String? error;
        return StatefulBuilder(
          builder: (sheetContext, setSheetState) {
            Future<void> publish() async {
              final body = controller.text.trim();
              if (body.isEmpty && imagePath == null) return;
              setSheetState(() {
                busy = true;
                error = null;
              });
              try {
                final post = imagePath == null
                    ? await state.api.createPost(body)
                    : await state.api.createPostWithImage(body, imagePath!);
                if (!sheetContext.mounted) return;
                Navigator.of(sheetContext).pop(post);
              } catch (e) {
                if (!sheetContext.mounted) return;
                setSheetState(() {
                  busy = false;
                  error = '$e';
                });
              }
            }

            return Padding(
              padding: EdgeInsets.only(
                left: 18,
                right: 18,
                top: 18,
                bottom: MediaQuery.of(sheetContext).viewInsets.bottom + 18,
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(t('newPost'), style: Theme.of(sheetContext).textTheme.titleMedium),
                  const SizedBox(height: 12),
                  TextField(
                    controller: controller,
                    minLines: 3,
                    maxLines: 8,
                    maxLength: 2000,
                    autofocus: true,
                    decoration: InputDecoration(hintText: t('whatsUp')),
                  ),
                  if (imagePath != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Row(
                        children: [
                          ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: Image.file(File(imagePath!), width: 64, height: 64, fit: BoxFit.cover),
                          ),
                          const SizedBox(width: 8),
                          IconButton(
                            onPressed: () => setSheetState(() => imagePath = null),
                            icon: const Icon(Icons.close_rounded),
                          ),
                        ],
                      ),
                    ),
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: TextButton.icon(
                      onPressed: () async {
                        final picked = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1600, imageQuality: 85);
                        if (picked != null) setSheetState(() => imagePath = picked.path);
                      },
                      icon: const Icon(Icons.image_outlined),
                      label: Text(t('addPhoto')),
                    ),
                  ),
                  if (error != null) Text(error!, style: TextStyle(color: Theme.of(sheetContext).colorScheme.error)),
                  const SizedBox(height: 8),
                  FilledButton.icon(
                    onPressed: busy ? null : publish,
                    icon: busy
                        ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : const Icon(Icons.send_rounded),
                    label: Text(t('publish')),
                  ),
                ],
              ),
            );
          },
        );
      },
    );
    controller.dispose();
    if (created != null) _listKey.currentState?.prepend(created);
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        leadingWidth: 52,
        leading: const Padding(
          padding: EdgeInsetsDirectional.only(start: 12, top: 10, bottom: 10),
          child: AppLogo(size: 30),
        ),
        titleSpacing: 4,
        title: Text(t('app')),
        actions: [
          IconButton(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => const SearchScreen()),
            ),
            icon: const Icon(Icons.search_rounded),
            tooltip: t('search'),
          ),
          Padding(
            padding: const EdgeInsetsDirectional.only(end: 8),
            child: SegmentedButton<String>(
              showSelectedIcon: false,
              style: const ButtonStyle(visualDensity: VisualDensity.compact),
              segments: [
                ButtonSegment(value: 'top', icon: const Icon(Icons.local_fire_department_rounded, size: 18)),
                ButtonSegment(value: 'latest', icon: const Icon(Icons.schedule_rounded, size: 18)),
              ],
              selected: {_sort},
              onSelectionChanged: (v) {
                setState(() => _sort = v.first);
                WidgetsBinding.instance.addPostFrameCallback((_) => _listKey.currentState?.reload());
              },
            ),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _compose,
        icon: const Icon(Icons.edit_rounded),
        label: Text(t('newPost')),
      ),
      body: PostListView(
        key: _listKey,
        load: (page) => state.api.feed(sort: _sort, page: page),
      ),
    );
  }
}

class ExploreScreen extends StatefulWidget {
  const ExploreScreen({super.key});

  @override
  State<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends State<ExploreScreen> {
  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(title: Text(t('explore'))),
      body: PostListView(
        load: (page) => state.api.explore(page: page),
        emptyIcon: Icons.travel_explore_rounded,
      ),
    );
  }
}
