import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'group_screen.dart';
import 'people_screen.dart';
import 'hashtag_screen.dart';
import 'page_screen.dart';
import '../widgets/post_card.dart';
import 'profile_screen.dart';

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
        _error = null;
      });
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await AppScope.of(context).api.search(q.trim());
      if (!mounted) return;
      setState(() {
        _users = res.users;
        _posts = res.posts;
        _hashtags = res.hashtags;
        _groups = res.groups;
        _pages = res.pages;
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

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final empty = _users.isEmpty && _posts.isEmpty && _hashtags.isEmpty && _groups.isEmpty && _pages.isEmpty;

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
                        if (_hashtags.isNotEmpty)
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
                        if (_users.isNotEmpty) SectionTitle(t('people')),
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
                        if (_groups.isNotEmpty) SectionTitle(t('groups')),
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
                        if (_pages.isNotEmpty) SectionTitle(t('pages')),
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
                        if (_posts.isNotEmpty) SectionTitle(t('posts')),
                        ..._posts.map((p) => PostCard(post: p)),
                      ],
                    ),
          ),
        ],
      ),
    );
  }
}
