import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';

import '../scanner_controller.dart';
import '../widgets/sync_status_panel.dart';
import '../widgets/technical_details_panel.dart';

class OfflineToolsScreen extends StatefulWidget {
  const OfflineToolsScreen({super.key, required this.controller});

  final ScannerController controller;

  @override
  State<OfflineToolsScreen> createState() => _OfflineToolsScreenState();
}

class _OfflineToolsScreenState extends State<OfflineToolsScreen> {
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

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: widget.controller,
      builder: (context, _) {
        final ctrl = widget.controller;

        if (!ctrl.hasSession) {
          return const Center(
            child: SingleChildScrollView(
              child: EmptyState(
                icon: Icons.cloud_off_rounded,
                title: 'Open a session first',
                message:
                    'Offline tools become available once a scanner session is active.',
              ),
            ),
          );
        }

        return SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 24, 16, 32),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 560),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _RosterCard(controller: ctrl),
                  const SizedBox(height: 16),
                  SyncStatusPanel(controller: ctrl),
                  if (ctrl.errorMessage != null) ...[
                    const SizedBox(height: 16),
                    Notice(
                      tone: Tone.danger,
                      icon: Icons.error_outline_rounded,
                      title: 'Something went wrong',
                      detail: ctrl.errorMessage!,
                      child: TechnicalDetailsPanel(
                        details: ctrl.errorDetails ?? '',
                      ),
                    ),
                  ],
                  if (ctrl.statusMessage != null &&
                      ctrl.errorMessage == null) ...[
                    const SizedBox(height: 16),
                    Notice(
                      tone: Tone.success,
                      icon: Icons.check_circle_outline_rounded,
                      title: ctrl.statusMessage!,
                    ),
                  ],
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

class _RosterCard extends StatelessWidget {
  const _RosterCard({required this.controller});

  final ScannerController controller;

  @override
  Widget build(BuildContext context) {
    final ctrl = controller;
    final text = Theme.of(context).textTheme;
    final hasRoster = ctrl.rosterCount > 0;

    return EventiaCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: Text('Student roster', style: text.titleLarge)),
              StatusTag(
                hasRoster ? 'Ready' : 'Not downloaded',
                tone: hasRoster ? Tone.success : Tone.warning,
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            hasRoster
                ? 'Roster hydrated: ${ctrl.rosterCount} students'
                : 'Roster not downloaded — scans will be saved as '
                      'unresolved until synced.',
            style: text.bodyMedium?.copyWith(
              color: AppColors.of(context).inkSoft,
            ),
          ),
          const SizedBox(height: 16),
          OutlinedButton.icon(
            onPressed: ctrl.busy ? null : ctrl.hydrateRoster,
            icon: ctrl.busy
                ? const ButtonSpinner()
                : const Icon(Icons.download_rounded, size: 20),
            label: Text(
              ctrl.busy
                  ? 'Downloading…'
                  : hasRoster
                  ? 'Refresh Roster'
                  : 'Hydrate Roster',
            ),
          ),
        ],
      ),
    );
  }
}
