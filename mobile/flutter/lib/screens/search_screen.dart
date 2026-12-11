import 'dart:async';

import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'event_screen.dart';
import 'events_screen.dart';
import 'group_screen.dart';
import 'people_screen.dart';
import 'hashtag_screen.dart';
import 'page_screen.dart';
import '../widgets/post_card.dart';
import 'profile_screen.dart';
import '../api/api_client.dart';

class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final _controller = TextEditingController();
  Timer? _debounce;
  bool _loading = false;
  String? _error;
  List<Author> _users = const [];
  List<Post> _posts = const [];
  List<({String name, int count})> _hashtags = const [];
  List<({String slug, String name, int count, String? subtitle})> _groups = const [];
  List<({String slug, String name, int count, String? subtitle})> _pages = const [];
  List<({int id, String title, String when, String? place})> _events = const [];
  /// Which kind of result is on screen. The box searches everything at once,
  /// the tabs decide what is shown: the same chips as the website.
  String _tab = 'all';

  static const _recentKey = 'wasal_recent_searches';
  List<String> _recent = const [];

  @override
  void initState() {
    super.initState();
    _loadRecent();
  }

  /// The searches he already ran, kept on this phone so the box is not blank.
  Future<void> _loadRecent() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() => _recent = prefs.getStringList(_recentKey) ?? const []);
  }

  Future<void> _remember(String q) async {
    final term = q.trim();
    if (term.length < 2) return;
    final next = [term, ..._recent.where((x) => x != term)].take(8).toList();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setStringList(_recentKey, next);
    if (!mounted) return;
    setState(() => _recent = next);
  }

  Future<void> _clearRecent() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_recentKey);
    if (!mounted) return;
    setState(() => _recent = const []);
  }

  Widget _recentBlock(T t) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
      child: GlassCard(
        radius: 20,
        padding: const EdgeInsets.fromLTRB(14, 8, 14, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(t('recentSearches'), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                ),
                TextButton(onPressed: _clearRecent, child: Text(t('clearLabel'))),
              ],
            ),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final term in _recent)
                  ActionChip(
                    label: Text(term),
                    onPressed: () {
                      _controller.text = term;
                      _controller.selection = TextSelection.collapsed(offset: term.length);
                      setState(() {});
                      _run(term);
                    },
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _controller.dispose();
    super.dispose();
  }

  void _onChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 450), () => _run(value));
  }

  Future<void> _run(String q) async {
    if (q.trim().length < 2) {
      setState(() {
        _users = const [];
        _posts = const [];
        _hashtags = const [];
        _groups = const [];
        _pages = const [];
        _events = const [];
        _error = null;
      });
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    _remember(q);
    try {
      final res = await AppScope.of(context).api.search(q.trim());
      if (!mounted) return;
      setState(() {
        _users = res.users;
        _posts = res.posts;
        _hashtags = res.hashtags;
        _groups = res.groups;
        _pages = res.pages;
        _events = res.events;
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

  /// The chips under the box. «الكل» keeps everything, the rest narrow it.
  Widget _tabRow(T t) {
    const tabs = [
      ('all', 'all'),
      ('people', 'people'),
      ('posts', 'postsPlural'),
      ('hashtags', 'hashtags'),
      ('groups', 'groups'),
      ('pages', 'pages'),
      ('events', 'eventsTab'),
    ];
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 0, 14, 6),
      child: Wrap(
        spacing: 8,
        runSpacing: 8,
        children: [
          for (final (value, label) in tabs)
            _SearchTab(
              key: ValueKey('search-tab-$value'),
              label: t(label),
              active: _tab == value,
              onTap: () => setState(() => _tab = value),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final empty = _users.isEmpty && _posts.isEmpty && _hashtags.isEmpty && _groups.isEmpty && _pages.isEmpty && _events.isEmpty;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(
            bottom: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(14, 10, 14, 8),
              child: Row(
                children: [
                  GlassIconButton(
                    icon: Icons.arrow_forward_rounded,
                    onPressed: () => Navigator.of(context).maybePop(),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: TextField(
                      controller: _controller,
                      autofocus: true,
                      textInputAction: TextInputAction.search,
                      onChanged: _onChanged,
                      onSubmitted: _run,
                      decoration: InputDecoration(
                        hintText: t('searchHint'),
                        prefixIcon: const Icon(Icons.search_rounded, size: 20),
                        isDense: true,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (!_loading && _error == null && !empty) _tabRow(t),
          Expanded(
            child: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? ErrorState(message: _error!, onRetry: () => _run(_controller.text))
              : empty
                  ? Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        EmptyState(icon: Icons.search_rounded, text: t('searchHint')),
                        if (_recent.isNotEmpty) _recentBlock(t),
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 40),
                          child: SizedBox(
                            width: double.infinity,
                            child: FilledButton.icon(
                              onPressed: () => Navigator.of(context).push(
                                MaterialPageRoute(builder: (_) => const PeopleScreen()),
                              ),
                              icon: const Icon(Icons.groups_rounded, size: 18),
                              label: Text(t('allPeople')),
                            ),
                          ),
                        ),
                      ],
                    )
                  : ListView(
                      padding: const EdgeInsets.only(bottom: 24),
                      children: [
                        if (_hashtags.isNotEmpty && (_tab == 'all' || _tab == 'hashtags'))
                          Padding(
                            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
                            child: Wrap(
                              spacing: 8,
                              children: _hashtags
                                  .map((h) => InkWell(
                                        borderRadius: BorderRadius.circular(999),
                                        onTap: () => Navigator.of(context).push(
                                          MaterialPageRoute(builder: (_) => HashtagScreen(name: h.name)),
                                        ),
                                        child: Chip(label: Text('#${h.name} · ${h.count}')),
                                      ))
                                  .toList(),
                            ),
                          ),
                        if (_users.isNotEmpty && (_tab == 'all' || _tab == 'people')) SectionTitle(t('people')),
                        if (_tab == 'all' || _tab == 'people')
                          ..._users.map(
                          (u) => ListTile(
                            leading: Avatar(author: u, size: 40),
                            title: Text(u.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text(ltr('@${u.username}')),
                            trailing: const Icon(Icons.chevron_left_rounded),
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute(builder: (_) => ProfileScreen(username: u.username)),
                            ),
                          ),
                        ),
                        if (_groups.isNotEmpty && (_tab == 'all' || _tab == 'groups')) SectionTitle(t('groups')),
                        if (_tab == 'all' || _tab == 'groups')
                          ..._groups.map(
                          (g) => ListTile(
                            leading: const Icon(Icons.groups_rounded),
                            title: Text(g.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text(g.subtitle == null ? '${g.count} عضو' : '${g.count} عضو · ${g.subtitle}'),
                            trailing: const Icon(Icons.chevron_left_rounded),
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute(builder: (_) => GroupScreen(slug: g.slug, name: g.name)),
                            ),
                          ),
                        ),
                        if (_pages.isNotEmpty && (_tab == 'all' || _tab == 'pages')) SectionTitle(t('pages')),
                        if (_tab == 'all' || _tab == 'pages')
                          ..._pages.map(
                          (p) => ListTile(
                            leading: const Icon(Icons.flag_rounded),
                            title: Text(p.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text(p.subtitle == null ? '${p.count} متابع' : '${p.count} متابع · ${p.subtitle}'),
                            trailing: const Icon(Icons.chevron_left_rounded),
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute(builder: (_) => PageScreen(slug: p.slug, name: p.name)),
                            ),
                          ),
                        ),
                        if (_events.isNotEmpty && (_tab == 'all' || _tab == 'events')) SectionTitle(t('eventsTab')),
                        if (_tab == 'all' || _tab == 'events')
                          ..._events.map(
                          (e) => ListTile(
                            leading: const Icon(Icons.event_rounded),
                            title: Text(e.title, style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text(
                              [eventWhen(DateTime.tryParse(e.when)), if (e.place != null) e.place!].where((x) => x.isNotEmpty).join(' · '),
                            ),
                            trailing: const Icon(Icons.chevron_left_rounded),
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => EventScreen(
                                  event: EventItem(
                                    id: e.id,
                                    title: e.title,
                                    place: e.place,
                                    startsAt: DateTime.tryParse(e.when),
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ),
                        if (_posts.isNotEmpty && (_tab == 'all' || _tab == 'posts')) SectionTitle(t('posts')),
                        if (_tab == 'all' || _tab == 'posts')
                          ..._posts.map((p) => PostCard(post: p)),
                      ],
                    ),
          ),
        ],
      ),
    );
  }
}

/// One chip in the search's tab row.
class _SearchTab extends StatelessWidget {
  const _SearchTab({super.key, required this.label, required this.active, required this.onTap});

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
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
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
