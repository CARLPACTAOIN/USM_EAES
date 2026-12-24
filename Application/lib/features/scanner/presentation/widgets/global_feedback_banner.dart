import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';
import '../../domain/scan_sync_status.dart';

class GlobalFeedbackBanner extends StatelessWidget {
  const GlobalFeedbackBanner({
    super.key,
    required this.feedback,
    this.onDismiss,
  });

  final GlobalFeedback feedback;
  final VoidCallback? onDismiss;

  @override
  Widget build(BuildContext context) {
    if (!feedback.isVisible) return const SizedBox.shrink();

    final (Tone, IconData)? visual = switch (feedback.kind) {
      FeedbackKind.loading => (Tone.info, Icons.hourglass_top_rounded),
      FeedbackKind.success => (Tone.success, Icons.check_circle_rounded),
      FeedbackKind.error => (Tone.danger, Icons.error_outline_rounded),
      FeedbackKind.warning => (Tone.warning, Icons.warning_amber_rounded),
      FeedbackKind.none => null,
    };
    if (visual == null) return const SizedBox.shrink();

    final (tone, icon) = visual;
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    final ink = c.toneInk(tone);
    final isLoading = feedback.kind == FeedbackKind.loading;

    return Semantics(
      liveRegion: true,
      child: Material(
        color: c.toneTint(tone),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 4, 4),
          child: Row(
            children: [
              if (isLoading)
                ButtonSpinner(color: ink)
              else
                Icon(icon, color: ink, size: 20),
              const SizedBox(width: 12),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        feedback.message,
                        style: text.titleSmall?.copyWith(color: ink),
                      ),
                      if (feedback.subtitle != null)
                        Text(feedback.subtitle!, style: text.bodySmall),
                    ],
                  ),
                ),
              ),
              if (onDismiss != null && !isLoading)
                IconButton(
                  icon: const Icon(Icons.close_rounded, size: 20),
                  color: ink,
                  onPressed: onDismiss,
                  tooltip: 'Dismiss',
                ),
            ],
          ),
        ),
      ),
    );
  }
}
