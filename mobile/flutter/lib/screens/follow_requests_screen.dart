import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// People asking to follow a private account. The website has had this page
/// since privacy was added; without it the app could only show the request and
/// never answer it.
class FollowRequestsScreen extends StatefulWidget {
  const FollowRequestsScreen({super.key});

  @override
  State<FollowRequestsScreen> createState() => _FollowRequestsScreenState();
}

class _FollowRequestsScreenState extends State<FollowRequestsScreen> {
  List<Author>? _people;
  String? _error;
  final Set<int> _busy = {};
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
      final rows = await AppScope.of(context).api.followRequests();
      if (!mounted) return;
      setState(() {
        _people = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _answer(Author person, bool accept) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    setState(() => _busy.add(person.id));
    try {
      if (accept) {
        await state.api.acceptFollowRequest(person.username);
      } else {
        await state.api.rejectFollowRequest(person.username);
      }
      await state.refreshCounts();
      if (!mounted) return;
      setState(() {
        _people = (_people ?? const <Author>[])
            .where((p) => p.id != person.id)
            .toList();
      });
      messenger.showSnackBar(
        SnackBar(content: Text(accept ? t('followLabel') : t('reject'))),
      );
    } catch (_) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
    } finally {
      if (mounted) setState(() => _busy.remove(person.id));
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;
    final people = _people;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: t('followRequests'))),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : people == null
                    ? const Center(child: CircularProgressIndicator())
                    : people.isEmpty
                        ? EmptyState(
                            icon: Icons.person_add_alt_1_rounded,
                            text: t('noFollowRequests'),
                          )
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: ListView.separated(
                              padding: const EdgeInsets.all(16),
                              itemCount: people.length,
                              separatorBuilder: (_, _) => const SizedBox(height: 10),
                              itemBuilder: (context, index) {
                                final person = people[index];
                                final busy = _busy.contains(person.id);

                                return Row(
                                  key: ValueKey('follow-request-${person.username}'),
                                  children: [
                                    Avatar(author: person, size: 42, ring: false),
                                    const SizedBox(width: 12),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Text(
                                            person.name,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(fontWeight: FontWeight.w600),
                                          ),
                                          Text(
                                            '@${person.username}',
                                            textDirection: TextDirection.ltr,
                                            style: TextStyle(
                                              fontSize: 12,
                                              color: scheme.onSurface.withValues(alpha: 0.6),
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                    TextButton(
                                      onPressed: busy ? null : () => _answer(person, false),
                                      child: Text(t('reject')),
                                    ),
                                    const SizedBox(width: 4),
                                    FilledButton(
                                      onPressed: busy ? null : () => _answer(person, true),
                                      style: FilledButton.styleFrom(
                                        minimumSize: const Size(0, 36),
                                        padding: const EdgeInsets.symmetric(horizontal: 14),
                                      ),
                                      child: Text(t('accept')),
                                    ),
                                  ],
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
