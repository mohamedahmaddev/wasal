import 'dart:async';
import 'dart:io';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:record/record.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';

const _reactionEmojis = ['❤️', '👍', '😂', '😮', '😢'];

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
  Timer? _presenceTimer;
  DateTime _lastTypingSent = DateTime.fromMillisecondsSinceEpoch(0);
  AudioRecorder? _recorder;
  AudioPlayer? _player;
  bool _recording = false;
  String? _playingUrl;
  bool _partnerTyping = false;
  bool _partnerOnline = false;
  String? _partnerPresence;
  bool _loading = true;
  bool _sending = false;
  String? _error;
  int _lastId = 0;
  ChatMessage? _replyTo;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
    _loadPresence();
    _poll = Timer.periodic(const Duration(seconds: 5), (_) => _pollNew());
    _presenceTimer = Timer.periodic(const Duration(seconds: 30), (_) => _loadPresence());
  }

  @override
  void dispose() {
    _poll?.cancel();
    _presenceTimer?.cancel();
    _recorder?.dispose();
    _player?.dispose();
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

  Future<void> _loadPresence() async {
    try {
      final rows = await AppScope.of(context).api.conversations();
      final row = rows.where((c) => c.partner.username == widget.partner.username).toList();
      if (!mounted || row.isEmpty) return;
      setState(() {
        _partnerOnline = row.first.online;
        _partnerPresence = row.first.presence;
      });
    } catch (_) {
      // presence is cosmetic
    }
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
    final api = AppScope.of(context).api;
    try {
      final rows = await api.messages(widget.partner.username, after: _lastId);
      final typing = await api.isTyping(widget.partner.username);
      if (!mounted) return;
      setState(() {
        if (rows.isNotEmpty) {
          _messages.addAll(rows.where((m) => !_messages.any((e) => e.id == m.id)));
          _lastId = rows.last.id;
        }
        _partnerTyping = typing;
      });
      if (rows.isNotEmpty) _stickToBottom();
    } catch (_) {
      // keep polling quietly
    }
  }

  void _onInputChanged(String value) {
    final now = DateTime.now();
    if (value.trim().isEmpty || now.difference(_lastTypingSent).inSeconds < 4) return;
    _lastTypingSent = now;
    AppScope.of(context).api.typing(widget.partner.username).catchError((_) {});
  }

  Future<void> _send() async {
    final body = _input.text.trim();
    if (body.isEmpty || _sending) return;
    final state = AppScope.of(context);
    final clientId = 'f${DateTime.now().microsecondsSinceEpoch}';
    final reply = _replyTo;
    final optimistic = ChatMessage(
      id: -DateTime.now().millisecondsSinceEpoch,
      body: body,
      mine: true,
      clientId: clientId,
      createdAt: DateTime.now(),
      replyToId: reply?.id,
      replySnippet: reply == null ? null : (reply.body.isEmpty ? null : reply.body),
    );
    setState(() {
      _sending = true;
      _messages.add(optimistic);
      _input.clear();
      _replyTo = null;
    });
    _stickToBottom();
    try {
      final saved = await state.api.send(widget.partner.username, body, clientId: clientId, replyToId: reply?.id);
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

  Future<void> _react(ChatMessage message, String emoji) async {
    final api = AppScope.of(context).api;
    try {
      final updated = await api.react(widget.partner.username, message.id, emoji);
      if (!mounted) return;
      setState(() {
        final i = _messages.indexWhere((m) => m.id == message.id);
        if (i >= 0) _messages[i] = updated;
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
    }
  }

  /// Emoji sheet: inserts at the caret so a half-written message is kept.
  void _openEmoji() {
    const emojis = [
      '😀','😄','😁','😅','😂','🤣','😊','😍','😘','😎','🤩','🥳',
      '😢','😭','😡','🤔','🙈','😴','🤗','🤝','👍','👎','👏','🙏',
      '💪','✌️','👌','🤙','🫶','❤️','🧡','💛','💚','💙','💜','🖤',
      '💔','💯','🔥','✨','🎉','🎈','🌹','🌸','☀️','🌙','⭐','⚡',
      '🍵','☕','🍰','🍕','🌮','🍉','🍎','⚽','🎮','🎵','📷','💻',
      '📌','✅','❌','⏰','🚀','💡','🎁','🥰','😇','😉','🙃','😌',
    ];
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) {
        final scheme = Theme.of(sheetContext).colorScheme;
        return SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
            child: GridView.count(
              crossAxisCount: 8,
              shrinkWrap: true,
              children: [
                for (final e in emojis)
                  InkWell(
                    borderRadius: BorderRadius.circular(12),
                    onTap: () {
                      final sel = _input.selection;
                      final text = _input.text;
                      final at = sel.isValid ? sel.start : text.length;
                      final end = sel.isValid ? sel.end : text.length;
                      _input.value = TextEditingValue(
                        text: text.replaceRange(at, end, e),
                        selection: TextSelection.collapsed(offset: at + e.length),
                      );
                      Navigator.of(sheetContext).pop();
                    },
                    child: Center(
                      child: Text(e, style: TextStyle(fontSize: 24, color: scheme.onSurface)),
                    ),
                  ),
              ],
            ),
          ),
        );
      },
    );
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
    final t = T(state.lang);
    final caption = await showDialog<String>(
      context: context,
      builder: (ctx) {
        final ctrl = TextEditingController();
        return AlertDialog(
          title: Text(t('caption')),
          content: TextField(controller: ctrl, autofocus: true, maxLength: 500, minLines: 1, maxLines: 3),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(''), child: Text(t('no'))),
            FilledButton(onPressed: () => Navigator.of(ctx).pop(ctrl.text.trim()), child: Text(t('send'))),
          ],
        );
      },
    );
    if (caption == null || !mounted) return;
    final clientId = 'img${DateTime.now().microsecondsSinceEpoch}';
    try {
      final saved = await state.api.sendImage(widget.partner.username, picked.path, clientId: clientId, caption: caption);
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

  void _openActions(ChatMessage message) {
    final t = T(AppScope.of(context).lang);
    showModalBottomSheet<void>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                children: _reactionEmojis
                    .map((e) => InkWell(
                          onTap: () {
                            Navigator.of(ctx).pop();
                            _react(message, e);
                          },
                          child: Padding(
                            padding: const EdgeInsets.all(8),
                            child: Text(e, style: const TextStyle(fontSize: 26)),
                          ),
                        ))
                    .toList(),
              ),
            ),
            const Divider(height: 1),
            ListTile(
              leading: const Icon(Icons.reply_rounded),
              title: Text(t('reply')),
              onTap: () {
                Navigator.of(ctx).pop();
                setState(() => _replyTo = message);
              },
            ),
            if (message.mine && !message.deleted)
              ListTile(
                leading: const Icon(Icons.delete_outline_rounded),
                title: Text(t('delete')),
                onTap: () {
                  Navigator.of(ctx).pop();
                  _deleteMessage(message);
                },
              ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final scheme = Theme.of(context).colorScheme;
    final presenceText = _partnerOnline ? t('online') : (_partnerPresence ?? ltr('@${widget.partner.username}'));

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
                  Text(
                    _partnerTyping ? t('typing') : presenceText,
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                          color: (_partnerTyping || _partnerOnline) ? scheme.primary : scheme.onSurface.withValues(alpha: 0.6),
                        ),
                  ),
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
                            itemBuilder: (context, i) => _bubble(_messages[i], t, scheme),
                          ),
          ),
          if (_replyTo != null)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
              color: scheme.primary.withValues(alpha: 0.12),
              child: Row(
                children: [
                  const Icon(Icons.reply_rounded, size: 18),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      _replyTo!.body.isEmpty ? t('voice') : _replyTo!.body,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  IconButton(
                    onPressed: () => setState(() => _replyTo = null),
                    icon: const Icon(Icons.close_rounded, size: 18),
                  ),
                ],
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
                      onChanged: _onInputChanged,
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
                    onPressed: _openEmoji,
                    icon: const Icon(Icons.emoji_emotions_outlined),
                    tooltip: t('emoji'),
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

  Widget _bubble(ChatMessage m, T t, ColorScheme scheme) {
    final mine = m.mine;
    final pending = m.id < 0;
    final bubble = Align(
      alignment: mine ? AlignmentDirectional.centerEnd : AlignmentDirectional.centerStart,
      child: Container(
        margin: const EdgeInsets.symmetric(vertical: 3),
        padding: const EdgeInsets.symmetric(horizontal: 15, vertical: 10),
        constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.76),
        decoration: BoxDecoration(
          gradient: mine
              ? LinearGradient(
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                  colors: pending
                      ? [WasalColors.accent.withValues(alpha: 0.55), WasalColors.pink.withValues(alpha: 0.55)]
                      : [WasalColors.accent, WasalColors.accent2],
                )
              : null,
          color: mine
              ? null
              : (Theme.of(context).brightness == Brightness.dark
                  ? Colors.white.withValues(alpha: 0.075)
                  : Colors.white),
          border: mine
              ? null
              : Border.all(
                  color: (Theme.of(context).brightness == Brightness.dark ? Colors.white : Colors.black)
                      .withValues(alpha: 0.07),
                ),
          borderRadius: BorderRadius.only(
            topLeft: const Radius.circular(20),
            topRight: const Radius.circular(20),
            bottomLeft: Radius.circular(mine ? 20 : 6),
            bottomRight: Radius.circular(mine ? 6 : 20),
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (m.replySnippet != null && m.replySnippet!.isNotEmpty)
              Container(
                margin: const EdgeInsets.only(bottom: 6),
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                decoration: BoxDecoration(
                  color: Colors.black.withValues(alpha: 0.15),
                  borderRadius: BorderRadius.circular(10),
                  border: BorderDirectional(
                    start: BorderSide(color: mine ? Colors.white70 : scheme.primary, width: 3),
                  ),
                ),
                child: Text(
                  m.replySnippet!,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 12, color: mine ? Colors.white70 : null),
                ),
              ),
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
                  Text(t('edited'),
                      style: TextStyle(
                          fontSize: 10, color: mine ? Colors.white70 : scheme.onSurface.withValues(alpha: 0.6))),
                  const SizedBox(width: 6),
                ],
                Text(
                  timeAgo(t, m.createdAt),
                  style: TextStyle(fontSize: 10, color: mine ? Colors.white70 : scheme.onSurface.withValues(alpha: 0.6)),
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
            if (m.reactions.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(m.reactions.map((r) => r.emoji).join(' '), style: const TextStyle(fontSize: 13)),
              ),
          ],
        ),
      ),
    );

    if (pending || m.deleted) return bubble;
    return GestureDetector(onLongPress: () => _openActions(m), child: bubble);
  }
}
