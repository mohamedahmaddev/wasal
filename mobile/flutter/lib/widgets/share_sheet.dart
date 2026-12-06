import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:share_plus/share_plus.dart';
import 'package:url_launcher/url_launcher.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';

/// The share sheet with the apps people actually use here, plus the phone's own
/// sheet for everything else. A share that only opens the system list makes the
/// user hunt for WhatsApp every time.
Future<void> showWasalShareSheet(
  BuildContext context, {
  required String link,
  String? text,
  void Function(String message)? onToast,
}) async {
  final t = T(AppScope.of(context).lang);
  final words = (text == null || text.trim().isEmpty) ? link : '$text\n$link';

  Future<void> open(String url) async {
    try {
      final ok = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
      if (!ok) throw Exception('no app');
    } catch (_) {
      onToast?.call(t('shareNoApp'));
    }
  }

  final picked = await showModalBottomSheet<String>(
    context: context,
    backgroundColor: Colors.transparent,
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        // The glass gradient is see-through by design; over a post it needs a
        // solid base so the labels stay readable.
        child: Material(
          color: Theme.of(ctx).colorScheme.surface,
          borderRadius: BorderRadius.circular(26),
          clipBehavior: Clip.antiAlias,
          child: GlassCard(
          radius: 26,
          padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(6, 0, 6, 10),
                child: Text(t('shareTo'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
              ),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  _ShareTarget(
                    label: 'WhatsApp',
                    color: const Color(0xFF25D366),
                    icon: Icons.chat_bubble_rounded,
                    onTap: () => Navigator.of(ctx).pop('whatsapp'),
                  ),
                  _ShareTarget(
                    label: 'Facebook',
                    color: const Color(0xFF1877F2),
                    icon: Icons.facebook_rounded,
                    onTap: () => Navigator.of(ctx).pop('facebook'),
                  ),
                  _ShareTarget(
                    label: 'X',
                    color: const Color(0xFF111111),
                    icon: Icons.alternate_email_rounded,
                    onTap: () => Navigator.of(ctx).pop('x'),
                  ),
                  _ShareTarget(
                    label: 'Telegram',
                    color: const Color(0xFF2AABEE),
                    icon: Icons.send_rounded,
                    onTap: () => Navigator.of(ctx).pop('telegram'),
                  ),
                ],
              ),
              const SizedBox(height: 6),
              _MenuRow(
                icon: Icons.link_rounded,
                label: t('copyLink'),
                onTap: () => Navigator.of(ctx).pop('copy'),
              ),
              _MenuRow(
                icon: Icons.more_horiz_rounded,
                label: t('shareMore'),
                onTap: () => Navigator.of(ctx).pop('system'),
              ),
            ],
          ),
        ),
        ),
      ),
    ),
  );

  if (picked == null || !context.mounted) return;

  switch (picked) {
    case 'whatsapp':
      await open('whatsapp://send?text=${Uri.encodeComponent(words)}');
      break;
    case 'facebook':
      await open('https://www.facebook.com/sharer/sharer.php?u=${Uri.encodeComponent(link)}');
      break;
    case 'x':
      await open('https://twitter.com/intent/tweet?text=${Uri.encodeComponent(words)}');
      break;
    case 'telegram':
      await open('https://t.me/share/url?url=${Uri.encodeComponent(link)}&text=${Uri.encodeComponent(text ?? '')}');
      break;
    case 'copy':
      await Clipboard.setData(ClipboardData(text: link));
      onToast?.call(t('linkCopied'));
      break;
    case 'system':
      await SharePlus.instance.share(ShareParams(text: words));
      break;
  }
}

class _ShareTarget extends StatelessWidget {
  const _ShareTarget({required this.label, required this.color, required this.icon, required this.onTap});

  final String label;
  final Color color;
  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(18),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 52,
              height: 52,
              decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(18)),
              child: Icon(icon, color: Colors.white, size: 26),
            ),
            const SizedBox(height: 6),
            Text(label, style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600)),
          ],
        ),
      ),
    );
  }
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      dense: true,
      contentPadding: const EdgeInsets.symmetric(horizontal: 6),
      leading: Icon(icon, size: 20),
      title: Text(label, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
      onTap: onTap,
    );
  }
}
