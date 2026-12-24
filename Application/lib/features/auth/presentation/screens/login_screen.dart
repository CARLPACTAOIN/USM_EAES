import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../../config/app_colors.dart';
import '../../../../config/app_theme.dart';
import '../../../../ui/brand.dart';
import '../../../../ui/components.dart';
import '../auth_controller.dart';

/// Sign-in screen, laid out like the web landing page: the USM gate, its gold
/// seam, and one action. Like the landing page, it is light in both modes.
class LoginScreen extends StatelessWidget {
  const LoginScreen({super.key, required this.controller});

  final AuthController controller;

  @override
  Widget build(BuildContext context) {
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light.copyWith(
        statusBarColor: Colors.transparent,
        systemNavigationBarColor: AppColors.leaf,
        systemNavigationBarIconBrightness: Brightness.dark,
      ),
      child: Theme(
        data: AppTheme.light,
        child: Scaffold(
          backgroundColor: AppColors.leaf,
          body: LayoutBuilder(
            builder: (context, constraints) => SingleChildScrollView(
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: constraints.maxHeight),
                child: IntrinsicHeight(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const Expanded(child: _GatePhoto()),
                      SafeArea(
                        top: false,
                        child: Center(
                          child: ConstrainedBox(
                            constraints: const BoxConstraints(maxWidth: 480),
                            child: AnimatedBuilder(
                              animation: controller,
                              builder: (context, _) =>
                                  _SignInPanel(controller: controller),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _GatePhoto extends StatelessWidget {
  const _GatePhoto();

  @override
  Widget build(BuildContext context) {
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 180),
      child: Stack(
        fit: StackFit.expand,
        children: [
          Image.asset(
            'assets/brand/usm_gate.webp',
            fit: BoxFit.cover,
            alignment: const Alignment(-0.32, 0.76),
            semanticLabel:
                'The main gate of the University of Southern Mindanao',
          ),
          // Keeps the status bar icons readable against the sky.
          const Align(
            alignment: Alignment.topCenter,
            child: SizedBox(
              height: 96,
              width: double.infinity,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [Color(0xB30A3D25), Color(0x000A3D25)],
                  ),
                ),
              ),
            ),
          ),
          SafeArea(
            bottom: false,
            child: Align(
              alignment: Alignment.topLeft,
              child: Container(
                margin: const EdgeInsets.all(12),
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: AppColors.canopy.withValues(alpha: 0.85),
                  borderRadius: BorderRadius.circular(3),
                ),
                child: const Text(
                  'Photo by MAiC Photography',
                  style: TextStyle(fontSize: 12, color: Colors.white),
                ),
              ),
            ),
          ),
          const Positioned(
            left: 0,
            right: 0,
            bottom: -1,
            height: GateSeamPainter.height,
            child: CustomPaint(
              painter: GateSeamPainter(
                fill: AppColors.leaf,
                underline: AppColors.field,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _SignInPanel extends StatelessWidget {
  const _SignInPanel({required this.controller});

  final AuthController controller;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final c = AppColors.of(context);
    final busy = controller.busy;

    return Padding(
      padding: const EdgeInsets.fromLTRB(24, 10, 24, 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const EventiaMark(width: 56),
              const SizedBox(width: 12),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Eventia',
                    style: text.headlineSmall?.copyWith(color: AppColors.field),
                  ),
                  Text(
                    'Scanner',
                    style: text.bodyMedium?.copyWith(color: c.inkSoft),
                  ),
                ],
              ),
            ],
          ),
          const SizedBox(height: 20),
          Text('Scan attendance, even offline.', style: text.headlineLarge),
          const SizedBox(height: 10),
          Text(
            'Sign in with your institutional account to view scanner assignments.',
            style: text.bodyLarge?.copyWith(color: c.inkSoft),
          ),
          const SizedBox(height: 22),
          if (controller.errorMessage != null) ...[
            Notice(
              tone: Tone.danger,
              icon: Icons.error_outline_rounded,
              title: controller.errorMessage!,
            ),
            const SizedBox(height: 14),
          ],
          OutlinedButton(
            onPressed: busy ? null : controller.signInWithGoogle,
            style: OutlinedButton.styleFrom(
              minimumSize: const Size(double.infinity, 56),
              foregroundColor: const Color(0xFF1F1F1F),
              textStyle: text.titleMedium,
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                if (busy) const ButtonSpinner() else const GoogleLogo(),
                const SizedBox(width: 12),
                Flexible(
                  child: Text(busy ? 'Signing in…' : 'Sign in with Google'),
                ),
              ],
            ),
          ),
          const SizedBox(height: 10),
          Text(
            'Scanner access is admin-granted per event.',
            style: text.bodySmall?.copyWith(color: c.inkSoft),
          ),
        ],
      ),
    );
  }
}
