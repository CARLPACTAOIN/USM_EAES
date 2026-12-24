import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../config/app_colors.dart';

/// The Eventia mark. It needs a light ground; use [EventiaMarkTile] on canopy.
class EventiaMark extends StatelessWidget {
  const EventiaMark({super.key, required this.width});

  final double width;

  @override
  Widget build(BuildContext context) => Image.asset(
    'assets/brand/eventia_mark.png',
    width: width,
    excludeFromSemantics: true,
  );
}

/// The mark on a leaf tile, as in the web sidebar.
class EventiaMarkTile extends StatelessWidget {
  const EventiaMarkTile({super.key});

  @override
  Widget build(BuildContext context) => Container(
    width: 34,
    height: 34,
    alignment: Alignment.center,
    decoration: BoxDecoration(
      color: AppColors.leaf,
      borderRadius: BorderRadius.circular(7),
    ),
    child: const EventiaMark(width: 27),
  );
}

/// The rotated square that marks a place on the web's routes and tabs.
class Diamond extends StatelessWidget {
  const Diamond({super.key, required this.color, this.border, this.size = 9});

  final Color color;
  final Color? border;
  final double size;

  @override
  Widget build(BuildContext context) => Transform.rotate(
    angle: math.pi / 4,
    child: Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: color,
        border: border == null ? null : Border.all(color: border!, width: 2),
      ),
    ),
  );
}

/// The gold-edged curve of the USM gate, from the web landing page. [fill] is
/// the panel below the seam, and [progress] draws the gold line left to right.
class GateSeamPainter extends CustomPainter {
  const GateSeamPainter({
    required this.fill,
    this.underline,
    this.progress = 1,
  });

  final Color fill;
  final Color? underline;
  final double progress;

  static const double height = 48;

  Path _curve(Size size, double dy) {
    final sx = size.width / 800;
    const sy = height / 80;
    double x(double v) => v * sx;
    double y(double v) => v * sy + dy;
    return Path()
      ..moveTo(x(-10), y(8))
      ..cubicTo(x(230), y(14), x(300), y(60), x(480), y(60))
      ..cubicTo(x(620), y(60), x(710), y(40), x(810), y(26));
  }

  @override
  void paint(Canvas canvas, Size size) {
    final edge = _curve(size, 0);
    canvas.drawPath(
      Path.from(edge)
        ..lineTo(size.width * 1.02, size.height + 1)
        ..lineTo(-size.width * 0.02, size.height + 1)
        ..close(),
      Paint()..color = fill,
    );

    void stroke(Path path, Color color, double width) {
      final metric = path.computeMetrics().first;
      canvas.drawPath(
        metric.extractPath(0, metric.length * progress),
        Paint()
          ..color = color
          ..style = PaintingStyle.stroke
          ..strokeWidth = width,
      );
    }

    if (underline != null) stroke(_curve(size, 5), underline!, 4);
    stroke(edge, AppColors.gold, 6);
  }

  @override
  bool shouldRepaint(GateSeamPainter old) =>
      old.progress != progress || old.fill != fill;
}

/// Google's four-colour G.
class GoogleLogo extends StatelessWidget {
  const GoogleLogo({super.key, this.size = 22});

  final double size;

  @override
  Widget build(BuildContext context) =>
      CustomPaint(size: Size.square(size), painter: const _GooglePainter());
}

class _GooglePainter extends CustomPainter {
  const _GooglePainter();

  @override
  void paint(Canvas canvas, Size size) {
    final width = size.width * 0.2;
    final rect = (Offset.zero & size).deflate(width / 2);
    void arc(double from, double to, Color color) => canvas.drawArc(
      rect,
      from * math.pi / 180,
      (to - from) * math.pi / 180,
      false,
      Paint()
        ..color = color
        ..style = PaintingStyle.stroke
        ..strokeWidth = width,
    );
    arc(208, 318, const Color(0xFFEA4335));
    arc(152, 208, const Color(0xFFFBBC05));
    arc(48, 152, const Color(0xFF34A853));
    arc(0, 48, const Color(0xFF4285F4));
    canvas.drawRect(
      Rect.fromLTRB(
        size.width * 0.5,
        size.height * 0.41,
        size.width * 0.99,
        size.height * 0.41 + width,
      ),
      Paint()..color = const Color(0xFF4285F4),
    );
  }

  @override
  bool shouldRepaint(_GooglePainter oldDelegate) => false;
}
