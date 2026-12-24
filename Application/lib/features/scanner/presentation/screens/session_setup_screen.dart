import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';

import '../../domain/scan_type.dart';
import '../scanner_controller.dart';
import '../widgets/event_ready_card.dart';
import '../widgets/sync_summary_strip.dart';
import 'hydrated_roster_screen.dart';
import 'live_scanner_screen.dart';

class SessionSetupScreen extends StatefulWidget {
  const SessionSetupScreen({
    super.key,
    required this.controller,
    required this.onReturnToAssignments,
    required this.onHydrate,
  });

  final ScannerController controller;
  final VoidCallback onReturnToAssignments;
  final VoidCallback onHydrate;

  @override
  State<SessionSetupScreen> createState() => _SessionSetupScreenState();
}

class _SessionSetupScreenState extends State<SessionSetupScreen> {
  StreamSubscription<List<ConnectivityResult>>? _connSub;

  @override
  void initState() {
    super.initState();
    widget.controller.checkConnectivity();
    _connSub = Connectivity().onConnectivityChanged.listen((_) {
      widget.controller.checkConnectivity();
    });
  }

  @override
  void dispose() {
    _connSub?.cancel();
    super.dispose();
  }

  void _pushScanner(BuildContext context, ScanType scanType) {
    widget.controller.setScanType(scanType);
    Navigator.of(context).push(
      PageRouteBuilder<void>(
        pageBuilder: (context, animation, secondaryAnimation) =>
            LiveScannerScreen(controller: widget.controller),
        transitionsBuilder: (context, animation, secondaryAnimation, child) {
          final curve = CurvedAnimation(
            parent: animation,
            curve: Curves.easeOutCubic,
          );
          return SlideTransition(
            position: Tween<Offset>(
              begin: const Offset(0, 1),
              end: Offset.zero,
            ).animate(curve),
            child: child,
          );
        },
        transitionDuration: const Duration(milliseconds: 300),
      ),
    );
  }

  void _pushHydratedRoster(BuildContext context) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => HydratedRosterScreen(controller: widget.controller),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: widget.controller,
      builder: (context, _) {
        final hasSession = widget.controller.hasSession;

        return SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 24, 16, 32),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 560),
              child: AnimatedSwitcher(
                duration: const Duration(milliseconds: 300),
                switchInCurve: Curves.easeOutCubic,
                switchOutCurve: Curves.easeIn,
                transitionBuilder: (child, animation) => FadeTransition(
                  opacity: animation,
                  child: SlideTransition(
                    position: Tween<Offset>(
                      begin: const Offset(0, 0.04),
                      end: Offset.zero,
                    ).animate(animation),
                    child: child,
                  ),
                ),
                child: hasSession
                    ? _SessionActiveContent(
                        key: const ValueKey('active'),
                        controller: widget.controller,
                        onHydrate: widget.onHydrate,
                        onViewRoster: () => _pushHydratedRoster(context),
                        onTimeIn: () => _pushScanner(context, ScanType.timeIn),
                        onTimeOut: () =>
                            _pushScanner(context, ScanType.timeOut),
                      )
                    : _NoSessionContent(
                        key: const ValueKey('no-session'),
                        onReturnToAssignments: widget.onReturnToAssignments,
                      ),
              ),
            ),
          ),
        );
      },
    );
  }
}

class _NoSessionContent extends StatelessWidget {
  const _NoSessionContent({super.key, required this.onReturnToAssignments});

  final VoidCallback onReturnToAssignments;

  @override
  Widget build(BuildContext context) {
    return EmptyState(
      icon: Icons.qr_code_scanner_rounded,
      title: 'No Active Session',
      message:
          'Activate one of your assigned events before capturing attendance offline.',
      action: FilledButton.icon(
        onPressed: onReturnToAssignments,
        icon: const Icon(Icons.arrow_back_rounded, size: 20),
        label: const Text('Back to assigned events'),
      ),
    );
  }
}

class _SessionActiveContent extends StatelessWidget {
  const _SessionActiveContent({
    super.key,
    required this.controller,
    required this.onHydrate,
    required this.onViewRoster,
    required this.onTimeIn,
    required this.onTimeOut,
  });

  final ScannerController controller;
  final VoidCallback onHydrate;
  final VoidCallback onViewRoster;
  final VoidCallback onTimeIn;
  final VoidCallback onTimeOut;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EventReadyCard(controller: controller),
        if (controller.needsOnlineReactivation) ...[
          const SizedBox(height: 12),
          FilledButton.icon(
            onPressed: controller.busy ? null : controller.reactivateSession,
            icon: const Icon(Icons.refresh_rounded),
            label: const Text('Reactivate online'),
          ),
        ],
        const SizedBox(height: 24),
        if (controller.rosterCount == 0) ...[
          _HydrateRosterPrompt(controller: controller, onHydrate: onHydrate),
          const SizedBox(height: 24),
        ],
        ScanModeButtons(onTimeIn: onTimeIn, onTimeOut: onTimeOut),
        const SizedBox(height: 16),
        SyncSummaryStrip(controller: controller),
        const SizedBox(height: 8),
        if (controller.rosterCount > 0)
          Wrap(
            alignment: WrapAlignment.center,
            spacing: 8,
            runSpacing: 4,
            children: [
              TextButton.icon(
                onPressed: onViewRoster,
                icon: const Icon(Icons.groups_outlined, size: 20),
                label: const Text('View hydrated roster'),
              ),
              TextButton.icon(
                onPressed: controller.busy ? null : onHydrate,
                icon: controller.busy
                    ? const ButtonSpinner()
                    : const Icon(Icons.refresh_rounded, size: 20),
                label: Text(
                  controller.busy ? 'Refreshing...' : 'Refresh roster',
                ),
              ),
            ],
          ),
      ],
    );
  }
}

class _HydrateRosterPrompt extends StatelessWidget {
  const _HydrateRosterPrompt({
    required this.controller,
    required this.onHydrate,
  });

  final ScannerController controller;
  final VoidCallback onHydrate;

  @override
  Widget build(BuildContext context) {
    return Notice(
      tone: Tone.warning,
      icon: Icons.warning_amber_rounded,
      title: 'Roster not downloaded',
      detail:
          'Download the student roster before scanning offline so the '
          'app can identify students without a network connection.',
      child: Padding(
        padding: const EdgeInsets.only(top: 12),
        child: FilledButton.icon(
          onPressed: controller.busy ? null : onHydrate,
          icon: controller.busy
              ? const ButtonSpinner()
              : const Icon(Icons.download_rounded, size: 20),
          label: Text(
            controller.busy ? 'Downloading roster…' : 'Hydrate Roster',
          ),
        ),
      ),
    );
  }
}
