import 'package:flutter/material.dart';
import 'package:flutter_webrtc/flutter_webrtc.dart';

import '../calls/call_manager.dart';

/// The whole screen while a call is happening: who it is, the video (when it is
/// a video call), and the buttons people expect.
class CallScreen extends StatelessWidget {
  const CallScreen({super.key, required this.manager});

  final CallManager manager;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final incoming = manager.phase == CallPhase.incoming;
    final video = (manager.isVideo || manager.hasLocalVideo) && manager.phase == CallPhase.active && (manager.hasRemoteVideo || manager.hasLocalVideo);
    final avatar = manager.peerAvatar;

    return Material(
      color: const Color(0xF2090910),
      child: SafeArea(
        child: Stack(
          children: [
            if (video)
              Positioned.fill(
                child: RTCVideoView(
                  manager.remoteRenderer,
                  objectFit: RTCVideoViewObjectFit.RTCVideoViewObjectFitCover,
                ),
              ),
            if (video && !manager.camOff)
              Positioned(
                top: 16,
                right: 16,
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(16),
                  child: SizedBox(
                    width: 104,
                    height: 148,
                    child: RTCVideoView(
                      manager.localRenderer,
                      mirror: true,
                      objectFit: RTCVideoViewObjectFit.RTCVideoViewObjectFitCover,
                    ),
                  ),
                ),
              ),
            Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (!video) ...[
                    CircleAvatar(
                      radius: 52,
                      backgroundColor: scheme.primary.withValues(alpha: 0.25),
                      backgroundImage: (avatar != null && avatar.isNotEmpty) ? NetworkImage(avatar) : null,
                      child: (avatar == null || avatar.isEmpty)
                          ? Text(
                              manager.peerName.isEmpty ? '?' : manager.peerName.substring(0, 1),
                              style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800),
                            )
                          : null,
                    ),
                    const SizedBox(height: 18),
                  ],
                  Text(
                    manager.peerName,
                    style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    manager.statusText,
                    style: TextStyle(color: Colors.white.withValues(alpha: 0.75), fontSize: 14),
                  ),
                ],
              ),
            ),
            Align(
              alignment: Alignment.bottomCenter,
              child: Padding(
                padding: const EdgeInsets.only(bottom: 42),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: incoming
                      ? [
                          _RoundButton(icon: Icons.call_end_rounded, color: const Color(0xFFE11D48), onTap: manager.decline, label: 'ارفض'),
                          const SizedBox(width: 26),
                          _RoundButton(icon: Icons.call_rounded, color: const Color(0xFF16A34A), onTap: manager.accept, label: 'رد'),
                        ]
                      : [
                          _RoundButton(
                            icon: manager.muted ? Icons.mic_off_rounded : Icons.mic_rounded,
                            color: manager.muted ? const Color(0xFFE11D48) : Colors.white.withValues(alpha: 0.18),
                            onTap: manager.toggleMute,
                            label: manager.muted ? 'شغّل الصوت' : 'كتم الصوت',
                          ),
                          const SizedBox(width: 14),
                          _RoundButton(
                            icon: manager.speakerOn ? Icons.volume_up_rounded : Icons.phone_in_talk_rounded,
                            color: manager.speakerOn ? Colors.white.withValues(alpha: 0.9) : Colors.white.withValues(alpha: 0.18),
                            iconColor: manager.speakerOn ? Colors.black : Colors.white,
                            onTap: manager.toggleSpeaker,
                            label: manager.speakerOn ? 'سماعة الودن' : 'السماعة',
                          ),
                          const SizedBox(width: 14),
                          _RoundButton(
                            icon: manager.hasLocalVideo && !manager.camOff ? Icons.videocam_rounded : Icons.videocam_off_rounded,
                            color: manager.hasLocalVideo && !manager.camOff ? Colors.white.withValues(alpha: 0.18) : const Color(0x33FFFFFF),
                            onTap: manager.toggleCamera,
                            label: manager.hasLocalVideo ? (manager.camOff ? 'شغّل الكاميرا' : 'اقفل الكاميرا') : 'شغّل الكاميرا',
                          ),
                          if (manager.hasLocalVideo) ...[
                            const SizedBox(width: 14),
                            _RoundButton(icon: Icons.cameraswitch_rounded, color: Colors.white.withValues(alpha: 0.18), onTap: manager.flipCamera, label: 'اقلب الكاميرا'),
                          ],
                          const SizedBox(width: 14),
                          _RoundButton(icon: Icons.call_end_rounded, color: const Color(0xFFE11D48), onTap: manager.hangUp, label: 'اقفل'),
                        ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _RoundButton extends StatelessWidget {
  const _RoundButton({required this.icon, required this.color, required this.onTap, required this.label, this.iconColor = Colors.white});

  final IconData icon;
  final Color color;
  final VoidCallback onTap;
  final String label;
  final Color iconColor;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      child: InkWell(
        onTap: onTap,
        customBorder: const CircleBorder(),
        child: Container(
          width: 56,
          height: 56,
          decoration: BoxDecoration(color: color, shape: BoxShape.circle),
          child: Icon(icon, color: iconColor, size: 26),
        ),
      ),
    );
  }
}

/// Sits above every screen: starts the watcher and shows the call screen the
/// moment a call rings or is dialled.
class CallHost extends StatefulWidget {
  const CallHost({super.key, required this.manager, required this.child});

  final CallManager manager;
  final Widget child;

  @override
  State<CallHost> createState() => _CallHostState();
}

class _CallHostState extends State<CallHost> {
  @override
  void initState() {
    super.initState();
    widget.manager.start();
  }

  @override
  void dispose() {
    widget.manager.stop();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: widget.manager,
      builder: (context, _) {
        return Stack(
          children: [
            widget.child,
            if (widget.manager.hasCall) Positioned.fill(child: CallScreen(manager: widget.manager)),
            if (widget.manager.notice != null && !widget.manager.hasCall) _NoticeToast(manager: widget.manager),
          ],
        );
      },
    );
  }
}

class _NoticeToast extends StatefulWidget {
  const _NoticeToast({required this.manager});

  final CallManager manager;

  @override
  State<_NoticeToast> createState() => _NoticeToastState();
}

class _NoticeToastState extends State<_NoticeToast> {
  String? _text;

  @override
  void initState() {
    super.initState();
    _text = widget.manager.notice;
    Future.delayed(const Duration(seconds: 4), () {
      if (!mounted) return;
      widget.manager.clearNotice();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Positioned(
      left: 24,
      right: 24,
      bottom: 110,
      child: IgnorePointer(
        child: Material(
          color: const Color(0xE6101018),
          borderRadius: BorderRadius.circular(14),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            child: Text(_text ?? '', textAlign: TextAlign.center, style: const TextStyle(color: Colors.white)),
          ),
        ),
      ),
    );
  }
}
