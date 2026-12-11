import 'package:flutter/material.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'profile_screen.dart';
import '../api/api_client.dart';

/// Who opened my profile, newest visit first. Only I can open this.
class VisitorsScreen extends StatefulWidget {
  const VisitorsScreen({super.key});

  @override
  State<VisitorsScreen> createState() => _VisitorsScreenState();
}

class _VisitorsScreenState extends State<VisitorsScreen> {
  List<Visitor>? _visitors;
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
      final rows = await AppScope.of(context).api.visitors();
      if (!mounted) return;
      setState(() {
        _visitors = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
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
          SafeArea(
            bottom: false,
            child: ScreenHeader(title: t('profileVisitors')),
          ),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : _visitors == null
                ? const Center(child: CircularProgressIndicator())
                : _visitors!.isEmpty
                ? EmptyState(
                    icon: Icons.visibility_outlined,
                    text: t('noVisitors'),
                  )
                : RefreshIndicator(
                    onRefresh: _load,
                    child: ListView.separated(
                      padding: const EdgeInsets.all(16),
                      itemCount: _visitors!.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 10),
                      itemBuilder: (context, index) {
                        final visitor = _visitors![index];
                        final avatar = visitor.user.avatar;
                        return Material(
                          color: scheme.onSurface.withValues(alpha: 0.05),
                          borderRadius: BorderRadius.circular(16),
                          child: ListTile(
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(16),
                            ),
                            leading: CircleAvatar(
                              backgroundImage: avatar == null
                                  ? null
                                  : NetworkImage(avatar),
                              child: avatar == null
                                  ? const Icon(Icons.person_outline)
                                  : null,
                            ),
                            title: Text(visitor.user.name),
                            subtitle: Text(
                              '@${visitor.user.username}',
                              textDirection: TextDirection.ltr,
                            ),
                            trailing: visitor.seenOn == null
                                ? null
                                : Text(
                                    timeAgo(t, visitor.seenOn),
                                    style: TextStyle(
                                      fontSize: 12,
                                      color: scheme.onSurface.withValues(
                                        alpha: 0.6,
                                      ),
                                    ),
                                  ),
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => ProfileScreen(
                                  username: visitor.user.username,
                                ),
                              ),
                            ),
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
