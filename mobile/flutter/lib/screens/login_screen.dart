import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _login = TextEditingController();
  final _password = TextEditingController();
  final _answer = TextEditingController();
  Challenge? _challenge;
  String? _error;
  bool _busy = false;
  bool _loadingChallenge = true;

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _loadChallenge();
  }

  @override
  void dispose() {
    _login.dispose();
    _password.dispose();
    _answer.dispose();
    super.dispose();
  }

  Future<void> _loadChallenge() async {
    final api = AppScope.of(context).api;
    setState(() => _loadingChallenge = true);
    try {
      final challenge = await api.challenge();
      if (!mounted) return;
      setState(() {
        _challenge = challenge;
        _loadingChallenge = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loadingChallenge = false;
        _error = '$e';
      });
    }
  }

  Future<void> _submit() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final login = _login.text.trim();
    final password = _password.text;
    final answer = int.tryParse(_answer.text.trim());
    if (login.isEmpty || password.isEmpty) {
      setState(() => _error = t('emailOrUser'));
      return;
    }
    if (answer == null || _challenge == null) {
      setState(() => _error = t('mathCheck'));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final user = await state.api.login(
        login: login,
        password: password,
        challenge: _challenge!.token,
        captcha: answer,
      );
      await state.signedInAs(user);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = e.message;
      });
      await _loadChallenge();
      _answer.clear();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = '$e';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      body: AuroraBackground(
        child: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(24),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 420),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Align(
                      alignment: AlignmentDirectional.centerEnd,
                      child: SegmentedButton<String>(
                        showSelectedIcon: false,
                        style: const ButtonStyle(visualDensity: VisualDensity.compact),
                        segments: [
                          ButtonSegment(value: 'ar', label: Text(t('arabic'))),
                          ButtonSegment(value: 'en', label: Text(t('english'))),
                        ],
                        selected: {state.lang},
                        onSelectionChanged: (v) => state.setLang(v.first),
                      ),
                    ),
                    const SizedBox(height: 28),
                    Container(
                      width: 78,
                      height: 78,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(24),
                        gradient: const LinearGradient(colors: [WasalColors.accent, WasalColors.accentSoft]),
                      ),
                      child: const Icon(Icons.forum_rounded, size: 40, color: Colors.white),
                    ),
                    const SizedBox(height: 18),
                    Text(
                      t('app'),
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w800),
                    ),
                    Text(
                      t('tagline'),
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: scheme.onSurface.withValues(alpha: 0.7)),
                    ),
                    const SizedBox(height: 28),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(18),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            TextField(
                              controller: _login,
                              textInputAction: TextInputAction.next,
                              decoration: InputDecoration(
                                labelText: t('emailOrUser'),
                                prefixIcon: const Icon(Icons.person_outline_rounded),
                              ),
                            ),
                            const SizedBox(height: 12),
                            TextField(
                              controller: _password,
                              obscureText: true,
                              textInputAction: TextInputAction.next,
                              decoration: InputDecoration(
                                labelText: t('password'),
                                prefixIcon: const Icon(Icons.lock_outline_rounded),
                              ),
                            ),
                            const SizedBox(height: 18),
                            Row(
                              children: [
                                Icon(Icons.shield_outlined, size: 18, color: scheme.primary),
                                const SizedBox(width: 8),
                                Text(t('mathCheck'), style: Theme.of(context).textTheme.labelLarge),
                              ],
                            ),
                            const SizedBox(height: 8),
                            Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    _loadingChallenge ? t('loading') : (_challenge?.question ?? '—'),
                                    style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                                  ),
                                ),
                                SizedBox(
                                  width: 110,
                                  child: TextField(
                                    controller: _answer,
                                    keyboardType: TextInputType.number,
                                    textAlign: TextAlign.center,
                                    decoration: InputDecoration(hintText: t('answer')),
                                    onSubmitted: (_) => _submit(),
                                  ),
                                ),
                                IconButton(
                                  onPressed: _loadingChallenge ? null : _loadChallenge,
                                  icon: const Icon(Icons.refresh_rounded),
                                  tooltip: t('retry'),
                                ),
                              ],
                            ),
                            if (_error != null) ...[
                              const SizedBox(height: 12),
                              Text(_error!, style: TextStyle(color: scheme.error)),
                            ],
                            const SizedBox(height: 18),
                            FilledButton(
                              onPressed: _busy ? null : _submit,
                              child: _busy
                                  ? const SizedBox(
                                      width: 22,
                                      height: 22,
                                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                    )
                                  : Text(t('signIn')),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
