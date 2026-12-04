import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import 'feed_screen.dart';

class SavedScreen extends StatelessWidget {
  const SavedScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(title: Text(t('savedPosts'))),
      body: PostListView(
        load: (page) => state.api.saved(page: page),
        emptyIcon: Icons.bookmark_border_rounded,
      ),
    );
  }
}
