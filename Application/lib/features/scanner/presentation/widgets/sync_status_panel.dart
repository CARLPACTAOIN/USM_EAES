import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';
import '../scanner_controller.dart';

class SyncStatusPanel extends StatelessWidget {
  const SyncStatusPanel({super.key, required this.controller});

  final ScannerController controller;

  @override
  Widget build(BuildContext context) {
    final ctrl = controller;
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    final hasUnsynced = ctrl.pendingCount > 0 || ctrl.failedCount > 0;

    return EventiaCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: Text('Sync status', style: text.titleLarge)),
              StatusTag(
                ctrl.isOnline ? 'Online' : 'Offline',
                tone: ctrl.isOnline ? Tone.success : Tone.warning,
              ),
            ],
          ),
          const SizedBox(height: 14),
          _Ledger(
            figures: [
              ('Pending', ctrl.pendingCount, Tone.warning),
              ('Synced', ctrl.syncedCount, null),
              ('Failed', ctrl.failedCount, Tone.danger),
            ],
          ),
          const SizedBox(height: 14),
          Text(ctrl.syncStatusMessage, style: text.titleSmall),
          if (ctrl.lastSyncAttempt != null)
            _MetaLine(
              label: 'Last sync attempt',
              value: _formatTime(ctrl.lastSyncAttempt!),
            ),
          if (ctrl.lastSuccessfulSync != null)
            _MetaLine(
              label: 'Last successful sync',
              value: _formatTime(ctrl.lastSuccessfulSync!),
            ),
          if (hasUnsynced) ...[
            const SizedBox(height: 14),
            const Notice(
              tone: Tone.warning,
              icon: Icons.warning_amber_rounded,
              title: 'Do not uninstall the app until all scans are synced.',
            ),
          ],
          const SizedBox(height: 16),
          FilledButton.icon(
            onPressed: !ctrl.isOnline || ctrl.syncing || !hasUnsynced
                ? null
                : ctrl.syncPending,
            icon: ctrl.syncing
                ? ButtonSpinner(color: c.inkSoft)
                : const Icon(Icons.cloud_upload_outlined, size: 20),
            label: Text(ctrl.syncing ? 'Syncing…' : 'Sync Pending'),
          ),
          const SizedBox(height: 10),
          OutlinedButton.icon(
            onPressed: !ctrl.isOnline || ctrl.syncing || ctrl.failedCount == 0
                ? null
                : ctrl.retryFailedScans,
            icon: const Icon(Icons.replay_rounded, size: 20),
            label: const Text('Retry Failed'),
          ),
        ],
      ),
    );
  }

  String _formatTime(DateTime value) {
    final local = value.toLocal();
    final hour = local.hour % 12 == 0 ? 12 : local.hour % 12;
    final minute = local.minute.toString().padLeft(2, '0');
    final period = local.hour >= 12 ? 'PM' : 'AM';
    return '${local.month}/${local.day}/${local.year}, $hour:$minute $period';
  }
}

/// Related figures read as one line, not as cards. A figure takes its tone only
/// when it is above zero and someone must act on it.
class _Ledger extends StatelessWidget {
  const _Ledger({required this.figures});

  final List<(String, int, Tone?)> figures;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    return Container(
      decoration: BoxDecoration(
        border: Border(
          top: BorderSide(color: c.accent, width: 3),
          bottom: BorderSide(color: c.border),
        ),
      ),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (index, (label, value, tone)) in figures.indexed) ...[
              if (index > 0) const VerticalDivider(width: 1),
              Expanded(
                child: Padding(
                  padding: EdgeInsets.fromLTRB(index == 0 ? 0 : 14, 10, 8, 12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '$value',
                        style: text.headlineMedium?.copyWith(
                          color: tone != null && value > 0
                              ? c.toneInk(tone)
                              : c.heading,
                        ),
                      ),
                      Text(
                        label,
                        style: text.bodyMedium?.copyWith(color: c.inkSoft),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _MetaLine extends StatelessWidget {
  const _MetaLine({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: Text(
        '$label: $value',
        style: Theme.of(
          context,
        ).textTheme.bodySmall?.copyWith(color: AppColors.of(context).inkSoft),
      ),
    );
  }
}
