import 'package:flutter/material.dart';

/// Meaning of a tinted surface. Tints appear only when a status means it.
enum Tone { neutral, success, warning, danger, info }

/// Colour tokens for the Eventia scanner app.
///
/// The light palette mirrors the tokens in `Web/public/css/eventia.css`; the
/// dark palette is the same canopy green taken down for night venues. Green is
/// structure and action, and gold marks the current place.
class AppColors {
  const AppColors._({
    required this.ground,
    required this.card,
    required this.inset,
    required this.ink,
    required this.inkSoft,
    required this.heading,
    required this.accent,
    required this.primary,
    required this.border,
    required this.borderStrong,
    required this.success,
    required this.successTint,
    required this.warning,
    required this.warningTint,
    required this.danger,
    required this.dangerTint,
    required this.info,
    required this.infoTint,
    required this.brightness,
  });

  // --- Brand tokens, the same in both modes ---------------------------------
  static const Color canopy = Color(0xFF0A3D25);
  static const Color canopyLine = Color(0xFF23533A);
  static const Color field = Color(0xFF0E5D36);
  static const Color gold = Color(0xFFF3B229);
  static const Color leaf = Color(0xFFF3F8EF);
  static const Color ink900 = Color(0xFF11291C);

  /// Secondary text on canopy.
  static const Color onCanopySoft = Color(0xFFC3D8C8);

  static const AppColors light = AppColors._(
    ground: leaf,
    card: Color(0xFFFFFFFF),
    inset: Color(0xFFE9F1E4),
    ink: ink900,
    inkSoft: Color(0xFF43584B),
    heading: canopy,
    accent: field,
    primary: field,
    border: Color(0xFFD5E1CF),
    borderStrong: Color(0xFF92AA95),
    success: Color(0xFF17693D),
    successTint: Color(0xFFDFF0E2),
    warning: Color(0xFF875309),
    warningTint: Color(0xFFFDF0D0),
    danger: Color(0xFFA3231B),
    dangerTint: Color(0xFFFDE4E2),
    info: Color(0xFF35584A),
    infoTint: Color(0xFFE4EEE8),
    brightness: Brightness.light,
  );

  static const AppColors dark = AppColors._(
    ground: Color(0xFF071D12),
    card: Color(0xFF0F2C1D),
    inset: Color(0xFF173A28),
    ink: Color(0xFFEEF5EA),
    inkSoft: Color(0xFFAFC8B7),
    heading: Color(0xFFF3F8EF),
    accent: Color(0xFF93D3AB),
    primary: Color(0xFF1F7A4A),
    border: Color(0xFF24492F),
    borderStrong: Color(0xFF4F7A61),
    success: Color(0xFF9BDCB2),
    successTint: Color(0xFF17452C),
    warning: Color(0xFFF7CB6B),
    warningTint: Color(0xFF423410),
    danger: Color(0xFFFFB4AB),
    dangerTint: Color(0xFF4E1D19),
    info: Color(0xFFBAD3C6),
    infoTint: Color(0xFF1D3D30),
    brightness: Brightness.dark,
  );

  /// Page background.
  final Color ground;
  final Color card;

  /// Quiet fill inside a card or control track.
  final Color inset;
  final Color ink;
  final Color inkSoft;

  /// Page and event titles.
  final Color heading;

  /// Green for icons, links and selected labels.
  final Color accent;

  /// Fill of the primary button; its label is white.
  final Color primary;
  final Color border;
  final Color borderStrong;
  final Color success;
  final Color successTint;
  final Color warning;
  final Color warningTint;
  final Color danger;
  final Color dangerTint;
  final Color info;
  final Color infoTint;
  final Brightness brightness;

  bool get isDark => brightness == Brightness.dark;

  /// Text or icon colour for [tone].
  Color toneInk(Tone tone) => switch (tone) {
    Tone.neutral => inkSoft,
    Tone.success => success,
    Tone.warning => warning,
    Tone.danger => danger,
    Tone.info => info,
  };

  /// Background colour for [tone].
  Color toneTint(Tone tone) => switch (tone) {
    Tone.neutral => inset,
    Tone.success => successTint,
    Tone.warning => warningTint,
    Tone.danger => dangerTint,
    Tone.info => infoTint,
  };

  /// Resolve the palette from the ambient [Theme].
  static AppColors of(BuildContext context) =>
      Theme.of(context).brightness == Brightness.dark ? dark : light;
}
