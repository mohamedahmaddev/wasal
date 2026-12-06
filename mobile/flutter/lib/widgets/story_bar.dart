import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../app_state.dart';
import '../models.dart';
import '../screens/add_story_screen.dart';
import '../screens/story_viewer_screen.dart';
import '../strings.dart';
import '../theme.dart';
import 'common.dart';

/// Which stories this phone has already watched. The server has no seen table,
/// so the ring's dim state lives on the device and resets when stories expire.
class SeenStories {
  static const _key = 'wasal_seen_stories';

  static Future<Set<int>> load() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_key);
    if (raw == null || raw.isEmpty) return <int>{};
    try {
      return (jsonDecode(raw) as List).map((e) => (e as num).toInt()).toSet();
    } catch (_) {
      return <int>{};
    }
  }

  static Future<void> mark(Iterable<int> ids) async {
    final prefs = await SharedPreferences.getInstance();
    final seen = await load()..addAll(ids);
    // Keep the list short: old ids can never come back.
    final trimmed = seen.toList()..sort();
    final keep = trimmed.length > 600 ? trimmed.sublist(trimmed.length - 600) : trimmed;
    await prefs.setString(_key, jsonEncode(keep));
  }
}

/// The story rings above the feed: my own first, then everyone I follow.
class StoryBar extends StatefulWidget {
  const StoryBar({super.key});

  @override
  State<StoryBar> createState() => StoryBarState();
}

class StoryBarState extends State<StoryBar> {
  List<StoryGroup> _groups = [];
  Set<int> _seen = <int>{};
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => reload());
  }

  Future<void> reload() async {
    if (!mounted) return;
    final state = AppScope.of(context);
    final seen = await SeenStories.load();
    try {
      final groups = await state.api.stories();
      if (!mounted) return;
      setState(() {
        _groups = groups;
        _seen = seen;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  Future<void> _open(int index) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => StoryViewerScreen(groups: _groups, startGroup: index)),
    );
    reload();
  }

  Future<void> _add() async {
    final posted = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => const AddStoryScreen()),
    );
    if (posted == true) reload();
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);

    if (_loading) {
      return SizedBox(
        height: 104,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          itemCount: 5,
          separatorBuilder: (_, __) => const SizedBox(width: 14),
          itemBuilder: (_, __) => const Column(
            children: [
              ShimmerBox(height: 60, width: 60, radius: 30),
              SizedBox(height: 8),
              ShimmerBox(height: 10, width: 44, radius: 6),
            ],
          ),
        ),
      );
    }

    return SizedBox(
      height: 106,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 6),
        itemCount: _groups.length + 1,
        separatorBuilder: (_, __) => const SizedBox(width: 14),
        itemBuilder: (context, index) {
          if (index == 0) {
            return _StoryTile(
              label: t('newStory'),
              onTap: _add,
              ring: WasalGradients.cool,
              child: Stack(
                alignment: Alignment.bottomRight,
                children: [
                  Avatar(author: state.me, size: 56, ring: false),
                  Container(
                    padding: const EdgeInsets.all(3),
                    decoration: const BoxDecoration(
                      shape: BoxShape.circle,
                      gradient: WasalGradients.brand,
                      boxShadow: [BoxShadow(color: Color(0x66000000), blurRadius: 8)],
                    ),
                    child: const Icon(Icons.add_rounded, size: 14, color: Colors.white),
                  ),
                ],
              ),
            );
          }

          final group = _groups[index - 1];
          final unseen = group.stories.any((s) => !_seen.contains(s.id));
          return _StoryTile(
            label: group.isMe ? t('myStory') : group.author.username,
            onTap: () => _open(index - 1),
            ring: unseen ? WasalGradients.brand : const LinearGradient(colors: [Color(0x33FFFFFF), Color(0x22FFFFFF)]),
            child: Avatar(author: group.author, size: 56, ring: false),
          );
        },
      ),
    );
  }
}

class _StoryTile extends StatelessWidget {
  const _StoryTile({required this.child, required this.label, required this.onTap, required this.ring});

  final Widget child;
  final String label;
  final VoidCallback onTap;
  final LinearGradient ring;

  @override
  Widget build(BuildContext context) {
    return Pressable(
      onTap: onTap,
      radius: 34,
      child: SizedBox(
        width: 66,
        child: Column(
          children: [
            Container(
              padding: const EdgeInsets.all(2.4),
              decoration: BoxDecoration(shape: BoxShape.circle, gradient: ring),
              child: Container(
                padding: const EdgeInsets.all(2),
                decoration: const BoxDecoration(shape: BoxShape.circle, color: Color(0xFF07060E)),
                child: child,
              ),
            ),
            const SizedBox(height: 6),
            Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
            ),
          ],
        ),
      ),
    );
  }
}
