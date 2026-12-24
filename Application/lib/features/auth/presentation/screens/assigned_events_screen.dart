import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/brand.dart';
import '../../../../ui/components.dart';
import '../../../scanner/presentation/scanner_controller.dart';
import '../../../scanner/presentation/scanner_home_screen.dart';
import '../../domain/scanner_assignment.dart';
import '../auth_controller.dart';

/// Home screen: the active scanner session, then the other assigned events.
class AssignedEventsScreen extends StatelessWidget {
  const AssignedEventsScreen({
    super.key,
    required this.authController,
    required this.scannerController,
  });

  final AuthController authController;
  final ScannerController scannerController;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final c = AppColors.of(context);
    final busy = authController.busy;

    return Scaffold(
      appBar: EventiaAppBar(
        title: const Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            EventiaMarkTile(),
            SizedBox(width: 10),
            Flexible(child: Text('Eventia', overflow: TextOverflow.ellipsis)),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Refresh assignments',
            onPressed: busy ? null : authController.refreshAssignments,
            icon: const Icon(Icons.refresh_rounded),
          ),
          const ThemeToggleButton(),
          IconButton(
            tooltip: 'Sign out',
            onPressed: busy ? null : authController.signOut,
            icon: const Icon(Icons.logout_rounded),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: authController.refreshAssignments,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 24, 16, 32),
          children: [
            Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 560),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text('Assigned events', style: text.headlineMedium),
                    const SizedBox(height: 4),
                    Text(
                      'Events you can scan attendance for.',
                      style: text.bodyLarge?.copyWith(color: c.inkSoft),
                    ),
                    const SizedBox(height: 20),
                    ..._messages(),
                    ..._content(context),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _messages() => [
    if (authController.statusMessage != null) ...[
      Notice(
        tone: Tone.success,
        icon: Icons.info_outline_rounded,
        title: authController.statusMessage!,
      ),
      const SizedBox(height: 12),
    ],
    if (authController.errorMessage != null) ...[
      Notice(
        tone: Tone.danger,
        icon: Icons.error_outline_rounded,
        title: authController.errorMessage!,
      ),
      const SizedBox(height: 12),
    ],
  ];

  List<Widget> _content(BuildContext context) {
    final activeSession = scannerController.session;
    final assignmentsToShow = authController.assignments.where((a) {
      if (activeSession == null) return true;
      if (a.id == activeSession.assignmentId) return false;
      if (a.eventId == activeSession.eventId &&
          a.eventParticipationScopeId ==
              activeSession.eventParticipationScopeId) {
        return false;
      }
      return true;
    }).toList();

    return [
      if (scannerController.hasSession) ...[
        _ActiveSessionCard(
          title: scannerController.eventTitle ?? 'Active scanner event',
          onOpen: () => _openScanner(context),
        ),
        const SizedBox(height: 16),
      ],
      if (assignmentsToShow.isEmpty && !scannerController.hasSession)
        const EventiaCard(
          padding: EdgeInsets.zero,
          child: EmptyState(
            icon: Icons.assignment_ind_outlined,
            title: 'No scanner assignments',
            message:
                'You are signed in, but no admin has assigned this account as a scanner for an active event.',
          ),
        ),
      for (final assignment in assignmentsToShow) ...[
        _AssignmentCard(
          assignment: assignment,
          busy: authController.busy,
          onActivate: () async {
            final activated = await authController.activateAssignment(
              assignment,
              scannerController,
            );
            if (activated && context.mounted) {
              _openScanner(context);
            }
          },
        ),
        const SizedBox(height: 12),
      ],
    ];
  }

  void _openScanner(BuildContext context) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ScannerHomeScreen(controller: scannerController),
      ),
    );
  }
}

/// Canopy panel with the gold action, as the web uses for the next thing to do.
class _ActiveSessionCard extends StatelessWidget {
  const _ActiveSessionCard({required this.title, required this.onOpen});

  final String title;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: AppColors.canopy,
        borderRadius: BorderRadius.circular(8),
        border: c.isDark ? Border.all(color: AppColors.canopyLine) : null,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            maxLines: 3,
            overflow: TextOverflow.ellipsis,
            style: text.headlineSmall?.copyWith(color: Colors.white),
          ),
          const SizedBox(height: 6),
          Text(
            'Scanner session is active on this device.',
            style: text.bodyMedium?.copyWith(color: AppColors.onCanopySoft),
          ),
          const SizedBox(height: 18),
          FilledButton.icon(
            onPressed: onOpen,
            icon: const Icon(Icons.qr_code_scanner_rounded, size: 20),
            label: const Text('Open scanner'),
            style: FilledButton.styleFrom(
              backgroundColor: AppColors.gold,
              foregroundColor: AppColors.ink900,
            ),
          ),
        ],
      ),
    );
  }
}

class _AssignmentCard extends StatelessWidget {
  const _AssignmentCard({
    required this.assignment,
    required this.busy,
    required this.onActivate,
  });

  final ScannerAssignment assignment;
  final bool busy;
  final VoidCallback onActivate;

  @override
  Widget build(BuildContext context) {
    final canActivate =
        assignment.activationAllowed &&
        assignment.isActive &&
        assignment.activationState != 'blocked_active_session';
    final isResume = assignment.activationState == 'resume';
    final isBlockedByActiveSession =
        assignment.activationState == 'blocked_active_session';
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    final label = assignment.label;

    return EventiaCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          StatusTag(
            sentenceCase(_labelForStatus(assignment)),
            tone: canActivate
                ? Tone.success
                : isBlockedByActiveSession
                ? Tone.warning
                : Tone.neutral,
          ),
          const SizedBox(height: 10),
          Text(
            assignment.eventTitle,
            maxLines: 3,
            overflow: TextOverflow.ellipsis,
            style: text.titleLarge,
          ),
          const SizedBox(height: 2),
          Text(
            assignment.organizationAcronym ??
                assignment.organizationName ??
                'USM event',
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: text.bodyMedium?.copyWith(color: c.inkSoft),
          ),
          const SizedBox(height: 14),
          const Divider(),
          const SizedBox(height: 12),
          if (assignment.eventTimeRangeLabel != null)
            _Fact(
              icon: Icons.schedule_rounded,
              text: assignment.eventTimeRangeLabel!,
            ),
          if (assignment.participationScopeName != null)
            _Fact(
              icon: Icons.groups_outlined,
              text: 'Scope: ${assignment.participationScopeName}',
            ),
          _Fact(
            icon: Icons.badge_outlined,
            text: label == null || label.isEmpty ? 'Event scanner' : label,
          ),
          const SizedBox(height: 4),
          Text(
            _helperText(assignment),
            style: text.bodySmall?.copyWith(color: c.inkSoft),
          ),
          const SizedBox(height: 16),
          FilledButton.icon(
            onPressed: canActivate && !busy ? onActivate : null,
            icon: Icon(
              !canActivate
                  ? Icons.lock_outline_rounded
                  : isResume
                  ? Icons.replay_rounded
                  : Icons.play_arrow_rounded,
              size: 20,
            ),
            label: Text(
              canActivate
                  ? (isResume ? 'Resume scanner' : 'Activate event')
                  : (isBlockedByActiveSession
                        ? 'Admin revoke needed'
                        : 'Activation blocked'),
            ),
          ),
        ],
      ),
    );
  }

  String _labelForStatus(ScannerAssignment assignment) {
    if (assignment.activationState == 'blocked_active_session') return 'in use';
    if (assignment.activationState == 'resume') return 'resume';
    if (!assignment.isActive) return assignment.status;
    if (!assignment.activationAllowed) return 'locked';
    return assignment.eventPhase;
  }

  String _helperText(ScannerAssignment assignment) {
    if (assignment.activationState == 'blocked_active_session') {
      return assignment.activationMessage ??
          'This scanner assignment is already active on another device. Ask an admin to revoke the old scanner session before activating this device.';
    }
    if (assignment.activationState == 'resume') {
      return 'Scanner access is already active for this assignment. Resume this device-bound scanner session.';
    }
    if (assignment.status == 'revoked') {
      return 'Access was revoked by an admin. Pending scans remain on this device until synced or reviewed.';
    }
    if (assignment.status == 'expired') {
      return 'This assignment expired. Ask an admin to assign a new scanner session.';
    }
    if (!assignment.activationAllowed) {
      return 'The event is not currently available for scanner activation.';
    }
    return 'Login verified. Activation creates a device-bound scanner session for this event.';
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: AppColors.of(context).accent),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              text,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ),
        ],
      ),
    );
  }
}
