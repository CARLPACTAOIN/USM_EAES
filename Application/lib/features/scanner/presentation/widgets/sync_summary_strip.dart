import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';
import '../scanner_controller.dart';

/// Compact, glanceable sync status used on the Scanner and Live Scanner
/// screens. It is intentionally read-only: the full panel with retry actions
/// lives on the Offline Tools tab to avoid duplicating controls.
class SyncSummaryStrip extends StatelessWidget {
  const SyncSummaryStrip({super.key, required this.controller});

  final ScannerController controller;

  @override
  Widget build(BuildContext context) {
    final ctrl = controller;
    final c = AppColors.of(context);
    final (tone, icon) = _status(ctrl);

    return EventiaCard(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      child: Row(
        children: [
          Icon(icon, size: 20, color: c.toneInk(tone)),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              ctrl.syncStatusMessage,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(context).textTheme.labelLarge,
            ),
          ),
          if (ctrl.pendingCount > 0) ...[
            const SizedBox(width: 8),
            StatusTag('${ctrl.pendingCount} pending', tone: Tone.warning),
          ],
          if (ctrl.failedCount > 0) ...[
            const SizedBox(width: 6),
            StatusTag('${ctrl.failedCount} failed', tone: Tone.danger),
          ],
        ],
      ),
    );
  }

  (Tone, IconData) _status(ScannerController ctrl) {
    if (ctrl.syncing) return (Tone.info, Icons.cloud_sync_outlined);
    if (!ctrl.isOnline) return (Tone.warning, Icons.cloud_off_rounded);
    if (ctrl.failedCount > 0) {
      return (Tone.danger, Icons.error_outline_rounded);
    }
    if (ctrl.pendingCount == 0) {
      return (Tone.success, Icons.cloud_done_outlined);
    }
    return (Tone.warning, Icons.cloud_upload_outlined);
  }
}
