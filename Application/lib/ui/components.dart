import 'package:flutter/material.dart';

import '../config/app_colors.dart';
import '../config/theme_provider.dart';

/// Canopy app bar with the gold edge the web app carries on every page.
class EventiaAppBar extends StatelessWidget implements PreferredSizeWidget {
  const EventiaAppBar({
    super.key,
    required this.title,
    this.leading,
    this.actions = const [],
  });

  final Widget title;
  final Widget? leading;
  final List<Widget> actions;

  static const double _seam = 3;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight + _seam);

  @override
  Widget build(BuildContext context) => AppBar(
    backgroundColor: AppColors.canopy,
    foregroundColor: Colors.white,
    leading: leading,
    title: title,
    actions: [...actions, const SizedBox(width: 4)],
    bottom: const PreferredSize(
      preferredSize: Size.fromHeight(_seam),
      child: ColoredBox(
        color: AppColors.gold,
        child: SizedBox(height: _seam, width: double.infinity),
      ),
    ),
  );
}

/// Switches between the light and dark palettes.
class ThemeToggleButton extends StatelessWidget {
  const ThemeToggleButton({super.key});

  @override
  Widget build(BuildContext context) {
    final isDark = AppColors.of(context).isDark;
    return IconButton(
      tooltip: isDark ? 'Switch to light mode' : 'Switch to dark mode',
      onPressed: () => ThemeProvider.instance.toggleTheme(),
      icon: Icon(isDark ? Icons.light_mode_outlined : Icons.dark_mode_outlined),
    );
  }
}

/// Flat bordered surface that groups content.
class EventiaCard extends StatelessWidget {
  const EventiaCard({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(18),
  });

  final Widget child;
  final EdgeInsetsGeometry padding;

  static BoxDecoration decoration(AppColors c) => BoxDecoration(
    color: c.card,
    borderRadius: BorderRadius.circular(8),
    border: Border.all(color: c.border),
  );

  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    padding: padding,
    decoration: decoration(AppColors.of(context)),
    child: child,
  );
}

/// Short status label. The text always carries the meaning; colour supports it.
class StatusTag extends StatelessWidget {
  const StatusTag(this.label, {super.key, this.tone = Tone.neutral});

  final String label;
  final Tone tone;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: c.toneTint(tone),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Text(
        label,
        style: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          height: 1.3,
          color: c.toneInk(tone),
        ),
      ),
    );
  }
}

/// Tinted message with an icon, a title, optional detail and optional action.
class Notice extends StatelessWidget {
  const Notice({
    super.key,
    required this.tone,
    required this.icon,
    required this.title,
    this.detail,
    this.child,
  });

  final Tone tone;
  final IconData icon;
  final String title;
  final String? detail;
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final ink = c.toneInk(tone);
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: c.toneTint(tone),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 20, color: ink),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    height: 1.4,
                    color: ink,
                  ),
                ),
                if (detail != null) ...[
                  const SizedBox(height: 2),
                  Text(
                    detail!,
                    style: TextStyle(fontSize: 13, height: 1.45, color: c.ink),
                  ),
                ],
                ?child,
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Says what will appear here and how it gets here.
class EmptyState extends StatelessWidget {
  const EmptyState({
    super.key,
    required this.icon,
    required this.title,
    required this.message,
    this.action,
  });

  final IconData icon;
  final String title;
  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final text = Theme.of(context).textTheme;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 40),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 40, color: c.accent),
          const SizedBox(height: 16),
          Text(
            title,
            textAlign: TextAlign.center,
            style: text.titleLarge?.copyWith(color: c.heading),
          ),
          const SizedBox(height: 6),
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 340),
            child: Text(
              message,
              textAlign: TextAlign.center,
              style: text.bodyMedium?.copyWith(color: c.inkSoft),
            ),
          ),
          if (action != null) ...[const SizedBox(height: 22), action!],
        ],
      ),
    );
  }
}

/// Spinner sized to replace a button icon while work runs.
class ButtonSpinner extends StatelessWidget {
  const ButtonSpinner({super.key, this.color});

  final Color? color;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: 16,
    child: CircularProgressIndicator(
      strokeWidth: 2,
      color: color ?? AppColors.of(context).inkSoft,
    ),
  );
}

/// 'in use' becomes 'In use'.
String sentenceCase(String value) =>
    value.isEmpty ? value : value[0].toUpperCase() + value.substring(1);
