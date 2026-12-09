import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';

/// People asking to follow a private account, and the two answers.
class FollowRequestsScreen extends StatefulWidget {
  const FollowRequestsScreen({super.key});

  @override
  State<FollowRequestsScreen> createState() => _FollowRequestsScreenState();
}

class _FollowRequestsScreenState extends State<FollowRequestsScreen> {
  List<Author>? _people;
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
    final api = AppScope.of(context).api;
    try {
      final people = await api.followRequests();
      if (!mounted) return;
      setState(() {
        _people = people;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = '$e');
    }
  }

  Future<void> _answer(Author person, bool accept) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await state.api.answerFollowRequest(person.username, accept: accept);
      if (!mounted) return;
      setState(() => _people = (_people ?? const <Author>[]).where((p) => p.id != person.id).toList());
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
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
            child: RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(14, 0, 14, 24),
                children: [
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: Text(
                      t('requestsHint'),
                      style: TextStyle(fontSize: 12, color: scheme.onSurface.withValues(alpha: 0.65)),
                    ),
                  ),
                  if (_error != null)
                    GlassCard(
                      radius: 20,
                      padding: const EdgeInsets.all(18),
                      child: Text(_error!, style: TextStyle(color: scheme.error)),
                    )
                  else if (people == null)
                    const Padding(
                      padding: EdgeInsets.all(30),
                      child: Center(child: CircularProgressIndicator()),
                    )
                  else if (people.isEmpty)
                    GlassCard(
                      radius: 20,
                      padding: const EdgeInsets.all(22),
                      child: Column(
                        children: [
                          Icon(Icons.lock_outline_rounded, size: 28, color: scheme.onSurface.withValues(alpha: 0.5)),
                          const SizedBox(height: 10),
                          Text(t('noFollowRequests'), textAlign: TextAlign.center),
                        ],
                      ),
                    )
                  else
                    for (final person in people)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 8),
                        child: GlassCard(
                          radius: 20,
                          padding: const EdgeInsets.all(12),
                          child: Row(
                            children: [
                              Avatar(author: person, size: 44, ring: false),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      person.name,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(fontWeight: FontWeight.w700),
                                    ),
                                    Text(
                                      '@${person.username}',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: TextStyle(
                                        fontSize: 12,
                                        color: scheme.onSurface.withValues(alpha: 0.6),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 8),
                              FilledButton.icon(
                                onPressed: () => _answer(person, true),
                                icon: const Icon(Icons.check_rounded, size: 18),
                                label: Text(t('accept')),
                              ),
                              const SizedBox(width: 4),
                              IconButton(
                                onPressed: () => _answer(person, false),
                                tooltip: t('decline'),
                                icon: const Icon(Icons.close_rounded, size: 20),
                              ),
                            ],
                          ),
                        ),
                      ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
