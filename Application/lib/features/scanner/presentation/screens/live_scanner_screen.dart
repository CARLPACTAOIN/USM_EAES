import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../../../../config/app_colors.dart';
import '../../../../config/app_config.dart';
import '../../../../ui/components.dart';
import '../../domain/scan_type.dart';
import '../formatters/student_id_input_formatter.dart';
import '../scanner_controller.dart';
import '../widgets/scan_result_card.dart';
import '../widgets/scanner_viewfinder.dart';
import '../widgets/sync_summary_strip.dart';

class LiveScannerScreen extends StatefulWidget {
  const LiveScannerScreen({super.key, required this.controller});

  final ScannerController controller;

  @override
  State<LiveScannerScreen> createState() => _LiveScannerScreenState();
}

class _LiveScannerScreenState extends State<LiveScannerScreen> {
  bool _showDuplicateOverlay = false;
  bool _showManualEntry = false;
  String? _manualError;
  final TextEditingController _manualController = TextEditingController();
  Timer? _duplicateOverlayTimer;

  /// Post-scan throttle: after a successful capture, ignore detections for a
  /// short window so we don't rapidly read the next QR (or re-read this one).
  bool _scanThrottled = false;
  Timer? _scanThrottleTimer;

  /// Frame-presence tracking for the "QR must leave the frame" guard.
  /// Holds the raw value currently sitting in the camera frame; cleared once
  /// the camera reports no detections for [AppConfig.frameClearMs].
  String? _valueInFrame;
  String? _handledValueInFrame;
  bool _reportedFrameRepeat = false;
  Timer? _frameClearTimer;

  ScannerController get _ctrl => widget.controller;

  @override
  void dispose() {
    _duplicateOverlayTimer?.cancel();
    _scanThrottleTimer?.cancel();
    _frameClearTimer?.cancel();
    _manualController.dispose();
    super.dispose();
  }

  ViewfinderProcessingState get _processingState {
    if (_ctrl.isSavingScan) {
      return ViewfinderProcessingState.saving;
    }
    if (_showDuplicateOverlay) {
      return ViewfinderProcessingState.duplicate;
    }
    if (_scanThrottled && _ctrl.lastScanResult?.success == true) {
      return ViewfinderProcessingState.captured;
    }
    return ViewfinderProcessingState.idle;
  }

  void _showDuplicateFeedback() {
    _duplicateOverlayTimer?.cancel();
    setState(() => _showDuplicateOverlay = true);
    HapticFeedback.lightImpact();
    _duplicateOverlayTimer = Timer(const Duration(milliseconds: 1800), () {
      if (mounted) {
        setState(() => _showDuplicateOverlay = false);
      }
    });
  }

  /// Begins the post-scan throttle window after a successful capture.
  void _startScanThrottle() {
    _scanThrottleTimer?.cancel();
    setState(() => _scanThrottled = true);
    HapticFeedback.mediumImpact();
    _scanThrottleTimer = Timer(
      Duration(milliseconds: AppConfig.postScanThrottleMs),
      () {
        if (mounted) setState(() => _scanThrottled = false);
      },
    );
  }

  /// Re-arms the timer that clears [_valueInFrame] once the QR leaves the view.
  /// While a code stays in frame, detections keep firing and re-arm this timer,
  /// so it only fires after the frame is empty for [AppConfig.frameClearMs].
  void _armFrameClearTimer() {
    _frameClearTimer?.cancel();
    _frameClearTimer = Timer(
      Duration(milliseconds: AppConfig.frameClearMs),
      _clearFrame,
    );
  }

  void _clearFrame() {
    _valueInFrame = null;
    _handledValueInFrame = null;
    _reportedFrameRepeat = false;
  }

  Future<void> _handleScan(BarcodeCapture capture) async {
    if (!_ctrl.hasSession || _showManualEntry) return;

    final rawValue = capture.barcodes
        .map((barcode) => barcode.rawValue?.trim())
        .whereType<String>()
        .where((value) => value.isNotEmpty)
        .firstOrNull;

    if (rawValue == null) return;

    // Keep frame-presence tracking fresh on every detection (even while saving
    // or throttled) so the "must leave frame" guard stays accurate.
    if (rawValue != _valueInFrame) _clearFrame();
    _valueInFrame = rawValue;
    _armFrameClearTimer();

    // Guard 1: saving in progress or post-scan throttle window is active.
    if (_ctrl.isSavingScan || _scanThrottled) return;

    // Guard 2 (optional): same code has not left the frame yet.
    if (AppConfig.requireQrExitFrame && rawValue == _handledValueInFrame) {
      if (!_reportedFrameRepeat) {
        _reportedFrameRepeat = true;
        _showDuplicateFeedback();
      }
      return;
    }

    final result = await _ctrl.recordQr(rawValue);
    if (!mounted || _showManualEntry) return;
    if ((result.success || result.isDuplicate) && rawValue == _valueInFrame) {
      _handledValueInFrame = rawValue;
      _reportedFrameRepeat = result.isDuplicate;
    }
    if (result.success) {
      _startScanThrottle();
    } else if (result.isDuplicate) {
      _showDuplicateFeedback();
    }
  }

  Future<void> _handleManualScan() async {
    final value = _manualController.text.trim();
    if (value.isEmpty) {
      setState(
        () => _manualError =
            'Enter a valid student ID number, example: 23-72634.',
      );
      return;
    }

    final result = await _ctrl.recordQr(value, manual: true);
    if (!mounted || !_showManualEntry) return;
    if (!result.success) {
      setState(
        () => _manualError = result.isDuplicate ? result.title : result.detail,
      );
      return;
    }

    _manualController.clear();
    _closeManualEntry();
  }

  void _closeManualEntry() {
    FocusScope.of(context).unfocus();
    setState(() {
      _manualError = null;
      _showManualEntry = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _ctrl,
      builder: (context, _) {
        return Scaffold(
          resizeToAvoidBottomInset: _showManualEntry,
          appBar: EventiaAppBar(
            leading: IconButton(
              icon: const Icon(Icons.keyboard_arrow_down_rounded, size: 28),
              tooltip: 'Back to session',
              onPressed: () => Navigator.of(context).pop(),
            ),
            title: _AppBarTitle(controller: _ctrl),
          ),
          body: SafeArea(
            child: _showManualEntry
                ? SingleChildScrollView(
                    padding: const EdgeInsets.all(16),
                    child: _ManualEntryPanel(
                      controller: _manualController,
                      scanType: _ctrl.scanType,
                      errorText: _manualError,
                      onSubmit: _handleManualScan,
                      onDismiss: _closeManualEntry,
                    ),
                  )
                : Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      children: [
                        _ScanModeSwitch(
                          value: _ctrl.scanType,
                          onChanged: _ctrl.setScanType,
                        ),
                        const SizedBox(height: 12),
                        Expanded(
                          child: ScannerViewfinder(
                            active: _ctrl.hasSession,
                            processingState: _processingState,
                            onDetect: _handleScan,
                          ),
                        ),
                        AnimatedSwitcher(
                          duration: const Duration(milliseconds: 200),
                          child: _ctrl.lastScanResult == null
                              ? const SizedBox.shrink(
                                  key: ValueKey('no-result'),
                                )
                              : Padding(
                                  key: ValueKey(_ctrl.lastScanResult?.title),
                                  padding: const EdgeInsets.only(top: 12),
                                  child: ScanResultCard(
                                    result: _ctrl.lastScanResult!,
                                  ),
                                ),
                        ),
                        const SizedBox(height: 12),
                        SyncSummaryStrip(controller: _ctrl),
                        const SizedBox(height: 12),
                        _BottomActionRow(
                          ctrl: _ctrl,
                          onManualEntry: () => setState(() {
                            _clearFrame();
                            _showManualEntry = true;
                          }),
                          onSync: _ctrl.syncPending,
                        ),
                      ],
                    ),
                  ),
          ),
        );
      },
    );
  }
}

class _AppBarTitle extends StatelessWidget {
  const _AppBarTitle({required this.controller});

  final ScannerController controller;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          controller.eventTitle ?? 'Scanning',
          style: text.titleMedium?.copyWith(color: Colors.white),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
        Text(
          controller.eventTimeRangeLabel ?? 'Eventia Scanner',
          style: text.labelSmall?.copyWith(color: AppColors.onCanopySoft),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      ],
    );
  }
}

/// Shows which mode is recording and switches it in one tap.
class _ScanModeSwitch extends StatelessWidget {
  const _ScanModeSwitch({required this.value, required this.onChanged});

  final ScanType value;
  final ValueChanged<ScanType> onChanged;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: c.inset,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        children: [
          for (final type in const [ScanType.timeIn, ScanType.timeOut])
            Expanded(child: _option(context, c, type)),
        ],
      ),
    );
  }

  Widget _option(BuildContext context, AppColors c, ScanType type) {
    final selected = type == value;
    final ink = selected ? Colors.white : c.ink;
    return Semantics(
      button: true,
      selected: selected,
      child: Material(
        color: selected ? c.primary : Colors.transparent,
        borderRadius: BorderRadius.circular(6),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: selected ? null : () => onChanged(type),
          child: SizedBox(
            height: 44,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(
                  type == ScanType.timeIn
                      ? Icons.login_rounded
                      : Icons.logout_rounded,
                  size: 20,
                  color: ink,
                ),
                const SizedBox(width: 8),
                Text(
                  type.label,
                  style: Theme.of(
                    context,
                  ).textTheme.titleSmall?.copyWith(color: ink),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _BottomActionRow extends StatelessWidget {
  const _BottomActionRow({
    required this.ctrl,
    required this.onManualEntry,
    required this.onSync,
  });

  final ScannerController ctrl;
  final VoidCallback onManualEntry;
  final VoidCallback onSync;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: OutlinedButton.icon(
            onPressed: onManualEntry,
            icon: const Icon(Icons.keyboard_outlined, size: 20),
            label: const Text('Manual Entry'),
          ),
        ),
        if (ctrl.pendingCount > 0 || ctrl.failedCount > 0) ...[
          const SizedBox(width: 10),
          Expanded(
            child: FilledButton.icon(
              onPressed: ctrl.syncing ? null : onSync,
              icon: ctrl.syncing
                  ? const ButtonSpinner()
                  : const Icon(Icons.cloud_upload_outlined, size: 20),
              label: const Text('Sync'),
            ),
          ),
        ],
      ],
    );
  }
}

class _ManualEntryPanel extends StatelessWidget {
  const _ManualEntryPanel({
    required this.controller,
    required this.scanType,
    required this.onSubmit,
    required this.onDismiss,
    this.errorText,
  });

  final TextEditingController controller;
  final ScanType scanType;
  final VoidCallback onSubmit;
  final VoidCallback onDismiss;
  final String? errorText;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final c = AppColors.of(context);

    return EventiaCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text('Manual Student ID Entry', style: text.titleLarge),
              ),
              IconButton(
                icon: const Icon(Icons.close_rounded),
                onPressed: onDismiss,
                tooltip: 'Close',
                color: c.inkSoft,
              ),
            ],
          ),
          Text(
            'Records a ${scanType.label} for this student.',
            style: text.bodyMedium?.copyWith(color: c.inkSoft),
          ),
          const SizedBox(height: 16),
          TextField(
            controller: controller,
            autofocus: true,
            style: text.titleMedium,
            keyboardType: TextInputType.number,
            inputFormatters: const [StudentIdInputFormatter()],
            decoration: InputDecoration(
              labelText: 'Student ID number',
              hintText: '23-72634',
              prefixIcon: const Icon(Icons.badge_outlined),
              errorText: errorText,
            ),
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => onSubmit(),
          ),
          const SizedBox(height: 14),
          FilledButton.icon(
            onPressed: onSubmit,
            icon: const Icon(Icons.check_rounded, size: 20),
            label: const Text('Save Manual Scan'),
          ),
        ],
      ),
    );
  }
}
