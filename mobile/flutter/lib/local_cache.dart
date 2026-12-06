import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import 'models.dart';

/// A tiny on-device cache so a conversation opens instantly and then refreshes
/// in the background. The free host answers in one to three seconds, which is
/// fine for a refresh but not for an empty screen.
class LocalCache {
  static const _prefix = 'wasal_chat_';

  /// Raw JSON kept for a screen so it can paint before the network answers.
  static Future<void> saveRaw(String key, String json) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('wasal_raw_$key', json);
  }

  static Future<String?> loadRaw(String key) async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString('wasal_raw_$key');
    return (raw == null || raw.isEmpty) ? null : raw;
  }

  static Future<void> saveMessages(String username, List<ChatMessage> messages) async {
    final prefs = await SharedPreferences.getInstance();
    final tail = messages.length > 60 ? messages.sublist(messages.length - 60) : messages;
    final rows = tail
        .where((m) => m.id > 0)
        .map((m) => {
              'id': m.id,
              'body': m.body,
              'mine': m.mine,
              'image': m.image,
              'video': m.video,
              'audio': m.audio,
              'read': m.read,
              'edited': m.edited,
              'client_id': m.clientId,
              'created_at': m.createdAt?.toIso8601String(),
            })
        .toList();
    await prefs.setString('$_prefix$username', jsonEncode(rows));
  }

  static Future<List<ChatMessage>> loadMessages(String username) async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString('$_prefix$username');
    if (raw == null || raw.isEmpty) return const [];
    try {
      final rows = jsonDecode(raw) as List;
      return rows.map((e) => ChatMessage.fromJson(Map<String, dynamic>.from(e as Map))).toList();
    } catch (_) {
      return const [];
    }
  }
}
