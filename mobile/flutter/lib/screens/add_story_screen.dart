import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../app_state.dart';
import '../upload_queue.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';

/// Compose a story: a photo, a short video, or just words, with the same
/// audience choices the website offers.
class AddStoryScreen extends StatefulWidget {
  const AddStoryScreen({super.key});

  @override
  State<AddStoryScreen> createState() => _AddStoryScreenState();
}

class _AddStoryScreenState extends State<AddStoryScreen> {
  final _caption = TextEditingController();
  String _audience = 'everyone';
  String? _imagePath;
  String? _videoPath;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _caption.dispose();
    super.dispose();
  }

  Future<void> _pickImage() async {
    final picked = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1600, imageQuality: 88);
    if (picked == null || !mounted) return;
    setState(() {
      _imagePath = picked.path;
      _videoPath = null;
    });
  }

  Future<void> _pickVideo() async {
    final picked = await ImagePicker().pickVideo(source: ImageSource.gallery, maxDuration: const Duration(seconds: 30));
    if (picked == null || !mounted) return;
    setState(() {
      _videoPath = picked.path;
      _imagePath = null;
    });
  }

  Future<void> _publish() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final body = _caption.text.trim();

    if (_imagePath == null && _videoPath == null && body.isEmpty) {
      setState(() => _error = t('storyHint'));
      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });

    // The story uploads behind him: the editor closes now, the story appears
    // when the background lane finishes, and a failure offers a retry.
    final imagePath = _imagePath;
    final videoPath = _videoPath;
    final audience = _audience;
    Navigator.of(context).pop(true);
    UploadQueue.instance.add(
      label: '${t('story')} · ${t('uploading')}',
      run: () => state.api.createStory(
        body: body,
        imagePath: imagePath,
        videoPath: videoPath,
        audience: audience,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final hasMedia = _imagePath != null || _videoPath != null;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: SafeArea(
        child: Column(
          children: [
            ScreenHeader(
              title: t('newStory'),
              leading: GlassIconButton(
                icon: Icons.close_rounded,
                onPressed: () => Navigator.of(context).maybePop(),
                tooltip: t('cancel'),
              ),
            ),
            Expanded(
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                children: [
                  GlassCard(
                    radius: 26,
                    padding: const EdgeInsets.all(14),
                    child: AspectRatio(
                      aspectRatio: 3 / 4,
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(20),
                        child: _preview(t),
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: _PickButton(
                          icon: Icons.image_outlined,
                          label: t('addPhoto'),
                          selected: _imagePath != null,
                          onTap: _busy ? null : _pickImage,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: _PickButton(
                          icon: Icons.videocam_outlined,
                          label: t('addVideo'),
                          selected: _videoPath != null,
                          onTap: _busy ? null : _pickVideo,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  GlassCard(
                    radius: 22,
                    padding: const EdgeInsets.all(14),
                    child: TextField(
                      controller: _caption,
                      minLines: 2,
                      maxLines: 4,
                      maxLength: 500,
                      enabled: !_busy,
                      decoration: InputDecoration(hintText: t('storyHint'), border: InputBorder.none, counterText: ''),
                    ),
                  ),
                  const SizedBox(height: 14),
                  GlassCard(
                    radius: 22,
                    padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            const Icon(Icons.visibility_outlined, size: 18),
                            const SizedBox(width: 8),
                            Text(t('audience'), style: Theme.of(context).textTheme.titleSmall),
                          ],
                        ),
                        const SizedBox(height: 10),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            for (final option in const ['everyone', 'followers', 'close'])
                              _AudienceChip(
                                label: switch (option) {
                                  'followers' => t('audienceFollowers'),
                                  'close' => t('audienceClose'),
                                  _ => t('audienceEveryone'),
                                },
                                icon: switch (option) {
                                  'followers' => Icons.people_outline_rounded,
                                  'close' => Icons.star_border_rounded,
                                  _ => Icons.public_rounded,
                                },
                                selected: _audience == option,
                                onTap: _busy ? null : () => setState(() => _audience = option),
                              ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        Text(t('storyExpiryHint'), style: Theme.of(context).textTheme.bodySmall?.copyWith(color: ink(context, 0.7))),
                      ],
                    ),
                  ),
                  if (_error != null) ...[
                    const SizedBox(height: 12),
                    Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
                  ],
                  const SizedBox(height: 18),
                  SizedBox(
                    height: 52,
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(18),
                        gradient: WasalGradients.brand,
                        boxShadow: [BoxShadow(color: WasalColors.accent.withValues(alpha: 0.4), blurRadius: 20, offset: const Offset(0, 8))],
                      ),
                      child: FilledButton(
                        onPressed: _busy ? null : _publish,
                        style: FilledButton.styleFrom(
                          backgroundColor: Colors.transparent,
                          shadowColor: Colors.transparent,
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
                        ),
                        child: _busy
                            ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                            : Row(
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  const Icon(Icons.bolt_rounded, size: 20),
                                  const SizedBox(width: 8),
                                  Text(t('publishStory'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                                ],
                              ),
                      ),
                    ),
                  ),
                  if (!hasMedia && _caption.text.trim().isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 10),
                      child: Text(
                        t('storyHint'),
                        textAlign: TextAlign.center,
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: ink(context, 0.55)),
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _preview(T t) {
    if (_imagePath != null) {
      return Image.file(File(_imagePath!), fit: BoxFit.cover);
    }
    if (_videoPath != null) {
      return Container(
        color: const Color(0xFF141221),
        alignment: Alignment.center,
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const Icon(Icons.play_circle_fill_rounded, size: 58, color: Colors.white),
            const SizedBox(height: 10),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 18),
              child: Text(
                _videoPath!.split('/').last,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: Colors.white70, fontSize: 12),
              ),
            ),
          ],
        ),
      );
    }
    return Container(
      decoration: const BoxDecoration(gradient: WasalGradients.cool),
      alignment: Alignment.center,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          const Icon(Icons.auto_awesome_rounded, size: 46, color: Colors.white),
          const SizedBox(height: 12),
          Text(
            t('newStory'),
            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 17),
          ),
        ],
      ),
    );
  }
}

class _PickButton extends StatelessWidget {
  const _PickButton({required this.icon, required this.label, required this.selected, required this.onTap});

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Pressable(
      onTap: onTap ?? () {},
      radius: 18,
      child: GlassCard(
        radius: 18,
        padding: const EdgeInsets.symmetric(vertical: 13, horizontal: 12),
        tint: selected ? WasalColors.accent.withValues(alpha: 0.28) : null,
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(icon, size: 19, color: selected ? Colors.white : ink(context, 0.7)),
            const SizedBox(width: 8),
            Text(label, style: TextStyle(fontWeight: FontWeight.w700, color: selected ? Colors.white : ink(context, 0.7))),
          ],
        ),
      ),
    );
  }
}

class _AudienceChip extends StatelessWidget {
  const _AudienceChip({required this.label, required this.icon, required this.selected, required this.onTap});

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 180),
        padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 9),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(999),
          gradient: selected ? WasalGradients.brand : null,
          color: selected ? null : glassFill(context),
          border: Border.all(color: selected ? Colors.transparent : glassLine(context)),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 15, color: selected ? Colors.white : ink(context, 0.8)),
            const SizedBox(width: 6),
            Text(label,
                style: TextStyle(
                    fontSize: 12.5, fontWeight: FontWeight.w700, color: selected ? Colors.white : ink(context, 0.8))),
          ],
        ),
      ),
    );
  }
}
