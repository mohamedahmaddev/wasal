import 'package:flutter/foundation.dart';
import 'api/api_client.dart';

enum UploadState { pending, sending, sent, failed }

/// One upload that runs behind the screen the user is on. The work itself is
/// a closure so the owning screen decides how to upload and how to show the
/// result; the queue only runs it, tracks the state and retries it.
class UploadTask {
  UploadTask({required this.id, required this.label, required this.run});

  final String id;
  final String label;
  final Future<void> Function() run;

  UploadState state = UploadState.pending;
  String? error;

  bool get active => state == UploadState.pending || state == UploadState.sending;
}

/// A single background lane for media uploads, so publishing a story or a
/// voice note never blocks browsing.
class UploadQueue extends ChangeNotifier {
  UploadQueue._();

  static final UploadQueue instance = UploadQueue._();

  final List<UploadTask> _tasks = [];
  bool _running = false;

  List<UploadTask> get tasks => List.unmodifiable(_tasks);
  bool get busy => _tasks.any((t) => t.active);
  int get activeCount => _tasks.where((t) => t.active).length;

  UploadTask add({required String label, required Future<void> Function() run}) {
    final task = UploadTask(
      id: 'up${DateTime.now().microsecondsSinceEpoch}',
      label: label,
      run: run,
    );
    _tasks.add(task);
    notifyListeners();
    _pump();
    return task;
  }

  Future<void> retry(UploadTask task) async {
    if (task.state != UploadState.failed) return;
    task.error = null;
    task.state = UploadState.pending;
    notifyListeners();
    await _pump();
  }

  /// Drops the finished rows; a failed row stays until the user retries or
  /// dismisses it, so nothing disappears silently.
  void clearSent() {
    _tasks.removeWhere((t) => t.state == UploadState.sent);
    notifyListeners();
  }

  void dismiss(UploadTask task) {
    _tasks.remove(task);
    notifyListeners();
  }

  Future<void> _pump() async {
    if (_running) return;
    _running = true;
    try {
      while (true) {
        UploadTask? next;
        for (final t in _tasks) {
          if (t.state == UploadState.pending) {
            next = t;
            break;
          }
        }
        if (next == null) break;
        next.state = UploadState.sending;
        notifyListeners();
        try {
          await next.run();
          next.state = UploadState.sent;
        } catch (e) {
          next.state = UploadState.failed;
          next.error = errorText(e);
        }
        notifyListeners();
        // Finished rows are dropped shortly after, so the banner clears itself.
        if (next.state == UploadState.sent) {
          final done = next;
          Future<void>.delayed(const Duration(seconds: 4), () {
            if (done.state == UploadState.sent && _tasks.contains(done)) {
              _tasks.remove(done);
              notifyListeners();
            }
          });
        }
      }
    } finally {
      _running = false;
    }
  }
}
