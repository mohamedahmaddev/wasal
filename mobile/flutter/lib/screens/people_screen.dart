import 'dart:async';

import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import 'package:share_plus/share_plus.dart';

import '../widgets/common.dart';
import 'profile_screen.dart';

/// Everyone on Wasal in one list, most followed first, with a search box on
/// top. Search only helps when you already know a name; this is for the rest.
class PeopleScreen extends StatefulWidget {
  const PeopleScreen({super.key});

  @override
  State<PeopleScreen> createState() => _PeopleScreenState();
}

class _PeopleScreenState extends State<PeopleScreen> {
  final _ctrl = TextEditingController();
  Timer? _timer;
  List<Author>? _people;
  String? _error;
  final Set<String> _followed = {};
  bool _started = false;

  @override
  void dispose() {
    _timer?.cancel();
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
      final rows = await AppScope.of(context).api.people(q: q);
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

  void _onChanged(String value) {
    _timer?.cancel();
    _timer = Timer(const Duration(milliseconds: 400), () {
      if (mounted) _load(value);
    });
  }

  Future<void> _follow(Author u) async {
    final messenger = ScaffoldMessenger.of(context);
    try {
      final ok = await AppScope.of(context).api.follow(u.username) == 'following';
      if (!mounted || !ok) return;
      setState(() => _followed.add(u.username));
    } catch (e) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: t('allPeople'))),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
            child: GlassCard(
              radius: 22,
              padding: const EdgeInsets.all(14),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(t('inviteFriends'), style: const TextStyle(fontWeight: FontWeight.w700)),
                        const SizedBox(height: 2),
                        Text(t('inviteFriendsBody'), style: Theme.of(context).textTheme.bodySmall),
                      ],
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.share_rounded),
                    tooltip: t('inviteFriends'),
                    onPressed: () => SharePlus.instance.share(
                      ShareParams(text: t('inviteFriendsBody') + ' ${ApiClient().webBase}/people'),
                    ),
                  ),
                ],
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
            child: GlassCard(
              radius: 22,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
              child: TextField(
                controller: _ctrl,
                textInputAction: TextInputAction.search,
                onChanged: _onChanged,
                onSubmitted: (value) => _load(value),
                decoration: InputDecoration(
                  hintText: t('searchHint'),
                  border: InputBorder.none,
                  icon: const Icon(Icons.search_rounded, size: 20),
                ),
              ),
            ),
          ),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: () => _load(_ctrl.text))
                : _people == null
                    ? const Center(child: CircularProgressIndicator())
                    : _people!.isEmpty
                        ? EmptyState(icon: Icons.groups_rounded, text: t('allPeople'))
                        : RefreshIndicator(
                            onRefresh: () => _load(_ctrl.text),
                            child: ListView.builder(
                              padding: const EdgeInsets.only(bottom: 24),
                              itemCount: _people!.length,
                              itemBuilder: (context, i) {
                                final u = _people![i];
                                return ListTile(
                                  leading: Avatar(author: u, size: 42),
                                  title: Text(u.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                                  subtitle: Text(ltr('@${u.username}')),
                                  trailing: _followed.contains(u.username)
                                      ? Icon(Icons.check_rounded, color: Theme.of(context).colorScheme.primary)
                                      : OutlinedButton(
                                          onPressed: () => _follow(u),
                                          style: OutlinedButton.styleFrom(
                                            visualDensity: VisualDensity.compact,
                                            padding: const EdgeInsets.symmetric(horizontal: 12),
                                          ),
                                          child: Text(t('follow')),
                                        ),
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
