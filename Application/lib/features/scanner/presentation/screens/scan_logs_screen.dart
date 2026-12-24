import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';

import '../../domain/offline_scan.dart';
import '../../domain/scan_sync_status.dart';
import '../../domain/scan_type.dart';
import '../scanner_controller.dart';

/// Screen 4 — Scan Logs.
///
/// Shows recent scans for the active event in reverse-chronological order.
/// Includes student name (or "Unresolved QR"), scan type chip, timestamp, and
/// sync/resolution status.
class ScanLogsScreen extends StatefulWidget {
  const ScanLogsScreen({super.key, required this.controller});

  final ScannerController controller;

  @override
  State<ScanLogsScreen> createState() => _ScanLogsScreenState();
}

class _ScanLogsScreenState extends State<ScanLogsScreen> {
  List<OfflineScan>? _scans;
  bool _loading = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadScans();
  }

  Future<void> _loadScans() async {
    if (!widget.controller.hasSession) return;

    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final scans = await widget.controller.recentScans(limit: 100);
      if (mounted) setState(() => _scans = scans);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.controller.hasSession) {
      return _centered(
        const EmptyState(
          icon: Icons.receipt_long_outlined,
          title: 'No active session',
          message: 'Open a scanner session to view captured attendance logs.',
        ),
      );
    }

    if (_loading) return const Center(child: CircularProgressIndicator());

    if (_error != null) {
      return _centered(
        EmptyState(
          icon: Icons.error_outline_rounded,
          title: 'Could not load logs',
          message: _error!,
          action: _refreshButton('Retry'),
        ),
      );
    }

    final scans = _scans ?? [];

    if (scans.isEmpty) {
      return _centered(
        EmptyState(
          icon: Icons.inbox_outlined,
          title: 'No scans yet',
          message: 'Scans captured during this event will appear here.',
          action: _refreshButton('Refresh'),
        ),
      );
    }

    final text = Theme.of(context).textTheme;
    final c = AppColors.of(context);
    return RefreshIndicator(
      onRefresh: _loadScans,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 20, 16, 12),
            sliver: SliverToBoxAdapter(
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      '${scans.length} scan${scans.length == 1 ? '' : 's'}',
                      style: text.titleLarge,
                    ),
                  ),
                  Text(
                    'Pull to refresh',
                    style: text.bodySmall?.copyWith(color: c.inkSoft),
                  ),
                ],
              ),
            ),
          ),
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 32),
            sliver: DecoratedSliver(
              decoration: EventiaCard.decoration(c),
              sliver: SliverList.separated(
                itemCount: scans.length,
                separatorBuilder: (_, _) => const Divider(),
                itemBuilder: (context, index) =>
                    _ScanLogTile(scan: scans[index]),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _centered(Widget child) =>
      Center(child: SingleChildScrollView(child: child));

  Widget _refreshButton(String label) => OutlinedButton.icon(
    onPressed: _loadScans,
    icon: const Icon(Icons.refresh_rounded, size: 20),
    label: Text(label),
    style: OutlinedButton.styleFrom(minimumSize: const Size(140, 48)),
  );
}

class _ScanLogTile extends StatelessWidget {
  const _ScanLogTile({required this.scan});
  final OfflineScan scan;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    final isTimeIn = scan.scanType == ScanType.timeIn;
    final isFailed = scan.syncStatus == ScanSyncStatus.failed;
    final rejection = isFailed
        ? scanRejectionMessage(scan.failureReason ?? '')
        : null;

    final (statusLabel, statusTone) = rejection != null
        ? ('Rejected', Tone.danger)
        : isFailed
        ? ('Failed', Tone.danger)
        : scan.syncedAt != null
        ? ('Synced', Tone.success)
        : scan.resolutionStatus == 'pending_server_lookup'
        ? ('Unresolved', Tone.warning)
        : ('Pending sync', Tone.warning);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(
            isTimeIn ? Icons.login_rounded : Icons.logout_rounded,
            color: c.accent,
            size: 22,
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  scan.studentId != null ? scan.qrCodeValue : 'Unresolved QR',
                  style: text.titleSmall,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 2),
                Text(
                  '${scan.scanType.label}, ${_formatTime(scan.scannedAt)}',
                  style: text.bodySmall?.copyWith(color: c.inkSoft),
                ),
                if (isFailed && scan.failureReason != null) ...[
                  const SizedBox(height: 4),
                  Text(
                    rejection ?? _failureMessage(scan.failureReason!),
                    style: text.bodySmall?.copyWith(color: c.danger),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(width: 10),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              StatusTag(statusLabel, tone: statusTone),
              if (scan.manualEntry) ...[
                const SizedBox(height: 4),
                const StatusTag('Manual'),
              ],
            ],
          ),
        ],
      ),
    );
  }

  String _failureMessage(String reason) => switch (reason) {
    'unconfirmed' => 'The server did not confirm this scan. Retry sync.',
    'network_error' => 'Connection failed. Retry sync.',
    _ => reason.replaceAll('_', ' '),
  };

  String _formatTime(DateTime dt) {
    final local = dt.toLocal();
    final h = local.hour.toString().padLeft(2, '0');
    final m = local.minute.toString().padLeft(2, '0');
    final mon = _monthAbbr(local.month);
    return '${local.day} $mon $h:$m';
  }

  String _monthAbbr(int month) {
    const months = [
      'Jan',
      'Feb',
      'Mar',
      'Apr',
      'May',
      'Jun',
      'Jul',
      'Aug',
      'Sep',
      'Oct',
      'Nov',
      'Dec',
    ];
    return months[month - 1];
  }
}
