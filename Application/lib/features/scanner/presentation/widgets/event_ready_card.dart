import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/brand.dart';
import '../../../../ui/components.dart';
import '../scanner_controller.dart';

/// Names the active event and shows whether this device is ready to scan.
class EventReadyCard extends StatelessWidget {
  const EventReadyCard({super.key, required this.controller});

  final ScannerController controller;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final c = AppColors.of(context);
    final phase =
        controller.eventLifecyclePhase ?? controller.eventStatus ?? 'scheduled';
    final session = controller.scannerSessionStatus;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        StatusTag(
          sentenceCase(phase),
          tone: phase == 'active' ? Tone.success : Tone.info,
        ),
        const SizedBox(height: 10),
        Text(
          controller.eventTitle ?? 'Active Event',
          maxLines: 3,
          overflow: TextOverflow.ellipsis,
          style: text.headlineMedium,
        ),
        if (controller.eventTimeRangeLabel != null) ...[
          const SizedBox(height: 6),
          Text(controller.eventTimeRangeLabel!, style: text.titleMedium),
        ],
        if (controller.eventDaysDetailLabel != null) ...[
          const SizedBox(height: 2),
          Text(
            controller.eventDaysDetailLabel!,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: text.bodyMedium?.copyWith(color: c.inkSoft),
          ),
        ],
        const SizedBox(height: 18),
        EventiaCard(
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 4),
          child: Column(
            children: [
              _ReadinessRow(
                label: 'Connection',
                value: controller.isOnline ? 'Online' : 'Offline',
                ready: controller.isOnline,
              ),
              const Divider(),
              _ReadinessRow(
                label: 'Roster',
                value: controller.rosterCount > 0
                    ? '${controller.rosterCount} students'
                    : 'No roster yet',
                ready: controller.rosterCount > 0,
              ),
              const Divider(),
              _ReadinessRow(
                label: 'Session',
                value: session == null
                    ? 'Not confirmed'
                    : sentenceCase(session),
                ready: session == 'active',
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// One check: a green diamond when ready, gold when it needs a look.
class _ReadinessRow extends StatelessWidget {
  const _ReadinessRow({
    required this.label,
    required this.value,
    required this.ready,
  });

  final String label;
  final String value;
  final bool ready;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        children: [
          Diamond(
            size: 11,
            color: ready ? c.accent : AppColors.gold,
            border: ready
                ? c.accent
                : (c.isDark ? AppColors.gold : AppColors.canopy),
          ),
          const SizedBox(width: 14),
          Text(label, style: text.bodyMedium?.copyWith(color: c.inkSoft)),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              value,
              textAlign: TextAlign.end,
              style: text.titleSmall?.copyWith(
                color: ready ? c.ink : c.warning,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class ScanModeButtons extends StatelessWidget {
  const ScanModeButtons({
    super.key,
    required this.onTimeIn,
    required this.onTimeOut,
  });

  final VoidCallback onTimeIn;
  final VoidCallback onTimeOut;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'Choose scanning mode',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        const SizedBox(height: 12),
        _ScanModeButton(
          icon: Icons.login_rounded,
          title: 'Start Time-In Scanning',
          subtitle: 'Record student arrivals',
          filled: true,
          onTap: onTimeIn,
        ),
        const SizedBox(height: 10),
        _ScanModeButton(
          icon: Icons.logout_rounded,
          title: 'Start Time-Out Scanning',
          subtitle: 'Record student departures',
          filled: false,
          onTap: onTimeOut,
        ),
      ],
    );
  }
}

/// Time-In is solid and Time-Out is outlined, so the two never look alike.
class _ScanModeButton extends StatelessWidget {
  const _ScanModeButton({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.filled,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final bool filled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    final ink = filled ? Colors.white : c.accent;

    return Material(
      color: filled ? c.primary : c.card,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(8),
        side: BorderSide(
          color: filled ? c.primary : c.borderStrong,
          width: 1.5,
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 16),
          child: Row(
            children: [
              Icon(icon, color: ink, size: 26),
              const SizedBox(width: 16),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, style: text.titleMedium?.copyWith(color: ink)),
                    const SizedBox(height: 1),
                    Text(
                      subtitle,
                      style: text.bodySmall?.copyWith(
                        color: filled ? const Color(0xFFE1ECE3) : c.inkSoft,
                      ),
                    ),
                  ],
                ),
              ),
              Icon(Icons.chevron_right_rounded, color: ink),
            ],
          ),
        ),
      ),
    );
  }
}
