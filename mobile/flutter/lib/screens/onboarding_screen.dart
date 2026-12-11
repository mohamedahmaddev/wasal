import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../widgets/common.dart';
import '../api/api_client.dart';

/// The app's half of the welcome screen: a photo, a line about yourself and a
/// few people to follow, so a brand new account does not open on an empty feed.
class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({super.key});

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends State<OnboardingScreen> {
  final _bio = TextEditingController();
  String? _avatarPath;
  List<Author>? _people;
  final Set<String> _selected = {};
  bool _busy = false;
  String? _error;
  bool _started = false;

  @override
  void dispose() {
    _bio.dispose();
    super.dispose();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _bio.text = AppScope.of(context).me?.bio ?? '';
    _load();
  }

  Future<void> _load() async {
    try {
      final rows = await AppScope.of(context).api.suggestedUsers();
      if (!mounted) return;
      setState(() {
        _people = rows;
        _selected
          ..clear()
          ..addAll(rows.map((u) => u.username));
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _pickPhoto() async {
    final picked = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1600, imageQuality: 85);
    if (picked == null) return;
    setState(() => _avatarPath = picked.path);
  }

  Future<void> _finish({bool skip = false}) async {
    final state = AppScope.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      if (!skip) {
        final bio = _bio.text.trim();
        if (bio.isNotEmpty || _avatarPath != null) {
          final me = await state.api.updateMe(bio: bio, avatarPath: _avatarPath);
          state.setMe(me);
        }
        for (final username in _selected.toList()) {
          try {
            await state.api.follow(username);
          } catch (_) {
            // one person failing should not block the rest of the screen
          }
        }
      }
      await state.api.completeOnboarding();
      if (!mounted) return;
      Navigator.of(context).maybePop();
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
    final people = _people ?? const <Author>[];

    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(
              t('welcomeTitle'),
              style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 6),
            Text(t('welcomeSub'), style: Theme.of(context).textTheme.bodyMedium),
            const SizedBox(height: 16),
            Center(
              child: Column(
                children: [
                  Avatar(author: me, size: 96),
                  TextButton.icon(
                    onPressed: _busy ? null : _pickPhoto,
                    icon: const Icon(Icons.photo_camera_outlined),
                    label: Text(t('changePhoto')),
                  ),
                  if (_avatarPath != null) Text(t('photoReady'), style: Theme.of(context).textTheme.bodySmall),
                ],
              ),
            ),
            const SizedBox(height: 8),
            TextField(
              controller: _bio,
              minLines: 2,
              maxLines: 4,
              maxLength: 160,
              decoration: InputDecoration(labelText: t('bio'), hintText: t('onboardingBioHint')),
            ),
            if (people.isNotEmpty) ...[
              const SizedBox(height: 8),
              SectionTitle(t('followPeople')),
              for (final person in people)
                CheckboxListTile(
                  value: _selected.contains(person.username),
                  onChanged: _busy
                      ? null
                      : (on) => setState(() {
                            if (on == true) {
                              _selected.add(person.username);
                            } else {
                              _selected.remove(person.username);
                            }
                          }),
                  secondary: Avatar(author: person, size: 40),
                  title: Text(person.name),
                  subtitle: Text('@${person.username}', textDirection: TextDirection.ltr),
                  controlAffinity: ListTileControlAffinity.trailing,
                  contentPadding: EdgeInsets.zero,
                ),
            ],
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
              ),
            const SizedBox(height: 12),
            FilledButton.icon(
              onPressed: _busy ? null : () => _finish(),
              icon: const Icon(Icons.check_rounded),
              label: Text(t('letsStart')),
            ),
            TextButton(
              onPressed: _busy ? null : () => _finish(skip: true),
              child: Text(t('later')),
            ),
          ],
        ),
      ),
    );
  }
}
