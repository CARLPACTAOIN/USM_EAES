import 'package:eaes_scanner/features/auth/data/auth_api_client.dart';
import 'package:eaes_scanner/features/auth/presentation/screens/assigned_events_screen.dart';
import 'package:eaes_scanner/features/scanner/domain/scan_sync_status.dart';
import 'package:eaes_scanner/features/scanner/domain/scan_type.dart';
import 'package:eaes_scanner/features/scanner/presentation/scanner_controller.dart';
import 'package:eaes_scanner/features/scanner/presentation/screens/hydrated_roster_screen.dart';
import 'package:eaes_scanner/features/scanner/presentation/widgets/event_ready_card.dart';
import 'package:eaes_scanner/features/scanner/presentation/widgets/scan_result_card.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'formal_harness.dart';

void main() {
  if (skipWithoutFormalServer()) return;

  group('ST-04', () {
    testWidgets('eligible assignment is displayed after restoring a session', (
      tester,
    ) async {
      final device = (await tester.runAsync(FormalScanner.open))!;
      expect(device.assignment.activationAllowed, isTrue);
      await tester.pumpWidget(
        MaterialApp(
          home: AssignedEventsScreen(
            authController: device.auth,
            scannerController: device.scanner,
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text(device.data['title'] as String), findsOneWidget);
    });
  });

  group('ST-05', () {
    testWidgets(
      'activation displays the event and scope and hydrates its roster',
      (tester) async {
        final device = (await tester.runAsync(() async {
          final device = await FormalScanner.open();
          await device.activate();
          final roster = await device.scanner.rosterStudents();
          expect(roster.map((student) => student.studentId), [device.student]);
          expect(roster.single.name, device.data['student_name']);
          return device;
        }))!;
        await _render(tester, EventReadyCard(controller: device.scanner));
        expect(find.text(device.data['title'] as String), findsOneWidget);
        await tester.runAsync(() async {
          await tester.pumpWidget(
            MaterialApp(home: HydratedRosterScreen(controller: device.scanner)),
          );
          // Wait for the SQLite work started by the screen during its first frame.
          await device.store.rosterCount();
        });
        await tester.pumpAndSettle();
        expect(
          find.textContaining(device.data['scope_name'] as String),
          findsOneWidget,
        );
        expect(
          find.text(device.data['student_name'] as String),
          findsOneWidget,
        );
      },
    );
  });

  group('ST-06', () {
    testWidgets(
      'successful capture displays confirmation and commits to SQLite',
      (tester) async {
        final result = await tester.runAsync(() async {
          final device = await FormalScanner.open();
          await device.activate();
          final row = await device.capture();
          expect((await device.rows()).single.dedupKey, row.dedupKey);
          return device.scanner.lastScanResult!;
        });
        await _render(tester, ScanResultCard(result: result!));
        expect(find.byIcon(Icons.check_circle_rounded), findsOneWidget);
        expect(
          find.text('Time-In saved on this device. Pending sync.'),
          findsOneWidget,
        );
      },
    );
  });

  group('ST-07', () {
    testWidgets('offline capture is stored and displayed as pending', (
      tester,
    ) async {
      final result = await tester.runAsync(() async {
        final device = await FormalScanner.open();
        await device.activate();
        expect(device.scanner.rosterCount, 1);
        device.network.online = false;
        await device.scanner.checkConnectivity();
        final row = await device.capture();
        expect(row.syncStatus, ScanSyncStatus.pending);
        expect(device.scanner.pendingCount, 1);
        await device.expectCounts(row.dedupKey, raw: 0, attendance: 0);
        return device.scanner.lastScanResult!;
      });
      await _render(tester, ScanResultCard(result: result!));
      expect(find.textContaining('Pending sync.'), findsOneWidget);
    });
  });

  group('ST-11', () {
    test(
      'online sign-out clears local credentials and revokes assignment access',
      () async {
        final device = await FormalScanner.open();
        await device.activate();
        expect(await device.credentials.containsKey(key: tokenKey), isTrue);
        expect(
          await device.credentials.containsKey(key: activeSessionKey),
          isTrue,
        );
        expect(device.preferences.containsKey(assignmentsKey), isTrue);
        final previousToken = device.token;
        await device.auth.signOut();
        expect(device.auth.isSignedIn, isFalse);
        expect(device.auth.assignments, isEmpty);
        expect(await device.credentials.containsKey(key: tokenKey), isFalse);
        expect(
          await device.credentials.containsKey(key: activeSessionKey),
          isFalse,
        );
        expect(device.preferences.containsKey(userKey), isFalse);
        expect(device.preferences.containsKey(assignmentsKey), isFalse);
        await expectLater(
          device.authApi.assignments(
            token: previousToken,
            deviceId: device.deviceId,
          ),
          throwsA(
            isA<AuthApiException>().having(
              (error) => error.statusCode,
              'HTTP status',
              401,
            ),
          ),
        );
      },
    );
  });

  group('FT-15', () {
    test(
      'eligible assignment activates into an event-scoped scanner session',
      () async {
        final device = await FormalScanner.open();
        expect(device.assignment.activationAllowed, isTrue);
        await device.activate();
        final validated = await device.api.validateSession(device.session);
        final state = validated['scanner_session'] as Map;
        expect(
          state['id'],
          isA<String>().having((id) => id.isNotEmpty, 'nonempty', isTrue),
        );
        expect(state['assignment_id'], device.assignment.id);
        expect(state['event_participation_scope_id'], device.scope);
        expect(device.session.eventId, device.event);
        expect(device.session.eventParticipationScopeId, device.scope);
      },
    );
  });

  group('FT-17', () {
    test(
      'hydration only stores roster students belonging to the activated scope',
      () async {
        final device = await FormalScanner.open();
        await device.activate();
        final displayedRoster = await device.scanner.rosterStudents();
        expect(displayedRoster.map((student) => student.studentId), [
          device.student,
        ]);
        expect(
          await device.store.findStudentByQr(
            device.data['outside_qr'] as String,
          ),
          isNull,
        );
      },
    );
  });

  group('FT-18', () {
    test(
      'Time-In and Time-Out are distinct rows for the same attendee and scope',
      () async {
        final device = await FormalScanner.open();
        await device.activate();
        final timeIn = await device.capture();
        device.scanner.setScanType(ScanType.timeOut);
        final timeOut = await device.capture();
        expect(await device.rows(), hasLength(2));
        expect(timeIn.scanType, ScanType.timeIn);
        expect(timeOut.scanType, ScanType.timeOut);
        expect(timeIn.dedupKey, isNot(timeOut.dedupKey));
        for (final row in [timeIn, timeOut]) {
          expect(row.studentId, device.student);
          expect(row.eventParticipationScopeId, device.scope);
        }
      },
    );
  });

  group('FT-19', () {
    testWidgets('duplicate scan displays a warning and adds no row', (
      tester,
    ) async {
      final result = await tester.runAsync(() async {
        final device = await FormalScanner.open();
        await device.activate();
        await device.capture();
        final duplicate = await device.scanner.recordQr(device.qr);
        expect(duplicate.isDuplicate, isTrue);
        expect(await device.rows(), hasLength(1));
        return duplicate;
      });
      await _render(tester, ScanResultCard(result: result!));
      expect(find.text('Already scanned just now.'), findsOneWidget);
    });
  });

  group('FT-20', () {
    testWidgets(
      'rejects capture before the event window with the opening message',
      (tester) async {
        final result = await tester.runAsync(() async {
          final device = await FormalScanner.open(mode: 'future');
          await device.activate();
          final result = await device.scanner.recordQr(device.qr);
          expect(result.success, isFalse);
          expect(await device.rows(), isEmpty);
          return result;
        });
        await _render(tester, ScanResultCard(result: result!));
        expect(
          find.textContaining('Time-In will be available at'),
          findsOneWidget,
        );
      },
    );
  });

  group('FT-35', () {
    testWidgets(
      'aborted SQLite insert shows an error and retry leaves one recoverable scan',
      (tester) async {
        final device = (await tester.runAsync(() async {
          final device = await FormalScanner.open();
          await device.activate();
          device.network.online = false;
          await device.scanner.checkConnectivity();
          await device.db!.execute("""
          CREATE TRIGGER formal_fail_insert BEFORE INSERT ON offline_scans
          BEGIN SELECT RAISE(ABORT, 'formal SQLite insert failure'); END
        """);
          final failed = await device.scanner.recordQr(device.qr);
          expect(failed.success, isFalse);
          expect(failed.kind, ScanResultKind.error);
          expect(await device.rows(), isEmpty);
          expect(await device.store.pendingCount(device.event), 0);
          return device;
        }))!;
        await _render(
          tester,
          ScanResultCard(result: device.scanner.lastScanResult!),
        );
        expect(find.text('Scan not saved'), findsOneWidget);
        expect(find.byIcon(Icons.error_outline_rounded), findsOneWidget);
        expect(find.byIcon(Icons.check_circle_rounded), findsNothing);
        expect(find.textContaining('saved on this device'), findsNothing);
        await tester.runAsync(() async {
          await device.db!.execute('DROP TRIGGER formal_fail_insert');
          final committed = await device.capture();
          await device.reopen();
          expect((await device.rows()).single.dedupKey, committed.dedupKey);
          expect(
            (await device.store.unsyncedScans(device.event)).single.syncStatus,
            ScanSyncStatus.pending,
          );
        });
      },
    );
  });

  group('FT-40', () {
    test('approved invited scanner receives only its own scope roster', () async {
      final device = await FormalScanner.open(mode: 'participant');
      expect(device.assignment.participationScopeStatus, 'approved');
      await device.activate();
      await device.establishValidUploadAnchor();
      expect(device.session.eventParticipationScopeId, device.scope);
      expect(
        (await device.scanner.rosterStudents()).map(
          (student) => student.studentId,
        ),
        [device.student],
      );
      expect(
        await device.store.findStudentByQr(device.data['outside_qr'] as String),
        isNull,
      );
      // Attempt the other scope's QR using this activation and the usual upload path.
      final result = await device.scanner.recordQr(
        device.data['outside_qr'] as String,
      );
      expect(result.success, isTrue);
      expect(result.unresolved, isTrue);
      await device.scanner.syncPending();
      expect(device.http.receipts.single.reason, 'out_of_scope');
      await device.expectCounts(result.dedupKey!, raw: 0, attendance: 0);
    });
  });
}

Future<void> _render(WidgetTester tester, Widget child) => tester.pumpWidget(
  MaterialApp(
    home: Scaffold(body: SingleChildScrollView(child: child)),
  ),
);
