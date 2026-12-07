import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/upload_banner.dart';
import 'alerts_screen.dart';
import 'calls_screen.dart';
import 'chats_screen.dart';
import 'feed_screen.dart';
import 'onboarding_screen.dart';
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

    // A brand new account gets the welcome screen once, on top of the shell.
    if (state.pendingOnboarding) {
      state.pendingOnboarding = false;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        Navigator.of(context).push(MaterialPageRoute(builder: (_) => const OnboardingScreen(), fullscreenDialog: true));
      });
    }
    _timer = Timer.periodic(const Duration(seconds: 12), (_) => state.refreshCounts());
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
      const CallsScreen(),
      const AlertsScreen(),
      const ProfileScreen(),
    ];

    final items = <({IconData icon, IconData active, String label, int badge})>[
      (icon: Icons.home_outlined, active: Icons.home_rounded, label: t('feed'), badge: 0),
      (icon: Icons.explore_outlined, active: Icons.explore_rounded, label: t('explore'), badge: 0),
      (icon: Icons.forum_outlined, active: Icons.forum_rounded, label: t('chats'), badge: state.unreadMessages),
      (icon: Icons.call_outlined, active: Icons.call_rounded, label: t('calls'), badge: state.missedCalls),
      (icon: Icons.notifications_none_rounded, active: Icons.notifications_rounded, label: t('alerts'), badge: state.unreadAlerts),
      (icon: Icons.person_outline_rounded, active: Icons.person_rounded, label: t('profile'), badge: 0),
    ];

    return Scaffold(
      extendBody: true,
      body: Column(
        children: [
          SafeArea(bottom: false, child: UploadBanner(t: t)),
          Expanded(child: IndexedStack(index: _index, children: pages)),
        ],
      ),
      bottomNavigationBar: SafeArea(
        top: false,
        minimum: const EdgeInsets.fromLTRB(16, 0, 16, 10),
        child: GlassBar(
          rounded: true,
          blur: 24,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 7),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                for (var i = 0; i < items.length; i++)
                  _NavItem(
                    icon: items[i].icon,
                    activeIcon: items[i].active,
                    label: items[i].label,
                    badge: items[i].badge,
                    selected: _index == i,
                    onTap: () {
                      setState(() => _index = i);
                      state.refreshCounts();
                    },
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// One destination. The active one grows into a gradient pill with its label,
/// the rest stay quiet icons, so the bar reads at a glance without noise.
class _NavItem extends StatelessWidget {
  const _NavItem({
    required this.icon,
    required this.activeIcon,
    required this.label,
    required this.selected,
    required this.onTap,
    this.badge = 0,
  });

  final IconData icon;
  final IconData activeIcon;
  final String label;
  final bool selected;
  final VoidCallback onTap;
  final int badge;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final idle = scheme.onSurface.withValues(alpha: 0.55);

    Widget iconWidget = Icon(selected ? activeIcon : icon, size: 22, color: selected ? Colors.white : idle);
    if (badge > 0) {
      iconWidget = Badge.count(
        count: badge > 99 ? 99 : badge,
        backgroundColor: WasalColors.rose,
        textColor: Colors.white,
        child: iconWidget,
      );
    }

    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 240),
        curve: Curves.easeOutCubic,
        padding: EdgeInsets.symmetric(horizontal: selected ? 14 : 12, vertical: 9),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(999),
          gradient: selected ? WasalGradients.brand : null,
          boxShadow: selected
              ? [BoxShadow(color: WasalColors.accent.withValues(alpha: 0.45), blurRadius: 16, offset: const Offset(0, 6))]
              : null,
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            iconWidget,
            if (selected) ...[
              const SizedBox(width: 7),
              Text(
                label,
                style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800, color: Colors.white),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
