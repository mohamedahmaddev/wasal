import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'hashtag_screen.dart';

/// Every tag anyone has posted with, busiest first. The strip on the explore
/// feed only had room for a handful, so a tag from last week was lost.
class HashtagsScreen extends StatefulWidget {
  const HashtagsScreen({super.key});

  @override
  State<HashtagsScreen> createState() => _HashtagsScreenState();
}

class _HashtagsScreenState extends State<HashtagsScreen> {
  final _ctrl = TextEditingController();
  Timer? _debounce;
  List<({String name, int count})>? _tags;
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
    try {
      final rows = await AppScope.of(context).api.trendingHashtags(q: q, limit: 50);
      if (!mounted) return;
      setState(() {
        _tags = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = '$e');
    }
  }

  void _onChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      if (mounted) _load(value);
    });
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

    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(14, 4, 14, 112),
      itemCount: tags.length,
      separatorBuilder: (_, __) => const SizedBox(height: 10),
      itemBuilder: (context, i) {
        final tag = tags[i];
        return GlassCard(
          radius: 22,
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          onTap: () => Navigator.of(context).push(
            MaterialPageRoute(builder: (_) => HashtagScreen(name: tag.name)),
          ),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.15),
                  shape: BoxShape.circle,
                ),
                child: Icon(Icons.tag_rounded, size: 20, color: Theme.of(context).colorScheme.primary),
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
