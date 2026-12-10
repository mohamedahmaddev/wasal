import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../screens/alerts_screen.dart';
import '../screens/calls_screen.dart';
import '../screens/chat_screen.dart';
import '../screens/event_screen.dart';
import '../screens/group_screen.dart';
import '../screens/post_screen.dart';
import '../screens/profile_screen.dart';

/// A push carries the address of the page it is about ("/posts/12"), the same
/// address the website uses. Tapping the notification opens that page in the
/// app instead of dropping the reader on the feed.
class DeepLink {
  /// The app's navigator, so a push can open a page from anywhere.
  static final navigatorKey = GlobalKey<NavigatorState>();

  /// The path pieces of a notification address, with any domain removed.
  static List<String> segments(String? url) {
    if (url == null) return const [];
    final path = Uri.tryParse(url.trim())?.path ?? url.trim();
    return path.split('/').where((part) => part.isNotEmpty).toList();
  }

  static Future<void> open(ApiClient api, String? url) async {
    final parts = segments(url);
    if (parts.isEmpty) return;

    var navigator = navigatorKey.currentState;
    if (navigator == null) {
      // The very first push can arrive before the app has drawn itself.
      await WidgetsBinding.instance.endOfFrame;
      navigator = navigatorKey.currentState;
    }
    if (navigator == null) return;

    final page = await pageFor(api, parts);
    if (page == null) return;
    await navigator.push(MaterialPageRoute(builder: (_) => page));
  }

  /// The screen a page address points at, or null when the address is not one
  /// the app can open. A page that fails to load never stops the app.
  static Future<Widget?> pageFor(ApiClient api, List<String> parts) async {
    if (parts.isEmpty) return null;

    try {
      switch (parts.first) {
        case 'posts':
          final id = int.tryParse(parts.length > 1 ? parts[1] : '');
          return id == null ? null : PostScreen(postId: id);
        case 'events':
          final id = int.tryParse(parts.length > 1 ? parts[1] : '');
          if (id == null) return null;
          final event = await api.event(id);
          return event == null ? null : EventScreen(event: event);
        case 'groups':
          return parts.length < 2 ? null : GroupScreen(slug: parts[1]);
        case 'chat':
          if (parts.length < 2) return null;
          final username = parts[1].replaceFirst('@', '');
          final profile = await api.profile(username);
          return ChatScreen(partner: profile.author);
        case 'notifications':
          return const AlertsScreen();
        // A missed call rings the bell as "/calls?filter=missed", so the tap
        // lands on the call history where the missed ones are marked.
        case 'calls':
          return const CallsScreen();
        default:
          // A profile address is "/@handle": the server keeps the current
          // handle in the link, so an old notification still lands on the
          // right person. The screen itself says when the account is gone.
          if (parts.first.startsWith('@') && parts.first.length > 1) {
            return ProfileScreen(username: parts.first.substring(1));
          }
      }
    } catch (_) {
      // A page that fails to load must not stop the app from opening.
    }

    return null;
  }
}
