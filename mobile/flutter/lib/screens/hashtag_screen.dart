import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';

/// One hashtag's feed, the same list the website shows at /hashtags/{name}.
class HashtagScreen extends StatelessWidget {
  const HashtagScreen({super.key, required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(bottom: false, child: ScreenHeader(title: '#$name')),
          Expanded(
            child: PostListView(
              load: (page) => state.api.hashtagPosts(name, page: page),
              emptyIcon: Icons.tag_rounded,
            ),
          ),
        ],
      ),
    );
  }
}
