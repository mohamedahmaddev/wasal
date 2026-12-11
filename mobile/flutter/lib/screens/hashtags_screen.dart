import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'hashtag_screen.dart';
import '../api/api_client.dart';

/// Every tag anyone has posted with, busiest first, with the topics I follow
/// on top. The strip on the explore feed only had room for a handful, so a tag
/// from last week was lost.
class HashtagsScreen extends StatefulWidget {
  const HashtagsScreen({super.key});

  @override
  State<HashtagsScreen> createState() => _HashtagsScreenState();
}

class _HashtagsScreenState extends State<HashtagsScreen> {
  final _ctrl = TextEditingController();
  Timer? _debounce;
  List<({String name, int count})>? _tags;
  List<({String name, int count})> _following = const [];
  String? _error;
  bool _started = false;

  @override
  void dispose() {
    _debounce?.cancel();
    _ctrl.dispose();
    super.dispose();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load([String q = '']) async {
    final api = AppScope.of(context).api;
    try {
      final rows = await api.trendingHashtags(q: q, limit: 50);
      if (!mounted) return;
      setState(() {
        _tags = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
      return;
    }

    // The strip is a convenience: the directory itself still works without it.
    try {
      final mine = await api.followedHashtags();
      if (!mounted) return;
      setState(() => _following = mine);
    } catch (_) {}
  }

  void _onChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      if (mounted) _load(value);
    });
  }

  /// Opens a tag, then reloads: you may have followed or unfollowed it there.
  Future<void> _open(String name) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => HashtagScreen(name: name)),
    );
    if (mounted) _load(_ctrl.text);
  }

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
            child: ScreenHeader(title: t('allHashtags')),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 10),
            child: TextField(
              controller: _ctrl,
              onChanged: _onChanged,
              textInputAction: TextInputAction.search,
              decoration: InputDecoration(
                hintText: t('hashtagSearchHint'),
                prefixIcon: const Icon(Icons.search_rounded),
              ),
            ),
          ),
          Expanded(child: _body(t)),
        ],
      ),
    );
  }

  Widget _body(T t) {
    if (_error != null) return ErrorState(message: _error!, onRetry: () => _load(_ctrl.text));
    final tags = _tags;
    if (tags == null) return const Center(child: CircularProgressIndicator());
    if (tags.isEmpty) {
      return EmptyState(icon: Icons.tag_rounded, text: t('noResults'));
    }

    final scheme = Theme.of(context).colorScheme;

    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(14, 4, 14, 112),
      itemCount: tags.length + (_following.isEmpty ? 0 : 1),
      separatorBuilder: (_, __) => const SizedBox(height: 10),
      itemBuilder: (context, i) {
        if (_following.isNotEmpty && i == 0) {
          return GlassCard(
            radius: 22,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Icon(Icons.tag_rounded, size: 16, color: scheme.primary),
                    const SizedBox(width: 6),
                    Text(t('youFollow'), style: const TextStyle(fontWeight: FontWeight.w700)),
                    const SizedBox(width: 6),
                    Text('${_following.length}', style: Theme.of(context).textTheme.bodySmall),
                  ],
                ),
                const SizedBox(height: 10),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final tag in _following)
                      GestureDetector(
                        onTap: () => _open(tag.name),
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                          decoration: BoxDecoration(
                            color: scheme.primary.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(999),
                          ),
                          child: Text(
                            '#${tag.name}',
                            style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: scheme.primary),
                          ),
                        ),
                      ),
                  ],
                ),
              ],
            ),
          );
        }

        final tag = tags[i - (_following.isEmpty ? 0 : 1)];
        return GlassCard(
          radius: 22,
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          onTap: () => _open(tag.name),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: scheme.primary.withValues(alpha: 0.15),
                  shape: BoxShape.circle,
                ),
                child: Icon(Icons.tag_rounded, size: 20, color: scheme.primary),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('#${tag.name}', style: const TextStyle(fontWeight: FontWeight.w700), maxLines: 1, overflow: TextOverflow.ellipsis),
                    Text('${tag.count} ${t('posts')}', style: Theme.of(context).textTheme.bodySmall),
                  ],
                ),
              ),
              const Icon(Icons.chevron_left_rounded, size: 20),
            ],
          ),
        );
      },
    );
  }
}
