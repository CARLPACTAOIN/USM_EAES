import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/brand.dart';

/// Branded splash shown while the app restores its session.
///
/// It continues the native splash (the mark on leaf) and makes one gesture:
/// the gold gate seam is drawn across the canopy at the foot of the screen.
class SplashScreen extends StatefulWidget {
  const SplashScreen({super.key});

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen>
    with SingleTickerProviderStateMixin {
  late final AnimationController _seam = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1100),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (MediaQuery.disableAnimationsOf(context)) {
      _seam.value = 1;
    } else if (!_seam.isAnimating && _seam.value == 0) {
      _seam.forward();
    }
  }

  @override
  void dispose() {
    _seam.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark.copyWith(
        statusBarColor: Colors.transparent,
        systemNavigationBarColor: AppColors.canopy,
        systemNavigationBarIconBrightness: Brightness.light,
      ),
      child: Scaffold(
        backgroundColor: AppColors.leaf,
        body: Column(
          children: [
            Expanded(
              child: SafeArea(
                bottom: false,
                child: Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const EventiaMark(width: 132),
                      const SizedBox(height: 22),
                      Text(
                        'Eventia',
                        style: text.headlineLarge?.copyWith(
                          color: AppColors.field,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Scanner',
                        style: text.titleLarge?.copyWith(
                          color: AppColors.light.inkSoft,
                          fontWeight: FontWeight.w500,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
            SizedBox(
              height: 190,
              width: double.infinity,
              child: AnimatedBuilder(
                animation: _seam,
                builder: (context, child) => CustomPaint(
                  painter: GateSeamPainter(
                    fill: AppColors.canopy,
                    progress: Curves.easeInOutCubic.transform(_seam.value),
                  ),
                  child: child,
                ),
                child: SafeArea(
                  top: false,
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.end,
                    children: [
                      Text(
                        'University of Southern Mindanao',
                        style: text.bodyMedium?.copyWith(
                          color: AppColors.onCanopySoft,
                        ),
                      ),
                      const SizedBox(height: 28),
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
