import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';

class SavedScreen extends StatelessWidget {
  const SavedScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: t('savedPosts'))),
          Expanded(
            child: PostListView(
              load: (page) => state.api.saved(page: page),
              emptyIcon: Icons.bookmark_border_rounded,
            ),
          ),
        ],
      ),
    );
  }
}
