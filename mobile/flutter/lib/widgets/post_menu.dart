import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:share_plus/share_plus.dart';

import 'share_sheet.dart';
import 'common.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';

/// The site root follows the API host, so a move never leaves a dead link
/// baked into a share message.
String get wasalWebBase => ApiClient().webBase;

/// The three-dot menu on a post: every action that applies to it, and the
/// destructive one only after a confirmation.
Future<void> showPostMenu(
  BuildContext context,
  Post post, {
  VoidCallback? onChanged,
  VoidCallback? onDeleted,
}) async {
  final state = AppScope.of(context);
  final t = T(state.lang);
  final mine = post.author?.username == state.me?.username;
  final link = '$wasalWebBase/posts/${post.id}';

  final action = await showModalBottomSheet<String>(
    context: context,
    backgroundColor: Colors.transparent,
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: GlassCard(
          radius: 26,
          padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (mine)
                _MenuTile(icon: Icons.edit_outlined, label: t('edit'), value: 'edit', onPick: (v) => Navigator.of(ctx).pop(v)),
              if (mine)
                _MenuTile(
                  icon: post.pinned ? Icons.push_pin_rounded : Icons.push_pin_outlined,
                  label: post.pinned ? t('unpinPost') : t('pinPost'),
                  value: 'pin',
                  onPick: (v) => Navigator.of(ctx).pop(v),
                ),
              _MenuTile(
                icon: Icons.link_rounded,
                label: t('copyLink'),
                value: 'copy',
                onPick: (v) => Navigator.of(ctx).pop(v),
              ),
              _MenuTile(
                icon: Icons.share_outlined,
                label: t('share'),
                value: 'share',
                onPick: (v) => Navigator.of(ctx).pop(v),
              ),
              if (post.edited)
                _MenuTile(
                  icon: Icons.history_rounded,
                  label: t('editHistory'),
                  value: 'history',
                  onPick: (v) => Navigator.of(ctx).pop(v),
                ),
              _MenuTile(
                icon: Icons.send_outlined,
                label: t('sendToChat'),
                value: 'toChat',
                onPick: (v) => Navigator.of(ctx).pop(v),
              ),
              _MenuTile(
                icon: Icons.bookmark_add_outlined,
                label: t('savePost'),
                value: 'save',
                onPick: (v) => Navigator.of(ctx).pop(v),
              ),
              if (!mine) ...[
                _MenuTile(
                  icon: Icons.format_quote_rounded,
                  label: t('quotePost'),
                  value: 'quote',
                  onPick: (v) => Navigator.of(ctx).pop(v),
                ),
                _MenuTile(
                  icon: Icons.visibility_off_outlined,
                  label: t('hidePost'),
                  value: 'hide',
                  onPick: (v) => Navigator.of(ctx).pop(v),
                ),
                _MenuTile(
                  icon: Icons.flag_outlined,
                  label: t('report'),
                  value: 'report',
                  onPick: (v) => Navigator.of(ctx).pop(v),
                ),
              ],
              if (mine)
                _MenuTile(
                  icon: Icons.archive_outlined,
                  label: t('archivePost'),
                  value: 'archive',
                  onPick: (v) => Navigator.of(ctx).pop(v),
                ),
              // The author, or the admin of the group it was written in.
              if (post.canDelete)
                _MenuTile(
                  icon: Icons.delete_outline_rounded,
                  label: t('delete'),
                  value: 'delete',
                  danger: true,
                  onPick: (v) => Navigator.of(ctx).pop(v),
                ),
            ],
          ),
        ),
      ),
    ),
  );

  if (action == null || !context.mounted) return;

  void toast(String message) {
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  switch (action) {
    case 'copy':
      await Clipboard.setData(ClipboardData(text: link));
      toast(t('linkCopied'));
      break;

    case 'share':
      await showWasalShareSheet(
        context,
        link: link,
        text: post.body,
        onToast: toast,
      );
      break;

    case 'pin':
      try {
        final pinned = await state.api.pinPost(post.id);
        post.pinned = pinned;
        toast(pinned ? t('postPinned') : t('postUnpinned'));
        onChanged?.call();
      } catch (e) {
        toast(errorText(e));
      }
      break;

    case 'save':
      try {
        await state.api.toggleSave(post.id);
        toast(t('savePost'));
        onChanged?.call();
      } catch (e) {
        toast(errorText(e));
      }
      break;

    case 'hide':
      try {
        await state.api.hidePost(post.id);
        toast(t('postHidden'));
        onDeleted?.call();
      } catch (e) {
        toast(errorText(e));
      }
      break;

    case 'history':
      final api = AppScope.of(context).api;
      List<({String body, DateTime? at})> rows;
      try {
        rows = await api.postRevisions(post.id);
      } catch (e) {
        toast(errorText(e));
        return;
      }
      if (!context.mounted) return;
      await showModalBottomSheet<void>(
        context: context,
        backgroundColor: Colors.transparent,
        builder: (ctx) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: GlassCard(
              radius: 26,
              padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
                    child: Text(t('editHistory'), style: Theme.of(ctx).textTheme.titleMedium),
                  ),
                  if (rows.isEmpty)
                    Padding(
                      padding: const EdgeInsets.all(16),
                      child: Text(t('noHistory'), style: Theme.of(ctx).textTheme.bodySmall),
                    )
                  else
                    Flexible(
                      child: ListView.builder(
                        shrinkWrap: true,
                        itemCount: rows.length,
                        itemBuilder: (_, i) => ListTile(
                          dense: true,
                          title: Text(rows[i].body, style: const TextStyle(fontSize: 13, height: 1.4)),
                          subtitle: rows[i].at == null ? null : Text(timeAgo(t, rows[i].at)),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      );
      break;

    case 'toChat':
      final api = AppScope.of(context).api;
      List<Conversation> chats;
      try {
        chats = await api.conversations();
      } catch (e) {
        toast(errorText(e));
        return;
      }
      if (!context.mounted) return;
      final picked = await showModalBottomSheet<Author>(
        context: context,
        backgroundColor: Colors.transparent,
        builder: (ctx) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: GlassCard(
              radius: 26,
              padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
                    child: Text(t('pickChat'), style: Theme.of(ctx).textTheme.titleMedium),
                  ),
                  if (chats.isEmpty)
                    Padding(
                      padding: const EdgeInsets.all(16),
                      child: Text(t('noChatsYet'), style: Theme.of(ctx).textTheme.bodySmall),
                    )
                  else
                    Flexible(
                      child: ListView.builder(
                        shrinkWrap: true,
                        itemCount: chats.length > 12 ? 12 : chats.length,
                        itemBuilder: (_, i) {
                          final partner = chats[i].partner;
                          return ListTile(
                            dense: true,
                            leading: Avatar(author: partner, size: 32),
                            title: Text(partner.name),
                            subtitle: Text('@${partner.username}'),
                            onTap: () => Navigator.of(ctx).pop(partner),
                          );
                        },
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      );
      if (picked == null) return;
      try {
        await api.send(picked.username, link, clientId: 'share-${post.id}-${DateTime.now().microsecondsSinceEpoch}');
        toast(t('postShared'));
      } catch (e) {
        toast(errorText(e));
      }
      break;

    case 'report':
      final category = await showModalBottomSheet<String>(
        context: context,
        backgroundColor: Colors.transparent,
        builder: (ctx) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: GlassCard(
              radius: 26,
              padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  for (final entry in const {
                    'spam': 'سبام أو إعلانات',
                    'harassment': 'تنمّر أو إساءة',
                    'hate': 'كراهية أو تحريض',
                    'nudity': 'محتوى غير لائق',
                    'violence': 'عنف أو تهديد',
                    'fake': 'حساب أو محتوى مزيف',
                    'other': 'سبب تاني',
                  }.entries)
                    ListTile(
                      dense: true,
                      title: Text(entry.value),
                      onTap: () => Navigator.of(ctx).pop(entry.key),
                    ),
                ],
              ),
            ),
          ),
        ),
      );
      if (category == null) return;
      try {
        await state.api.reportPost(post.id, category: category);
        toast(t('reportSent'));
      } catch (e) {
        toast(errorText(e));
      }
      break;

    case 'edit':
      final controller = TextEditingController(text: post.body);
      final newBody = await showDialog<String>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(t('edit')),
          content: TextField(controller: controller, minLines: 3, maxLines: 8, autofocus: true),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(), child: Text(t('cancel'))),
            FilledButton(onPressed: () => Navigator.of(ctx).pop(controller.text.trim()), child: Text(t('save'))),
          ],
        ),
      );
      if (newBody == null || newBody.isEmpty) return;
      try {
        final updated = await state.api.updatePost(post.id, newBody);
        post.body = updated.body;
        toast(t('saved'));
        onChanged?.call();
      } catch (e) {
        toast(errorText(e));
      }
      break;

    case 'quote':
      final controller = TextEditingController();
      final text = await showDialog<String>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(t('quotePost')),
          content: TextField(
            controller: controller,
            autofocus: true,
            maxLines: 3,
            maxLength: 500,
            decoration: InputDecoration(hintText: t('quoteHint')),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(),
              child: Text(t('no')),
            ),
            FilledButton(
              onPressed: () => Navigator.of(ctx).pop(controller.text.trim()),
              child: Text(t('repost')),
            ),
          ],
        ),
      );
      if (text == null || text.isEmpty) return;
      try {
        await state.api.toggleRepost(post.id, caption: text);
        toast(t('repostDone'));
      } catch (_) {
        toast(t('actionFailed'));
      }
      return;

    case 'archive':
      try {
        final archived = await state.api.archivePost(post.id);
        toast(archived ? t('postArchived') : t('postRestored'));
        // An archived post leaves the profile it was sitting on.
        if (archived) onDeleted?.call();
      } catch (_) {
        toast(t('actionFailed'));
      }
      return;

    case 'delete':
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(t('deletePost')),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('no'))),
            FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('yes'))),
          ],
        ),
      );
      if (ok != true) return;
      try {
        await state.api.deletePost(post.id);
        onDeleted?.call();
        toast(t('deleted'));
      } catch (e) {
        toast(errorText(e));
      }
      break;
  }
}

class _MenuTile extends StatelessWidget {
  const _MenuTile({
    required this.icon,
    required this.label,
    required this.value,
    required this.onPick,
    this.danger = false,
  });

  final IconData icon;
  final String label;
  final String value;
  final void Function(String) onPick;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final color = danger ? scheme.error : null;
    return ListTile(
      dense: true,
      leading: Icon(icon, color: color),
      title: Text(label, style: TextStyle(color: color)),
      onTap: () => onPick(value),
    );
  }
}

/// The reason picker shared by every report action: posts, comments, accounts.
/// Returns the category key, or null when the person backs out.
Future<String?> pickReportCategory(BuildContext context) async {
  final t = T(AppScope.of(context).lang);
  const keys = ['reportSpam', 'reportHarass', 'reportHate', 'reportNudity', 'reportViolence', 'reportFake', 'reportOther'];
  final picked = await showModalBottomSheet<String>(
    context: context,
    backgroundColor: Colors.transparent,
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: GlassCard(
          radius: 26,
          padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final key in keys)
                ListTile(dense: true, title: Text(t(key)), onTap: () => Navigator.of(ctx).pop(key)),
            ],
          ),
        ),
      ),
    ),
  );
  return switch (picked) {
    'reportSpam' => 'spam',
    'reportHarass' => 'harassment',
    'reportHate' => 'hate',
    'reportNudity' => 'nudity',
    'reportViolence' => 'violence',
    'reportFake' => 'fake',
    'reportOther' => 'other',
    _ => null,
  };
}
