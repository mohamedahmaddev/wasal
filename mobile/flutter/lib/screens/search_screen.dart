import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'hashtag_screen.dart';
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
    final empty = _users.isEmpty && _posts.isEmpty && _hashtags.isEmpty;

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
                  ? EmptyState(icon: Icons.search_rounded, text: t('searchHint'))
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
