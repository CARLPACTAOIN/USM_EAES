import 'dart:async';
import 'dart:io';

import 'package:eaes_scanner/features/scanner/domain/offline_scan.dart';
import 'package:eaes_scanner/features/scanner/domain/scan_sync_status.dart';
import 'package:eaes_scanner/features/scanner/domain/scan_type.dart';
import 'package:flutter_test/flutter_test.dart';

import 'formal_harness.dart';

void main() {
  if (skipWithoutFormalServer()) return;

  // Supplementary (not one of the 71 formal cases): FR-07/FR-08 time-anchor
  // precision. Kept separate so it cannot decide the ST-08 verdict.
  group('SUP-01', () {
    test(
      'server returns each anchor at the millisecond it persists',
      timeout: const Timeout(Duration(minutes: 2)),
      () async {
        final device = await _ready(validUpload: false);
        final returned = <String, int>{};
        for (var sample = 0; sample < 16; sample++) {
          final response = await device.api.validateSession(device.session);
          returned[response['time_anchor_id'] as String] = DateTime.parse(
            response['server_time_utc'] as String,
          ).millisecondsSinceEpoch;
        }
        final persisted = await fixture('anchors', returned.keys.toList());
        final offsetsMs = returned.entries.map(
          (entry) => (persisted[entry.key] as int) - entry.value,
        );
        expect(
          offsetsMs,
          everyElement(0),
          reason:
              'Laravel must validate the same millisecond it issues to the scanner.',
        );
      },
    );
  });

  group('ST-08', () {
    test('real sync response updates the SQLite state', () async {
      final device = await _ready();
      final row = await device.capture();
      expect(row.syncStatus, ScanSyncStatus.pending);
      await device.scanner.syncPending();
      expect(device.http.receipts.single, (
        code: 200,
        reason: null,
        outcome: 'accepted',
      ));
      expect(device.scanner.syncing, isFalse);
      expect(device.scanner.errorMessage, isNull);
      await _synced(device, row);
    });
  });

  group('FT-16b', () {
    test('routine closure accepts a valid earlier scan during grace', () async {
      final device = await _ready();
      final row = await device.capture();
      final state = await device.closeOnServer('routine', row);
      expect(state['closure'], 'routine');
      expect(state['grace_open'], isTrue);
      expect(
        state['routine_at_ms'],
        greaterThan(row.scannedAt.millisecondsSinceEpoch),
      );
      await device.scanner.syncPending();
      expect(device.http.receipts.single, (
        code: 200,
        reason: null,
        outcome: 'accepted',
      ));
      await _synced(device, row);
    });
  });

  for (final denial in [
    (id: 'FT-16c', mode: 'exact', code: 200, reason: 'outside_scanner_session'),
    (id: 'FT-16d', mode: 'routine', code: 403, reason: 'device_mismatch'),
    (id: 'FT-16e', mode: 'expired', code: 401, reason: 'sync_grace_closed'),
    (id: 'FT-16f', mode: 'revoked', code: 401, reason: 'revoked'),
    (id: 'FT-16g', mode: 'escalated', code: 401, reason: 'revoked'),
  ]) {
    group(denial.id, () {
      test(
        '${denial.mode} upload denial retains the original scan in SQLite',
        () async {
          final device = await _ready();
          final row = await device.capture();
          if (denial.id == 'FT-16d') {
            device.http.uploadDevice = 'formal-other-device';
          }
          final state = await device.closeOnServer(denial.mode, row);
          expect(
            state['closure'],
            ['revoked', 'escalated'].contains(denial.mode)
                ? 'security'
                : 'routine',
          );
          expect(state['grace_open'], denial.mode != 'expired');
          if (denial.mode == 'exact') {
            expect(
              state['routine_at_ms'],
              row.scannedAt.millisecondsSinceEpoch,
            );
          } else if (denial.mode == 'revoked') {
            expect(state['routine_at_ms'], isNull);
          } else {
            expect(
              state['routine_at_ms'],
              greaterThan(row.scannedAt.millisecondsSinceEpoch),
            );
          }
          await device.scanner.syncPending();
          expect(device.http.receipts.single, (
            code: denial.code,
            reason: denial.reason,
            outcome: denial.code == 200 ? 'rejected' : null,
          ));
          final retained = (await device.rows()).single;
          expect(retained.toDb(), containsPair('device_id', device.deviceId));
          expect(retained.dedupKey, row.dedupKey);
          expect(retained.scannedAt, row.scannedAt);
          expect(
            retained.syncStatus,
            anyOf(ScanSyncStatus.pending, ScanSyncStatus.failed),
          );
          expect(retained.syncedAt, isNull);
          await device.expectCounts(row.dedupKey, raw: 0, attendance: 0);
        },
      );
    });
  }

  group('FT-21', () {
    test(
      'offline scan and roster survive closing and reopening the SQLite file',
      () async {
        final device = await _ready();
        final before = await _offlineCapture(device);
        await device.reopen();
        expect(device.scanner.needsOnlineReactivation, isTrue);
        expect((await device.rows()).single.toDb(), before.toDb());
        expect(
          (await device.store.unsyncedScans(device.event)).single.dedupKey,
          before.dedupKey,
        );
        expect(await device.store.findStudentByQr(device.qr), isNotNull);
        expect(device.scanner.pendingCount, 1);
      },
    );
  });

  group('FT-22', () {
    test(
      'SQLite only marks synchronized after the server response reaches the app',
      () async {
        final device = await _ready();
        final row = await device.capture();
        expect(device.scanner.syncGraceActive, isTrue);
        expect(row.syncStatus, ScanSyncStatus.pending);
        final reply = Completer<void>();
        final release = Completer<void>();
        device.http.replyArrived = reply;
        device.http.holdReply = release;
        final sync = device.scanner.syncPending();
        try {
          await reply.future.timeout(const Duration(seconds: 10));
          await device.expectCounts(row.dedupKey, raw: 1, attendance: 1);
          final unconfirmed = (await device.rows()).single;
          expect(unconfirmed.syncStatus, ScanSyncStatus.syncing);
          expect(unconfirmed.syncedAt, isNull);
        } finally {
          release.complete();
          await sync;
        }
        expect(device.http.receipts.single.outcome, 'accepted');
        await _synced(device, row);
      },
    );
  });

  group('FT-23', () {
    test(
      'replaying the same captured key is acknowledged without duplicate attendance',
      () async {
        final device = await _ready();
        final row = await device.capture();
        await device.scanner.syncPending();
        await _synced(device, row);
        final replay = await device.api.syncScans(
          session: device.session,
          scans: [row],
        );
        expect(replay['confirmed_keys'], [row.dedupKey]);
        expect(device.http.receipts.last.outcome, 'already_stored');
        await device.expectCounts(row.dedupKey, raw: 1, attendance: 1);
      },
    );
  });

  group('FT-24a', () {
    test(
      'closed port leaves the scan unconfirmed and reconnect syncs it once',
      () async {
        final device = await _ready();
        final row = await device.capture();
        final socket = await ServerSocket.bind(InternetAddress.loopbackIPv4, 0);
        device.http.unreachablePort = socket.port;
        await socket.close();
        await device.scanner.syncPending();
        final unconfirmed = (await device.rows()).single;
        expect(
          unconfirmed.syncStatus,
          anyOf(ScanSyncStatus.pending, ScanSyncStatus.failed),
        );
        expect(unconfirmed.syncedAt, isNull);
        expect(device.http.receipts, isEmpty);
        await device.expectCounts(row.dedupKey, raw: 0, attendance: 0);

        device.http.unreachablePort = null;
        await device.scanner.retryFailedScans();
        expect(device.http.receipts.single.outcome, 'accepted');
        await _synced(device, row);
      },
    );
  });

  group('FT-24b', () {
    test(
      'reopen recovers syncing as pending and replays the committed key once',
      () async {
        final device = await _ready();
        final row = await device.capture();
        // Simulate process loss between HTTP completion and local settlement.
        await device.store.markSyncing([row.dedupKey]);
        await device.api.syncScans(session: device.session, scans: [row]);
        expect(device.http.receipts.single.outcome, 'accepted');
        expect((await device.rows()).single.syncStatus, ScanSyncStatus.syncing);
        await device.expectCounts(row.dedupKey, raw: 1, attendance: 1);

        await device.reopen();
        final recovered = (await device.rows()).single;
        expect(recovered.dedupKey, row.dedupKey);
        expect(recovered.syncStatus, ScanSyncStatus.pending);
        expect(recovered.syncedAt, isNull);
        device.network.online = true;
        await device.scanner.checkConnectivity();
        expect(device.http.receipts.last.outcome, 'already_stored');
        await _synced(device, row);
      },
    );
  });

  group('FT-24c', () {
    test(
      'TCP relay drops the committed response and retry is already stored',
      () async {
        final device = await _ready();
        final row = await device.capture();
        final relay = await DropFirstSyncResponse.open();
        device.http.syncPort = relay.listener.port;
        await device.scanner.syncPending();
        expect(relay.dropped, isTrue);
        expect(device.http.receipts, isEmpty);
        final unconfirmed = (await device.rows()).single;
        expect(
          unconfirmed.syncStatus,
          anyOf(ScanSyncStatus.pending, ScanSyncStatus.failed),
        );
        expect(unconfirmed.syncedAt, isNull);
        await device.expectCounts(row.dedupKey, raw: 1, attendance: 1);

        await device.scanner.retryFailedScans();
        expect(device.http.receipts.single.outcome, 'already_stored');
        await _synced(device, row);
      },
    );
  });

  group('FT-34', () {
    test(
      'simulated crash immediately after commit recovers and syncs one scan',
      () async {
        final device = await _ready();
        final row = await _offlineCapture(device);
        await device.reopen();
        expect((await device.rows()).single.toDb(), row.toDb());
        final pending = await device.store.unsyncedScans(device.event);
        expect(pending.single.dedupKey, row.dedupKey);
        expect(pending.single.syncStatus, ScanSyncStatus.pending);
        device.network.online = true;
        await device.scanner.checkConnectivity();
        expect(device.http.receipts.single.outcome, 'accepted');
        await _synced(device, row);
      },
    );
  });

  group('FT-43', () {
    test(
      'server creates distinct session attendance and rejects a same-day gap scan',
      () async {
        final device = await _ready(mode: 'gap');
        final history = await fixture('history', [device.assignment.id]);
        final anchor = DateTime.parse(history['anchor_utc'] as String);
        final sessions = (history['sessions'] as List).cast<String>();
        OfflineScan scan(int hours, String? session) => OfflineScan(
          eventId: device.event,
          eventParticipationScopeId: device.scope,
          eventDayId: history['day'] as String,
          eventDaySessionId: session,
          studentId: device.student,
          qrCodeValue: device.qr,
          scanType: ScanType.timeIn,
          scannedAt: anchor.add(Duration(hours: hours)),
          timeAnchorId: history['anchor'] as String,
          elapsedMsSinceAnchor: Duration(hours: hours).inMilliseconds,
          deviceId: device.deviceId,
          manualEntry: false,
          dedupKey: '${device.event}-session-$hours',
          resolutionStatus: 'resolved',
        );
        for (final row in [scan(1, sessions[0]), scan(9, sessions[1])]) {
          await device.api.syncScans(session: device.session, scans: [row]);
          expect(device.http.receipts.last.outcome, 'accepted');
          expect((await device.counts(row.dedupKey))['raw'], 1);
        }
        final gap = scan(5, null);
        await device.api.syncScans(session: device.session, scans: [gap]);
        expect(device.http.receipts.last, (
          code: 200,
          reason: 'session_time_in_window_closed',
          outcome: 'rejected',
        ));
        await device.expectCounts(gap.dedupKey, raw: 0, attendance: 2);
        expect(
          (await device.counts(gap.dedupKey))['attendance_sessions'],
          unorderedEquals(sessions),
        );
      },
    );

    test(
      'controller rejects between-session capture before saving to SQLite',
      () async {
        final device = await _ready(mode: 'gap');
        expect(device.assignment.eventDays, isNotEmpty);
        expect(
          device.assignment.eventDays.map((day) => day.sessions.length),
          everyElement(2),
        );
        device.simulateElapsedUntilGap();
        final result = await device.scanner.recordQr(device.qr);
        final localRows = await device.rows();
        final counts = await device.counts(result.dedupKey ?? '');
        expect(counts['attendance'], 0);
        expect(
          (saved: result.success, rows: localRows.length),
          (saved: false, rows: 0),
          reason:
              'PRD 3.3 and 4.3 require local rejection in the gap between sessions.',
        );
      },
    );
  });

  // Supplementary (not one of the 71 formal cases): the gap rejection in FT-43
  // must not refuse captures inside the 60-minute early Time-In buffer or the
  // 60-minute Time-Out grace period (owner clarification, 2026-12-13).
  group('SUP-02', () {
    test(
      'early Time-In inside the buffer before the next session is saved',
      () async {
        final device = await _ready(mode: 'gap');
        // 14:30 local: 30 minutes before the 15:00 session.
        device.simulateElapsedUntil(
          device.gapTime.add(const Duration(hours: 2, minutes: 30)),
        );
        device.scanner.setScanType(ScanType.timeIn);
        final result = await device.scanner.recordQr(device.qr);
        expect(result.success, isTrue, reason: result.detail);
        expect(await device.rows(), hasLength(1));
      },
    );

    test('Time-Out inside the grace period after a session is saved', () async {
      final device = await _ready(mode: 'gap');
      // 09:30 local: 30 minutes after the 07:00-09:00 session ended.
      device.simulateElapsedUntil(
        device.gapTime.subtract(const Duration(hours: 2, minutes: 30)),
      );
      device.scanner.setScanType(ScanType.timeOut);
      final result = await device.scanner.recordQr(device.qr);
      expect(result.success, isTrue, reason: result.detail);
      expect(await device.rows(), hasLength(1));
    });

    test('Time-In outside the buffer (13:30) is refused', () async {
      final device = await _ready(mode: 'gap');
      device.simulateElapsedUntil(
        device.gapTime.add(const Duration(hours: 1, minutes: 30)),
      );
      device.scanner.setScanType(ScanType.timeIn);
      final result = await device.scanner.recordQr(device.qr);
      expect(result.success, isFalse);
      expect(await device.rows(), isEmpty);
    });
  });

  // Supplementary (not one of the 71 formal cases): Internal events were
  // approved on 2026-12-22. Simulated on the host: the app's own scanner code,
  // SQLite, and HTTP, without a physical phone or camera.
  group('SUP-03', () {
    test('Internal event records a member and refuses a non-member', () async {
      final device = await _ready(mode: 'internal');
      expect(device.data['internal'], isTrue);
      final roster = await device.scanner.rosterStudents();
      final rosterIds = roster.map((student) => student.studentId);
      expect(rosterIds, contains(device.student));
      expect(rosterIds, isNot(contains(device.data['outside_student'])));

      // Member Time-In while offline, then synchronized on reconnection.
      final timeIn = await _offlineCapture(device);
      await device.expectCounts(timeIn.dedupKey, raw: 0, attendance: 0);
      device.network.online = true;
      await device.scanner.checkConnectivity();
      await device.scanner.syncPending();
      await _synced(device, timeIn);

      device.scanner.setScanType(ScanType.timeOut);
      final timeOut = await device.capture();
      await device.scanner.syncPending();
      await device.expectCounts(timeOut.dedupKey, raw: 1, attendance: 1);
      expect(await fixture('record', [device.event, device.student]), {
        'time_in': true,
        'time_out': true,
        'event_records': 1,
        'student_scans': 2,
      });

      // A non-member's QR is held on the device, then refused by the server.
      device.scanner.setScanType(ScanType.timeIn);
      final outside = await device.scanner.recordQr(
        device.data['outside_qr'] as String,
      );
      expect(outside.unresolved, isTrue, reason: 'Not on the device roster');
      await device.scanner.syncPending();
      expect(device.http.receipts.last, (
        code: 200,
        reason: 'out_of_scope',
        outcome: 'rejected',
      ));
      expect(
        await fixture('record', [
          device.event,
          device.data['outside_student'] as String,
        ]),
        {
          'time_in': false,
          'time_out': false,
          'event_records': 1,
          'student_scans': 0,
        },
      );
    });
  });
}

Future<FormalScanner> _ready({
  String mode = 'active',
  bool validUpload = true,
}) async {
  final device = await FormalScanner.open(mode: mode);
  await device.activate();
  if (validUpload && mode == 'active') {
    await device.establishValidUploadAnchor();
  }
  return device;
}

Future<OfflineScan> _offlineCapture(FormalScanner device) async {
  device.network.online = false;
  await device.scanner.checkConnectivity();
  final row = await device.capture();
  expect(row.syncStatus, ScanSyncStatus.pending);
  return row;
}

Future<void> _synced(FormalScanner device, OfflineScan original) async {
  final synced = (await device.rows()).single;
  expect(synced.dedupKey, original.dedupKey);
  expect(synced.syncStatus, ScanSyncStatus.synced);
  expect(synced.syncedAt, isNotNull);
  await device.expectCounts(original.dedupKey, raw: 1, attendance: 1);
}
