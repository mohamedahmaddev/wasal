import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'profile_screen.dart';

/// The people behind the follower and following counts. On the web those two
/// numbers have always opened a list; in the app they were dead text.
class ConnectionsScreen extends StatefulWidget {
  const ConnectionsScreen({super.key, required this.username, required this.kind});

  final String username;

  /// `followers` or `following`.
  final String kind;

  @override
  State<ConnectionsScreen> createState() => _ConnectionsScreenState();
}

class _ConnectionsScreenState extends State<ConnectionsScreen> {
  List<Author>? _users;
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
      final rows = await AppScope.of(context).api.connections(widget.username, widget.kind);
      if (!mounted) return;
      setState(() {
        _users = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = '$e');
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final title = widget.kind == 'followers' ? t('followers') : t('followingCount');

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: title)),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : _users == null
                    ? const Center(child: CircularProgressIndicator())
                    : _users!.isEmpty
                        ? EmptyState(
                            icon: widget.kind == 'followers' ? Icons.people_outline : Icons.person_add_alt,
                            text: widget.kind == 'followers' ? t('noFollowersYet') : t('noFollowingYet'),
                          )
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: ListView.builder(
                              padding: const EdgeInsets.only(bottom: 24),
                              itemCount: _users!.length,
                              itemBuilder: (context, i) {
                                final u = _users![i];
                                return ListTile(
                                  leading: Avatar(author: u, size: 42),
                                  title: Text(u.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                                  subtitle: Text(ltr('@${u.username}')),
                                  trailing: const Icon(Icons.chevron_left_rounded),
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute(builder: (_) => ProfileScreen(username: u.username)),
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
