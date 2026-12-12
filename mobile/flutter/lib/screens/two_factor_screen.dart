import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';

/// The second step, in two shapes:
///
/// * [TwoFactorScreen.challenge] after a password that was right: the code is
///   what turns the pending sign-in into a token.
/// * [TwoFactorScreen.manage] from settings: turn it on, keep the recovery
///   sheet, or turn it off with the password.
class TwoFactorScreen extends StatefulWidget {
  const TwoFactorScreen.challenge({super.key, required String this.challenge}) : manage = false;

  const TwoFactorScreen.manage({super.key})
      : challenge = null,
        manage = true;

  final String? challenge;
  final bool manage;

  @override
  State<TwoFactorScreen> createState() => _TwoFactorScreenState();
}

class _TwoFactorScreenState extends State<TwoFactorScreen> {
  final _code = TextEditingController();
  final _password = TextEditingController();

  String? _secret;
  String? _otpauth;
  List<String> _recovery = const [];
  String? _error;
  bool _busy = false;
  bool _on = false;

  bool get _challengeMode => !widget.manage;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (widget.manage) _loadStatus();
  }

  @override
  void dispose() {
    _code.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _loadStatus() async {
    try {
      final settings = await AppScope.of(context).api.settings();
      if (!mounted) return;
      setState(() => _on = settings.twoFactor);
    } catch (_) {
      // The section still works without the flag: the buttons answer.
    }
  }

  Future<void> _submitCode() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final code = _code.text.trim();
    if (code.isEmpty || _busy) return;

    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      if (_challengeMode) {
        final user = await state.api.twoFactor(challenge: widget.challenge!, code: code);
        if (!mounted) return;
        Navigator.of(context).pop(user);
        return;
      }

      final codes = await state.api.twoFactorConfirm(code);
      if (!mounted) return;
      setState(() {
        _recovery = codes;
        _on = true;
        _secret = null;
        _otpauth = null;
        _code.clear();
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _error = t('actionFailed'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _startSetup() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final setup = await state.api.twoFactorSetup();
      if (!mounted) return;
      setState(() {
        _secret = setup.secret;
        _otpauth = setup.otpauth;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _error = t('actionFailed'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _turnOff() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final password = _password.text;
    if (password.isEmpty || _busy) return;

    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.api.twoFactorDisable(password);
      _password.clear();
      if (!mounted) return;
      setState(() {
        _on = false;
        _recovery = const [];
      });
      messenger.showSnackBar(SnackBar(content: Text(t('twoFactorOff'))));
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _error = t('actionFailed'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _newRecoveryCodes() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final password = _password.text;
    if (password.isEmpty || _busy) return;

    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final codes = await state.api.twoFactorRecoveryCodes(password);
      if (!mounted) return;
      setState(() => _recovery = codes);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _error = t('actionFailed'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: Column(
        children: [
          SafeArea(
            bottom: false,
            child: ScreenHeader(title: _challengeMode ? t('twoFactorStep') : t('twoFactor')),
          ),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                Text(
                  _challengeMode ? t('twoFactorChallengeHint') : t('twoFactorHint'),
                  style: TextStyle(fontSize: 12.5, color: scheme.onSurface.withValues(alpha: 0.7)),
                ),
                const SizedBox(height: 14),
                if (_error != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: Text(_error!, style: TextStyle(color: scheme.error, fontSize: 12.5)),
                  ),
                if (_challengeMode || (_secret != null)) _codeField(t),
                if (!_challengeMode) ..._manageBody(t, scheme),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _codeField(T t) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextField(
          controller: _code,
          autofocus: true,
          keyboardType: TextInputType.number,
          inputFormatters: [FilteringTextInputFormatter.digitsOnly],
          textDirection: TextDirection.ltr,
          decoration: InputDecoration(hintText: t('twoFactorCode'), isDense: true, border: const OutlineInputBorder()),
          onSubmitted: (_) => _submitCode(),
        ),
        const SizedBox(height: 10),
        FilledButton.icon(
          onPressed: _busy ? null : _submitCode,
          icon: const Icon(Icons.shield_rounded, size: 18),
          label: Text(_challengeMode ? t('signIn') : t('twoFactorTurnOn')),
        ),
      ],
    );
  }

  List<Widget> _manageBody(T t, ColorScheme scheme) {
    final children = <Widget>[];

    if (_recovery.isNotEmpty) {
      children.add(_card(
        t('twoFactorRecovery'),
        t('twoFactorRecoveryHint'),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final code in _recovery)
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                decoration: BoxDecoration(
                  color: scheme.surface.withValues(alpha: 0.4),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Text(code, textDirection: TextDirection.ltr, style: const TextStyle(fontFamily: 'monospace')),
              ),
          ],
        ),
        scheme,
      ));
    }

    if (_secret != null && _otpauth != null) {
      children.add(_card(
        t('twoFactorScan'),
        t('twoFactorScanHint'),
        Column(
          children: [
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(14)),
              child: QrImageView(data: _otpauth!, size: 190),
            ),
            const SizedBox(height: 10),
            SelectableText(_secret!, textDirection: TextDirection.ltr, textAlign: TextAlign.center),
          ],
        ),
        scheme,
      ));
    }

    if (!_on && _secret == null) {
      children.add(_card(
        t('twoFactor'),
        t('twoFactorHint'),
        FilledButton.icon(
          onPressed: _busy ? null : _startSetup,
          icon: const Icon(Icons.shield_rounded, size: 18),
          label: Text(t('twoFactorTurnOn')),
        ),
        scheme,
      ));
    }

    if (_on) {
      children.add(_card(
        t('twoFactorManage'),
        t('twoFactorOffHint'),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            TextField(
              controller: _password,
              obscureText: true,
              textDirection: TextDirection.ltr,
              decoration: InputDecoration(hintText: t('password'), isDense: true, border: const OutlineInputBorder()),
            ),
            const SizedBox(height: 10),
            OutlinedButton.icon(
              onPressed: _busy ? null : _newRecoveryCodes,
              icon: const Icon(Icons.refresh_rounded, size: 18),
              label: Text(t('twoFactorNewCodes')),
            ),
            const SizedBox(height: 8),
            TextButton.icon(
              onPressed: _busy ? null : _turnOff,
              icon: Icon(Icons.lock_open_rounded, size: 18, color: scheme.error),
              label: Text(t('twoFactorTurnOff'), style: TextStyle(color: scheme.error)),
            ),
          ],
        ),
        scheme,
      ));
    }

    return children;
  }

  Widget _card(String title, String body, Widget child, ColorScheme scheme) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: scheme.surface.withValues(alpha: 0.35),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: scheme.outlineVariant.withValues(alpha: 0.35)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          Text(body, style: TextStyle(fontSize: 12, color: scheme.onSurface.withValues(alpha: 0.65))),
          const SizedBox(height: 12),
          child,
        ],
      ),
    );
  }
}
