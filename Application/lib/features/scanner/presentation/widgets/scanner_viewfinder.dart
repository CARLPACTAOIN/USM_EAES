import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';

enum ViewfinderProcessingState { idle, saving, captured, duplicate }

class ScannerViewfinder extends StatelessWidget {
  const ScannerViewfinder({
    super.key,
    required this.active,
    required this.processingState,
    required this.onDetect,
  });

  final bool active;
  final ViewfinderProcessingState processingState;
  final ValueChanged<BarcodeCapture> onDetect;

  /// Height kept free under the frame for the status bar.
  static const double _statusHeight = 68;

  @override
  Widget build(BuildContext context) {
    if (!active) {
      return const EventiaCard(
        padding: EdgeInsets.zero,
        child: Center(
          child: SingleChildScrollView(
            child: EmptyState(
              icon: Icons.qr_code_2_rounded,
              title: 'Camera is off',
              message: 'Camera preview will appear once a session is active.',
            ),
          ),
        ),
      );
    }

    // Status colours sit over live video, so they do not follow the theme.
    final light = AppColors.light;
    final (
      Color fill,
      Color ink,
      IconData icon,
      String title,
      String? detail,
    ) = switch (processingState) {
      ViewfinderProcessingState.idle => (
        AppColors.canopy,
        Colors.white,
        Icons.qr_code_scanner_rounded,
        'Align QR code in the frame',
        null,
      ),
      ViewfinderProcessingState.saving => (
        light.infoTint,
        light.info,
        Icons.hourglass_top_rounded,
        'Saving scan…',
        null,
      ),
      ViewfinderProcessingState.captured => (
        light.success,
        Colors.white,
        Icons.check_circle_rounded,
        'Captured — ready for next',
        'Move the next QR into the frame.',
      ),
      ViewfinderProcessingState.duplicate => (
        AppColors.gold,
        AppColors.ink900,
        Icons.warning_amber_rounded,
        'Already scanned just now.',
        'Please scan the next student.',
      ),
    };
    final frame = switch (processingState) {
      ViewfinderProcessingState.captured => const Color(0xFF7FE0A3),
      ViewfinderProcessingState.saving => Colors.white,
      _ => AppColors.gold,
    };
    final text = Theme.of(context).textTheme;

    return ClipRRect(
      borderRadius: BorderRadius.circular(8),
      child: ColoredBox(
        color: Colors.black,
        child: Stack(
          fit: StackFit.expand,
          children: [
            MobileScanner(onDetect: onDetect),
            IgnorePointer(
              child: Padding(
                padding: const EdgeInsets.only(bottom: _statusHeight),
                child: CustomPaint(
                  painter: _ScanFramePainter(
                    color: frame,
                    highlighted:
                        processingState != ViewfinderProcessingState.idle,
                  ),
                ),
              ),
            ),
            Align(
              alignment: Alignment.bottomCenter,
              child: Semantics(
                liveRegion: true,
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 150),
                  width: double.infinity,
                  constraints: const BoxConstraints(minHeight: _statusHeight),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 18,
                    vertical: 12,
                  ),
                  color: fill,
                  child: Row(
                    children: [
                      Icon(icon, color: ink, size: 24),
                      const SizedBox(width: 14),
                      Expanded(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              title,
                              style: text.titleMedium?.copyWith(color: ink),
                            ),
                            if (detail != null)
                              Text(
                                detail,
                                style: text.bodySmall?.copyWith(color: ink),
                              ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Four corner brackets around a centred square target.
class _ScanFramePainter extends CustomPainter {
  _ScanFramePainter({required this.color, required this.highlighted});

  final Color color;
  final bool highlighted;

  @override
  void paint(Canvas canvas, Size size) {
    final side = math.min(math.min(size.width, size.height) - 48, 320.0);
    if (side <= 0) return;
    final rect = Rect.fromCenter(
      center: size.center(Offset.zero),
      width: side,
      height: side,
    );
    final arm = math.min(36.0, side / 3);
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = highlighted ? 6 : 4
      ..strokeJoin = StrokeJoin.miter;

    void corner(Offset at, double dx, double dy) => canvas.drawPath(
      Path()
        ..moveTo(at.dx + arm * dx, at.dy)
        ..lineTo(at.dx, at.dy)
        ..lineTo(at.dx, at.dy + arm * dy),
      paint,
    );
    corner(rect.topLeft, 1, 1);
    corner(rect.topRight, -1, 1);
    corner(rect.bottomLeft, 1, -1);
    corner(rect.bottomRight, -1, -1);
  }

  @override
  bool shouldRepaint(_ScanFramePainter oldDelegate) =>
      oldDelegate.color != color || oldDelegate.highlighted != highlighted;
}
