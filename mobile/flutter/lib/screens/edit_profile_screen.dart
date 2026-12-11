import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

class EditProfileScreen extends StatefulWidget {
  const EditProfileScreen({super.key});

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final _name = TextEditingController();
  final _bio = TextEditingController();
  String? _avatarPath;
  String? _coverPath;
  bool _busy = false;
  String? _error;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    final me = AppScope.of(context).me;
    _name.text = me?.name ?? '';
    _bio.text = me?.bio ?? '';
  }

  @override
  void dispose() {
    _name.dispose();
    _bio.dispose();
    super.dispose();
  }

  Future<void> _pick({required bool cover}) async {
    final picked = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1600, imageQuality: 85);
    if (picked == null) return;
    setState(() {
      if (cover) {
        _coverPath = picked.path;
      } else {
        _avatarPath = picked.path;
      }
    });
  }

  Future<void> _save() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    if (_name.text.trim().isEmpty) {
      setState(() => _error = t('name'));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final updated = await state.api.updateMe(
        name: _name.text.trim(),
        bio: _bio.text.trim(),
        avatarPath: _avatarPath,
        coverPath: _coverPath,
      );
      state.me = updated;
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = errorText(e);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final me = state.me;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(
            bottom: false,
            child: ScreenHeader(
              title: t('editProfile'),
              leading: GlassIconButton(
                icon: Icons.arrow_forward_rounded,
                onPressed: () => Navigator.of(context).maybePop(),
              ),
              actions: [
                _busy
                    ? const Padding(
                        padding: EdgeInsets.all(10),
                        child: SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2)),
                      )
                    : FilledButton(
                        onPressed: _save,
                        style: FilledButton.styleFrom(
                          minimumSize: const Size(0, 40),
                          padding: const EdgeInsets.symmetric(horizontal: 18),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
                        ),
                        child: Text(t('save')),
                      ),
              ],
            ),
          ),
          Expanded(
            child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Center(
            child: Column(
              children: [
                Avatar(author: me, size: 96),
                TextButton.icon(
                  onPressed: () => _pick(cover: false),
                  icon: const Icon(Icons.photo_camera_outlined),
                  label: Text(t('changePhoto')),
                ),
                TextButton.icon(
                  onPressed: () => _pick(cover: true),
                  icon: const Icon(Icons.wallpaper_rounded),
                  label: Text(t('changeCover')),
                ),
                if (_avatarPath != null || _coverPath != null)
                  Text(
                    _coverPath != null ? t('coverReady') : t('photoReady'),
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _name,
            decoration: InputDecoration(labelText: t('name'), prefixIcon: const Icon(Icons.badge_outlined)),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _bio,
            minLines: 3,
            maxLines: 5,
            maxLength: 500,
            decoration: InputDecoration(labelText: t('bio'), hintText: t('emptyBio')),
          ),
          if (_error != null) Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          const SizedBox(height: 8),
          FilledButton.icon(
            onPressed: _busy ? null : _save,
            icon: const Icon(Icons.check_rounded),
            label: Text(t('save')),
          ),
        ],
            ),
          ),
        ],
      ),
    );
  }
}
