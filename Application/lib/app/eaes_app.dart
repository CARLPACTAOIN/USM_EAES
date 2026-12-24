import 'package:flutter/material.dart';

import '../config/app_config.dart';
import '../config/app_theme.dart';
import '../config/theme_provider.dart';
import '../features/auth/presentation/auth_gate.dart';

class EaesApp extends StatefulWidget {
  const EaesApp({super.key});

  @override
  State<EaesApp> createState() => _EaesAppState();
}

class _EaesAppState extends State<EaesApp> {
  final _themeProvider = ThemeProvider.instance;

  @override
  void initState() {
    super.initState();
    _themeProvider.addListener(_onThemeChanged);
  }

  void _onThemeChanged() {
    if (mounted) setState(() {});
  }

  @override
  void dispose() {
    _themeProvider.removeListener(_onThemeChanged);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: AppConfig.appName,
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light,
      darkTheme: AppTheme.dark,
      themeMode: _themeProvider.themeMode,
      home: const AuthGate(),
    );
  }
}
