import 'dart:async';
import 'dart:io';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:video_player/video_player.dart';
import 'package:record/record.dart';

import '../app_state.dart';
import '../calls/call_manager.dart';
import '../local_cache.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import '../upload_queue.dart';
import 'chat_search_screen.dart';
import 'chat_media_screen.dart';
import 'image_viewer_screen.dart';
import '../widgets/common.dart';
import '../widgets/mentions.dart';
import '../widgets/upload_banner.dart';
import '../api/api_client.dart';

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
  bool _muted = false;
  bool _pinned = false;
  Timer? _presenceTimer;
  DateTime _lastTypingSent = DateTime.fromMillisecondsSinceEpoch(0);
  AudioRecorder? _recorder;
  AudioPlayer? _player;
  AudioPlayer? _draftPlayer;
  final Map<String, String> _audioCache = {};
  String? _audioLoading;
  Timer? _recTimer;
  int _recSecs = 0;
  bool _recPaused = false;
  String? _draftPath;
  int _draftSecs = 0;
  bool _draftPlaying = false;
  bool _recording = false;
  bool _hasText = false;
  bool _showActions = false;
  String? _playingUrl;
  bool _partnerTyping = false;
  bool _partnerOnline = false;
  String? _partnerPresence;
  bool _loading = true;
  bool _sending = false;
  String? _error;
  int _lastId = 0;
  bool _hasMore = false;
  MentionFinder? _mentionFinder;
  bool _loadingOlder = false;
  ChatMessage? _replyTo;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
    _loadPresence();
    _loadMuted();
    _loadPinned();
    _scroll.addListener(_maybeLoadOlder);
    _mentionFinder = MentionFinder(AppScope.of(context).api)..onChanged = () {
      if (mounted) setState(() {});
    };
    _poll = Timer.periodic(const Duration(seconds: 5), (_) => _pollNew());
    _presenceTimer = Timer.periodic(const Duration(seconds: 30), (_) => _loadPresence());
  }

  Future<void> _loadMuted() async {
    try {
      final muted = await AppScope.of(context).api.chatMuted(widget.partner.username);
      if (mounted) setState(() => _muted = muted);
    } catch (_) {}
  }

  Future<void> _loadPinned() async {
    try {
      final pinned = await AppScope.of(context).api.chatPinned(widget.partner.username);
      if (mounted) setState(() => _pinned = pinned);
    } catch (_) {}
  }

  Future<void> _togglePin() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final next = !_pinned;
    setState(() => _pinned = next);
    try {
      await state.api.setChatPinned(widget.partner.username, next);
      messenger.showSnackBar(SnackBar(content: Text(next ? t('chatPinned') : t('chatUnpinned'))));
    } catch (e) {
      if (mounted) setState(() => _pinned = !next);
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _archiveChat() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final nav = Navigator.of(context);
    try {
      await state.api.setChatArchived(widget.partner.username, true);
      messenger.showSnackBar(SnackBar(content: Text(t('chatArchived'))));
      nav.pop(true);
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _toggleMute() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);
    final next = !_muted;
    setState(() => _muted = next);
    try {
      await state.api.setChatMuted(widget.partner.username, next);
      messenger.showSnackBar(SnackBar(content: Text(next ? t('chatMuted') : t('chatUnmuted'))));
    } catch (e) {
      if (mounted) setState(() => _muted = !next);
      messenger.showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  @override
  void dispose() {
    _poll?.cancel();
    _presenceTimer?.cancel();
    _recTimer?.cancel();
    _mentionFinder?.dispose();
    _recorder?.dispose();
    _draftPlayer?.dispose();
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

    // Cached messages paint at once; the network refresh follows.
    final cached = await LocalCache.loadMessages(widget.partner.username);
    if (!mounted) return;
    if (cached.isNotEmpty) {
      setState(() {
        _messages
          ..clear()
          ..addAll(cached);
        _lastId = cached.map((m) => m.id).fold<int>(0, (a, b) => a > b ? a : b);
        _loading = false;
      });
    }

    try {
      final page = await api.messagesPage(widget.partner.username);
      final rows = page.rows;
      if (!mounted) return;
      setState(() {
        _messages
          ..clear()
          ..addAll(rows);
        _lastId = rows.isEmpty ? 0 : rows.last.id;
        _hasMore = page.hasMore;
        _loading = false;
        _error = null;
      });
      LocalCache.saveMessages(widget.partner.username, rows);
      _stickToBottom();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = errorText(e);
      });
    }
  }

  void _maybeLoadOlder() {
    if (!_scroll.hasClients) return;
    if (_scroll.position.pixels <= 90) _loadOlder();
  }

  /// Older history is fetched only when the reader reaches the top.
  Future<void> _loadOlder() async {
    if (!_hasMore || _loadingOlder || _messages.isEmpty) return;
    _loadingOlder = true;
    try {
      final page = await AppScope.of(context)
          .api
          .messagesPage(widget.partner.username, before: _messages.first.id);
      if (!mounted) return;
      setState(() {
        _messages.insertAll(
          0,
          page.rows.where((m) => !_messages.any((e) => e.id == m.id)),
        );
        _hasMore = page.hasMore;
        _loadingOlder = false;
      });
    } catch (_) {
      _loadingOlder = false;
    }
  }

  Future<void> _pollNew() async {
    if (!mounted || _lastId == 0) return;
    final state = AppScope.of(context);
    final api = state.api;
    try {
      final rows = await api.messages(widget.partner.username, after: _lastId);
      final typing = await api.isTyping(widget.partner.username);
      if (!mounted) return;
      // The sound setting in Settings decides whether an incoming message rings.
      if (state.soundOn && rows.any((m) => !m.mine)) {
        SystemSound.play(SystemSoundType.click);
      }
      setState(() {
        if (rows.isNotEmpty) {
          _messages.addAll(rows.where((m) => !_messages.any((e) => e.id == m.id)));
          _lastId = rows.last.id;
        }
        _partnerTyping = typing;
      });
      if (rows.isNotEmpty) {
        _stickToBottom();
        LocalCache.saveMessages(widget.partner.username, _messages);
      }
    } catch (_) {
      // keep polling quietly
    }
  }

  void _onInputChanged(String value) {
    final hasText = value.trim().isNotEmpty;
    if (hasText != _hasText) setState(() => _hasText = hasText);
    _mentionFinder?.query(mentionPrefix(value, _input.selection.baseOffset));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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

  /// Voice notes: record with echo cancellation and a stable input, allow
  /// pause/resume while recording, let the user cancel, then preview the take
  /// before it is uploaded.
  static const _recConfig = RecordConfig(
    encoder: AudioEncoder.aacLc,
    bitRate: 64000,
    sampleRate: 44100,
    numChannels: 1,
    echoCancel: true,
    noiseSuppress: true,
    autoGain: false,
    audioInterruption: AudioInterruptionMode.none,
    audioRouteChange: AudioRouteChangeMode.follow,
    androidConfig: AndroidRecordConfig(
      audioSource: AndroidAudioSource.voiceCommunication,
      audioManagerMode: AudioManagerMode.modeInCommunication,
      muteAudio: true,
      manageBluetooth: true,
    ),
  );

  static const _maxRecSecs = 300;

  Future<void> _toggleRecord() async {
    if (_recording) {
      await _stopRecord();
    } else {
      await _startRecord();
    }
  }

  Future<void> _startRecord() async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final recorder = _recorder ??= AudioRecorder();
    if (_draftPath != null) _discardDraft();
    if (!await recorder.hasPermission()) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('micDenied'))));
      return;
    }
    // A voice note never plays while the mic is open: that was the feedback.
    await _player?.stop();
    await _draftPlayer?.stop();
    final dir = Directory.systemTemp.createTempSync('wasal_voice');
    try {
      await recorder.start(_recConfig, path: '${dir.path}/note.m4a');
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
      return;
    }
    _recTimer?.cancel();
    setState(() {
      _recording = true;
      _recPaused = false;
      _recSecs = 0;
      _playingUrl = null;
    });
    _recTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted || !_recording) return;
      if (_recPaused) return;
      setState(() => _recSecs++);
      if (_recSecs >= _maxRecSecs) _stopRecord();
    });
  }

  Future<void> _pauseRecord() async {
    final recorder = _recorder;
    if (recorder == null || !_recording || _recPaused) return;
    await recorder.pause();
    if (!mounted) return;
    setState(() => _recPaused = true);
  }

  Future<void> _resumeRecord() async {
    final recorder = _recorder;
    if (recorder == null || !_recording || !_recPaused) return;
    await recorder.resume();
    if (!mounted) return;
    setState(() => _recPaused = false);
  }

  Future<void> _cancelRecord() async {
    _recTimer?.cancel();
    try {
      await _recorder?.cancel();
    } catch (_) {}
    if (!mounted) return;
    setState(() {
      _recording = false;
      _recPaused = false;
      _recSecs = 0;
    });
  }

  Future<void> _stopRecord() async {
    _recTimer?.cancel();
    String? path;
    try {
      path = await _recorder?.stop();
    } catch (_) {}
    final secs = _recSecs;
    if (!mounted) return;
    setState(() {
      _recording = false;
      _recPaused = false;
      _recSecs = 0;
    });
    if (path == null || secs < 1) {
      // Nothing worth sending.
      if (path != null) {
        try {
          File(path).deleteSync();
        } catch (_) {}
      }
      return;
    }
    setState(() {
      _draftPath = path;
      _draftSecs = secs;
    });
  }

  void _discardDraft() {
    _draftPlayer?.stop();
    final path = _draftPath;
    if (path != null) {
      try {
        File(path).deleteSync();
      } catch (_) {}
    }
    if (mounted) {
      setState(() {
        _draftPath = null;
        _draftSecs = 0;
        _draftPlaying = false;
      });
    }
  }

  Future<void> _previewDraft() async {
    final path = _draftPath;
    if (path == null) return;
    final player = _draftPlayer ??= AudioPlayer();
    if (_draftPlaying) {
      await player.stop();
      if (mounted) setState(() => _draftPlaying = false);
      return;
    }
    player.onPlayerComplete.first.then((_) {
      if (mounted) setState(() => _draftPlaying = false);
    });
    await player.stop();
    await player.play(DeviceFileSource(path));
    if (mounted) setState(() => _draftPlaying = true);
  }

  Future<void> _sendDraft() async {
    final path = _draftPath;
    if (path == null) return;
    final state = AppScope.of(context);
    await _draftPlayer?.stop();
    setState(() {
      _draftPath = null;
      _draftPlaying = false;
    });
    final clientId = 'voice${DateTime.now().microsecondsSinceEpoch}';
    final t = T(state.lang);
    setState(() => _draftSecs = 0);
    // The upload runs in the background: the screen stays usable.
    UploadQueue.instance.add(
      label: '${t('voice')} · ${t('uploading')}',
      run: () async {
        final saved = await state.api.sendAudio(widget.partner.username, path, clientId: clientId);
        if (!mounted) return;
        setState(() {
          _messages.add(saved);
          _lastId = saved.id > _lastId ? saved.id : _lastId;
        });
        _stickToBottom();
      },
    );
  }

  /// Voice notes are downloaded once and played from disk, so the second tap
  /// is instant even on the free host.
  Future<void> _playVoice(String url) async {
    final player = _player ??= AudioPlayer();
    if (_playingUrl == url && _audioLoading == null) {
      await player.stop();
      if (mounted) setState(() => _playingUrl = null);
      return;
    }
    if (_playingUrl == url) {
      await player.stop();
      if (mounted) setState(() { _playingUrl = null; _audioLoading = null; });
      return;
    }
    final cached = _audioCache[url];
    final ready = cached != null && File(cached).existsSync();
    setState(() {
      _playingUrl = url;
      _audioLoading = ready ? null : url;
    });
    try {
      var path = ready ? cached! : await _downloadAudio(url);
      await player.stop();
      await player.play(DeviceFileSource(path));
      if (mounted) setState(() => _audioLoading = null);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _playingUrl = null;
        _audioLoading = null;
      });
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<String> _downloadAudio(String url) async {
    final req = await HttpClient().getUrl(Uri.parse(url));
    final res = await req.close();
    final dir = Directory.systemTemp.createTempSync('wasal_audio');
    final file = File('${dir.path}/note.m4a');
    await res.pipe(file.openWrite());
    _audioCache[url] = file.path;
    return file.path;
  }

  /// Everything that is not typing lives behind one "+" so the input keeps
  /// the width of the screen.
  Future<void> _openAttach() async {
    final t = T(AppScope.of(context).lang);
    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: GlassCard(
            radius: 26,
            padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                _AttachTile(
                  icon: Icons.image_outlined,
                  label: t('addPhoto'),
                  onTap: () {
                    Navigator.of(sheetContext).pop();
                    _sendImage();
                  },
                ),
                _AttachTile(
                  icon: Icons.videocam_outlined,
                  label: t('addVideo'),
                  onTap: () {
                    Navigator.of(sheetContext).pop();
                    _sendVideo();
                  },
                ),
                _AttachTile(
                  icon: Icons.mic_none_rounded,
                  label: t('voice'),
                  onTap: () {
                    Navigator.of(sheetContext).pop();
                    _toggleRecord();
                  },
                ),
                _AttachTile(
                  icon: Icons.emoji_emotions_outlined,
                  label: t('emoji'),
                  onTap: () {
                    Navigator.of(sheetContext).pop();
                    _openEmoji();
                  },
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _sendVideo() async {
    final picked = await ImagePicker().pickVideo(source: ImageSource.gallery, maxDuration: const Duration(seconds: 30));
    if (picked == null || !mounted) return;
    final state = AppScope.of(context);
    final clientId = 'vid${DateTime.now().microsecondsSinceEpoch}';
    final caption = _input.text.trim();
    final t = T(state.lang);
    _input.clear();
    UploadQueue.instance.add(
      label: '${t('addVideo')} · ${t('uploading')}',
      run: () async {
        final saved = await state.api.sendVideo(widget.partner.username, picked.path,
            clientId: clientId, caption: caption);
        if (!mounted) return;
        setState(() {
          _messages.add(saved);
          _lastId = saved.id > _lastId ? saved.id : _lastId;
        });
        _stickToBottom();
      },
    );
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
    UploadQueue.instance.add(
      label: '${t('addPhoto')} · ${t('uploading')}',
      run: () async {
        final saved = await state.api.sendImage(widget.partner.username, picked.path,
            clientId: clientId, caption: caption);
        if (!mounted) return;
        setState(() {
          _messages.add(saved);
          _lastId = saved.id > _lastId ? saved.id : _lastId;
        });
        _stickToBottom();
      },
    );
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
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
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
            if (!message.deleted &&
                ((message.body ?? '').trim().isNotEmpty || (message.image ?? '').isNotEmpty))
              ListTile(
                leading: const Icon(Icons.forward_rounded),
                title: Text(t('forwardMessage')),
                onTap: () {
                  Navigator.of(ctx).pop();
                  _forward(message);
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

  /// Pass a message on to another chat, without retyping it.
  Future<void> _forward(ChatMessage message) async {
    final state = AppScope.of(context);
    final t = T(state.lang);
    final messenger = ScaffoldMessenger.of(context);

    final List<Conversation> chats;
    try {
      chats = await state.api.conversations();
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
      return;
    }
    if (!mounted) return;

    final target = await showModalBottomSheet<Conversation>(
      context: context,
      builder: (ctx) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          children: [
            Padding(
              padding: const EdgeInsets.all(14),
              child: Text(t('forwardTo'), style: Theme.of(ctx).textTheme.titleSmall),
            ),
            for (final chat in chats)
              ListTile(
                leading: Avatar(author: chat.partner, size: 32),
                title: Text(chat.partner.name, maxLines: 1, overflow: TextOverflow.ellipsis),
                onTap: () => Navigator.of(ctx).pop(chat),
              ),
          ],
        ),
      ),
    );
    if (target == null) return;

    try {
      await state.api.send(
        target.partner.username,
        '',
        clientId: 'fwd-${DateTime.now().microsecondsSinceEpoch}',
        forwardOf: message.id,
      );
      messenger.showSnackBar(SnackBar(content: Text(t('forwarded'))));
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(t('actionFailed'))));
    }
  }

  /// An empty thread is an invitation, not a dead end: one line and a few
  /// openers that drop into the box, so sending stays his call.
  Widget _firstMessageBox(T t, ColorScheme scheme) {
    final openers = <String>[t('openerHi'), t('openerPost'), t('openerDay')];
    return SingleChildScrollView(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 28),
      child: Column(
        children: [
          Avatar(author: widget.partner, size: 64, ring: false),
          const SizedBox(height: 12),
          Text(t('noMessagesYet'), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
          const SizedBox(height: 4),
          Text(
            t('startWithOpener'),
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 12.5, color: scheme.onSurface.withValues(alpha: 0.6)),
          ),
          const SizedBox(height: 14),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            alignment: WrapAlignment.center,
            children: [
              for (final opener in openers)
                ActionChip(
                  label: Text(opener),
                  onPressed: () {
                    _input.text = opener;
                    _input.selection = TextSelection.collapsed(offset: opener.length);
                    setState(() => _hasText = true);
                  },
                ),
            ],
          ),
        ],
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
        // Calls stay one tap away; everything else folds into the menu so the
        // partner's name keeps its room on a narrow phone.
        actions: [
          IconButton(
            tooltip: 'مكالمة صوتية',
            icon: const Icon(Icons.call_rounded),
            onPressed: () => CallManager.of(AppScope.of(context).api).dial(
              widget.partner.username,
              name: widget.partner.name,
              avatar: widget.partner.avatar,
            ),
          ),
          IconButton(
            tooltip: 'مكالمة فيديو',
            icon: const Icon(Icons.videocam_rounded),
            onPressed: () => CallManager.of(AppScope.of(context).api).dial(
              widget.partner.username,
              kind: 'video',
              name: widget.partner.name,
              avatar: widget.partner.avatar,
            ),
          ),
          PopupMenuButton<String>(
            tooltip: t('moreLabel'),
            icon: const Icon(Icons.more_vert_rounded),
            onSelected: (value) {
              switch (value) {
                case 'search':
                  Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => ChatSearchScreen(partner: widget.partner)),
                  );
                case 'media':
                  Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => ChatMediaScreen(partner: widget.partner)),
                  );
                case 'pin':
                  _togglePin();
                case 'mute':
                  _toggleMute();
                case 'archive':
                  _archiveChat();
              }
            },
            itemBuilder: (menuContext) => [
              PopupMenuItem(
                value: 'search',
                child: ListTile(
                  leading: const Icon(Icons.search_rounded),
                  title: Text(t('searchChat')),
                  contentPadding: EdgeInsets.zero,
                ),
              ),
              PopupMenuItem(
                value: 'media',
                child: ListTile(
                  leading: const Icon(Icons.photo_library_outlined),
                  title: Text(t('chatMedia')),
                  contentPadding: EdgeInsets.zero,
                ),
              ),
              PopupMenuItem(
                value: 'pin',
                child: ListTile(
                  leading: Icon(_pinned ? Icons.push_pin_rounded : Icons.push_pin_outlined),
                  title: Text(t('pinChat')),
                  contentPadding: EdgeInsets.zero,
                ),
              ),
              PopupMenuItem(
                value: 'mute',
                child: ListTile(
                  leading: Icon(_muted ? Icons.notifications_off_rounded : Icons.notifications_none_rounded),
                  title: Text(t('muteChat')),
                  contentPadding: EdgeInsets.zero,
                ),
              ),
              PopupMenuItem(
                value: 'archive',
                child: ListTile(
                  leading: const Icon(Icons.archive_outlined),
                  title: Text(t('archiveChat')),
                  contentPadding: EdgeInsets.zero,
                ),
              ),
            ],
          ),
        ],
        // The bar carries back, calls and the menu; on a narrow phone the title
        // has to give way instead of pushing the row past its edge.
        title: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Avatar(author: widget.partner, size: 32),
            const SizedBox(width: 8),
            Flexible(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(widget.partner.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: ashenIfGone(context, widget.partner.gone, const TextStyle(fontWeight: FontWeight.w700, fontSize: 16))),
                  Text(
                    _partnerTyping ? t('typing') : presenceText,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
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
          UploadBanner(t: t),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                    ? ErrorState(message: _error!, onRetry: _load)
                    : _messages.isEmpty
                        ? _firstMessageBox(t, scheme)
                        : ListView.builder(
                            controller: _scroll,
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
                            itemCount: _messages.length,
                            itemBuilder: (context, i) => _bubble(_messages[i], t, scheme),
                          ),
          ),
          if (_hasText && _showActions)
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 4, 12, 0),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  IconButton(
                    onPressed: _sendImage,
                    icon: const Icon(Icons.image_outlined),
                    tooltip: t('addPhoto'),
                  ),
                  IconButton(
                    onPressed: _sendVideo,
                    icon: const Icon(Icons.videocam_outlined),
                    tooltip: t('addVideo'),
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
                ],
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
          if (_mentionFinder != null && _mentionFinder!.people.isNotEmpty)
            MentionBar(
              people: _mentionFinder!.people,
              t: t,
              onPick: (author) {
                insertMention(_input, author.username);
                _mentionFinder!.query(null);
                setState(() => _hasText = _input.text.trim().isNotEmpty);
              },
            ),
          if (_recording || _draftPath != null) _voiceBar(t, scheme),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
              // One attach button keeps the field wide; while you type the
              // attachments fold away and send takes the mic's place.
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(
                    child: TextField(
                      controller: _input,
                      minLines: 1,
                      maxLines: 6,
                      keyboardType: TextInputType.multiline,
                      textInputAction: TextInputAction.newline,
                      onChanged: _onInputChanged,
                      decoration: InputDecoration(
                        hintText: t('messageHint'),
                        isDense: true,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
                      ),
                    ),
                  ),
                  const SizedBox(width: 4),
                  if (!_hasText) ...[
                    IconButton(
                      onPressed: _openAttach,
                      icon: const Icon(Icons.add_circle_outline_rounded),
                      tooltip: t('addPhoto'),
                    ),
                    IconButton(
                      onPressed: _toggleRecord,
                      icon: Icon(_recording ? Icons.stop_circle_rounded : Icons.mic_none_rounded,
                          color: _recording ? scheme.error : null),
                      tooltip: t('voice'),
                    ),
                  ] else ...[
                    IconButton(
                      onPressed: () => setState(() => _showActions = !_showActions),
                      icon: Icon(_showActions ? Icons.keyboard_arrow_down_rounded : Icons.keyboard_arrow_up_rounded),
                      tooltip: t('addPhoto'),
                    ),
                    IconButton.filled(
                      onPressed: _sending ? null : _send,
                      icon: const Icon(Icons.send_rounded),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  String _clock(int secs) {
    final m = (secs ~/ 60).toString().padLeft(2, '0');
    final s = (secs % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }

  /// Recording bar: timer, pause/resume, cancel, stop. Once stopped the same
  /// bar becomes the preview: play the take, delete it, or send it.
  Widget _voiceBar(T t, ColorScheme scheme) {
    final recording = _recording;
    return SafeArea(
      top: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
        child: GlassCard(
          radius: 22,
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
          child: Row(
            children: [
              if (recording)
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  child: Icon(
                    _recPaused ? Icons.pause_circle_filled_rounded : Icons.fiber_manual_record_rounded,
                    size: 16,
                    color: _recPaused ? scheme.onSurface.withValues(alpha: 0.6) : scheme.error,
                  ),
                )
              else
                IconButton(
                  onPressed: _previewDraft,
                  icon: Icon(_draftPlaying ? Icons.pause_circle_filled_rounded : Icons.play_circle_fill_rounded),
                ),
              Text(
                recording ? _clock(_recSecs) : _clock(_draftSecs),
                style: const TextStyle(fontFeatures: [FontFeature.tabularFigures()]),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  recording ? (_recPaused ? t('recPaused') : t('recording')) : t('voicePreview'),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
              if (recording) ...[
                IconButton(
                  onPressed: _recPaused ? _resumeRecord : _pauseRecord,
                  icon: Icon(_recPaused ? Icons.mic_rounded : Icons.pause_rounded),
                  tooltip: _recPaused ? t('resume') : t('pause'),
                ),
                IconButton(
                  onPressed: _cancelRecord,
                  icon: Icon(Icons.delete_outline_rounded, color: scheme.error),
                  tooltip: t('cancel'),
                ),
                IconButton.filled(
                  onPressed: _stopRecord,
                  icon: const Icon(Icons.check_rounded),
                  tooltip: t('send'),
                ),
              ] else ...[
                IconButton(
                  onPressed: _discardDraft,
                  icon: Icon(Icons.delete_outline_rounded, color: scheme.error),
                  tooltip: t('cancel'),
                ),
                IconButton.filled(
                  onPressed: _sending ? null : _sendDraft,
                  icon: _sending
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Icon(Icons.send_rounded),
                  tooltip: t('send'),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  /// Small pill inside a call-log bubble that rings the same person again.
  Widget _redialChip(String label, IconData icon, String kind, bool mine) {
    final scheme = Theme.of(context).colorScheme;
    final color = mine ? Colors.white : scheme.primary;
    return InkWell(
      borderRadius: BorderRadius.circular(20),
      onTap: () => CallManager.of(AppScope.of(context).api).dial(
        widget.partner.username,
        kind: kind,
        name: widget.partner.name,
        avatar: widget.partner.avatar,
      ),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.14),
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: color.withValues(alpha: 0.45)),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 14, color: color),
            const SizedBox(width: 4),
            Text(label,
                style: TextStyle(fontSize: 12, color: color, fontWeight: FontWeight.w600)),
          ],
        ),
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
                  child: InkWell(
                    onTap: () => openImage(context, m.image!, caption: m.body, lang: AppScope.of(context).lang),
                    child: Image.network(m.image!, headers: ApiClient.imageHeaders, width: 200, fit: BoxFit.cover,
                        errorBuilder: (_, __, ___) => const SizedBox.shrink()),
                  ),
                ),
              ),
            if (!m.deleted && m.video != null && m.video!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: _VideoThumb(url: m.video!),
              ),
            if (!m.deleted && m.audio != null && m.audio!.isNotEmpty)
              InkWell(
                onTap: () => _playVoice(m.audio!),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    if (_audioLoading == m.audio)
                      SizedBox(
                        width: 22,
                        height: 22,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: mine ? Colors.white : scheme.primary,
                        ),
                      )
                    else
                      Icon(
                        _playingUrl == m.audio ? Icons.pause_circle_filled_rounded : Icons.play_circle_fill_rounded,
                        color: mine ? Colors.white : scheme.primary,
                      ),
                    const SizedBox(width: 6),
                    Text(
                      _audioLoading == m.audio ? t('loading') : t('voice'),
                      style: TextStyle(color: mine ? Colors.white : null),
                    ),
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
            // A call-log line gets the same redial buttons the website shows.
            if (!m.deleted && m.body.startsWith('📞'))
              Padding(
                padding: const EdgeInsets.only(top: 7),
                child: Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    _redialChip(t('redial'), Icons.call_rounded, 'audio', mine),
                    if (m.body.contains('فيديو'))
                      _redialChip('${t('redial')} · ${t('video')}', Icons.videocam_rounded, 'video', mine),
                  ],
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


/// A video message shows a still frame behind a play badge; tapping opens a
/// player on top of the chat so the list stays light.
class _VideoThumb extends StatefulWidget {
  const _VideoThumb({required this.url});

  final String url;

  @override
  State<_VideoThumb> createState() => _VideoThumbState();
}

class _VideoThumbState extends State<_VideoThumb> {
  VideoPlayerController? _controller;
  bool _ready = false;

  @override
  void initState() {
    super.initState();
    _prepare();
  }

  Future<void> _prepare() async {
    final controller = VideoPlayerController.networkUrl(Uri.parse(widget.url));
    _controller = controller;
    try {
      await controller.initialize();
      if (!mounted) return;
      setState(() => _ready = true);
    } catch (_) {
      // keep the placeholder badge; tapping tries again in the player
    }
  }

  @override
  void dispose() {
    _controller?.dispose();
    super.dispose();
  }

  Future<void> _open() async {
    final controller = _controller ?? VideoPlayerController.networkUrl(Uri.parse(widget.url));
    if (!controller.value.isInitialized) {
      await controller.initialize();
    }
    if (!mounted) return;
    await controller.play();
    await showDialog<void>(
      context: context,
      barrierColor: Colors.black87,
      builder: (dialogContext) => Dialog(
        backgroundColor: Colors.black,
        insetPadding: const EdgeInsets.all(12),
        child: AspectRatio(
          aspectRatio: controller.value.aspectRatio == 0 ? 9 / 16 : controller.value.aspectRatio,
          child: Stack(
            alignment: Alignment.topRight,
            children: [
              VideoPlayer(controller),
              IconButton(
                onPressed: () => Navigator.of(dialogContext).pop(),
                icon: const Icon(Icons.close_rounded, color: Colors.white),
              ),
            ],
          ),
        ),
      ),
    );
    await controller.pause();
  }

  @override
  Widget build(BuildContext context) {
    final controller = _controller;
    return GestureDetector(
      onTap: _open,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(12),
        child: SizedBox(
          width: 200,
          height: 130,
          child: Stack(
            fit: StackFit.expand,
            children: [
              if (_ready && controller != null)
                FittedBox(
                  fit: BoxFit.cover,
                  child: SizedBox(
                    width: controller.value.size.width,
                    height: controller.value.size.height,
                    child: VideoPlayer(controller),
                  ),
                )
              else
                Container(color: Colors.black54),
              const Center(
                child: Icon(Icons.play_circle_fill_rounded, size: 44, color: Colors.white),
              ),
            ],
          ),
        ),
      ),
    );
  }
}


class _AttachTile extends StatelessWidget {
  const _AttachTile({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      leading: Icon(icon, color: Theme.of(context).colorScheme.primary),
      title: Text(label, style: const TextStyle(fontWeight: FontWeight.w700)),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
      onTap: onTap,
    );
  }
}
