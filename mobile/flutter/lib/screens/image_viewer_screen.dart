import 'dart:io';
import '../api/api_client.dart';

import 'package:flutter/material.dart';
import 'package:gal/gal.dart';
import 'package:http/http.dart' as http;

/// Full screen image: pinch to zoom, and a button that saves the picture to
/// the phone's gallery.
class ImageViewerScreen extends StatefulWidget {
  const ImageViewerScreen({
    super.key,
    required this.url,
    this.caption,
    this.lang = 'ar',
    this.urls,
    this.captions,
  });

  final String url;
  final String? caption;
  final String lang;

  /// The whole set the picture belongs to, so the viewer can be swiped like a
  /// gallery instead of showing one picture and closing.
  final List<String>? urls;
  final List<String?>? captions;

  @override
  State<ImageViewerScreen> createState() => _ImageViewerScreenState();
}

class _ImageViewerScreenState extends State<ImageViewerScreen> {
  bool _saving = false;

  late final PageController _pages = PageController();
  int _index = 0;

  bool get _gallery => widget.urls != null && widget.urls!.length > 1;

  String get _current => _gallery ? widget.urls![_index] : widget.url;

  String? get _currentCaption {
    if (!_gallery) return widget.caption;
    final caps = widget.captions;
    if (caps == null || _index >= caps.length) return null;

    return caps[_index];
  }

  bool get _en => widget.lang == 'en';
  String get _savedText => _en ? 'Saved to your photos' : 'اتحفظت في الصور';
  String get _failedText => _en ? 'Could not save the image' : 'معرفتش أحفظ الصورة';
  String get _deniedText => _en ? 'Allow photo access to save' : 'اسمح بالوصول للصور عشان تحفظ';

  Future<void> _download() async {
    if (_saving) return;
    setState(() => _saving = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      var allowed = await Gal.hasPermission(toAlbum: true);
      if (!allowed) allowed = await Gal.requestPermission(toAlbum: true);
      if (!allowed) {
        messenger.showSnackBar(SnackBar(content: Text(_deniedText)));
        return;
      }
      final res = await http.get(Uri.parse(_current));
      if (res.statusCode >= 400) throw Exception('HTTP ${res.statusCode}');
      final dir = Directory.systemTemp.createTempSync('wasal_img');
      final file = File('${dir.path}/wasal.jpg');
      await file.writeAsBytes(res.bodyBytes);
      await Gal.putImage(file.path, album: 'وصال');
      messenger.showSnackBar(SnackBar(content: Text(_savedText)));
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(_failedText)));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  /// One picture, zoomable, and a tap outside the zoom closes the viewer.
  Widget _page(String url) {
    return _ZoomPage(url: url, onTap: () => Navigator.of(context).maybePop());
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      body: SafeArea(
        child: Stack(
          children: [
            Positioned.fill(
              child: _gallery
                  ? PageView.builder(
                      controller: _pages,
                      itemCount: widget.urls!.length,
                      onPageChanged: (i) => setState(() => _index = i),
                      itemBuilder: (_, i) => _page(widget.urls![i]),
                    )
                  : _page(widget.url),
            ),
            Positioned(
              top: 4,
              left: 4,
              child: IconButton(
                onPressed: () => Navigator.of(context).maybePop(),
                icon: const Icon(Icons.close_rounded, color: Colors.white),
              ),
            ),
            Positioned(
              top: 4,
              right: 4,
              child: IconButton(
                onPressed: _saving ? null : _download,
                icon: _saving
                    ? const SizedBox(
                        width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Icon(Icons.download_rounded, color: Colors.white),
              ),
            ),
            if (_gallery)
              Positioned(
                top: 10,
                left: 0,
                right: 0,
                child: Center(
                  child: Text(
                    '${_index + 1}/${widget.urls!.length}',
                    style: const TextStyle(color: Colors.white70, fontSize: 13),
                  ),
                ),
              ),
            if (_currentCaption != null && _currentCaption!.isNotEmpty)
              Positioned(
                left: 16,
                right: 16,
                bottom: 16,
                child: Text(
                  _currentCaption!,
                  style: const TextStyle(color: Colors.white, fontSize: 14),
                  maxLines: 3,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Opens the full screen viewer from anywhere an image is shown. Pass [urls]
/// to open a whole set the person can swipe through.
Future<void> openImage(
  BuildContext context,
  String url, {
  String? caption,
  String lang = 'ar',
  List<String>? urls,
  List<String?>? captions,
}) {
  if (url.isEmpty) return Future<void>.value();
  return Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => ImageViewerScreen(
        url: url,
        caption: caption,
        lang: lang,
        urls: urls,
        captions: captions,
      ),
    ),
  );
}

/// One picture in the viewer. Pinching zooms it; a swipe moves to the next
/// picture while it is not zoomed, and pans inside it once it is.
class _ZoomPage extends StatefulWidget {
  const _ZoomPage({required this.url, required this.onTap});

  final String url;
  final VoidCallback onTap;

  @override
  State<_ZoomPage> createState() => _ZoomPageState();
}

class _ZoomPageState extends State<_ZoomPage> {
  final _transform = TransformationController();
  bool _zoomed = false;

  @override
  void initState() {
    super.initState();
    _transform.addListener(() {
      final zoomed = _transform.value.getMaxScaleOnAxis() > 1.05;
      if (zoomed != _zoomed) setState(() => _zoomed = zoomed);
    });
  }

  @override
  void dispose() {
    _transform.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: widget.onTap,
      child: InteractiveViewer(
        transformationController: _transform,
        minScale: 1,
        maxScale: 4,
        panEnabled: _zoomed,
        child: Center(
          child: Image.network(
            widget.url, headers: ApiClient.imageHeaders,
            fit: BoxFit.contain,
            loadingBuilder: (context, child, progress) => progress == null
                ? child
                : const Center(child: CircularProgressIndicator(color: Colors.white)),
            errorBuilder: (_, __, ___) => const Center(
              child: Icon(Icons.broken_image_outlined, color: Colors.white54, size: 48),
            ),
          ),
        ),
      ),
    );
  }
}
