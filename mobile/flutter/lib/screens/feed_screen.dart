import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../upload_queue.dart';
import '../widgets/mentions.dart';
import '../widgets/common.dart';
import '../widgets/trending_tags.dart';
import '../widgets/post_card.dart';
import '../widgets/story_bar.dart';
import '../widgets/first_steps_card.dart';
import '../widgets/suggested_people.dart';
import '../widgets/next_event_card.dart';
import 'events_screen.dart';
import 'image_viewer_screen.dart';
import 'groups_screen.dart';
import 'pages_screen.dart';
import 'people_screen.dart';
import 'settings_screen.dart';
import 'search_screen.dart';
import '../api/api_client.dart';

/// Scrollable, paginated list of posts. Owns loading, error and refresh state.
class PostListView extends StatefulWidget {
  const PostListView({
    super.key,
    required this.load,
    this.cached,
    this.header,
    this.emptyIcon = Icons.dynamic_feed_rounded,
    this.emptyExtra,
    this.footer,
    this.grid = false,
  });

  final Future<PostPage> Function(int page) load;

  /// Optional first paint from the device, before the network answers.
  final Future<PostPage> Function()? cached;
  final Widget? header;
  final IconData emptyIcon;

  /// Shown under the empty state, for a feed that has nothing to show yet.
  final Widget? emptyExtra;

  /// Shown after the last post, so the feed does not end at a dead stop:
  /// who else to follow, and the tags people are using.
  final Widget? footer;

  /// A wall of pictures instead of post cards: the profile's media tab.
  final bool grid;

  @override
  State<PostListView> createState() => PostListViewState();
}

class PostListViewState extends State<PostListView> {
  final _scroll = ScrollController();
  final List<Post> _posts = [];

  /// The footer only makes sense under real posts; an empty feed already
  /// carries the "who to follow" card in its empty state.
  bool get _showsFooter => widget.footer != null && _posts.isNotEmpty;

  int get _rowCount =>
      _posts.length +
      (widget.header != null ? 1 : 0) +
      (_loadingMore ? 1 : 0) +
      (_posts.isEmpty ? 1 : 0) +
      (_showsFooter ? 1 : 0);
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
    if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 320)
      _loadMore();
  }

  Future<void> _reload() async {
    // A cached first page means the feed is on screen immediately; the network
    // answer replaces it a moment later.
    if (_posts.isEmpty && widget.cached != null) {
      try {
        final cached = await widget.cached!();
        if (mounted && cached.posts.isNotEmpty) {
          setState(() {
            _posts.addAll(cached.posts);
            _page = cached.page;
            _hasMore = cached.hasMore;
            _loading = false;
          });
        }
      } catch (_) {
        // An unreadable cache just falls through to the network.
      }
    }

    setState(() {
      _loading = _posts.isEmpty;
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
        _error = errorText(e);
      });
    }
  }

  Future<void> _loadMore() async {
    setState(() => _loadingMore = true);
    try {
      final page = await widget.load(_page + 1);
      if (!mounted) return;
      setState(() {
        _posts.addAll(
          page.posts.where((p) => !_posts.any((e) => e.id == p.id)),
        );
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

    if (_loading) return const _FeedSkeleton();
    if (_error != null) return ErrorState(message: _error!, onRetry: _reload);

    if (widget.grid) {
      return RefreshIndicator(
        onRefresh: _reload,
        child: CustomScrollView(
          controller: _scroll,
          physics: const AlwaysScrollableScrollPhysics(),
          slivers: [
            if (widget.header != null) SliverToBoxAdapter(child: widget.header!),
            if (_posts.isEmpty)
              SliverToBoxAdapter(
                child: Column(
                  children: [
                    SizedBox(
                      height: MediaQuery.of(context).size.height * 0.3,
                      child: EmptyState(icon: widget.emptyIcon, text: t('noPosts')),
                    ),
                    if (widget.emptyExtra != null) widget.emptyExtra!,
                  ],
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.symmetric(horizontal: 8),
                sliver: SliverGrid(
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 3,
                    mainAxisSpacing: 4,
                    crossAxisSpacing: 4,
                  ),
                  delegate: SliverChildBuilderDelegate(
                    (context, i) {
                      final post = _posts[i];
                      final image = post.image ?? '';
                      final pictures = [for (final p in _posts) if ((p.image ?? '').isNotEmpty) p];

                      return _MediaTile(
                        post: post,
                        onOpen: image.isEmpty
                            ? null
                            : () => openImage(
                                  context,
                                  image,
                                  caption: post.body,
                                  urls: [for (final p in pictures) p.image!],
                                  captions: [for (final p in pictures) p.body],
                                ),
                      );
                    },
                    childCount: _posts.length,
                  ),
                ),
              ),
            if (_loadingMore)
              const SliverToBoxAdapter(
                child: Padding(
                  padding: EdgeInsets.all(16),
                  child: Center(child: CircularProgressIndicator()),
                ),
              ),
            const SliverToBoxAdapter(child: SizedBox(height: 112)),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _reload,
      child: ListView.builder(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.only(bottom: 112),
        itemCount:
            _posts.length +
            (widget.header != null ? 1 : 0) +
            (_loadingMore ? 1 : 0) +
            (_posts.isEmpty ? 1 : 0) +
            (_showsFooter ? 1 : 0),
        itemBuilder: (context, index) {
          if (_showsFooter && index == _rowCount - 1) {
            return Padding(
              padding: const EdgeInsets.only(top: 4),
              child: widget.footer!,
            );
          }
          var i = index;
          if (widget.header != null) {
            if (i == 0) return widget.header!;
            i -= 1;
          }
          if (_posts.isEmpty) {
            return Column(
              children: [
                SizedBox(
                  height:
                      MediaQuery.of(context).size.height *
                      (widget.emptyExtra == null ? 0.6 : 0.3),
                  child: EmptyState(icon: widget.emptyIcon, text: t('noPosts')),
                ),
                if (widget.emptyExtra != null) widget.emptyExtra!,
              ],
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
            onDeleted: () =>
                setState(() => _posts.removeWhere((p) => p.id == post.id)),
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

  /// Bumped when a post lands so the first-steps card re-reads its steps.
  int _stepsVersion = 0;
  String _sort = 'top';

  @override
  void initState() {
    super.initState();
    _restoreSort();
  }

  /// The feed opens on the order you last picked, not back on "top" every time.
  Future<void> _restoreSort() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getString('feed_sort');
      if (!mounted || saved == null || saved == _sort) return;
      if (saved != 'latest' && saved != 'top') return;
      setState(() => _sort = saved);
    } catch (_) {}
  }

  Future<void> _rememberSort(String value) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('feed_sort', value);
    } catch (_) {}
  }

  Future<void> _compose() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final controller = TextEditingController();
    final finder = MentionFinder(state.api);
    final pollAnswers = List.generate(4, (_) => TextEditingController());
    var showPoll = false;
    String? imagePath;

    // The unsent post follows him between the website and the app.
    try {
      final saved = await state.api.postDraft().timeout(
        const Duration(seconds: 4),
      );
      if (saved != null && saved.isNotEmpty) controller.text = saved;
    } catch (_) {}
    if (!mounted) return;

    var published = false;
    Timer? saveTimer;
    controller.addListener(() {
      saveTimer?.cancel();
      saveTimer = Timer(const Duration(milliseconds: 1200), () {
        if (!published)
          state.api.savePostDraft(controller.text).catchError((_) {});
      });
    });

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (sheetContext) {
        return StatefulBuilder(
          builder: (sheetContext, setSheetState) {
            Future<void> publish() async {
              final body = controller.text.trim();
              final path = imagePath;
              final answers = pollAnswers
                  .map((field) => field.text.trim())
                  .where((answer) => answer.isNotEmpty)
                  .toList();
              if (body.isEmpty && path == null) return;
              // Publishing runs in the background: he keeps scrolling and the
              // post appears when the upload lands.
              published = true;
              saveTimer?.cancel();
              Navigator.of(sheetContext).pop();
              UploadQueue.instance.add(
                label: '${t('newPost')} · ${t('uploading')}',
                run: () async {
                  final post = path == null
                      ? await state.api.createPost(body, pollOptions: answers)
                      : await state.api.createPostWithImage(body, path);
                  _listKey.currentState?.prepend(post);
                  if (mounted) setState(() => _stepsVersion++);
                },
              );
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
                  Text(
                    t('newPost'),
                    style: Theme.of(sheetContext).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 12),
                  if (finder.people.isNotEmpty)
                    MentionBar(
                      people: finder.people,
                      t: t,
                      onPick: (author) {
                        insertMention(controller, author.username);
                        finder.query(null);
                        setSheetState(() {});
                      },
                    ),
                  TextField(
                    controller: controller,
                    minLines: 3,
                    maxLines: 8,
                    maxLength: 2000,
                    autofocus: true,
                    onChanged: (value) {
                      finder.onChanged = () => setSheetState(() {});
                      finder.query(
                        mentionPrefix(value, controller.selection.baseOffset),
                      );
                    },
                    decoration: InputDecoration(hintText: t('whatsUp')),
                  ),
                  if (imagePath != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Row(
                        children: [
                          ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: Image.file(
                              File(imagePath!),
                              width: 64,
                              height: 64,
                              fit: BoxFit.cover,
                            ),
                          ),
                          const SizedBox(width: 8),
                          IconButton(
                            onPressed: () =>
                                setSheetState(() => imagePath = null),
                            icon: const Icon(Icons.close_rounded),
                          ),
                        ],
                      ),
                    ),
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: TextButton.icon(
                      onPressed: () async {
                        final picked = await ImagePicker().pickImage(
                          source: ImageSource.gallery,
                          maxWidth: 1600,
                          imageQuality: 85,
                        );
                        if (picked != null)
                          setSheetState(() => imagePath = picked.path);
                      },
                      icon: const Icon(Icons.image_outlined),
                      label: Text(t('addPhoto')),
                    ),
                  ),
                  if (!showPoll)
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: TextButton.icon(
                        onPressed: () => setSheetState(() => showPoll = true),
                        icon: const Icon(Icons.bar_chart_rounded),
                        label: Text(t('addPoll')),
                      ),
                    ),
                  if (showPoll)
                    Column(
                      children: [
                        for (var i = 0; i < pollAnswers.length; i++)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 8),
                            child: TextField(
                              controller: pollAnswers[i],
                              maxLength: 80,
                              decoration: InputDecoration(
                                hintText: '${t('pollAnswer')} ${i + 1}',
                                counterText: '',
                              ),
                            ),
                          ),
                      ],
                    ),
                  const SizedBox(height: 8),
                  FilledButton.icon(
                    onPressed: publish,
                    icon: const Icon(Icons.send_rounded),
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
    finder.dispose();
    for (final field in pollAnswers) {
      field.dispose();
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            _FeedHeader(
              sort: _sort,
              onSort: (v) {
                if (v == _sort) return;
                setState(() => _sort = v);
                _rememberSort(v);
                _listKey.currentState?.reload();
              },
              onSearch: () => Navigator.of(
                context,
              ).push(MaterialPageRoute(builder: (_) => const SearchScreen())),
            ),
            Expanded(
              child: PostListView(
                key: _listKey,
                emptyExtra: const SuggestedPeople(),
                // Same as the website: the feed ends with somewhere to go
                // instead of stopping at the last post.
                footer: const Column(
                  children: [
                    SuggestedPeople(titleKey: 'peopleYouMayKnow'),
                    SizedBox(height: 10),
                    TrendingTags(),
                  ],
                ),
                header: Column(
                  children: [
                    const StoryBar(),
                    _Composer(
                      me: state.me,
                      onTap: _compose,
                      hint: t('whatsUp'),
                      label: t('newPost'),
                    ),
                    const NextEventCard(),
                    FirstStepsCard(
                      version: _stepsVersion,
                      onWritePost: _compose,
                      onFindPeople: () => Navigator.of(context).push(
                        MaterialPageRoute(builder: (_) => const PeopleScreen()),
                      ),
                      onOpenProfile: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => const SettingsScreen(),
                        ),
                      ),
                    ),
                  ],
                ),
                load: (page) => state.api.feed(sort: _sort, page: page),
                cached: () =>
                    state.api.feed(sort: _sort, page: 1, fromCacheOnly: true),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Logo, wordmark and search in one calm row, then the sort switch as a pill.
class _FeedHeader extends StatelessWidget {
  const _FeedHeader({
    required this.sort,
    required this.onSort,
    required this.onSearch,
  });

  final String sort;
  final ValueChanged<String> onSort;
  final VoidCallback onSearch;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
      child: Column(
        children: [
          Row(
            children: [
              const AppLogo(size: 30),
              const SizedBox(width: 9),
              const Wordmark(size: 22),
              const Spacer(),
              GlassIconButton(
                icon: Icons.search_rounded,
                onPressed: onSearch,
                tooltip: t('search'),
              ),
            ],
          ),
          const SizedBox(height: 12),
          _SortPill(sort: sort, onSort: onSort),
        ],
      ),
    );
  }
}

/// Two states in one glass pill with a gradient thumb that slides.
class _SortPill extends StatelessWidget {
  const _SortPill({required this.sort, required this.onSort});

  final String sort;
  final ValueChanged<String> onSort;

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final dark = Theme.of(context).brightness == Brightness.dark;
    final items = [
      ('top', Icons.auto_awesome_rounded, t('feedTop')),
      ('latest', Icons.schedule_rounded, t('feedLatest')),
    ];

    return Container(
      height: 42,
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(999),
        color: dark
            ? Colors.white.withValues(alpha: 0.06)
            : Colors.white.withValues(alpha: 0.75),
        border: Border.all(
          color: dark ? Colors.white.withValues(alpha: 0.09) : Colors.white,
        ),
      ),
      child: Row(
        children: [
          for (final item in items)
            Expanded(
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => onSort(item.$1),
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 220),
                  curve: Curves.easeOutCubic,
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(999),
                    gradient: sort == item.$1 ? WasalGradients.brand : null,
                  ),
                  alignment: Alignment.center,
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(
                        item.$2,
                        size: 15,
                        color: sort == item.$1
                            ? Colors.white
                            : Theme.of(context).colorScheme.onSurface
                                  .withValues(alpha: 0.6),
                      ),
                      const SizedBox(width: 6),
                      Text(
                        item.$3,
                        style: TextStyle(
                          fontSize: 12.5,
                          fontWeight: FontWeight.w700,
                          color: sort == item.$1
                              ? Colors.white
                              : Theme.of(context).colorScheme.onSurface
                                    .withValues(alpha: 0.6),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// Tappable composer: reads like a field, opens the real editor as a sheet.
class _Composer extends StatelessWidget {
  const _Composer({
    required this.me,
    required this.onTap,
    required this.hint,
    required this.label,
  });

  final Author? me;
  final VoidCallback onTap;
  final String hint;
  final String label;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      child: GlassCard(
        radius: 24,
        padding: const EdgeInsets.fromLTRB(12, 10, 10, 10),
        onTap: onTap,
        child: Row(
          children: [
            Avatar(author: me, size: 38),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                hint,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 14,
                  color: scheme.onSurface.withValues(alpha: 0.5),
                ),
              ),
            ),
            Container(
              width: 36,
              height: 36,
              decoration: BoxDecoration(
                gradient: WasalGradients.brand,
                borderRadius: BorderRadius.circular(14),
              ),
              child: const Icon(
                Icons.edit_rounded,
                size: 18,
                color: Colors.white,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Placeholder cards while the first page loads: no spinner, no layout jump.
/// One square in the media wall. The picture fills it; the whole tile opens
/// the viewer with the post's words underneath.
class _MediaTile extends StatelessWidget {
  const _MediaTile({required this.post, this.onOpen});

  final Post post;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final image = post.image ?? '';
    return ClipRRect(
      borderRadius: BorderRadius.circular(10),
      child: InkWell(
        key: ValueKey('media-tile-${post.id}'),
        onTap: onOpen,
        child: Container(
          color: scheme.onSurface.withValues(alpha: 0.06),
          child: image.isEmpty
              ? Icon(Icons.image_outlined, color: scheme.onSurface.withValues(alpha: 0.3))
              : Image.network(
                  image, headers: ApiClient.imageHeaders,
                  fit: BoxFit.cover,
                  semanticLabel: post.body.trim().isEmpty ? null : post.body.trim(),
                  errorBuilder: (_, __, ___) =>
                      Icon(Icons.image_outlined, color: scheme.onSurface.withValues(alpha: 0.3)),
                ),
        ),
      ),
    );
  }
}

class _FeedSkeleton extends StatelessWidget {
  const _FeedSkeleton();

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      children: [
        for (var i = 0; i < 3; i++)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: GlassCard(
              radius: 26,
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: const [
                      ShimmerBox(height: 46, width: 46, radius: 23),
                      SizedBox(width: 11),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          ShimmerBox(height: 12, width: 110),
                          SizedBox(height: 8),
                          ShimmerBox(height: 10, width: 74),
                        ],
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  const ShimmerBox(height: 12),
                  const SizedBox(height: 8),
                  const ShimmerBox(height: 12, width: 220),
                  const SizedBox(height: 16),
                  Row(
                    children: const [
                      ShimmerBox(height: 26, width: 58, radius: 999),
                      SizedBox(width: 10),
                      ShimmerBox(height: 26, width: 58, radius: 999),
                    ],
                  ),
                ],
              ),
            ),
          ),
      ],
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
      body: Column(
        children: [
          SafeArea(
            bottom: false,
            child: ScreenHeader(
              title: t('explore'),
              actions: [
                GlassIconButton(
                  icon: Icons.event_rounded,
                  onPressed: () => Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const EventsScreen()),
                  ),
                ),
                GlassIconButton(
                  icon: Icons.groups_rounded,
                  onPressed: () => Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const GroupsScreen()),
                  ),
                ),
                GlassIconButton(
                  icon: Icons.storefront_rounded,
                  onPressed: () => Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const PagesScreen()),
                  ),
                ),
                GlassIconButton(
                  icon: Icons.search_rounded,
                  onPressed: () => Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const SearchScreen()),
                  ),
                ),
              ],
            ),
          ),
          const TrendingTags(),
          Expanded(
            child: PostListView(
              load: (page) => state.api.explore(page: page),
              emptyIcon: Icons.travel_explore_rounded,
            ),
          ),
        ],
      ),
    );
  }
}
