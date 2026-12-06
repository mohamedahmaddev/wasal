import 'package:flutter/material.dart';

import '../strings.dart';
import '../upload_queue.dart';

/// Small live row for uploads running behind the current screen: pending,
/// sent, or failed with a retry that does not ask for the media again.
class UploadBanner extends StatelessWidget {
  const UploadBanner({super.key, required this.t});

  final T t;

  @override
  Widget build(BuildContext context) {
    final queue = UploadQueue.instance;
    final scheme = Theme.of(context).colorScheme;
    return AnimatedBuilder(
      animation: queue,
      builder: (context, _) {
        if (queue.tasks.isEmpty) return const SizedBox.shrink();
        return Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final task in queue.tasks)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 8, 0),
                child: Row(
                  children: [
                    if (task.state == UploadState.sending)
                      const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2))
                    else
                      Icon(
                        task.state == UploadState.failed
                            ? Icons.error_outline_rounded
                            : Icons.check_circle_outline_rounded,
                        size: 16,
                        color: task.state == UploadState.failed ? scheme.error : scheme.primary,
                      ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        task.error ?? task.label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                              color: task.state == UploadState.failed ? scheme.error : null,
                            ),
                      ),
                    ),
                    if (task.state == UploadState.failed) ...[
                      TextButton(onPressed: () => queue.retry(task), child: Text(t('retry'))),
                      IconButton(
                        visualDensity: VisualDensity.compact,
                        onPressed: () => queue.dismiss(task),
                        icon: const Icon(Icons.close_rounded, size: 16),
                      ),
                    ],
                  ],
                ),
              ),
          ],
        );
      },
    );
  }
}
