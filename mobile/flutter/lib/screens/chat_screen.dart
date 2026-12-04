import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:audioplayers/audioplayers.dart';
import 'package:image_picker/image_picker.dart';
import 'package:record/record.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';

class ChatScreen extends StatefulWidget {
  const ChatScreen({super.key, required this.partner});

  final Author partner;

  @override
  State<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends State<ChatScreen> {
  final _input = TextEditingController();
  final _scroll = ScrollController();
  final List<ChatMessage> _messages = [];
  Timer? _poll;
  // Created on first use: the plugins have no channels in widget tests.
  AudioRecorder? _recorder;
  AudioPlayer? _player;
  bool _recording = false;
  String? _playingUrl;
  bool _loading = true;
  bool _sending = false;
  String? _error;
  int _lastId = 0;

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
    _poll = Timer.periodic(const Duration(seconds: 6), (_) => _pollNew());
  }

  @override
  void dispose() {
    _recorder?.dispose();
    _player?.dispose();
    _poll?.cancel();
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _stickToBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.animateTo(_scroll.position.maxScrollExtent,
            duration: const Duration(milliseconds: 200), curve: Curves.easeOut);
      }
    });
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final rows = await api.messages(widget.partner.username);
      if (!mounted) return;
      setState(() {
        _messages
          ..clear()
          ..addAll(rows);
        _lastId = rows.isEmpty ? 0 : rows.last.id;
        _loading = false;
        _error = null;
      });
      _stickToBottom();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = '$e';
      });
    }
  }

  Future<void> _pollNew() async {
    if (!mounted || _lastId == 0) return;
    try {
      final rows = await AppScope.of(context).api.messages(widget.partner.username, after: _lastId);
      if (!mounted || rows.isEmpty) return;
      setState(() {
        _messages.addAll(rows.where((m) => !_messages.any((e) => e.id == m.id)));
        _lastId = rows.last.id;
      });
      _stickToBottom();
    } catch (_) {
      // keep polling quietly
    }
  }

  Future<void> _toggleRecord() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final recorder = _recorder ??= AudioRecorder();
    if (_recording) {
      final path = await recorder.stop();
      setState(() => _recording = false);
      if (path == null) return;
      final clientId = 'voice${DateTime.now().microsecondsSinceEpoch}';
      try {
        final saved = await state.api.sendAudio(widget.partner.username, path, clientId: clientId);
        if (!mounted) return;
        setState(() {
          _messages.add(saved);
          _lastId = saved.id > _lastId ? saved.id : _lastId;
        });
        _stickToBottom();
      } catch (e) {
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
      }
      return;
    }

    if (!await recorder.hasPermission()) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('micDenied'))));
      return;
    }
    final dir = Directory.systemTemp.createTempSync('wasal_voice');
    await recorder.start(const RecordConfig(encoder: AudioEncoder.aacLc), path: '${dir.path}/note.m4a');
    setState(() => _recording = true);
  }

  Future<void> _playVoice(String url) async {
    final player = _player ??= AudioPlayer();
    if (_playingUrl == url) {
      await player.stop();
      setState(() => _playingUrl = null);
      return;
    }
    await player.stop();
    await player.play(UrlSource(url));
    setState(() => _playingUrl = url);
  }

  Future<void> _sendImage() async {
    final picked = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1600, imageQuality: 85);
    if (picked == null || !mounted) return;
    final state = AppScope.of(context);
    final clientId = 'img${DateTime.now().microsecondsSinceEpoch}';
    try {
      final saved = await state.api.sendImage(widget.partner.username, picked.path, clientId: clientId);
      if (!mounted) return;
      setState(() {
        _messages.add(saved);
        _lastId = saved.id > _lastId ? saved.id : _lastId;
      });
      _stickToBottom();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  Future<void> _send() async {
    final body = _input.text.trim();
    if (body.isEmpty || _sending) return;
    final state = AppScope.of(context);
    final clientId = 'f${DateTime.now().microsecondsSinceEpoch}';
    final optimistic = ChatMessage(id: -DateTime.now().millisecondsSinceEpoch, body: body, mine: true, clientId: clientId);
    setState(() {
      _sending = true;
      _messages.add(optimistic);
      _input.clear();
    });
    _stickToBottom();
    try {
      final saved = await state.api.send(widget.partner.username, body, clientId: clientId);
      if (!mounted) return;
      setState(() {
        final i = _messages.indexWhere((m) => m.clientId == clientId && m.id < 0);
        if (i >= 0) {
          _messages[i] = saved;
        } else if (!_messages.any((m) => m.id == saved.id)) {
          _messages.add(saved);
        }
        _lastId = saved.id > _lastId ? saved.id : _lastId;
        _sending = false;
      });
      _stickToBottom();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _messages.removeWhere((m) => m.clientId == clientId && m.id < 0);
        _sending = false;
        _input.text = body;
      });
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  Future<void> _deleteMessage(ChatMessage message) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('deleteMessage')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('no'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('yes'))),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await state.api.deleteMessage(widget.partner.username, message.id);
      if (!mounted) return;
      setState(() {
        final i = _messages.indexWhere((m) => m.id == message.id);
        if (i >= 0) {
          _messages[i] = ChatMessage(id: message.id, body: '', mine: true, deleted: true, createdAt: message.createdAt);
        }
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        titleSpacing: 0,
        title: Row(
          children: [
            Avatar(author: widget.partner, size: 34),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(widget.partner.name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                  Text(ltr('@${widget.partner.username}'),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurface.withValues(alpha: 0.6))),
                ],
              ),
            ),
          ],
        ),
      ),
      body: Column(
          children: [
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator())
                  : _error != null
                      ? ErrorState(message: _error!, onRetry: _load)
                      : _messages.isEmpty
                          ? EmptyState(icon: Icons.chat_bubble_outline_rounded, text: t('noChats'))
                          : ListView.builder(
                              controller: _scroll,
                              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
                              itemCount: _messages.length,
                              itemBuilder: (context, i) {
                                final m = _messages[i];
                                final mine = m.mine;
                                final pending = m.id < 0;
                                final bubble = Align(
                                  alignment: mine ? AlignmentDirectional.centerEnd : AlignmentDirectional.centerStart,
                                  child: Container(
                                    margin: const EdgeInsets.symmetric(vertical: 3),
                                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                                    constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.74),
                                    decoration: BoxDecoration(
                                      color: mine
                                          ? WasalColors.accent.withValues(alpha: pending ? 0.5 : 0.92)
                                          : (Theme.of(context).brightness == Brightness.dark
                                              ? Colors.white.withValues(alpha: 0.08)
                                              : Colors.white),
                                      borderRadius: BorderRadius.only(
                                        topLeft: const Radius.circular(18),
                                        topRight: const Radius.circular(18),
                                        bottomLeft: Radius.circular(mine ? 18 : 4),
                                        bottomRight: Radius.circular(mine ? 4 : 18),
                                      ),
                                    ),
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        if (!m.deleted && m.image != null && m.image!.isNotEmpty)
                                          Padding(
                                            padding: const EdgeInsets.only(bottom: 6),
                                            child: ClipRRect(
                                              borderRadius: BorderRadius.circular(12),
                                              child: Image.network(m.image!, width: 200, fit: BoxFit.cover,
                                                  errorBuilder: (_, __, ___) => const SizedBox.shrink()),
                                            ),
                                          ),
                                        if (!m.deleted && m.audio != null && m.audio!.isNotEmpty)
                                          InkWell(
                                            onTap: () => _playVoice(m.audio!),
                                            child: Row(
                                              mainAxisSize: MainAxisSize.min,
                                              children: [
                                                Icon(
                                                  _playingUrl == m.audio ? Icons.pause_circle_filled_rounded : Icons.play_circle_fill_rounded,
                                                  color: mine ? Colors.white : scheme.primary,
                                                ),
                                                const SizedBox(width: 6),
                                                Text(t('voice'), style: TextStyle(color: mine ? Colors.white : null)),
                                              ],
                                            ),
                                          ),
                                        if (m.deleted || m.body.isNotEmpty)
                                        Text(
                                          m.deleted ? '—' : m.body,
                                          style: TextStyle(
                                            color: mine ? Colors.white : null,
                                            fontStyle: m.deleted ? FontStyle.italic : null,
                                          ),
                                        ),
                                        Row(
                                          mainAxisSize: MainAxisSize.min,
                                          children: [
                                            if (m.edited) ...[
                                              Text(
                                                t('edited'),
                                                style: TextStyle(
                                                  fontSize: 10,
                                                  color: mine ? Colors.white70 : scheme.onSurface.withValues(alpha: 0.6),
                                                ),
                                              ),
                                              const SizedBox(width: 6),
                                            ],
                                            Text(
                                              timeAgo(t, m.createdAt),
                                              style: TextStyle(
                                                fontSize: 10,
                                                color: mine ? Colors.white70 : scheme.onSurface.withValues(alpha: 0.6),
                                              ),
                                            ),
                                            if (mine) ...[
                                              const SizedBox(width: 4),
                                              Icon(
                                                m.read ? Icons.done_all_rounded : Icons.done_rounded,
                                                size: 13,
                                                color: m.read ? Colors.lightGreenAccent : Colors.white70,
                                              ),
                                            ],
                                          ],
                                        ),
                                      ],
                                    ),
                                  ),
                                );

                                if (!mine || pending || m.deleted) return bubble;
                                return GestureDetector(
                                  onLongPress: () => _deleteMessage(m),
                                  child: bubble,
                                );
                              },
                            ),
            ),
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
                child: Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _input,
                        minLines: 1,
                        maxLines: 4,
                        textInputAction: TextInputAction.send,
                        onSubmitted: (_) => _send(),
                        decoration: InputDecoration(hintText: t('messageHint')),
                      ),
                    ),
                    IconButton(
                      onPressed: _sendImage,
                      icon: const Icon(Icons.image_outlined),
                      tooltip: t('addPhoto'),
                    ),
                    IconButton(
                      onPressed: _toggleRecord,
                      icon: Icon(_recording ? Icons.stop_circle_rounded : Icons.mic_none_rounded,
                          color: _recording ? scheme.error : null),
                      tooltip: t('voice'),
                    ),
                    const SizedBox(width: 4),
                    IconButton.filled(
                      onPressed: _sending ? null : _send,
                      icon: const Icon(Icons.send_rounded),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
    );
  }
}
