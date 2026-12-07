import 'dart:async';

import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';

/// The posts you kept, newest save first, with a box that searches inside them.
class SavedScreen extends StatefulWidget {
  const SavedScreen({super.key});

  @override
  State<SavedScreen> createState() => _SavedScreenState();
}

class _SavedScreenState extends State<SavedScreen> {
  final _ctrl = TextEditingController();
  Timer? _timer;
  String _q = '';

  @override
  void dispose() {
    _timer?.cancel();
    _ctrl.dispose();
    super.dispose();
  }

  // Wait for a pause in typing so one word is one request, not one per letter.
  void _onChanged(String value) {
    _timer?.cancel();
    _timer = Timer(const Duration(milliseconds: 350), () {
      if (!mounted) return;
      final next = value.trim();
      if (next != _q) setState(() => _q = next);
    });
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: t('savedPosts'))),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
            child: GlassCard(
              radius: 22,
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
              child: TextField(
                controller: _ctrl,
                textInputAction: TextInputAction.search,
                onChanged: _onChanged,
                onSubmitted: (value) {
                  _timer?.cancel();
                  final next = value.trim();
                  if (next != _q) setState(() => _q = next);
                },
                decoration: InputDecoration(
                  hintText: t('searchSaved'),
                  border: InputBorder.none,
                  icon: const Icon(Icons.search_rounded, size: 20),
                ),
              ),
            ),
          ),
          Expanded(
            // A new key per query restarts the list, so the loader runs again.
            child: PostListView(
              key: ValueKey(_q),
              load: (page) => state.api.saved(page: page, q: _q),
              emptyIcon: Icons.bookmark_border_rounded,
            ),
          ),
        ],
      ),
    );
  }
}
