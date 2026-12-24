import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'app_colors.dart';

/// Material theme built from [AppColors] and Mona Sans, the web app's typeface.
abstract final class AppTheme {
  static const String fontFamily = 'MonaSans';

  /// The 112% width cut used for page and event titles.
  static const String wideFamily = 'MonaSansWide';

  static final ThemeData light = _build(AppColors.light);
  static final ThemeData dark = _build(AppColors.dark);

  static ThemeData _build(AppColors c) {
    final scheme =
        ColorScheme.fromSeed(
          seedColor: AppColors.field,
          brightness: c.brightness,
        ).copyWith(
          primary: c.primary,
          onPrimary: Colors.white,
          secondary: AppColors.gold,
          onSecondary: AppColors.ink900,
          surface: c.ground,
          onSurface: c.ink,
          onSurfaceVariant: c.inkSoft,
          outline: c.borderStrong,
          outlineVariant: c.border,
          error: c.danger,
          onError: c.isDark ? AppColors.ink900 : Colors.white,
          surfaceTint: Colors.transparent,
        );

    const buttonShape = RoundedRectangleBorder(
      borderRadius: BorderRadius.all(Radius.circular(8)),
    );
    const buttonText = TextStyle(
      fontFamily: fontFamily,
      fontSize: 15,
      fontWeight: FontWeight.w600,
    );
    OutlineInputBorder inputBorder(Color color, [double width = 1]) =>
        OutlineInputBorder(
          borderRadius: BorderRadius.circular(8),
          borderSide: BorderSide(color: color, width: width),
        );
    TextStyle wide(double size, double height) => TextStyle(
      fontFamily: wideFamily,
      fontSize: size,
      fontWeight: FontWeight.w700,
      letterSpacing: size * -0.02,
      height: height,
      color: c.heading,
    );
    TextStyle text(double size, FontWeight weight, double height) => TextStyle(
      fontFamily: fontFamily,
      fontSize: size,
      fontWeight: weight,
      letterSpacing: 0,
      height: height,
      color: c.ink,
    );

    return ThemeData(
      useMaterial3: true,
      brightness: c.brightness,
      fontFamily: fontFamily,
      colorScheme: scheme,
      scaffoldBackgroundColor: c.ground,
      appBarTheme: const AppBarTheme(
        backgroundColor: AppColors.canopy,
        foregroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        systemOverlayStyle: SystemUiOverlayStyle.light,
        titleTextStyle: TextStyle(
          fontFamily: wideFamily,
          fontSize: 18,
          fontWeight: FontWeight.w700,
          letterSpacing: -0.3,
          color: Colors.white,
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: c.primary,
          foregroundColor: Colors.white,
          disabledBackgroundColor: c.inset,
          disabledForegroundColor: c.inkSoft,
          minimumSize: const Size(double.infinity, 50),
          shape: buttonShape,
          textStyle: buttonText,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style:
            OutlinedButton.styleFrom(
              backgroundColor: c.card,
              foregroundColor: c.accent,
              disabledForegroundColor: c.inkSoft,
              minimumSize: const Size(double.infinity, 50),
              shape: buttonShape,
              textStyle: buttonText,
            ).copyWith(
              side: WidgetStateProperty.resolveWith(
                (states) => BorderSide(
                  color: states.contains(WidgetState.disabled)
                      ? c.border
                      : c.borderStrong,
                  width: 1.5,
                ),
              ),
            ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: c.accent,
          minimumSize: const Size(44, 44),
          shape: buttonShape,
          textStyle: buttonText.copyWith(fontSize: 14),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: c.card,
        border: inputBorder(c.borderStrong),
        enabledBorder: inputBorder(c.borderStrong),
        focusedBorder: inputBorder(c.accent, 2),
        errorBorder: inputBorder(c.danger),
        focusedErrorBorder: inputBorder(c.danger, 2),
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 16,
          vertical: 14,
        ),
        prefixIconColor: c.inkSoft,
        suffixIconColor: c.inkSoft,
        labelStyle: TextStyle(
          fontFamily: fontFamily,
          fontSize: 15,
          color: c.inkSoft,
        ),
        hintStyle: TextStyle(
          fontFamily: fontFamily,
          fontSize: 15,
          color: c.inkSoft,
        ),
        errorMaxLines: 3,
      ),
      dividerTheme: DividerThemeData(color: c.border, thickness: 1, space: 1),
      progressIndicatorTheme: ProgressIndicatorThemeData(color: c.accent),
      textSelectionTheme: TextSelectionThemeData(cursorColor: c.accent),
      snackBarTheme: const SnackBarThemeData(
        backgroundColor: AppColors.canopy,
        contentTextStyle: TextStyle(
          fontFamily: fontFamily,
          fontSize: 14,
          color: Colors.white,
        ),
      ),
      textTheme: TextTheme(
        headlineLarge: wide(34, 1.06),
        headlineMedium: wide(27, 1.12),
        headlineSmall: wide(21, 1.2),
        titleLarge: text(18, FontWeight.w700, 1.25),
        titleMedium: text(16, FontWeight.w600, 1.3),
        titleSmall: text(15, FontWeight.w600, 1.35),
        bodyLarge: text(16, FontWeight.w400, 1.5),
        bodyMedium: text(14, FontWeight.w400, 1.45),
        bodySmall: text(13, FontWeight.w400, 1.4),
        labelLarge: text(14, FontWeight.w600, 1.3),
        labelMedium: text(13, FontWeight.w500, 1.3),
        labelSmall: text(12, FontWeight.w500, 1.3),
      ),
    );
  }
}
