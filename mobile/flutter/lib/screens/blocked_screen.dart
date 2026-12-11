import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// The people I blocked, each with a way back.
class BlockedScreen extends StatefulWidget {
  const BlockedScreen({super.key});

  @override
  State<BlockedScreen> createState() => _BlockedScreenState();
}

class _BlockedScreenState extends State<BlockedScreen> {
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
    try {
      final rows = await AppScope.of(context).api.blockedUsers();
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

  /// Blocking was a mistake, or a fight is over.
  Future<void> _unblock(Author person) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await state.api.toggleBlock(person.username);
      if (!mounted) return;
      setState(() => _people = (_people ?? const <Author>[]).where((p) => p.id != person.id).toList());
      messenger.showSnackBar(SnackBar(content: Text(t('unblocked'))));
    } catch (_) {
      if (mounted) {
        messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
      }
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
          SafeArea(bottom: false, child: ScreenHeader(title: t('blockedAccounts'))),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : _people == null
                    ? const Center(child: CircularProgressIndicator())
                    : _people!.isEmpty
                        ? EmptyState(icon: Icons.block_rounded, text: t('noBlocked'))
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: ListView.separated(
                              padding: const EdgeInsets.all(16),
                              itemCount: _people!.length,
                              separatorBuilder: (_, _) => const SizedBox(height: 10),
                              itemBuilder: (context, index) {
                                final person = _people![index];

                                return Row(
                                  children: [
                                    CircleAvatar(
                                      radius: 20,
                                      backgroundImage: person.avatar == null
                                          ? null
                                          : NetworkImage(person.avatar!),
                                      child: person.avatar == null
                                          ? const Icon(Icons.person_outline, size: 18)
                                          : null,
                                    ),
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
                                      onPressed: () => _unblock(person),
                                      child: Text(t('unblock')),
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
