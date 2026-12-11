import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// Who sees a story I send to «المقربين». The website keeps the same list,
/// so a star tapped here shows up there too, and the other way round.
class CloseFriendsScreen extends StatefulWidget {
  const CloseFriendsScreen({super.key});

  @override
  State<CloseFriendsScreen> createState() => _CloseFriendsScreenState();
}

class _CloseFriendsScreenState extends State<CloseFriendsScreen> {
  final TextEditingController _field = TextEditingController();
  List<FollowerRow>? _rows;
  String? _error;
  String _query = '';
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  @override
  void dispose() {
    _field.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final data = await AppScope.of(context).api.settings();
      if (!mounted) return;
      setState(() {
        _rows = data.followers;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  /// One tap adds someone to the list, another takes them out.
  Future<void> _toggle(FollowerRow row) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    try {
      final on = await state.api.toggleClose(row.author.username);
      if (!mounted) return;
      setState(() => row.close = on);
      messenger.showSnackBar(SnackBar(content: Text(t(on ? 'addedToClose' : 'removedFromClose'))));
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
    final rows = _rows;
    final query = _query.trim().toLowerCase();
    final shown = rows == null
        ? const <FollowerRow>[]
        : rows
            .where((r) => query.isEmpty ||
                r.author.name.toLowerCase().contains(query) ||
                r.author.username.toLowerCase().contains(query))
            .toList();

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: t('closeFriends'))),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : rows == null
                    ? const Center(child: CircularProgressIndicator())
                    : RefreshIndicator(
                        onRefresh: _load,
                        child: ListView(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                          children: [
                            Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: Text(
                                t('closeFriendsHint'),
                                style: TextStyle(fontSize: 13, height: 1.5, color: scheme.onSurfaceVariant),
                              ),
                            ),
                            TextField(
                              key: const ValueKey('close-search'),
                              controller: _field,
                              onChanged: (v) => setState(() => _query = v),
                              decoration: InputDecoration(
                                hintText: t('closeSearch'),
                                prefixIcon: const Icon(Icons.search_rounded),
                                isDense: true,
                                filled: true,
                                border: OutlineInputBorder(
                                  borderRadius: BorderRadius.circular(14),
                                  borderSide: BorderSide.none,
                                ),
                              ),
                            ),
                            const SizedBox(height: 8),
                            if (rows.isEmpty)
                              EmptyState(icon: Icons.star_outline_rounded, text: t('noCloseFriends'))
                            else if (shown.isEmpty)
                              EmptyState(icon: Icons.search_off_rounded, text: t('noResults'))
                            else
                              for (final row in shown) _person(row, t, scheme),
                          ],
                        ),
                      ),
          ),
        ],
      ),
    );
  }

  Widget _person(FollowerRow row, T t, ColorScheme scheme) {
    final author = row.author;
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: scheme.surface.withValues(alpha: 0.6),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Row(
        children: [
          Avatar(author: author, size: 42),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  author.name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                ),
                Text(
                  '@${author.username}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 12, color: scheme.onSurfaceVariant),
                ),
              ],
            ),
          ),
          IconButton(
            key: ValueKey('close-toggle-${author.username}'),
            tooltip: t('closeFriend'),
            onPressed: () => _toggle(row),
            icon: Icon(
              row.close ? Icons.star_rounded : Icons.star_outline_rounded,
              color: row.close ? const Color(0xFFF5B301) : scheme.onSurfaceVariant,
            ),
          ),
        ],
      ),
    );
  }
}
