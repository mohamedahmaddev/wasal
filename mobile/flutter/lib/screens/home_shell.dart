import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import 'alerts_screen.dart';
import 'chats_screen.dart';
import 'feed_screen.dart';
import 'profile_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;
  Timer? _timer;

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    final state = AppScope.of(context);
    state.refreshCounts();
    _timer = Timer.periodic(const Duration(seconds: 25), (_) => state.refreshCounts());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);

    final pages = [
      const FeedScreen(),
      const ExploreScreen(),
      const ChatsScreen(),
      const AlertsScreen(),
      const ProfileScreen(),
    ];

    Widget badge(Widget icon, int count) {
      if (count <= 0) return icon;
      return Badge.count(count: count > 99 ? 99 : count, child: icon);
    }

    return Scaffold(
      body: IndexedStack(index: _index, children: pages),
      bottomNavigationBar: GlassBar(
        child: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) {
          setState(() => _index = i);
          state.refreshCounts();
        },
        destinations: [
          NavigationDestination(icon: const Icon(Icons.home_outlined), selectedIcon: const Icon(Icons.home_rounded), label: t('feed')),
          NavigationDestination(icon: const Icon(Icons.explore_outlined), selectedIcon: const Icon(Icons.explore_rounded), label: t('explore')),
          NavigationDestination(
            icon: badge(const Icon(Icons.forum_outlined), state.unreadMessages),
            selectedIcon: badge(const Icon(Icons.forum_rounded), state.unreadMessages),
            label: t('chats'),
          ),
          NavigationDestination(
            icon: badge(const Icon(Icons.notifications_none_rounded), state.unreadAlerts),
            selectedIcon: badge(const Icon(Icons.notifications_rounded), state.unreadAlerts),
            label: t('alerts'),
          ),
          NavigationDestination(icon: const Icon(Icons.person_outline_rounded), selectedIcon: const Icon(Icons.person_rounded), label: t('profile')),
          ],
        ),
      ),
    );
  }
}
