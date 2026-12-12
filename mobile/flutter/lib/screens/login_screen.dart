import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import 'two_factor_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _login = TextEditingController();
  final _password = TextEditingController();
  final _answer = TextEditingController();
  final _name = TextEditingController();
  final _username = TextEditingController();
  final _email = TextEditingController();

  Challenge? _challenge;
  String? _error;
  bool _busy = false;
  bool _loadingChallenge = true;
  bool _signUp = false;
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
    _name.dispose();
    _username.dispose();
    _email.dispose();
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
        _error = errorText(e);
      });
    }
  }

  Future<void> _submit() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final answer = int.tryParse(_answer.text.trim());
    if (_challenge == null || answer == null) {
      setState(() => _error = t('mathCheck'));
      return;
    }
    if (_password.text.isEmpty) {
      setState(() => _error = t('password'));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      Author user;
      if (_signUp) {
        if (_name.text.trim().isEmpty || _username.text.trim().isEmpty || _email.text.trim().isEmpty) {
          setState(() {
            _busy = false;
            _error = t('name');
          });
          return;
        }
        user = await state.api.register(
          name: _name.text.trim(),
          username: _username.text.trim(),
          email: _email.text.trim(),
          password: _password.text,
          challenge: _challenge!.token,
          captcha: answer,
        );
      } else {
        try {
          user = await state.api.login(
            login: _login.text.trim(),
            password: _password.text,
            challenge: _challenge!.token,
            captcha: answer,
          );
        } on TwoFactorChallenge catch (pending) {
          // The password was right, the account wants a code: the code screen
          // hands back the signed-in account, or nothing if it is not them.
          if (!mounted) return;
          final signed = await Navigator.of(context).push<Author>(
            MaterialPageRoute(builder: (_) => TwoFactorScreen.challenge(challenge: pending.challenge)),
          );
          if (signed == null) {
            if (!mounted) return;
            setState(() => _busy = false);
            await _loadChallenge();
            _answer.clear();
            return;
          }
          user = signed;
        }
      }
      if (_signUp) state.pendingOnboarding = true;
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
        _error = errorText(e);
      });
    }
  }

  void _switchMode() {
    setState(() {
      _signUp = !_signUp;
      _error = null;
      _answer.clear();
    });
  }

  /// There is no mailer on the free plan, so a forgotten password asks the admin
  /// for a temporary one instead of promising an email that never arrives.
  Future<void> _forgotPassword() async {
    final controller = TextEditingController();
    final asked = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(T(AppScope.of(context).lang)('forgotPassword')),
        content: TextField(
          controller: controller,
          autofocus: true,
          decoration: InputDecoration(hintText: T(AppScope.of(context).lang)('forgotHint')),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: Text(T(AppScope.of(context).lang)('cancel'))),
          FilledButton(onPressed: () => Navigator.pop(context, controller.text.trim()), child: Text(T(AppScope.of(context).lang)('sendRequest'))),
        ],
      ),
    );

    if (asked == null || asked.isEmpty || !mounted) return;

    try {
      final message = await AppScope.of(context).api.requestPasswordReset(asked);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      body: SafeArea(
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
                  const SizedBox(height: 22),
                  const Center(child: AppLogo(size: 84)),
                  const SizedBox(height: 20),
                  const Center(child: Wordmark(size: 34)),
                  const SizedBox(height: 6),
                  Text(
                    t('tagline'),
                    textAlign: TextAlign.center,
                    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                          fontSize: 13.5,
                          color: scheme.onSurface.withValues(alpha: 0.62),
                        ),
                  ),
                  const SizedBox(height: 26),
                  GlassCard(
                    radius: 28,
                    padding: const EdgeInsets.all(18),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(
                            _signUp ? t('signUp') : t('login'),
                            style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                          ),
                          const SizedBox(height: 12),
                          if (_signUp) ...[
                            TextField(
                              controller: _name,
                              textInputAction: TextInputAction.next,
                              decoration: InputDecoration(
                                labelText: t('name'),
                                prefixIcon: const Icon(Icons.badge_outlined),
                              ),
                            ),
                            const SizedBox(height: 10),
                            TextField(
                              controller: _username,
                              textInputAction: TextInputAction.next,
                              decoration: InputDecoration(
                                labelText: t('username'),
                                prefixIcon: const Icon(Icons.alternate_email_rounded),
                              ),
                            ),
                            const SizedBox(height: 10),
                            TextField(
                              controller: _email,
                              keyboardType: TextInputType.emailAddress,
                              textInputAction: TextInputAction.next,
                              decoration: InputDecoration(
                                labelText: t('email'),
                                prefixIcon: const Icon(Icons.mail_outline_rounded),
                              ),
                            ),
                          ] else
                            TextField(
                              controller: _login,
                              textInputAction: TextInputAction.next,
                              decoration: InputDecoration(
                                labelText: t('emailOrUser'),
                                prefixIcon: const Icon(Icons.person_outline_rounded),
                              ),
                            ),
                          const SizedBox(height: 10),
                          TextField(
                            controller: _password,
                            obscureText: true,
                            textInputAction: TextInputAction.next,
                            decoration: InputDecoration(
                              labelText: t('password'),
                              prefixIcon: const Icon(Icons.lock_outline_rounded),
                            ),
                          ),
                          const SizedBox(height: 16),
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
                          const SizedBox(height: 16),
                          DecoratedBox(
                            decoration: BoxDecoration(
                              gradient: WasalGradients.brand,
                              borderRadius: BorderRadius.circular(18),
                              boxShadow: [
                                BoxShadow(
                                  color: WasalColors.accent.withValues(alpha: 0.45),
                                  blurRadius: 20,
                                  offset: const Offset(0, 8),
                                ),
                              ],
                            ),
                            child: FilledButton(
                              onPressed: _busy ? null : _submit,
                              style: FilledButton.styleFrom(
                                backgroundColor: Colors.transparent,
                                shadowColor: Colors.transparent,
                                foregroundColor: Colors.white,
                              ),
                              child: _busy
                                  ? const SizedBox(
                                      width: 22,
                                      height: 22,
                                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                    )
                                  : Text(_signUp ? t('createAccount') : t('signIn')),
                            ),
                          ),
                          const SizedBox(height: 4),
                          TextButton(
                            onPressed: _busy ? null : _switchMode,
                            child: Text(_signUp ? t('haveAccount') : t('noAccount')),
                          ),
                          if (!_signUp)
                            TextButton(
                              onPressed: _busy ? null : _forgotPassword,
                              child: Text(t('forgotPassword')),
                            ),
                        ],
                      ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
