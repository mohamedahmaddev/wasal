import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../app_state.dart';
import '../strings.dart';
import '../widgets/common.dart';

/// The words that keep posts out of my feed. The website keeps the same list,
/// so a word added here is hidden there too, and the other way round.
class MutedWordsScreen extends StatefulWidget {
  const MutedWordsScreen({super.key});

  @override
  State<MutedWordsScreen> createState() => _MutedWordsScreenState();
}

class _MutedWordsScreenState extends State<MutedWordsScreen> {
  final TextEditingController _field = TextEditingController();
  List<({int id, String word})>? _words;
  String? _error;
  bool _busy = false;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  @override
  void dispose() {
    _field.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final rows = await AppScope.of(context).api.mutedWords();
      if (!mounted) return;
      setState(() {
        _words = rows;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _add() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final text = _field.text.trim();
    if (text.isEmpty || _busy) return;

    setState(() => _busy = true);
    try {
      await state.api.addMutedWord(text);
      _field.clear();
      await _load();
      messenger.showSnackBar(SnackBar(content: Text(t('mutedWordSaved'))));
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _remove(({int id, String word}) word) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await state.api.removeMutedWord(word.id);
      if (!mounted) return;
      setState(() => _words = (_words ?? const <({int id, String word})>[])
          .where((row) => row.id != word.id)
          .toList());
      messenger.showSnackBar(SnackBar(content: Text(t('mutedWordRemoved'))));
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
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
          SafeArea(bottom: false, child: ScreenHeader(title: t('mutedWords'))),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  t('mutedWordsHint'),
                  style: TextStyle(fontSize: 12, color: scheme.onSurface.withValues(alpha: 0.65)),
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _field,
                        maxLength: 40,
                        textInputAction: TextInputAction.done,
                        onSubmitted: (_) => _add(),
                        decoration: InputDecoration(
                          hintText: t('mutedWordPlaceholder'),
                          counterText: '',
                          isDense: true,
                          border: const OutlineInputBorder(),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    FilledButton.icon(
                      onPressed: _busy ? null : _add,
                      icon: const Icon(Icons.add_rounded, size: 18),
                      label: Text(t('mutedWordAdd')),
                    ),
                  ],
                ),
              ],
            ),
          ),
          Expanded(
            child: _error != null
                ? ErrorState(message: _error!, onRetry: _load)
                : _words == null
                    ? const Center(child: CircularProgressIndicator())
                    : _words!.isEmpty
                        ? EmptyState(icon: Icons.volume_off_rounded, text: t('noMutedWords'))
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: ListView.separated(
                              padding: const EdgeInsets.all(16),
                              itemCount: _words!.length,
                              separatorBuilder: (_, _) => const SizedBox(height: 8),
                              itemBuilder: (context, index) {
                                final word = _words![index];

                                return Row(
                                  children: [
                                    Icon(Icons.volume_off_rounded, size: 18, color: scheme.onSurface.withValues(alpha: 0.55)),
                                    const SizedBox(width: 10),
                                    Expanded(
                                      child: Text(
                                        word.word,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(fontWeight: FontWeight.w600),
                                      ),
                                    ),
                                    IconButton(
                                      onPressed: () => _remove(word),
                                      tooltip: t('delete'),
                                      icon: const Icon(Icons.close_rounded, size: 18),
                                    ),
                                  ],
                                );
                              },
                            ),
                          ),
          ),
        ],
      ),
    );
  }
}
