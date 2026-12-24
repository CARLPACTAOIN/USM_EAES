import 'dart:async';

import 'package:flutter/material.dart';

import '../../../../config/app_colors.dart';
import '../../../../ui/components.dart';
import '../../domain/roster_student.dart';
import '../scanner_controller.dart';

class HydratedRosterScreen extends StatefulWidget {
  const HydratedRosterScreen({super.key, required this.controller});

  final ScannerController controller;

  @override
  State<HydratedRosterScreen> createState() => _HydratedRosterScreenState();
}

class _HydratedRosterScreenState extends State<HydratedRosterScreen> {
  static const int _pageSize = 100;

  final TextEditingController _searchController = TextEditingController();
  final ScrollController _scrollController = ScrollController();
  final List<RosterStudent> _students = [];

  Timer? _searchDebounce;
  bool _loading = true;
  bool _loadingMore = false;
  bool _hasMore = true;
  String _query = '';

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_handleControllerChanged);
    _scrollController.addListener(_handleScroll);
    _loadInitial();
  }

  @override
  void dispose() {
    widget.controller.removeListener(_handleControllerChanged);
    _scrollController.removeListener(_handleScroll);
    _searchDebounce?.cancel();
    _searchController.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  void _handleControllerChanged() {
    if (mounted) {
      setState(() {});
    }
  }

  void _handleScroll() {
    if (!_scrollController.hasClients ||
        _loading ||
        _loadingMore ||
        !_hasMore) {
      return;
    }

    final position = _scrollController.position;
    if (position.pixels >= position.maxScrollExtent - 240) {
      _loadMore();
    }
  }

  Future<void> _loadInitial() async {
    setState(() {
      _loading = true;
      _hasMore = true;
    });

    final students = await widget.controller.rosterStudents(
      query: _query,
      limit: _pageSize,
    );

    if (!mounted) return;
    setState(() {
      _students
        ..clear()
        ..addAll(students);
      _hasMore = students.length == _pageSize;
      _loading = false;
    });
  }

  Future<void> _loadMore() async {
    setState(() => _loadingMore = true);

    final students = await widget.controller.rosterStudents(
      query: _query,
      limit: _pageSize,
      offset: _students.length,
    );

    if (!mounted) return;
    setState(() {
      _students.addAll(students);
      _hasMore = students.length == _pageSize;
      _loadingMore = false;
    });
  }

  void _onSearchChanged(String value) {
    setState(() => _query = value);
    _searchDebounce?.cancel();
    _searchDebounce = Timer(const Duration(milliseconds: 250), _loadInitial);
  }

  Future<void> _refreshRoster() async {
    await widget.controller.hydrateRoster();
    await _loadInitial();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: EventiaAppBar(
        title: const Text('Hydrated roster'),
        actions: [
          IconButton(
            tooltip: widget.controller.busy
                ? 'Refreshing roster'
                : 'Refresh roster',
            onPressed: widget.controller.busy ? null : _refreshRoster,
            icon: widget.controller.busy
                ? const ButtonSpinner(color: Colors.white)
                : const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: SafeArea(
        top: false,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 20, 16, 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _RosterHeader(controller: widget.controller),
                  const SizedBox(height: 16),
                  TextField(
                    controller: _searchController,
                    onChanged: _onSearchChanged,
                    textInputAction: TextInputAction.search,
                    decoration: InputDecoration(
                      labelText: 'Search hydrated roster',
                      prefixIcon: const Icon(Icons.search_rounded),
                      suffixIcon: _query.trim().isEmpty
                          ? null
                          : IconButton(
                              tooltip: 'Clear search',
                              onPressed: () {
                                _searchController.clear();
                                _onSearchChanged('');
                              },
                              icon: const Icon(Icons.close_rounded),
                            ),
                    ),
                  ),
                ],
              ),
            ),
            Expanded(child: _buildRosterBody(context)),
          ],
        ),
      ),
    );
  }

  Widget _buildRosterBody(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());

    if (widget.controller.rosterCount == 0) {
      return _scrollable(
        EmptyState(
          icon: Icons.cloud_download_outlined,
          title: 'Roster not downloaded',
          message: 'Hydrate the participant roster before offline scanning.',
          action: FilledButton.icon(
            onPressed: widget.controller.busy ? null : _refreshRoster,
            icon: const Icon(Icons.download_rounded, size: 20),
            label: Text(
              widget.controller.busy ? 'Downloading...' : 'Hydrate Roster',
            ),
          ),
        ),
      );
    }

    if (_students.isEmpty) {
      return _scrollable(
        const EmptyState(
          icon: Icons.manage_search_rounded,
          title: 'No matching students',
          message: 'Try a different name, program, or student ID number.',
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _refreshRoster,
      child: CustomScrollView(
        controller: _scrollController,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
            sliver: DecoratedSliver(
              decoration: EventiaCard.decoration(AppColors.of(context)),
              sliver: SliverList.separated(
                itemCount: _students.length,
                separatorBuilder: (_, _) => const Divider(),
                itemBuilder: (context, index) =>
                    _RosterStudentRow(student: _students[index]),
              ),
            ),
          ),
          if (_loadingMore)
            const SliverPadding(
              padding: EdgeInsets.only(bottom: 24),
              sliver: SliverToBoxAdapter(
                child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
              ),
            ),
        ],
      ),
    );
  }

  Widget _scrollable(Widget child) => ListView(
    physics: const AlwaysScrollableScrollPhysics(),
    children: [child],
  );
}

class _RosterHeader extends StatelessWidget {
  const _RosterHeader({required this.controller});

  final ScannerController controller;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final scope = controller.participationScopeName ?? 'Active event scope';
    final rosterLabel = controller.rosterCount == 1
        ? '1 hydrated student'
        : '${controller.rosterCount} hydrated students';

    final text = Theme.of(context).textTheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(rosterLabel, style: text.headlineSmall),
        const SizedBox(height: 2),
        Text(
          scope,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
          style: text.bodyMedium?.copyWith(color: c.inkSoft),
        ),
      ],
    );
  }
}

class _RosterStudentRow extends StatelessWidget {
  const _RosterStudentRow({required this.student});

  final RosterStudent student;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final meta = [
      if ((student.programCode ?? '').trim().isNotEmpty) student.programCode!,
      if ((student.studentIdNumber ?? '').trim().isNotEmpty)
        student.studentIdNumber!,
    ];

    final text = Theme.of(context).textTheme;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            student.name,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: text.titleSmall,
          ),
          const SizedBox(height: 2),
          Text(
            meta.isEmpty ? 'No program listed' : meta.join(' - '),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: text.bodySmall?.copyWith(color: c.inkSoft),
          ),
        ],
      ),
    );
  }
}
