import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';

import '../../../config/app_colors.dart';
import '../../../config/app_config.dart';
import '../../../ui/brand.dart';
import '../../../ui/components.dart';
import '../domain/scan_sync_status.dart';
import 'scanner_controller.dart';
import 'screens/offline_tools_screen.dart';
import 'screens/scan_logs_screen.dart';
import 'screens/session_setup_screen.dart';
import 'widgets/global_feedback_banner.dart';

/// Root shell for the Eventia scanner app.
///
/// Provides a 3-tab bottom navigation bar:
///   [0] Scanner   — Session setup + guided scan flow
///   [1] Offline   — Roster hydration, pending sync, connection status
///   [2] Logs      — Recent scan history
///
/// The Live Scanner screen is **pushed** on top of this shell via
/// [Navigator.push] inside [SessionSetupScreen], preserving back-button
/// behaviour and keeping the bottom nav hidden during active scanning.
class ScannerHomeScreen extends StatefulWidget {
  const ScannerHomeScreen({super.key, this.controller});

  final ScannerController? controller;

  @override
  State<ScannerHomeScreen> createState() => _ScannerHomeScreenState();
}

class _ScannerHomeScreenState extends State<ScannerHomeScreen> {
  late final ScannerController _controller;
  Timer? _feedbackDismissTimer;
  StreamSubscription<List<ConnectivityResult>>? _connectivitySubscription;
  int _selectedTab = 0;
  int _lastSessionActivatedSignal = 0;
  bool _ownsController = false;

  @override
  void initState() {
    super.initState();
    _controller = widget.controller ?? ScannerController.defaultInstance();
    _ownsController = widget.controller == null;
    _controller.addListener(_handleControllerUpdates);
    _controller.checkConnectivity();
    _connectivitySubscription = Connectivity().onConnectivityChanged.listen((
      _,
    ) {
      _controller.checkConnectivity();
    });
  }

  void _handleControllerUpdates() {
    if (_controller.sessionActivatedSignal != _lastSessionActivatedSignal) {
      _lastSessionActivatedSignal = _controller.sessionActivatedSignal;
      if (mounted) {
        setState(() => _selectedTab = 0);
      }
    }
    _scheduleFeedbackAutoDismiss();
  }

  /// Toast-style auto-dismiss: success/warning banners clear themselves after a
  /// few seconds so they don't linger and re-clutter the top of the screen.
  /// Loading and error states stay until explicitly resolved or dismissed.
  void _scheduleFeedbackAutoDismiss() {
    final kind = _controller.globalFeedback.kind;
    final shouldAutoDismiss =
        kind == FeedbackKind.success || kind == FeedbackKind.warning;
    if (!shouldAutoDismiss) {
      _feedbackDismissTimer?.cancel();
      return;
    }
    if (_feedbackDismissTimer?.isActive ?? false) return;
    _feedbackDismissTimer = Timer(const Duration(seconds: 4), () {
      final current = _controller.globalFeedback.kind;
      if (current == FeedbackKind.success || current == FeedbackKind.warning) {
        _controller.clearGlobalFeedback();
      }
    });
  }

  @override
  void dispose() {
    _controller.removeListener(_handleControllerUpdates);
    _feedbackDismissTimer?.cancel();
    _connectivitySubscription?.cancel();
    if (_ownsController) {
      _controller.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _controller,
      builder: (context, _) {
        return Scaffold(
          appBar: EventiaAppBar(
            title: Text(switch (_selectedTab) {
              0 => AppConfig.appName,
              1 => 'Offline Tools',
              _ => 'Scan Logs',
            }),
            actions: const [ThemeToggleButton()],
          ),
          body: Column(
            children: [
              GlobalFeedbackBanner(
                feedback: _controller.globalFeedback,
                onDismiss: _controller.clearGlobalFeedback,
              ),
              Expanded(
                child: IndexedStack(
                  index: _selectedTab,
                  children: [
                    SessionSetupScreen(
                      controller: _controller,
                      onReturnToAssignments: () =>
                          Navigator.of(context).maybePop(),
                      onHydrate: _controller.hydrateRoster,
                    ),
                    OfflineToolsScreen(controller: _controller),
                    ScanLogsScreen(controller: _controller),
                  ],
                ),
              ),
            ],
          ),
          bottomNavigationBar: _BottomNav(
            selectedIndex: _selectedTab,
            pendingCount: _controller.pendingCount + _controller.failedCount,
            onTabSelected: (index) => setState(() => _selectedTab = index),
          ),
        );
      },
    );
  }
}

/// Bottom tabs as on the web student portal: a gold diamond marks the place.
class _BottomNav extends StatelessWidget {
  const _BottomNav({
    required this.selectedIndex,
    required this.pendingCount,
    required this.onTabSelected,
  });

  final int selectedIndex;
  final int pendingCount;
  final ValueChanged<int> onTabSelected;

  static const _tabs = [
    ('Scanner', Icons.qr_code_scanner_rounded),
    ('Offline', Icons.cloud_sync_outlined),
    ('Logs', Icons.receipt_long_outlined),
  ];

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return Material(
      color: c.card,
      child: DecoratedBox(
        decoration: BoxDecoration(
          border: Border(top: BorderSide(color: c.border)),
        ),
        child: SafeArea(
          top: false,
          child: Row(
            children: [
              for (final (index, (label, icon)) in _tabs.indexed)
                Expanded(
                  child: _NavTab(
                    label: label,
                    icon: icon,
                    selected: index == selectedIndex,
                    count: index == 1 ? pendingCount : 0,
                    onTap: () => onTabSelected(index),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _NavTab extends StatelessWidget {
  const _NavTab({
    required this.label,
    required this.icon,
    required this.selected,
    required this.count,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final int count;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final color = selected ? c.accent : c.inkSoft;
    return Semantics(
      selected: selected,
      button: true,
      child: InkWell(
        onTap: onTap,
        child: Stack(
          clipBehavior: Clip.none,
          alignment: Alignment.topCenter,
          children: [
            if (selected)
              const Positioned(
                top: -5,
                child: Diamond(color: AppColors.gold, size: 10),
              ),
            Padding(
              padding: const EdgeInsets.fromLTRB(4, 11, 4, 9),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Badge(
                    isLabelVisible: count > 0,
                    backgroundColor: AppColors.gold,
                    textColor: AppColors.ink900,
                    label: Text('$count'),
                    child: Icon(icon, size: 24, color: color),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    label,
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                      color: color,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
