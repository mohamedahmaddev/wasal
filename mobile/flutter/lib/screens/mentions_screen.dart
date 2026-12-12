import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'post_screen.dart';
import '../api/api_client.dart';

/// Everywhere someone wrote @my_name, in one list.
///
/// The bell rings once and the mention is gone in an hour; this is where the
/// name stays. Posts and comments are mixed, newest first, like the website.
class MentionsScreen extends StatefulWidget {
  const MentionsScreen({super.key});

  @override
  State<MentionsScreen> createState() => _MentionsScreenState();
}

class _MentionsScreenState extends State<MentionsScreen> {
  List<MentionRow>? _rows;
  String? _error;
  int _page = 1;
  bool _more = false;
  bool _loadingMore = false;

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    final state = AppScope.of(context);
    try {
      final res = await state.api.mentionInbox();
      if (!mounted) return;
      setState(() {
        _rows = res.rows;
        _more = res.more;
        _page = 1;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore) return;
    setState(() => _loadingMore = true);
    final state = AppScope.of(context);
    try {
      final res = await state.api.mentionInbox(page: _page + 1);
      if (!mounted) return;
      setState(() {
        _rows = [...?_rows, ...res.rows];
        _more = res.more;
        _page++;
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('mentions')),
        actions: [
          IconButton(
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded),
            tooltip: t('retry'),
          ),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _rows == null
          ? const Center(child: CircularProgressIndicator())
          : _rows!.isEmpty
          ? EmptyState(icon: Icons.alternate_email_rounded, text: t('noMentions'))
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView.separated(
                padding: const EdgeInsets.fromLTRB(14, 6, 14, 112),
                itemCount: _rows!.length + (_more ? 1 : 0),
                separatorBuilder: (_, __) => const SizedBox(height: 10),
                itemBuilder: (context, i) {
                  if (i >= _rows!.length) {
                    return Center(
                      child: Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: TextButton(
                          onPressed: _loadingMore ? null : _loadMore,
                          child: _loadingMore
                              ? const SizedBox(
                                  width: 18,
                                  height: 18,
                                  child: CircularProgressIndicator(strokeWidth: 2),
                                )
                              : Text(t('showOlder')),
                        ),
                      ),
                    );
                  }

                  final row = _rows![i];
                  return GlassCard(
                    radius: 22,
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => PostScreen(postId: row.postId)),
                    ),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(14),
                          child: SizedBox(
                            width: 40,
                            height: 40,
                            child: (row.author.avatar ?? '').isNotEmpty
                                ? Image.network(
                                    row.author.avatar!, headers: ApiClient.imageHeaders,
                                    fit: BoxFit.cover,
                                    errorBuilder: (_, __, ___) => _fallback(scheme),
                                  )
                                : _fallback(scheme),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Flexible(
                                    child: Text(
                                      row.author.name,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: Theme.of(context)
                                          .textTheme
                                          .bodyMedium
                                          ?.copyWith(fontWeight: FontWeight.w700),
                                    ),
                                  ),
                                  const SizedBox(width: 6),
                                  Text(
                                    row.inPost ? t('mentionedInPost') : t('mentionedInComment'),
                                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                          color: scheme.onSurface.withValues(alpha: 0.6),
                                        ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 5),
                              Text(
                                row.body,
                                maxLines: 3,
                                overflow: TextOverflow.ellipsis,
                                style: Theme.of(context).textTheme.bodyMedium,
                              ),
                              const SizedBox(height: 5),
                              Text(
                                timeAgo(t, row.createdAt),
                                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                      color: scheme.onSurface.withValues(alpha: 0.5),
                                    ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  );
                },
              ),
            ),
    );
  }

  Widget _fallback(ColorScheme scheme) => ColoredBox(
        color: scheme.onSurface.withValues(alpha: 0.07),
        child: Icon(
          Icons.alternate_email_rounded,
          size: 18,
          color: scheme.onSurface.withValues(alpha: 0.55),
        ),
      );
}
