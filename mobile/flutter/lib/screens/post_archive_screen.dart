import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// The posts I took off my profile: nobody else sees them, and one tap puts
/// one back. The website has the same list behind /archive.
class PostArchiveScreen extends StatefulWidget {
  const PostArchiveScreen({super.key});

  @override
  State<PostArchiveScreen> createState() => _PostArchiveScreenState();
}

class _PostArchiveScreenState extends State<PostArchiveScreen> {
  List<Post>? _posts;
  String? _error;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    try {
      final rows = await AppScope.of(context).api.archivedPosts();
      if (!mounted) return;
      setState(() {
        _posts = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _restore(Post post) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await state.api.archivePost(post.id);
      if (!mounted) return;
      setState(() => _posts = (_posts ?? const <Post>[]).where((p) => p.id != post.id).toList());
      messenger.showSnackBar(SnackBar(content: Text(t('postRestored'))));
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: t('archiveTitle'))),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
            child: Text(
              t('archiveHint'),
              style: TextStyle(fontSize: 12, color: scheme.onSurface.withValues(alpha: 0.65)),
            ),
          ),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : _posts == null
                    ? const Center(child: CircularProgressIndicator())
                    : _posts!.isEmpty
                        ? EmptyState(icon: Icons.archive_outlined, text: t('noArchived'))
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: ListView.separated(
                              padding: const EdgeInsets.all(16),
                              itemCount: _posts!.length,
                              separatorBuilder: (_, _) => const SizedBox(height: 10),
                              itemBuilder: (context, index) {
                                final post = _posts![index];

                                return Container(
                                  padding: const EdgeInsets.all(14),
                                  decoration: BoxDecoration(
                                    color: scheme.surface.withValues(alpha: 0.55),
                                    borderRadius: BorderRadius.circular(16),
                                  ),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        post.body.trim().isEmpty ? '—' : post.body,
                                        maxLines: 4,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(fontSize: 14),
                                      ),
                                      const SizedBox(height: 10),
                                      Align(
                                        alignment: AlignmentDirectional.centerStart,
                                        child: FilledButton.tonalIcon(
                                          onPressed: () => _restore(post),
                                          icon: const Icon(Icons.unarchive_outlined, size: 18),
                                          label: Text(t('restoreToProfile')),
                                        ),
                                      ),
                                    ],
                                  ),
                                );
                              },
                            ),
                          ),
          ),
        ],
      ),
    );
  }
}
