import 'dart:async';
import 'dart:io';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:eaes_scanner/config/app_config.dart';
import 'package:eaes_scanner/features/scanner/data/scanner_api_client.dart';
import 'package:eaes_scanner/features/scanner/data/scanner_contracts.dart';
import 'package:eaes_scanner/features/scanner/domain/event_schedule_day.dart';
import 'package:eaes_scanner/features/scanner/domain/event_summary.dart';
import 'package:eaes_scanner/features/scanner/domain/offline_scan.dart';
import 'package:eaes_scanner/features/scanner/domain/roster_student.dart';
import 'package:eaes_scanner/features/scanner/domain/scan_sync_status.dart';
import 'package:eaes_scanner/features/scanner/domain/scan_type.dart';
import 'package:eaes_scanner/features/scanner/domain/scanner_error_mapper.dart';
import 'package:eaes_scanner/features/scanner/domain/scanner_session.dart';
import 'package:eaes_scanner/features/scanner/domain/student_id_validator.dart';
import 'package:eaes_scanner/features/scanner/presentation/scanner_controller.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const session = ScannerSession(token: 'token-1', eventId: 'event-1');

  ScannerController buildController({
    FakeLocalStore? localStore,
    FakeRemoteApi? remoteApi,
    FakeNetworkStatus? networkStatus,
    String Function()? dedupIdFactory,
    DateTime Function()? nowFactory,
    Future<int> Function()? monotonicMilliseconds,
    Duration duplicateCooldown = const Duration(seconds: 5),
    Future<void> Function(Duration)? syncRetryDelay,
  }) {
    final remote = remoteApi ?? FakeRemoteApi();
    remote.anchorNow = nowFactory ?? DateTime.now;
    return ScannerController(
      monotonicMilliseconds:
          monotonicMilliseconds ??
          () async => (nowFactory ?? DateTime.now)().millisecondsSinceEpoch,
      localDatabase: localStore ?? FakeLocalStore(),
      apiClient: remote,
      deviceId: 'test-device',
      networkStatusChecker:
          networkStatus ?? FakeNetworkStatus([ConnectivityResult.wifi]),
      dedupIdFactory: dedupIdFactory,
      nowFactory: nowFactory,
      duplicateCooldown: duplicateCooldown,
      syncRetryDelay: syncRetryDelay,
    );
  }

  group('StudentIdValidator', () {
    test('accepts valid ID number like 23-72634', () {
      final result = StudentIdValidator.validate('23-72634');
      expect(result.isValid, isTrue);
      expect(result.value, '23-72634');
    });

    test('rejects invalid formats', () {
      expect(StudentIdValidator.validate('').isValid, isFalse);
      expect(StudentIdValidator.validate('ABC').isValid, isFalse);
      expect(StudentIdValidator.validate('23-726').isValid, isFalse);
    });
  });

  group('ScannerErrorMapper', () {
    test('maps 401 to friendly expired message', () {
      final mapped = ScannerErrorMapper.map(
        const ScannerApiException('Unauthorized', statusCode: 401),
      );
      expect(mapped.message, contains('expired or unauthorized'));
      expect(mapped.message, isNot(contains('401')));
    });

    test('does not expose raw URLs in friendly message', () {
      final mapped = ScannerErrorMapper.map(
        const ScannerApiException(
          'https://example.ngrok-free.dev/api/v1/scanner/validate',
          statusCode: 500,
        ),
      );
      expect(mapped.message, isNot(contains('ngrok')));
      expect(mapped.message, isNot(contains('/api/')));
      expect(mapped.technicalDetails, contains('ngrok'));
    });
  });

  group('ScannerController', () {
    test(
      'capture uses server time plus continuous elapsed time despite wall clock changes',
      () async {
        var wall = DateTime.utc(2026, 7, 10, 9);
        var ticks = 1000;
        final local = FakeLocalStore();
        final controller = buildController(
          localStore: local,
          nowFactory: () => wall,
          monotonicMilliseconds: () async => ticks,
        );
        await controller.activateSession(session);
        wall = DateTime.utc(2038, 1, 1);
        ticks += 4250;
        final result = await controller.recordQr('QR-1');
        expect(result.success, isTrue);
        final scan = local.scans.single;
        expect(scan.scannedAt, DateTime.utc(2026, 7, 10, 9, 0, 4, 250));
        expect(scan.timeAnchorId, 'anchor-1');
        expect(scan.elapsedMsSinceAnchor, 4250);
        final restored = OfflineScan.fromDb({...scan.toDb(), 'id': 1});
        expect(restored.toSyncJson()['time_anchor_id'], 'anchor-1');
        expect(restored.toSyncJson()['elapsed_ms_since_anchor'], 4250);
        expect(restored.scannedAt, scan.scannedAt);
      },
    );

    test('activates session and hydrates roster', () async {
      final local = FakeLocalStore();
      final remote = FakeRemoteApi(
        roster: const [
          RosterStudent(
            studentId: 'student-1',
            qrCodeValue: 'QR-1',
            name: 'Juan Dela Cruz',
            programCode: 'BSIS',
            studentIdNumber: '23-72634',
          ),
        ],
      );
      final controller = buildController(localStore: local, remoteApi: remote);

      await controller.activateSession(session);
      expect(controller.hasSession, isTrue);
      expect(controller.eventTitle, 'Test Event');
      expect(controller.statusMessage, contains('Time-In scanning enabled'));
      expect(
        controller.globalFeedback.message,
        contains('Time-In scanning enabled'),
      );

      await controller.hydrateRoster();
      expect(controller.rosterCount, 1);
      expect(await local.findStudentByIdNumber('23-72634'), isNotNull);
      expect(controller.statusMessage, contains('Offline scanning is ready'));
    });

    test('builds rich snapshot after validated activation', () async {
      final now = DateTime.utc(2026, 7, 10, 9);
      final remote = FakeRemoteApi(
        scanWindowStart: '2026-07-10T08:00:00Z',
        scanWindowEnd: '2026-07-10T12:00:00Z',
        timeInWindowStart: '2026-07-10T07:00:00Z',
        timeInWindowEnd: '2026-07-10T12:00:00Z',
        timeOutWindowStart: '2026-07-10T08:00:00Z',
        timeOutWindowEnd: '2026-07-10T13:00:00Z',
        eventDays: [
          EventScheduleDay(
            id: 'day-1',
            dayNumber: 1,
            date: DateTime.utc(2026, 7, 10),
            startTime: '08:00',
            endTime: '12:00',
          ),
        ],
      );
      final controller = buildController(
        remoteApi: remote,
        nowFactory: () => now,
      );

      await controller.activateSession(
        const ScannerSession(
          token: 'token-1',
          eventId: 'event-1',
          assignmentId: 'assignment-1',
        ),
      );

      final snapshot = controller.currentSessionSnapshot();
      expect(snapshot, isNotNull);
      expect(snapshot!.eventTitle, 'Test Event');
      expect(snapshot.eventLifecyclePhase, 'active');
      expect(controller.eventTimeRangeLabel, '8:00 AM - 12:00 PM');
      expect(snapshot.eventDays.single.compactLabel, contains('Jul 10, 2026'));
      expect(snapshot.scanWindowStart, DateTime.utc(2026, 7, 10, 8));
      expect(snapshot.scanWindowEnd, DateTime.utc(2026, 7, 10, 12));
      expect(snapshot.timeInWindowStart, DateTime.utc(2026, 7, 10, 7));
      expect(snapshot.timeOutWindowEnd, DateTime.utc(2026, 7, 10, 13));
      expect(snapshot.savedAt, now);
    });

    test(
      'restores a cached session but requires online reactivation before capture',
      () async {
        final now = DateTime.utc(2026, 7, 10, 9);
        final local = FakeLocalStore();
        await local.upsertRoster(const [
          RosterStudent(
            studentId: 'student-1',
            qrCodeValue: 'QR-1',
            name: 'Juan Dela Cruz',
            programCode: 'BSIS',
            studentIdNumber: '23-72634',
          ),
        ]);
        final controller = buildController(
          localStore: local,
          networkStatus: FakeNetworkStatus([ConnectivityResult.none]),
          nowFactory: () => now,
        );

        await controller.restoreCachedSession(
          ScannerSessionSnapshot(
            token: 'token-1',
            eventId: 'event-1',
            assignmentId: 'assignment-1',
            eventParticipationScopeId: 'scope-1',
            participationScopeName: 'PSITS',
            eventTitle: 'Development Seminar',
            eventStatus: 'approved',
            eventLifecyclePhase: 'active',
            scannerSessionStatus: 'active',
            scanWindowStart: DateTime.utc(2026, 7, 10, 8),
            scanWindowEnd: DateTime.utc(2026, 7, 10, 12),
            syncGraceEndsAt: DateTime.utc(2026, 7, 13, 12),
            savedAt: DateTime.utc(2026, 7, 10, 8, 30),
          ),
        );

        expect(controller.hasSession, isTrue);
        expect(controller.canCaptureScans, isFalse);
        expect(controller.rosterCount, 1);
        final result = await controller.recordQr('QR-1');
        expect(result.success, isFalse);
        expect(local.scans, isEmpty);
      },
    );

    test(
      'restored session can reactivate and a network failure preserves its queue access',
      () async {
        final remote = FakeRemoteApi(
          validateError: const ScannerApiException('offline', statusCode: 503),
        );
        final local = FakeLocalStore();
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
        );
        await controller.restoreCachedSession(
          ScannerSessionSnapshot(
            token: 'token-1',
            eventId: 'event-1',
            eventLifecyclePhase: 'active',
            savedAt: DateTime.utc(2026, 7, 10),
          ),
        );
        await controller.reactivateSession();
        expect(controller.hasSession, isTrue);
        expect(controller.needsOnlineReactivation, isTrue);
        remote.validateError = null;
        await controller.reactivateSession();
        expect(controller.needsOnlineReactivation, isFalse);
        expect((await controller.recordQr('new-scan')).success, isTrue);
      },
    );

    test(
      'legacy cached session restores but does not allow offline capture',
      () async {
        final controller = buildController();

        await controller.restoreCachedSession(
          ScannerSessionSnapshot.fromJson(const {
            'token': 'legacy-token',
            'event_id': 'event-1',
          }),
        );

        expect(controller.hasSession, isTrue);
        expect(controller.canCaptureScans, isFalse);

        final result = await controller.recordQr('QR-1');
        expect(result.success, isFalse);
        expect(result.detail, contains('reactivate'));
      },
    );

    test(
      'saved time-in window blocks offline captures after event end',
      () async {
        final controller = buildController(
          nowFactory: () => DateTime.utc(2026, 7, 10, 13),
        );

        await controller.restoreCachedSession(
          ScannerSessionSnapshot(
            token: 'token-1',
            eventId: 'event-1',
            eventLifecyclePhase: 'active',
            scanWindowStart: DateTime.utc(2026, 7, 10, 8),
            scanWindowEnd: DateTime.utc(2026, 7, 10, 12),
            savedAt: DateTime.utc(2026, 7, 10, 9),
          ),
        );

        expect(controller.canCaptureScans, isFalse);
        final result = await controller.recordQr('QR-1');
        expect(result.success, isFalse);
        expect(result.detail, contains('reactivate'));
      },
    );

    test(
      'saved checkout window still requires reactivation after restart',
      () async {
        final local = FakeLocalStore();
        final controller = buildController(
          localStore: local,
          nowFactory: () => DateTime.utc(2026, 7, 10, 12, 30),
        );

        await controller.restoreCachedSession(
          ScannerSessionSnapshot(
            token: 'token-1',
            eventId: 'event-1',
            eventLifecyclePhase: 'evaluation_open',
            eventDays: [
              EventScheduleDay(
                id: 'day-1',
                dayNumber: 1,
                date: DateTime.utc(2026, 7, 10),
                startTime: '08:00',
                endTime: '12:00',
              ),
            ],
            scanWindowStart: DateTime.utc(2026, 7, 10, 7),
            scanWindowEnd: DateTime.utc(2026, 7, 10, 13),
            timeInWindowStart: DateTime.utc(2026, 7, 10, 7),
            timeInWindowEnd: DateTime.utc(2026, 7, 10, 12),
            timeOutWindowStart: DateTime.utc(2026, 7, 10, 8),
            timeOutWindowEnd: DateTime.utc(2026, 7, 10, 13),
            savedAt: DateTime.utc(2026, 7, 10, 9),
          ),
        );

        controller.setScanType(ScanType.timeOut);

        expect(controller.canCaptureScans, isFalse);
        final result = await controller.recordQr('99-99999', manual: true);
        expect(result.success, isFalse);
        expect(local.scans, isEmpty);
      },
    );

    test(
      'hydration replaces stale roster instead of accumulating old scopes',
      () async {
        final local = FakeLocalStore();
        await local.upsertRoster(const [
          RosterStudent(
            studentId: 'stale-1',
            qrCodeValue: 'QR-STALE-1',
            name: 'Old Roster Student',
            programCode: 'BSIS',
            studentIdNumber: '23-70000',
          ),
          RosterStudent(
            studentId: 'stale-2',
            qrCodeValue: 'QR-STALE-2',
            name: 'Old Roster Student Two',
            programCode: 'BSIS',
            studentIdNumber: '23-70001',
          ),
        ]);
        final remote = FakeRemoteApi(
          roster: const [
            RosterStudent(
              studentId: 'psits-1',
              qrCodeValue: 'QR-PSITS-1',
              name: 'PSITS Student',
              programCode: 'BSIS',
              studentIdNumber: '23-72634',
            ),
          ],
        );
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
        );

        await controller.activateSession(session);
        await controller.hydrateRoster();

        expect(controller.rosterCount, 1);
        expect(await local.findStudentByQr('QR-STALE-1'), isNull);
        expect(await local.findStudentByQr('QR-PSITS-1'), isNotNull);
      },
    );

    test('lists hydrated roster rows with local search only', () async {
      final local = FakeLocalStore();
      await local.upsertRoster(const [
        RosterStudent(
          studentId: 'student-1',
          qrCodeValue: 'QR-ALPHA',
          name: 'Alpha Student',
          programCode: 'BSIS',
          studentIdNumber: '23-72634',
        ),
        RosterStudent(
          studentId: 'student-2',
          qrCodeValue: 'QR-BETA',
          name: 'Beta Student',
          programCode: 'BSCS',
          studentIdNumber: '23-80000',
        ),
      ]);
      final controller = buildController(localStore: local);

      expect(
        await controller.rosterStudents(query: 'alpha'),
        contains(
          predicate<RosterStudent>(
            (student) => student.name == 'Alpha Student',
          ),
        ),
      );
      expect(
        await controller.rosterStudents(query: 'BSCS'),
        contains(
          predicate<RosterStudent>((student) => student.name == 'Beta Student'),
        ),
      );
      expect(
        await controller.rosterStudents(query: '23-72634'),
        contains(
          predicate<RosterStudent>(
            (student) => student.name == 'Alpha Student',
          ),
        ),
      );
      expect(await controller.rosterStudents(query: 'QR-BETA'), isEmpty);
    });

    test('does not keep session when backend validation fails', () async {
      final remote = FakeRemoteApi(
        validateError: ScannerApiException('Unauthorized', statusCode: 401),
      );
      final controller = buildController(remoteApi: remote);

      await controller.activateSession(session);

      expect(controller.hasSession, isFalse);
      expect(controller.errorMessage, contains('expired or unauthorized'));
      expect(controller.errorMessage, isNot(contains('401')));
      expect(controller.lastSessionActivationFailureIsRecoverable, isFalse);
    });

    test('marks network activation failure as recoverable', () async {
      final remote = FakeRemoteApi(
        validateError: const SocketException('Network is unreachable'),
      );
      final controller = buildController(remoteApi: remote);

      await controller.activateSession(session);

      expect(controller.hasSession, isFalse);
      expect(controller.lastSessionActivationFailureIsRecoverable, isTrue);
    });

    test('records known QR and unresolved manual ID offline', () async {
      final local = FakeLocalStore();
      await local.upsertRoster(const [
        RosterStudent(
          studentId: 'student-1',
          qrCodeValue: 'QR-1',
          name: 'Juan Dela Cruz',
          programCode: 'BSIS',
          studentIdNumber: '23-72634',
        ),
      ]);
      final controller = buildController(localStore: local);
      await controller.activateSession(session);

      final known = await controller.recordQr('QR-1');
      expect(known.success, isTrue);
      expect(known.unresolved, isFalse);
      expect(known.title, 'Juan Dela Cruz');
      expect(controller.pendingCount, 1);
      expect(local.scans.single.studentId, 'student-1');

      controller.setScanType(ScanType.timeOut);
      final unresolved = await controller.recordQr('99-99999', manual: true);
      expect(unresolved.success, isTrue);
      expect(unresolved.unresolved, isTrue);
      expect(controller.pendingCount, 2);
      expect(local.scans.last.manualEntry, isTrue);
      expect(local.scans.last.qrCodeValue, '99-99999');
      expect(local.scans.last.resolutionStatus, 'pending_server_lookup');
    });

    test('scheduled event disables scanner with start message', () async {
      final controller = buildController(
        remoteApi: FakeRemoteApi(eventPhase: 'scheduled'),
      );
      await controller.activateSession(session);

      final result = await controller.recordQr('QR-1');

      expect(result.success, isFalse);
      expect(result.detail, contains('Event has not started yet'));
      expect(controller.canCaptureScans, isFalse);
    });

    test(
      'scheduled event permits time-in during early check-in window',
      () async {
        final local = FakeLocalStore();
        final controller = buildController(
          localStore: local,
          remoteApi: FakeRemoteApi(
            eventPhase: 'scheduled',
            scanWindowStart: '2026-07-17T07:30:00+08:00',
            scanWindowEnd: '2026-07-17T13:00:00+08:00',
            timeInWindowStart: '2026-07-17T07:30:00+08:00',
            timeInWindowEnd: '2026-07-17T12:00:00+08:00',
            timeOutWindowStart: '2026-07-17T08:30:00+08:00',
            timeOutWindowEnd: '2026-07-17T13:00:00+08:00',
            eventDays: [
              EventScheduleDay(
                id: 'day-1',
                dayNumber: 1,
                date: DateTime(2026, 7, 17),
                startTime: '08:30',
                endTime: '12:00',
              ),
            ],
          ),
          nowFactory: () => DateTime(2026, 7, 17, 8),
        );
        await controller.activateSession(session);

        final result = await controller.recordQr('99-99999', manual: true);

        expect(controller.canCaptureScans, isTrue);
        expect(result.success, isTrue);
        expect(local.scans.single.scanType, ScanType.timeIn);
      },
    );

    test('scheduled event blocks time-out before event start', () async {
      final controller = buildController(
        remoteApi: FakeRemoteApi(
          eventPhase: 'scheduled',
          scanWindowStart: '2026-07-17T07:30:00+08:00',
          scanWindowEnd: '2026-07-17T13:00:00+08:00',
          timeInWindowStart: '2026-07-17T07:30:00+08:00',
          timeInWindowEnd: '2026-07-17T12:00:00+08:00',
          timeOutWindowStart: '2026-07-17T08:30:00+08:00',
          timeOutWindowEnd: '2026-07-17T13:00:00+08:00',
          eventDays: [
            EventScheduleDay(
              id: 'day-1',
              dayNumber: 1,
              date: DateTime(2026, 7, 17),
              startTime: '08:30',
              endTime: '12:00',
            ),
          ],
        ),
        nowFactory: () => DateTime(2026, 7, 17, 8),
      );
      await controller.activateSession(session);
      controller.setScanType(ScanType.timeOut);

      final result = await controller.recordQr('99-99999', manual: true);

      expect(controller.canCaptureScans, isFalse);
      expect(result.success, isFalse);
      expect(result.detail, contains('Time-Out will be available'));
    });

    test(
      'scheduled same-day event unlocks at saved event-day start time',
      () async {
        final local = FakeLocalStore();
        final controller = buildController(
          localStore: local,
          remoteApi: FakeRemoteApi(
            eventPhase: 'scheduled',
            scanWindowStart: '2026-07-17T08:30:00+08:00',
            scanWindowEnd: '2026-07-17T12:00:00+08:00',
            eventDays: [
              EventScheduleDay(
                id: 'day-1',
                dayNumber: 1,
                date: DateTime(2026, 7, 17),
                startTime: '08:30',
                endTime: '12:00',
              ),
            ],
          ),
          nowFactory: () => DateTime(2026, 7, 17, 8, 36),
        );
        await controller.activateSession(session);

        final result = await controller.recordQr('99-99999', manual: true);

        expect(controller.canCaptureScans, isTrue);
        expect(result.success, isTrue);
        expect(local.scans.single.qrCodeValue, '99-99999');
      },
    );

    test('scheduled multi-day gap remains locally locked', () async {
      final local = FakeLocalStore();
      final controller = buildController(
        localStore: local,
        remoteApi: FakeRemoteApi(
          eventPhase: 'scheduled',
          scanWindowStart: '2026-07-17T08:00:00+08:00',
          scanWindowEnd: '2026-07-18T17:00:00+08:00',
          eventDays: [
            EventScheduleDay(
              id: 'day-1',
              dayNumber: 1,
              date: DateTime(2026, 7, 17),
              startTime: '08:00',
              endTime: '12:00',
            ),
            EventScheduleDay(
              id: 'day-2',
              dayNumber: 2,
              date: DateTime(2026, 7, 18),
              startTime: '08:00',
              endTime: '17:00',
            ),
          ],
        ),
        nowFactory: () => DateTime(2026, 7, 17, 18),
      );
      await controller.activateSession(session);

      final result = await controller.recordQr('99-99999', manual: true);

      expect(controller.canCaptureScans, isFalse);
      expect(result.success, isFalse);
      expect(local.scans, isEmpty);
    });

    test(
      'scheduled event start message includes date only when not today',
      () async {
        final controller = buildController(
          remoteApi: FakeRemoteApi(
            eventPhase: 'scheduled',
            scanWindowStart: '2026-07-12T09:00:00+08:00',
          ),
          nowFactory: () => DateTime.parse('2026-07-11T10:00:00+08:00'),
        );
        await controller.activateSession(session);

        final futureResult = await controller.recordQr('QR-1');

        expect(futureResult.success, isFalse);
        expect(futureResult.detail, contains('July 12, 9:00 AM'));
        expect(futureResult.detail, isNot(contains('5:00 PM')));

        final sameDayController = buildController(
          remoteApi: FakeRemoteApi(
            eventPhase: 'scheduled',
            scanWindowStart: '2026-07-12T09:00:00+08:00',
          ),
          nowFactory: () => DateTime.parse('2026-07-12T07:00:00+08:00'),
        );
        await sameDayController.activateSession(session);

        final sameDayResult = await sameDayController.recordQr('QR-1');

        expect(sameDayResult.success, isFalse);
        expect(sameDayResult.detail, contains('available at 9:00 AM'));
        expect(sameDayResult.detail, isNot(contains('July 12')));
      },
    );

    test('ended event disables new scans but leaves sync available', () async {
      final local = FakeLocalStore();
      final remote = FakeRemoteApi(
        eventPhase: 'evaluation_open',
        syncResponse: {'unresolved_count': 0, 'ingested_count': 1},
      );
      final controller = buildController(localStore: local, remoteApi: remote);
      await controller.activateSession(session);

      final result = await controller.recordQr('99-99999', manual: true);
      expect(result.success, isFalse);
      expect(result.detail, contains('Event has ended'));

      local.scans.add(
        OfflineScan(
          eventId: session.eventId,
          qrCodeValue: 'QR-PENDING',
          scanType: ScanType.timeIn,
          scannedAt: DateTime.utc(2026, 1, 1, 9),
          deviceId: 'test-device',
          manualEntry: false,
          dedupKey: 'pending-before-ended',
          resolutionStatus: 'pending_server_lookup',
        ),
      );
      local.setPending('pending-before-ended');

      await controller.syncPending();
      expect(remote.syncedBatches, hasLength(1));
    });

    test('refuses QR values the server cannot store', () async {
      final local = FakeLocalStore();
      final controller = buildController(localStore: local);
      await controller.activateSession(session);

      for (final value in [
        'https://example.test/${'a' * 300}',
        'QR\u0000BINARY',
      ]) {
        final result = await controller.recordQr(value);
        expect(result.success, isFalse);
        expect(result.detail, scanRejectionMessage('invalid_qr_value'));
      }
      expect(local.scans, isEmpty);

      final longest = await controller.recordQr('\u{1F600}' * 255);
      expect(longest.success, isTrue);
      expect(local.scans, hasLength(1));
    });

    test('rejects invalid manual student ID format', () async {
      final controller = buildController();
      await controller.activateSession(session);

      final result = await controller.recordQr('bad-id', manual: true);
      expect(result.success, isFalse);
      expect(result.detail, StudentIdValidator.invalidFormatMessage);
    });

    test('ignores scan while isSavingScan is true', () async {
      final local = FakeLocalStore(blockInsert: true);
      await local.upsertRoster(const [
        RosterStudent(
          studentId: 'student-1',
          qrCodeValue: 'QR-1',
          name: 'Juan Dela Cruz',
          programCode: 'BSIS',
        ),
      ]);
      final controller = buildController(localStore: local);
      await controller.activateSession(session);

      final first = controller.recordQr('QR-1');
      await Future<void>.delayed(const Duration(milliseconds: 20));
      expect(controller.isSavingScan, isTrue);

      final second = await controller.recordQr('QR-1');
      local.releaseInsert();
      await first;

      expect(second.success, isFalse);
      expect(local.scans, hasLength(1));
    });

    test(
      'ignores an unresolved QR after ten seconds within the production cooldown',
      () async {
        final local = FakeLocalStore();
        var now = DateTime.utc(2026, 1, 1, 12);
        final controller = buildController(
          localStore: local,
          nowFactory: () => now,
          duplicateCooldown: const Duration(
            seconds: AppConfig.duplicateCooldownSeconds,
          ),
        );
        await controller.activateSession(session);

        await controller.recordQr('QR-1');
        expect(controller.pendingCount, 1);

        now = now.add(const Duration(seconds: 10));
        final duplicate = await controller.recordQr('QR-1');
        expect(duplicate.isDuplicate, isTrue);
        expect(duplicate.title, 'Already scanned just now.');
        expect(controller.pendingCount, 1);
        expect(local.scans, hasLength(1));
      },
    );

    test(
      'replaces local capture feedback when the server rejects the scan',
      () async {
        final local = FakeLocalStore();
        final controller = buildController(
          localStore: local,
          dedupIdFactory: () => 'rejected',
          remoteApi: FakeRemoteApi(
            syncResponse: {
              'confirmed_keys': [],
              'scan_results': [
                {
                  'dedup_key': 'event-1-time_in-rejected',
                  'status': 'rejected',
                  'reason': 'legacy_capture_after_cutover',
                },
              ],
            },
          ),
        );
        await controller.activateSession(session);
        expect((await controller.recordQr('unknown')).success, isTrue);

        await controller.syncPending();

        expect(controller.syncedCount, 0);
        expect(controller.failedCount, 1);
        expect(controller.lastScanResult?.success, isFalse);
        expect(controller.lastScanResult?.title, 'Scan rejected');
        expect(
          controller.lastScanResult?.detail,
          'New captures require trusted time evidence.',
        );
      },
    );

    test('allows same QR after cooldown expires', () async {
      final local = FakeLocalStore();
      await local.upsertRoster(const [
        RosterStudent(
          studentId: 'student-1',
          qrCodeValue: 'QR-1',
          name: 'Juan Dela Cruz',
          programCode: 'BSIS',
        ),
      ]);
      var now = DateTime.utc(2026, 1, 1, 12);
      final controller = buildController(
        localStore: local,
        nowFactory: () => now,
      );
      await controller.activateSession(session);

      await controller.recordQr('QR-1');
      now = now.add(const Duration(seconds: 6));
      await controller.recordQr('QR-1');

      expect(controller.pendingCount, 2);
      expect(local.scans, hasLength(2));
    });

    test('treats Time-In and Time-Out duplicates separately', () async {
      final local = FakeLocalStore();
      await local.upsertRoster(const [
        RosterStudent(
          studentId: 'student-1',
          qrCodeValue: 'QR-1',
          name: 'Juan Dela Cruz',
          programCode: 'BSIS',
        ),
      ]);
      final controller = buildController(localStore: local);
      await controller.activateSession(session);

      await controller.recordQr('QR-1');
      controller.setScanType(ScanType.timeOut);
      await controller.recordQr('QR-1');

      expect(controller.pendingCount, 2);
      expect(local.scans, hasLength(2));
    });

    test('blocks sync while offline', () async {
      final remote = FakeRemoteApi();
      final controller = buildController(
        remoteApi: remote,
        networkStatus: FakeNetworkStatus([ConnectivityResult.none]),
      );
      await controller.activateSession(session);

      await controller.syncPending();

      expect(controller.errorMessage, contains('Device is offline'));
      expect(remote.syncedBatches, isEmpty);
    });

    test('uploads saved scans when connectivity returns', () async {
      final local = FakeLocalStore();
      final remote = FakeRemoteApi();
      final network = FakeNetworkStatus([ConnectivityResult.none]);
      final controller = buildController(
        localStore: local,
        remoteApi: remote,
        networkStatus: network,
      );
      await controller.activateSession(session);
      await controller.recordQr('offline');
      await controller.checkConnectivity();
      network.results = [ConnectivityResult.wifi];
      await controller.checkConnectivity();
      expect(remote.syncedBatches, hasLength(1));
      expect(controller.syncedCount, 1);
    });

    test('reconnect uploads beyond a batch of rejected scans', () async {
      final local = FakeLocalStore();
      for (var i = 0; i < 201; i++) {
        final key = 'queued-$i';
        local.scans.add(
          OfflineScan(
            eventId: session.eventId,
            qrCodeValue: 'QR-$i',
            scanType: ScanType.timeIn,
            scannedAt: DateTime.utc(2026, 1, 1),
            deviceId: 'test-device',
            manualEntry: false,
            dedupKey: key,
            resolutionStatus: 'pending_server_lookup',
          ),
        );
        local.setPending(key);
      }
      final remote = FakeRemoteApi();
      remote.syncResponder = (scans) => scans.length == 200
          ? {
              'confirmed_keys': <String>[],
              'scan_results': scans
                  .map(
                    (scan) => {
                      'dedup_key': scan.dedupKey,
                      'status': 'rejected',
                      'reason': 'out_of_scope',
                    },
                  )
                  .toList(),
            }
          : {
              'confirmed_keys': [scans.single.dedupKey],
              'scan_results': [
                {'dedup_key': scans.single.dedupKey, 'status': 'accepted'},
              ],
            };
      final network = FakeNetworkStatus([ConnectivityResult.none]);
      final controller = buildController(
        localStore: local,
        remoteApi: remote,
        networkStatus: network,
      );
      await controller.activateSession(session);
      await controller.checkConnectivity();
      network.results = [ConnectivityResult.wifi];
      await controller.checkConnectivity();
      expect(remote.syncedBatches.map((batch) => batch.length), [200, 1]);
      expect(controller.failedCount, 200);
      expect(controller.syncedCount, 1);
    });

    test('activating an already online session uploads its backlog', () async {
      final local = FakeLocalStore();
      local.scans.add(
        OfflineScan(
          eventId: session.eventId,
          qrCodeValue: 'QR',
          scanType: ScanType.timeIn,
          scannedAt: DateTime.utc(2026, 1, 1),
          deviceId: 'test-device',
          manualEntry: false,
          dedupKey: 'queued',
          resolutionStatus: 'pending_server_lookup',
        ),
      );
      local.setPending('queued');
      final remote = FakeRemoteApi(syncResponse: {'unresolved_count': 0});
      final controller = buildController(localStore: local, remoteApi: remote);
      await controller.checkConnectivity();
      await controller.activateSession(session);
      expect(controller.syncedCount, 1);
    });

    test(
      'reconnect during a failing upload schedules another attempt',
      () async {
        final local = FakeLocalStore();
        final remote = FakeRemoteApi(
          syncErrors: [
            const SocketException('offline'),
            const SocketException('offline'),
            const SocketException('offline'),
          ],
        );
        final network = FakeNetworkStatus([ConnectivityResult.wifi]);
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
          networkStatus: network,
          syncRetryDelay: (_) async {},
        );
        await controller.activateSession(session);
        await controller.checkConnectivity();
        await controller.recordQr('first');
        remote.syncGate = Completer<void>();
        remote.syncStarted = Completer<void>();
        final upload = controller.syncPending();
        await remote.syncStarted!.future.timeout(const Duration(seconds: 5));
        network.results = [ConnectivityResult.none];
        await controller.checkConnectivity();
        network.results = [ConnectivityResult.wifi];
        await controller.checkConnectivity();
        remote.syncGate!.complete();
        await upload;
        expect(controller.syncedCount, 1);
        expect(remote.syncedBatches, hasLength(4));
      },
    );

    test('does not confirm a scan when local storage fails', () async {
      final local = FakeLocalStore()
        ..insertError = StateError('storage unavailable');
      final controller = buildController(localStore: local);
      await controller.activateSession(session);
      final result = await controller.recordQr('offline');
      expect(result.success, isFalse);
      expect(local.scans, isEmpty);
      expect(controller.pendingCount, 0);
    });

    test(
      'retains the session while an upload is awaiting its receipt',
      () async {
        final local = FakeLocalStore();
        final remote = FakeRemoteApi();
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
        );
        await controller.activateSession(session);
        await controller.recordQr('first');
        await controller.syncPending();
        await controller.recordQr('second');
        remote.syncGate = Completer<void>();
        remote.syncStarted = Completer<void>();
        final upload = controller.syncPending();
        await remote.syncStarted!.future.timeout(const Duration(seconds: 5));
        remote.eventStatus = 'completed';
        await controller.checkEventRetention();
        expect(controller.hasSession, isTrue);
        remote.syncGate!.complete();
        await upload;
      },
    );

    test(
      'sync marks only server-confirmed keys, even when the rejected scan comes first',
      () async {
        var nextId = 0;
        final local = FakeLocalStore();
        final remote = FakeRemoteApi(
          syncResponse: {
            'confirmed_keys': ['event-1-time_in-2'],
            'scan_results': [
              {
                'dedup_key': 'event-1-time_in-1',
                'status': 'rejected',
                'reason': 'invalid_time_anchor',
              },
              {'dedup_key': 'event-1-time_in-2', 'status': 'accepted'},
            ],
            'rejected_scans': [
              {
                'dedup_key': 'event-1-time_in-1',
                'reason': 'invalid_time_anchor',
              },
            ],
          },
        );
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
          dedupIdFactory: () => '${++nextId}',
        );
        await controller.activateSession(session);
        await controller.recordQr('first');
        await controller.recordQr('second');
        await controller.syncPending();
        expect(local._syncStatuses['event-1-time_in-1'], ScanSyncStatus.failed);
        expect(
          local._failureReasons['event-1-time_in-1'],
          'invalid_time_anchor',
        );
        expect(local._syncStatuses['event-1-time_in-2'], ScanSyncStatus.synced);
      },
    );

    test('syncs pending scans and records unresolved count', () async {
      final local = FakeLocalStore();
      final remote = FakeRemoteApi(
        syncResponse: {'unresolved_count': 1, 'ingested_count': 1},
      );
      final controller = buildController(localStore: local, remoteApi: remote);
      await controller.activateSession(session);
      await controller.recordQr('99-99999', manual: true);

      expect(controller.pendingCount, 1);
      await controller.syncPending();

      expect(remote.syncedBatches, hasLength(1));
      expect(controller.pendingCount, 0);
      expect(controller.syncedCount, 1);
      expect(controller.unresolvedLastSync, 1);
      expect(controller.statusMessage, contains('Uploaded 1 scans'));
    });

    test('does not confirm a key with a rejected or missing outcome', () async {
      final local = FakeLocalStore();
      final remote = FakeRemoteApi(
        syncResponse: {
          'confirmed_keys': ['event-1-time_in-1'],
          'scan_results': [
            {
              'dedup_key': 'event-1-time_in-1',
              'status': 'rejected',
              'reason': 'invalid_time_anchor',
            },
          ],
        },
      );
      final controller = buildController(
        localStore: local,
        remoteApi: remote,
        dedupIdFactory: () => '1',
      );
      await controller.activateSession(session);
      await controller.recordQr('first');
      await controller.syncPending();
      expect(controller.syncedCount, 0);
      expect(local._failureReasons['event-1-time_in-1'], 'invalid_time_anchor');
    });

    test(
      'does not decrease pending count until backend confirms sync',
      () async {
        final local = FakeLocalStore();
        final remote = FakeRemoteApi(
          syncResponse: {'unresolved_count': 0, 'ingested_count': 0},
        );
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
        );
        await controller.activateSession(session);
        await controller.recordQr('99-99999', manual: true);

        await controller.syncPending();

        expect(controller.pendingCount, 0);
        expect(controller.failedCount, 1);
        expect(controller.syncedCount, 0);
      },
    );

    test(
      'retries a retryable sync response before marking scans failed',
      () async {
        final local = FakeLocalStore();
        final remote = FakeRemoteApi(
          syncErrors: [
            const ScannerApiException(
              'Service coordination is temporarily unavailable.',
              statusCode: 503,
              retryAfter: Duration(seconds: 7),
            ),
          ],
        );
        final retryDelays = <Duration>[];
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
          syncRetryDelay: (delay) async => retryDelays.add(delay),
        );
        await controller.activateSession(session);
        await controller.recordQr('99-99999', manual: true);

        await controller.syncPending();

        expect(retryDelays, [const Duration(seconds: 7)]);
        expect(remote.syncedBatches, hasLength(2));
        expect(controller.pendingCount, 0);
        expect(controller.failedCount, 0);
        expect(controller.syncedCount, 1);
      },
    );

    test(
      'auto-wipes roster only after completed event and all scans synced',
      () async {
        final local = FakeLocalStore();
        final remote = FakeRemoteApi(
          eventStatus: 'completed',
          syncResponse: {'unresolved_count': 0, 'ingested_count': 1},
        );
        await local.upsertRoster(const [
          RosterStudent(
            studentId: 'student-1',
            qrCodeValue: 'QR-1',
            name: 'Juan Dela Cruz',
            programCode: 'BSIS',
            studentIdNumber: '23-72634',
          ),
        ]);
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
        );
        await controller.activateSession(session);
        expect(controller.rosterCount, 1);

        local.scans.add(
          OfflineScan(
            eventId: session.eventId,
            qrCodeValue: 'QR-COMPLETED',
            scanType: ScanType.timeIn,
            scannedAt: DateTime.utc(2026, 1, 1, 9),
            deviceId: 'test-device',
            manualEntry: false,
            dedupKey: 'completed-pending',
            resolutionStatus: 'pending_server_lookup',
          ),
        );
        local.setPending('completed-pending');
        await controller.syncPending();
        await controller.checkEventRetention();

        expect(controller.hasSession, isFalse);
        expect(await local.rosterCount(), 0);
        expect(local.scans, hasLength(1));
        expect(
          controller.globalFeedback.message,
          contains('Local roster data has been removed'),
        );
      },
    );

    test('does not wipe when completed but scans remain pending', () async {
      final local = FakeLocalStore();
      final remote = FakeRemoteApi(eventStatus: 'completed');
      await local.upsertRoster(const [
        RosterStudent(
          studentId: 'student-1',
          qrCodeValue: 'QR-1',
          name: 'Juan Dela Cruz',
          programCode: 'BSIS',
        ),
      ]);
      final controller = buildController(localStore: local, remoteApi: remote);
      await controller.activateSession(session);
      local.scans.add(
        OfflineScan(
          eventId: session.eventId,
          qrCodeValue: 'QR-COMPLETED-PENDING',
          scanType: ScanType.timeIn,
          scannedAt: DateTime.utc(2026, 1, 1, 9),
          deviceId: 'test-device',
          manualEntry: false,
          dedupKey: 'completed-still-pending',
          resolutionStatus: 'pending_server_lookup',
        ),
      );
      local.setPending('completed-still-pending');
      await controller.checkEventRetention();

      expect(controller.hasSession, isTrue);
      expect(await local.rosterCount(), 1);
      expect(controller.globalFeedback.message, contains('unsynced scans'));
    });

    test(
      'retryFailedScans resets failed records to pending and syncs',
      () async {
        final local = FakeLocalStore();
        final remote = FakeRemoteApi(
          syncResponse: {'unresolved_count': 0, 'ingested_count': 1},
        );
        final controller = buildController(
          localStore: local,
          remoteApi: remote,
        );
        await controller.activateSession(session);
        await controller.recordQr('99-99999', manual: true);

        await local.markFailed([
          local.scans.single.dedupKey,
        ], failureReason: 'network_error');
        await controller.retryFailedScans();

        expect(controller.pendingCount, 0);
        expect(controller.syncedCount, 1);
        expect(remote.syncedBatches, hasLength(1));
      },
    );
  });
}

class FakeRemoteApi implements ScannerRemoteApi {
  FakeRemoteApi({
    this.roster = const [],
    this.syncResponse = const {'unresolved_count': 0, 'ingested_count': 1},
    this.eventStatus = 'approved',
    this.eventPhase,
    this.scanWindowStart,
    this.scanWindowEnd,
    this.timeInWindowStart,
    this.timeInWindowEnd,
    this.timeOutWindowStart,
    this.timeOutWindowEnd,
    this.eventDays = const [],
    this.validateError,
    List<Object> syncErrors = const [],
  }) : syncErrors = List.of(syncErrors);

  DateTime Function() anchorNow = DateTime.now;
  final List<RosterStudent> roster;
  final Map<String, dynamic> syncResponse;
  String eventStatus;
  final String? eventPhase;
  final String? scanWindowStart;
  final String? scanWindowEnd;
  final String? timeInWindowStart;
  final String? timeInWindowEnd;
  final String? timeOutWindowStart;
  final String? timeOutWindowEnd;
  final List<EventScheduleDay> eventDays;
  Object? validateError;
  final List<Object> syncErrors;
  final List<List<OfflineScan>> syncedBatches = [];
  Completer<void>? syncGate;
  Completer<void>? syncStarted;
  Map<String, dynamic> Function(List<OfflineScan>)? syncResponder;

  @override
  Future<Map<String, dynamic>> validateSession(ScannerSession session) async {
    if (validateError != null) {
      throw validateError!;
    }
    return {
      'success': true,
      'server_time_utc': anchorNow().toUtc().toIso8601String(),
      'time_anchor_id': 'anchor-1',
      'event': {
        'id': session.eventId,
        'title': 'Test Event',
        'status': eventStatus,
        'lifecycle_phase':
            eventPhase ?? (eventStatus == 'completed' ? 'completed' : 'active'),
        'event_days': eventDays.map((day) => day.toJson()).toList(),
      },
      'scanner_session': {
        'id': 'scanner-session-1',
        'status': 'active',
        'scan_window_start': scanWindowStart,
        'scan_window_end': scanWindowEnd,
        'time_in_window_start': timeInWindowStart,
        'time_in_window_end': timeInWindowEnd,
        'time_out_window_start': timeOutWindowStart,
        'time_out_window_end': timeOutWindowEnd,
        'sync_grace_ends_at': '2026-01-04T12:00:00Z',
      },
    };
  }

  @override
  Future<List<RosterStudent>> hydrateRoster(ScannerSession session) async {
    return roster;
  }

  @override
  Future<Map<String, dynamic>> syncScans({
    required ScannerSession session,
    required List<OfflineScan> scans,
  }) async {
    syncedBatches.add(scans);
    if (syncStarted != null && !syncStarted!.isCompleted) {
      syncStarted!.complete();
    }
    if (syncGate != null) await syncGate!.future;
    if (syncErrors.isNotEmpty) {
      throw syncErrors.removeAt(0);
    }
    final response = syncResponder?.call(scans) ?? syncResponse;
    final confirmed =
        response['confirmed_keys'] ??
        scans
            .take((response['ingested_count'] as int?) ?? scans.length)
            .map((scan) => scan.dedupKey)
            .toList();
    return {
      ...response,
      'confirmed_keys': confirmed,
      'scan_results':
          response['scan_results'] ??
          (confirmed as List)
              .map((key) => {'dedup_key': key, 'status': 'accepted'})
              .toList(),
    };
  }
}

class FakeLocalStore implements ScannerLocalStore {
  FakeLocalStore({this.blockInsert = false});

  final bool blockInsert;
  Completer<void>? _insertGate;
  Object? insertError;
  final Map<String, RosterStudent> _rosterByQr = {};
  final Map<String, RosterStudent> _rosterByIdNumber = {};
  final List<OfflineScan> scans = [];
  final Map<String, ScanSyncStatus> _syncStatuses = {};
  final Map<String, String?> _failureReasons = {};
  EventSummary? _summary;

  @override
  Future<void> upsertRoster(List<RosterStudent> students) async {
    for (final student in students) {
      _rosterByQr[student.qrCodeValue] = student;
      if (student.studentIdNumber != null) {
        _rosterByIdNumber[student.studentIdNumber!] = student;
      }
    }
  }

  @override
  Future<void> replaceRoster(List<RosterStudent> students) async {
    _rosterByQr.clear();
    _rosterByIdNumber.clear();
    await upsertRoster(students);
  }

  @override
  Future<RosterStudent?> findStudentByQr(String qrCodeValue) async {
    return _rosterByQr[qrCodeValue];
  }

  @override
  Future<RosterStudent?> findStudentByIdNumber(String studentIdNumber) async {
    return _rosterByIdNumber[studentIdNumber];
  }

  @override
  Future<List<RosterStudent>> rosterStudents({
    String? query,
    int limit = 100,
    int offset = 0,
  }) async {
    final trimmed = query?.trim().toLowerCase();
    final students =
        _rosterByQr.values.where((student) {
          if (trimmed == null || trimmed.isEmpty) {
            return true;
          }

          return student.name.toLowerCase().contains(trimmed) ||
              (student.programCode ?? '').toLowerCase().contains(trimmed) ||
              (student.studentIdNumber ?? '').toLowerCase().contains(trimmed);
        }).toList()..sort(
          (a, b) => a.name.toLowerCase().compareTo(b.name.toLowerCase()),
        );

    final normalizedOffset = offset < 0 ? 0 : offset;
    final normalizedLimit = limit < 1 ? 1 : limit;
    return students.skip(normalizedOffset).take(normalizedLimit).toList();
  }

  void releaseInsert() {
    _insertGate?.complete();
  }

  void setPending(String dedupKey) {
    _syncStatuses[dedupKey] = ScanSyncStatus.pending;
  }

  @override
  Future<int> insertScan(OfflineScan scan) async {
    if (insertError != null) throw insertError!;
    if (blockInsert) {
      _insertGate = Completer<void>();
      await _insertGate!.future;
    }
    if (scans.any((item) => item.dedupKey == scan.dedupKey)) {
      return 0;
    }

    scans.add(scan);
    _syncStatuses[scan.dedupKey] = ScanSyncStatus.pending;
    return 1;
  }

  @override
  Future<List<OfflineScan>> unsyncedScans(
    String eventId, {
    int limit = 200,
  }) async {
    return scans
        .where((scan) {
          final status = _syncStatuses[scan.dedupKey] ?? ScanSyncStatus.pending;
          return scan.eventId == eventId &&
              (status == ScanSyncStatus.pending ||
                  status == ScanSyncStatus.failed);
        })
        .take(limit)
        .toList();
  }

  @override
  Future<List<OfflineScan>> failedScans(
    String eventId, {
    int limit = 200,
  }) async {
    return scans
        .where(
          (scan) =>
              scan.eventId == eventId &&
              _syncStatuses[scan.dedupKey] == ScanSyncStatus.failed,
        )
        .take(limit)
        .toList();
  }

  @override
  Future<int> pendingCount(String eventId) async {
    return scans
        .where(
          (scan) =>
              scan.eventId == eventId &&
              (_syncStatuses[scan.dedupKey] ?? ScanSyncStatus.pending) ==
                  ScanSyncStatus.pending,
        )
        .length;
  }

  @override
  Future<int> syncedCount(String eventId) async {
    return scans
        .where(
          (scan) =>
              scan.eventId == eventId &&
              _syncStatuses[scan.dedupKey] == ScanSyncStatus.synced,
        )
        .length;
  }

  @override
  Future<int> failedCount(String eventId) async {
    return scans
        .where(
          (scan) =>
              scan.eventId == eventId &&
              _syncStatuses[scan.dedupKey] == ScanSyncStatus.failed,
        )
        .length;
  }

  @override
  Future<void> markSyncing(List<String> dedupKeys) async {
    for (final key in dedupKeys) {
      _syncStatuses[key] = ScanSyncStatus.syncing;
    }
  }

  @override
  Future<void> markSynced(List<String> dedupKeys) async {
    for (final key in dedupKeys) {
      _syncStatuses[key] = ScanSyncStatus.synced;
    }
  }

  @override
  Future<void> markFailed(
    List<String> dedupKeys, {
    required String failureReason,
  }) async {
    for (final key in dedupKeys) {
      _syncStatuses[key] = ScanSyncStatus.failed;
      _failureReasons[key] = failureReason;
    }
  }

  @override
  Future<void> resetFailedToPending(List<String> dedupKeys) async {
    for (final key in dedupKeys) {
      _syncStatuses[key] = ScanSyncStatus.pending;
      _failureReasons.remove(key);
    }
  }

  @override
  Future<List<OfflineScan>> recentScans(
    String eventId, {
    int limit = 100,
  }) async {
    return scans
        .where((scan) => scan.eventId == eventId)
        .toList()
        .reversed
        .take(limit)
        .toList();
  }

  @override
  Future<int> rosterCount() async => _rosterByQr.length;

  @override
  Future<void> wipeRoster() async {
    _rosterByQr.clear();
    _rosterByIdNumber.clear();
  }

  @override
  Future<void> upsertEventSummary(EventSummary summary) async {
    _summary = summary;
  }

  @override
  Future<EventSummary?> eventSummary(String eventId) async => _summary;
}

class FakeNetworkStatus implements NetworkStatusChecker {
  FakeNetworkStatus(this.results);

  List<ConnectivityResult> results;

  @override
  Future<List<ConnectivityResult>> checkConnectivity() async => results;
}
