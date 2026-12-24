import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';
import '../scanner_controller.dart';

class ScanResultCard extends StatelessWidget {
  const ScanResultCard({super.key, required this.result});

  final ScanCaptureResult result;

  @override
  Widget build(BuildContext context) {
    final (
      tone,
      icon,
    ) = result.isDuplicate || result.kind == ScanResultKind.duplicate
        ? (Tone.warning, Icons.warning_amber_rounded)
        : !result.success
        ? (Tone.danger, Icons.error_outline_rounded)
        : result.unresolved
        ? (Tone.warning, Icons.manage_search_rounded)
        : (Tone.success, Icons.check_circle_rounded);

    return Semantics(
      liveRegion: true,
      child: Notice(
        tone: tone,
        icon: icon,
        title: result.title,
        detail: result.detail,
      ),
    );
  }
}
