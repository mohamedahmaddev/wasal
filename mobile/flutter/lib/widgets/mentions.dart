import 'dart:async';

import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../models.dart';
import '../screens/hashtag_screen.dart';
import '../strings.dart';
import '../theme.dart';

/// The word being typed after an @, or null when the caret is not inside one.
String? mentionPrefix(String text, int caret) {
  if (caret < 0 || caret > text.length) return null;
  final before = text.substring(0, caret);
  final at = before.lastIndexOf('@');
  if (at < 0) return null;
  if (at > 0 && !RegExp(r'[\s\n]').hasMatch(before[at - 1])) return null;
  final word = before.substring(at + 1);
  if (word.contains(RegExp(r'[\s\n]'))) return null;
  return word;
}

/// Replaces the half-typed @word with the picked username.
void insertMention(TextEditingController controller, String username) {
  final text = controller.text;
  final caret = controller.selection.baseOffset >= 0 ? controller.selection.baseOffset : text.length;
  final before = text.substring(0, caret);
  final at = before.lastIndexOf('@');
  if (at < 0) {
    controller.text = '$text@$username ';
    return;
  }
  final rest = text.substring(caret);
  final next = '${text.substring(0, at)}@$username $rest';
  controller.value = TextEditingValue(
    text: next,
    selection: TextSelection.collapsed(offset: at + username.length + 2),
  );
}

/// Small suggestion strip shown while the user types a mention.
class MentionBar extends StatelessWidget {
  const MentionBar({super.key, required this.people, required this.onPick, required this.t});

  final List<Author> people;
  final void Function(Author) onPick;
  final T t;

  @override
  Widget build(BuildContext context) {
    if (people.isEmpty) return const SizedBox.shrink();
    final scheme = Theme.of(context).colorScheme;
    return SizedBox(
      height: 46,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 12),
        itemCount: people.length,
        separatorBuilder: (_, __) => const SizedBox(width: 8),
        itemBuilder: (context, i) {
          final p = people[i];
          return InkWell(
            borderRadius: BorderRadius.circular(20),
            onTap: () => onPick(p),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: scheme.primary.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(20),
              ),
              child: Row(
                children: [
                  Icon(Icons.alternate_email_rounded, size: 14, color: scheme.primary),
                  const SizedBox(width: 4),
                  Text(
                    p.username,
                    style: TextStyle(fontSize: 12.5, color: scheme.primary, fontWeight: FontWeight.w600),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Debounced loader so typing @sara does not fire a request per keystroke.
class MentionFinder {
  MentionFinder(this.api);

  final ApiClient api;
  Timer? _timer;
  List<Author> people = const [];
  void Function()? onChanged;

  void query(String? prefix) {
    _timer?.cancel();
    if (prefix == null) {
      if (people.isNotEmpty) {
        people = const [];
        onChanged?.call();
      }
      return;
    }
    _timer = Timer(const Duration(milliseconds: 220), () async {
      try {
        final rows = await api.mentions(prefix);
        people = rows;
        onChanged?.call();
      } catch (_) {
        // a failed suggestion lookup should never block typing
      }
    });
  }

  void dispose() => _timer?.cancel();
}

/// Post and comment bodies with @username highlighted and tappable.
class MentionText extends StatelessWidget {
  const MentionText(this.text, {super.key, this.style, this.onTapUser, this.onTapTag, this.maxLines});

  final String text;
  final TextStyle? style;
  final void Function(String username)? onTapUser;

  /// Tapping a #tag hands over its name in lower case, the way the API stores it.
  final void Function(String tag)? onTapTag;
  final int? maxLines;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final spans = <InlineSpan>[];
    final regex = RegExp(r'@([A-Za-z0-9_\.]+)|#([\p{L}\p{N}_]+)', unicode: true);
    var last = 0;
    for (final m in regex.allMatches(text)) {
      if (m.start > last) spans.add(TextSpan(text: text.substring(last, m.start)));
      final username = m.group(1);
      final tag = m.group(2);
      if (username != null) {
        spans.add(
          TextSpan(
            text: '@$username',
            style: TextStyle(color: scheme.primary, fontWeight: FontWeight.w600),
            recognizer: onTapUser == null
                ? null
                : (TapGestureRecognizer()..onTap = () => onTapUser!(username)),
          ),
        );
      } else if (tag != null) {
        spans.add(
          TextSpan(
            text: '#$tag',
            style: TextStyle(color: scheme.primary, fontWeight: FontWeight.w600),
            // Every #tag opens its page, whether or not the caller passed a
            // handler; the website has always worked that way.
            recognizer: TapGestureRecognizer()
              ..onTap = () {
                final name = tag.toLowerCase();
                final handler = onTapTag;
                if (handler != null) {
                  handler(name);
                } else {
                  Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => HashtagScreen(name: name)),
                  );
                }
              },
          ),
        );
      }
      last = m.end;
    }
    if (last < text.length) spans.add(TextSpan(text: text.substring(last)));

    return Text.rich(
      TextSpan(style: style, children: spans),
      maxLines: maxLines,
      overflow: maxLines == null ? TextOverflow.clip : TextOverflow.ellipsis,
    );
  }
}
