import 'dart:async';
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_webrtc/flutter_webrtc.dart';

import '../api/api_client.dart';

/// Where a call is right now. One value drives the whole call screen.
enum CallPhase { idle, outgoing, incoming, connecting, active, ended }

/// A tiny PCM wav made on the spot, so ringing needs no asset files.
Uint8List _wav(List<List<double>> notes, {double gap = 0, double total = 3.0}) {
  const rate = 16000;
  final n = (total * rate).round();
  final pcm = Int16List(n);
  var at = 0.0;
  for (final note in notes) {
    final freq = note[0], len = note[1], vol = note.length > 2 ? note[2] : 0.3;
    final freq2 = note.length > 3 ? note[3] : 0.0;
    final from = (at * rate).round();
    final to = math.min(n, ((at + len) * rate).round());
    for (var i = from; i < to; i++) {
      final t = i / rate;
      final env = math.min(1.0, math.min((i - from) / 400, (to - i) / 400));
      var v = math.sin(2 * math.pi * freq * t);
      if (freq2 > 0) v = (v + math.sin(2 * math.pi * freq2 * t)) / 2;
      pcm[i] = (v * vol * env * 32767).round();
    }
    at += len + gap;
  }
  final data = pcm.buffer.asUint8List();
  final b = BytesBuilder();
  void i32(int v) => b.add([v & 255, (v >> 8) & 255, (v >> 16) & 255, (v >> 24) & 255]);
  void i16(int v) => b.add([v & 255, (v >> 8) & 255]);
  b.add('RIFF'.codeUnits); i32(36 + data.length); b.add('WAVEfmt '.codeUnits);
  i32(16); i16(1); i16(1); i32(rate); i32(rate * 2); i16(2); i16(16);
  b.add('data'.codeUnits); i32(data.length); b.add(data);
  return b.toBytes();
}

/// Runs voice and video calls on the phone.
///
/// The media goes straight between the two devices (WebRTC); the server only
/// passes the ring, the answer and the ICE candidates. The phone has no
/// websocket, so while the app is open it asks the server every few seconds for
/// a ringing call and for the candidates it has not seen yet — that is what
/// makes a call ring and connect even with nothing but HTTP.
class CallManager extends ChangeNotifier {
  CallManager(this.api);

  static CallManager? _instance;

  /// One manager for the whole app: a call has to survive moving between screens.
  static CallManager of(ApiClient api) => _instance ??= CallManager(api);

  final ApiClient api;

  CallPhase phase = CallPhase.idle;
  Map<String, dynamic>? call;
  String kind = 'audio';
  String peerName = '';
  String? peerAvatar;
  bool muted = false;
  bool camOff = false;
  bool speakerOn = false;
  bool reconnecting = false;
  bool get hasLocalVideo => localStream?.getVideoTracks().isNotEmpty == true;
  bool get hasRemoteVideo => remoteStream?.getVideoTracks().isNotEmpty == true;
  String? error;
  String? notice;
  DateTime? connectedAt;

  RTCPeerConnection? _pc;
  MediaStream? localStream;
  MediaStream? remoteStream;
  final RTCVideoRenderer localRenderer = RTCVideoRenderer();
  final RTCVideoRenderer remoteRenderer = RTCVideoRenderer();

  List<Map<String, dynamic>> _ice = [];
  Timer? _watchTimer;
  Timer? _candidateTimer;
  Timer? _clock;
  Timer? _tick;
  Timer? _ringTimeout;
  Timer? _lostTimer;
  AudioPlayer? _ringer;
  bool _remoteSet = false;
  bool _negotiating = false;
  bool _facingFront = true;
  static const _ringSeconds = 40;
  int _lastCandidateId = 0;
  bool _renderersReady = false;
  bool _busy = false;
  static const MethodChannel _callService = MethodChannel('wasal/call_service');
  bool _serviceOn = false;
  bool _serviceVideo = false;

  /// Android stops a background app from using the microphone unless a
  /// foreground service of the matching type is running, so this follows the
  /// call: started when it rings, stopped when it ends.
  void _syncService() {
    final on = hasCall;
    if (on) {
      if (!_serviceOn || _serviceVideo != isVideo) {
        _serviceOn = true;
        _serviceVideo = isVideo;
        _callService
            .invokeMethod('start', {'text': statusText, 'video': isVideo})
            .catchError((_) => null);
      }
    } else if (_serviceOn) {
      _serviceOn = false;
      _callService.invokeMethod('stop').catchError((_) => null);
    }
  }

  int get callId => (call?['id'] as num?)?.toInt() ?? 0;
  bool get hasCall => phase != CallPhase.idle && phase != CallPhase.ended;
  bool get isVideo => kind == 'video';

  String get statusText {
    switch (phase) {
      case CallPhase.outgoing:
        return 'بيتصل...';
      case CallPhase.incoming:
        return isVideo ? 'مكالمة فيديو واردة' : 'مكالمة صوتية واردة';
      case CallPhase.connecting:
        return 'بيوصل...';
      case CallPhase.active:
        if (reconnecting) return 'بيحاول يرجع الاتصال...';
        final s = connectedAt == null ? 0 : DateTime.now().difference(connectedAt!).inSeconds;
        return 'المكالمة شغالة · ${s ~/ 60}:${(s % 60).toString().padLeft(2, '0')}';
      case CallPhase.ended:
        return error ?? 'المكالمة خلصت';
      case CallPhase.idle:
        return '';
    }
  }

  /// Start watching for calls. Safe to call more than once.
  void start() {
    _watchTimer ??= Timer.periodic(const Duration(seconds: 3), (_) => _pollPending());
    _pollPending();
  }

  void stop() {
    _watchTimer?.cancel();
    _watchTimer = null;
  }

  Future<void> _prepareRenderers() async {
    if (_renderersReady) return;
    await localRenderer.initialize();
    await remoteRenderer.initialize();
    _renderersReady = true;
  }

  Future<List<Map<String, dynamic>>> _servers() async {
    if (_ice.isNotEmpty) return _ice;
    try {
      _ice = await api.iceServers();
    } catch (_) {
      _ice = [
        {'urls': 'stun:stun.l.google.com:19302'}
      ];
    }
    return _ice;
  }

  Future<MediaStream> _media(bool video) => navigator.mediaDevices.getUserMedia({
        'audio': true,
        'video': video
            ? {'facingMode': 'user', 'width': {'ideal': 1280}, 'height': {'ideal': 720}}
            : false,
      });

  Future<RTCPeerConnection> _peer() async {
    final pc = await createPeerConnection({
      'iceServers': await _servers(),
      'sdpSemantics': 'unified-plan',
    });
    pc.onIceCandidate = (candidate) {
      if (candidate.candidate == null || callId == 0) return;
      api.sendCallCandidate(callId, {
        'candidate': candidate.candidate,
        'sdpMid': candidate.sdpMid,
        'sdpMLineIndex': candidate.sdpMLineIndex,
      }).catchError((_) {});
    };
    pc.onTrack = (event) {
      if (event.streams.isNotEmpty) {
        remoteStream = event.streams.first;
        remoteRenderer.srcObject = remoteStream;
        notifyListeners();

      }
    };
    pc.onConnectionState = (state) {
      if (state == RTCPeerConnectionState.RTCPeerConnectionStateConnected) {
        _lostTimer?.cancel();
        reconnecting = false;
        _stopRinger();
        _ringTimeout?.cancel();
        _setSpeaker(isVideo || speakerOn);
        connectedAt ??= DateTime.now();
        phase = CallPhase.active;
        _clock ??= Timer.periodic(const Duration(seconds: 1), (_) => notifyListeners());
        notifyListeners();
        _syncService();
      } else if (state == RTCPeerConnectionState.RTCPeerConnectionStateDisconnected) {
        reconnecting = true;
        notifyListeners();
        _lostTimer ??= Timer(const Duration(seconds: 25), () {
          error = 'الاتصال اتقطع';
          hangUp();
        });
      } else if (state == RTCPeerConnectionState.RTCPeerConnectionStateFailed) {
        error = 'المكالمة اتعطلت';
        hangUp();
      }
    };
    return pc;
  }

  Future<void> dial(String username, {String kind = 'audio', String name = '', String? avatar}) async {
    if (hasCall || _busy) return;
    _busy = true;
    this.kind = kind;
    peerName = name.isEmpty ? username : name;
    peerAvatar = avatar;
    error = null;
    phase = CallPhase.outgoing;
    notifyListeners();
    _syncService();

    try {
      await _prepareRenderers();
      localStream = await _media(kind == 'video');
      localRenderer.srcObject = localStream;
      _pc = await _peer();
      for (final track in localStream!.getTracks()) {
        await _pc!.addTrack(track, localStream!);
      }
      final offer = await _pc!.createOffer();
      await _pc!.setLocalDescription(offer);
      call = await api.startCall(to: username, kind: kind, offer: {'type': offer.type, 'sdp': offer.sdp});
      _remoteSet = false;
      _startCandidatePolling();
      _playRinger(back: true);
      _ringTimeout?.cancel();
      _ringTimeout = Timer(const Duration(seconds: _ringSeconds), () {
        if (phase == CallPhase.outgoing) {
          error = 'محدش رد';
          hangUp();
        }
      });
    } catch (e) {
      error = _message(e);
      await _teardown();
    } finally {
      _busy = false;
      notifyListeners();
    }
  }

  Future<void> accept() async {
    final incoming = call;
    if (incoming == null || _busy) return;
    _busy = true;
    _stopRinger();
    _ringTimeout?.cancel();
    try {
      await _prepareRenderers();
      kind = (incoming['kind'] as String?) ?? 'audio';
      localStream = await _media(kind == 'video');
      localRenderer.srcObject = localStream;
      _pc = await _peer();
      for (final track in localStream!.getTracks()) {
        await _pc!.addTrack(track, localStream!);
      }
      final offer = Map<String, dynamic>.from((incoming['offer'] as Map?) ?? const {});
      await _pc!.setRemoteDescription(RTCSessionDescription(offer['sdp'] as String?, offer['type'] as String?));
      final answer = await _pc!.createAnswer();
      await _pc!.setLocalDescription(answer);
      await api.answerCall(callId, {'type': answer.type, 'sdp': answer.sdp});
      _remoteSet = true;
      phase = CallPhase.connecting;
      _startCandidatePolling();
    } catch (e) {
      error = _message(e);
      await _teardown();
    } finally {
      _busy = false;
      notifyListeners();
    }
  }

  Future<void> decline() async {
    final id = callId;
    await _teardown();
    if (id != 0) {
      try {
        await api.declineCall(id);
      } catch (_) {}
    }
  }

  Future<void> hangUp() async {
    final id = callId;
    await _teardown();
    if (id != 0) {
      try {
        await api.endCall(id);
      } catch (_) {}
    }
  }

  void toggleMute() {
    final track = localStream?.getAudioTracks().isNotEmpty == true ? localStream!.getAudioTracks().first : null;
    if (track == null) return;
    track.enabled = !track.enabled;
    muted = !track.enabled;
    notifyListeners();
  }

  void clearNotice() {
    notice = null;
    notifyListeners();
  }

  Future<void> toggleCamera() async {
    final tracks = localStream?.getVideoTracks() ?? const <MediaStreamTrack>[];
    if (tracks.isNotEmpty) {
      tracks.first.enabled = !tracks.first.enabled;
      camOff = !tracks.first.enabled;
      notifyListeners();
      return;
    }
    // Voice call: turn the camera on in place, then renegotiate. No new ring.
    try {
      final v = await navigator.mediaDevices.getUserMedia({
        'audio': false,
        'video': {'facingMode': 'user'},
      });
      final track = v.getVideoTracks().first;
      await localStream!.addTrack(track);
      await _pc!.addTrack(track, localStream!);
      localRenderer.srcObject = localStream;
      kind = 'video';
      camOff = false;
      _setSpeaker(true);
      notifyListeners();
      await _renegotiate();
    } catch (_) {
      error = 'مقدرتش أشغّل الكاميرا';
      notifyListeners();
    }
  }

  Future<void> flipCamera() async {
    final tracks = localStream?.getVideoTracks() ?? const <MediaStreamTrack>[];
    if (tracks.isEmpty) return;
    try {
      await Helper.switchCamera(tracks.first);
      _facingFront = !_facingFront;
      notifyListeners();
    } catch (_) {}
  }

  bool get facingFront => _facingFront;

  Future<void> toggleSpeaker() async {
    speakerOn = !speakerOn;
    await _setSpeaker(speakerOn);
    notifyListeners();
  }

  Future<void> _setSpeaker(bool on) async {
    speakerOn = on;
    try {
      await Helper.setSpeakerphoneOn(on);
    } catch (_) {}
  }

  Future<void> _renegotiate() async {
    if (_pc == null || callId == 0) return;
    _negotiating = true;
    final offer = await _pc!.createOffer();
    await _pc!.setLocalDescription(offer);
    await api.sendCallCandidate(callId, {
      'description': {'type': offer.type, 'sdp': offer.sdp},
    });
    _negotiating = false;
  }

  Future<void> _onDescription(Map<String, dynamic> d) async {
    if (_pc == null) return;
    final desc = RTCSessionDescription(d['sdp'] as String?, d['type'] as String?);
    await _pc!.setRemoteDescription(desc);
    if (desc.type == 'offer') {
      final answer = await _pc!.createAnswer();
      await _pc!.setLocalDescription(answer);
      await api.sendCallCandidate(callId, {
        'description': {'type': answer.type, 'sdp': answer.sdp},
      });
      if (_pc!.getRemoteStreams().any((s) => s?.getVideoTracks().isNotEmpty == true)) {
        kind = 'video';
        _setSpeaker(true);
      }
      notifyListeners();
    }
  }

  // ---- ringing ---------------------------------------------------------

  Future<void> _playRinger({required bool back}) async {
    try {
      _ringer ??= AudioPlayer();
      await _ringer!.setReleaseMode(ReleaseMode.loop);
      final bytes = back
          ? _wav([
              [440, 1.0, 0.25, 480],
            ], total: 4.0)
          : _wav([
              [659, 0.18, 0.5],
              [784, 0.18, 0.5],
              [659, 0.18, 0.5],
              [784, 0.18, 0.5],
              [0, 0.5, 0.0],
              [659, 0.18, 0.5],
              [784, 0.18, 0.5],
              [659, 0.18, 0.5],
              [784, 0.18, 0.5],
            ], total: 2.8);
      await _ringer!.play(BytesSource(bytes, mimeType: 'audio/wav'));
    } catch (_) {}
  }

  Future<void> _stopRinger() async {
    try {
      await _ringer?.stop();
    } catch (_) {}
  }

  // ---- watching the server ---------------------------------------------

  /// Once per second while a call exists: has it been answered, declined,
  /// ended or missed? The phone has no websocket, so this is how it learns.
  void _startTick() {
    _tick?.cancel();
    _tick = Timer.periodic(const Duration(seconds: 1), (_) => _checkState());
  }

  Future<void> _checkState() async {
    if (callId == 0 || _busy) return;
    try {
      final fresh = await api.showCall(callId);
      final status = fresh['status'] as String?;
      if (status == 'accepted' && !_remoteSet && _pc != null && phase == CallPhase.outgoing) {
        final ans = Map<String, dynamic>.from((fresh['answer'] as Map?) ?? const {});
        if (ans.isNotEmpty) {
          _remoteSet = true;
          _stopRinger();
          _ringTimeout?.cancel();
          await _pc!.setRemoteDescription(RTCSessionDescription(ans['sdp'] as String?, ans['type'] as String?));
          phase = CallPhase.connecting;
          notifyListeners();
        }
      } else if (status == 'declined' || status == 'ended' || status == 'missed') {
        error = status == 'declined'
            ? 'رفض المكالمة'
            : status == 'missed'
                ? (phase == CallPhase.incoming ? 'مكالمة فايتة' : 'محدش رد')
                : 'المكالمة خلصت';
        await _teardown(keepError: true);
      }
    } catch (_) {}
  }

  Future<void> _pollPending() async {
    if (hasCall || _busy) return;
    try {
      final pending = await api.pendingCalls();
      if (pending.isEmpty) return;
      final incoming = pending.first;
      final caller = Map<String, dynamic>.from((incoming['caller'] as Map?) ?? const {});
      call = incoming;
      kind = (incoming['kind'] as String?) ?? 'audio';
      peerName = (caller['name'] as String?) ?? (caller['username'] as String?) ?? '';
      peerAvatar = caller['avatar'] as String?;
      phase = CallPhase.incoming;
      error = null;
      _playRinger(back: false);
      _startTick();
      _ringTimeout?.cancel();
      _ringTimeout = Timer(const Duration(seconds: _ringSeconds + 2), () {
        if (phase == CallPhase.incoming) {
          error = 'مكالمة فايتة';
          hangUp();
        }
      });
      notifyListeners();
      _syncService();
    } catch (_) {
      // offline or signed out: keep quiet, the next tick tries again
    }
  }

  void _startCandidatePolling() {
    _startTick();
    _candidateTimer?.cancel();
    _candidateTimer = Timer.periodic(const Duration(milliseconds: 800), (_) async {
      if (_pc == null || callId == 0 || _negotiating) return;
      try {
        final list = await api.callCandidates(callId, after: _lastCandidateId);
        for (final row in list) {
          _lastCandidateId = (row['id'] as num?)?.toInt() ?? _lastCandidateId;
          final c = Map<String, dynamic>.from((row['candidate'] as Map?) ?? const {});
          if (c.isEmpty) continue;
          if (c['description'] is Map) {
            await _onDescription(Map<String, dynamic>.from(c['description'] as Map));
            continue;
          }
          await _pc!.addCandidate(RTCIceCandidate(
            c['candidate'] as String?,
            c['sdpMid'] as String?,
            (c['sdpMLineIndex'] as num?)?.toInt(),
          ));
        }
      } catch (_) {}
    });
  }

  Future<void> _teardown({bool keepError = false}) async {  // ignore: unused_element_parameter
    notice = error;
    error = null;
    _tick?.cancel();
    _tick = null;
    _ringTimeout?.cancel();
    _lostTimer?.cancel();
    _lostTimer = null;
    reconnecting = false;
    _remoteSet = false;
    _stopRinger();
    _setSpeaker(false);
    _facingFront = true;
    _candidateTimer?.cancel();
    _candidateTimer = null;
    _clock?.cancel();
    _clock = null;
    connectedAt = null;
    muted = false;
    camOff = false;
    _lastCandidateId = 0;
    try {
      await _pc?.close();
    } catch (_) {}
    _pc = null;
    for (final s in [localStream, remoteStream]) {
      try {
        await s?.dispose();
      } catch (_) {}
    }
    localStream = null;
    remoteStream = null;
    localRenderer.srcObject = null;
    remoteRenderer.srcObject = null;
    call = null;
    phase = CallPhase.idle;
    notifyListeners();
    _syncService();
  }

  String _message(Object e) {
    if (e is ApiException) return e.message;
    final text = e.toString();
    if (text.contains('Permission') || text.contains('NotAllowed')) {
      return 'التطبيق محتاج إذن المايك والكاميرا';
    }
    return 'مش قادر أبدأ المكالمة';
  }

  @override
  void dispose() {
    stop();
    _teardown();
    localRenderer.dispose();
    remoteRenderer.dispose();
    super.dispose();
  }
}
