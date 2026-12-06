import 'dart:io';

import 'package:flutter/material.dart';
import 'package:gal/gal.dart';
import 'package:http/http.dart' as http;

/// Full screen image: pinch to zoom, and a button that saves the picture to
/// the phone's gallery.
class ImageViewerScreen extends StatefulWidget {
  const ImageViewerScreen({super.key, required this.url, this.caption, this.lang = 'ar'});

  final String url;
  final String? caption;
  final String lang;

  @override
  State<ImageViewerScreen> createState() => _ImageViewerScreenState();
}

class _ImageViewerScreenState extends State<ImageViewerScreen> {
  bool _saving = false;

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
      final res = await http.get(Uri.parse(widget.url));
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      body: SafeArea(
        child: Stack(
          children: [
            Positioned.fill(
              child: GestureDetector(
                onTap: () => Navigator.of(context).maybePop(),
                child: InteractiveViewer(
                  minScale: 1,
                  maxScale: 4,
                  child: Center(
                    child: Image.network(
                      widget.url,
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
              ),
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
            if (widget.caption != null && widget.caption!.isNotEmpty)
              Positioned(
                left: 16,
                right: 16,
                bottom: 16,
                child: Text(
                  widget.caption!,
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

/// Opens the full screen viewer from anywhere an image is shown.
Future<void> openImage(BuildContext context, String url, {String? caption, String lang = 'ar'}) {
  if (url.isEmpty) return Future<void>.value();
  return Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => ImageViewerScreen(url: url, caption: caption, lang: lang),
    ),
  );
}
