import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:eaes_scanner/features/auth/data/auth_api_client.dart';
import 'package:eaes_scanner/features/auth/data/device_identity_provider.dart';
import 'package:eaes_scanner/features/auth/data/google_auth_gateway.dart';
import 'package:eaes_scanner/features/auth/domain/scanner_assignment.dart';
import 'package:eaes_scanner/features/auth/presentation/auth_controller.dart';
import 'package:eaes_scanner/features/scanner/data/scanner_api_client.dart';
import 'package:eaes_scanner/features/scanner/data/scanner_contracts.dart';
import 'package:eaes_scanner/features/scanner/data/scanner_local_database.dart';
import 'package:eaes_scanner/features/scanner/domain/offline_scan.dart';
import 'package:eaes_scanner/features/scanner/domain/scanner_session.dart';
import 'package:eaes_scanner/features/scanner/presentation/scanner_controller.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';
import 'package:path/path.dart' as p;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

// Port of the isolated Laravel server; run_flutter_formal.sh exports FORMAL_PORT.
final formalPort = int.parse(Platform.environment['FORMAL_PORT'] ?? '8101');
final apiUrl = 'http://127.0.0.1:$formalPort/api';
const tokenKey = 'eaes.mobile_auth_token';
const activeSessionKey = 'eaes.active_scanner_session';
const userKey = 'eaes.mobile_user';
const assignmentsKey = 'eaes.scanner_assignments';

/// The formal tests need the isolated server that run_flutter_formal.sh starts.
/// Under plain `flutter test` they are reported as skipped, not failed.
bool skipWithoutFormalServer() {
  if (Platform.environment['FORMAL_DB'] != null) return false;
  test(
    'formal tests',
    () {},
    skip: 'Run chapters/testing/tools/run_flutter_formal.sh for these tests.',
  );
  return true;
}

Future<Map<String, dynamic>> fixture(String command, List<String> args) async {
  final env = Platform.environment;
  if (env['FORMAL_DB'] != 'eaes_formal_mobile' ||
      env['FORMAL_PORT'] != '$formalPort' ||
      env['QUEUE_CONNECTION'] != 'sync') {
    throw StateError('Launch the host suite with run_flutter_formal.sh.');
  }
  final result = await Process.run(
    'php',
    [
      p.absolute('../chapters/testing/tools/fixtures/mobile/fixture.php'),
      command,
      ...args,
    ],
    environment: {
      'FORMAL_DB': 'eaes_formal_mobile',
      'FORMAL_PORT': '$formalPort',
      'DB_DATABASE': 'eaes_formal_mobile',
      'DB_CONNECTION': 'pgsql',
      'DB_HOST': '127.0.0.1',
      'DB_URL': '',
    },
  );
  if (result.exitCode != 0) {
    // Only the operation and exit code are safe to put in test reports.
    throw StateError('Fixture $command exited with status ${result.exitCode}.');
  }
  try {
    return jsonDecode(result.stdout as String) as Map<String, dynamic>;
  } on FormatException {
    throw StateError('Fixture $command did not return JSON.');
  }
}

class FormalScanner {
  FormalScanner._(this.data, this.directory);

  static bool _sqliteConfigured = false;

  static Future<FormalScanner> open({String mode = 'active'}) async {
    final data = await fixture('create', [mode]);
    if (!_sqliteConfigured) {
      sqfliteFfiInit();
      databaseFactory = databaseFactoryFfi;
      _sqliteConfigured = true;
    }
    final directory = await Directory.systemTemp.createTemp('eventia-formal-');
    final device = FormalScanner._(data, directory);
    addTearDown(device.close);
    await device._openScanner();
    SharedPreferences.setMockInitialValues({
      userKey: jsonEncode(data['mobile_user']),
    });
    FlutterSecureStorage.setMockInitialValues({tokenKey: device.token});
    device.preferences = await SharedPreferences.getInstance();
    device.auth = AuthController(
      apiClient: device.authApi,
      secureStorage: device.credentials,
      preferences: device.preferences,
      googleAuthGateway: _FixtureGoogle(),
      deviceIdentityProvider: _DeviceIdentity(device.deviceId),
    );
    device.authInitialized = true;
    await device.auth.initialize();
    expect(device.auth.isSignedIn, isTrue, reason: 'Fixture login restored');
    expect(
      device.auth.errorMessage,
      isNull,
      reason: 'Assignment fetch succeeded',
    );
    return device;
  }

  final Map<String, dynamic> data;
  final Directory directory;
  final network = FixtureNetwork();
  final http = ObservedHttp();
  final credentials = const FlutterSecureStorage();
  late final authApi = AuthApiClient(
    apiUrl,
    httpClient: http,
    appVersion: () async => '1.1.0',
  );
  late final api = ScannerApiClient(
    apiUrl,
    httpClient: http,
    deviceIdResolver: () async => deviceId,
  );
  late SharedPreferences preferences;
  late AuthController auth;
  late ScannerLocalDatabase store;
  late ScannerController scanner;
  Database? db;
  ScannerController? _openController;
  DateTime? _serverAnchor;
  int? _anchorTicks;
  int _elapsedOffset = 0;

  String get event => data['event'] as String;
  String get scope => data['scope'] as String;
  String get student => data['student'] as String;
  String get qr => data['qr'] as String;
  String get token => data['mobile_token'] as String;
  String get deviceId => data['device'] as String;
  ScannerAssignment get assignment =>
      auth.assignments.singleWhere((a) => a.id == data['assignment']);
  ScannerSession get session => scanner.session!;

  Future<void> _openScanner() async {
    store = ScannerLocalDatabase.forPath(p.join(directory.path, 'scanner.db'));
    db = await store.database;
    scanner = ScannerController(
      localDatabase: store,
      apiClient: api,
      deviceId: deviceId,
      networkStatusChecker: network,
      monotonicMilliseconds: () async =>
          http.elapsed.elapsedMilliseconds + _elapsedOffset,
      maxSyncRetries: 0,
    );
    _openController = scanner;
  }

  Future<void> activate() async {
    expect(
      await auth.activateAssignment(assignment, scanner),
      isTrue,
      reason: 'Real assignment activation and scanner validation succeeded',
    );
    _serverAnchor = http.firstValidationAnchor;
    _anchorTicks = http.firstValidationTicks;
  }

  // Independent upload faults need a valid preexisting capture. Exercise the
  // production anchor contract separately in ST-08, without selecting anchors.
  Future<void> establishValidUploadAnchor() async {
    for (var attempt = 0; attempt < 12; attempt++) {
      final anchorId = http.firstValidationId!;
      final issued = await fixture('anchors', [anchorId]);
      if (issued[anchorId] ==
          http.firstValidationAnchor!.millisecondsSinceEpoch) {
        return;
      }
      final active = session;
      http.firstValidationAnchor = null;
      final activated = await scanner.activateSession(active);
      expect(activated, isTrue);
    }
    fail(
      'Could not establish a consistent Laravel time anchor for the upload fixture.',
    );
  }

  // Only used for the device-side FT-43 gap. Laravel keeps its actual clock.
  void simulateElapsedUntilGap() => simulateElapsedUntil(gapTime);

  /// Local 12:00 on the gap fixture's day (sessions 07:00-09:00, 15:00-17:00).
  DateTime get gapTime => DateTime.parse(data['local_gap'] as String).toUtc();

  void simulateElapsedUntil(DateTime target) {
    _elapsedOffset =
        target.difference(_serverAnchor!).inMilliseconds -
        (http.elapsed.elapsedMilliseconds - _anchorTicks!);
  }

  Future<OfflineScan> capture() async {
    final result = await scanner.recordQr(qr);
    expect(result.success, isTrue, reason: result.detail);
    expect(result.unresolved, isFalse);
    final row = (await rows()).singleWhere(
      (row) => row.dedupKey == result.dedupKey,
    );
    expect(row.timeAnchorId, isNotEmpty);
    expect(row.elapsedMsSinceAnchor, greaterThanOrEqualTo(0));
    return row;
  }

  Future<List<OfflineScan>> rows() => store.recentScans(event);

  Future<void> reopen() async {
    final snapshot = scanner.currentSessionSnapshot()!;
    await _closeScanner();
    network.online = false;
    await _openScanner();
    await scanner.restoreCachedSession(snapshot);
  }

  Future<void> _closeScanner() async {
    _openController?.dispose();
    _openController = null;
    await db?.close();
    db = null;
  }

  Future<void> close() async {
    http.close();
    if (authInitialized) auth.dispose();
    await _closeScanner();
    await directory.delete(recursive: true);
  }

  bool authInitialized = false;

  Future<Map<String, dynamic>> counts(String key) =>
      fixture('inspect', [event, scope, student, key]);

  Future<void> expectCounts(
    String key, {
    required int raw,
    required int attendance,
  }) async {
    final result = await counts(key);
    expect(result['raw'], raw, reason: 'Raw scans for this deduplication key');
    expect(
      result['attendance'],
      attendance,
      reason: 'Official attendance for this scope and attendee',
    );
  }

  Future<Map<String, dynamic>> closeOnServer(String mode, OfflineScan row) =>
      fixture('close', [
        assignment.id,
        mode,
        row.scannedAt.toUtc().toIso8601String(),
      ]);
}

class FixtureNetwork implements NetworkStatusChecker {
  bool online = true;

  @override
  Future<List<ConnectivityResult>> checkConnectivity() async => [
    online ? ConnectivityResult.wifi : ConnectivityResult.none,
  ];
}

class _DeviceIdentity implements DeviceIdentityProvider {
  _DeviceIdentity(this.value);
  final String value;

  @override
  Future<String> deviceId() async => value;
}

class _FixtureGoogle implements GoogleAuthGateway {
  @override
  Future<void> initialize() async {}

  @override
  Future<GoogleAccountToken> authenticate() async =>
      throw StateError('The fixture starts after Google authentication.');

  @override
  Future<void> signOut() async {}
}

// A concrete override restores real sockets inside widget tests. All responses
// still come from Laravel over HTTP.
class _RealSockets extends HttpOverrides {}

class ObservedHttp extends http.BaseClient {
  final _client = IOClient(
    HttpOverrides.runWithHttpOverrides(
      () => HttpClient()..findProxy = (_) => 'DIRECT',
      _RealSockets(),
    ),
  );

  int? unreachablePort;
  int? syncPort;
  String? uploadDevice;
  Completer<void>? holdReply;
  Completer<void>? replyArrived;
  DateTime? firstValidationAnchor;
  String? firstValidationId;
  int? firstValidationTicks;
  final elapsed = Stopwatch()..start();
  final receipts = <({int code, String? reason, String? outcome})>[];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final isSync = request.url.path == '/api/v1/attendance/sync';
    final targetPort = unreachablePort ?? (isSync ? syncPort : null);
    if (targetPort != null || (isSync && uploadDevice != null)) {
      final original = request as http.Request;
      final forwarded = http.Request(
        original.method,
        original.url.replace(port: targetPort),
      )..headers.addAll(original.headers);
      if (isSync && uploadDevice != null) {
        final body = jsonDecode(original.body) as Map<String, dynamic>;
        for (final scan in body['scans'] as List) {
          (scan as Map)['device_id'] = uploadDevice;
        }
        forwarded.body = jsonEncode(body);
      } else {
        forwarded.bodyBytes = original.bodyBytes;
      }
      request = forwarded;
    }
    final incoming = await _client.send(request);
    final isValidation = request.url.path == '/api/v1/scanner/validate';
    if (!isSync && !isValidation) return incoming;
    final response = await http.Response.fromStream(incoming);
    final payload = jsonDecode(response.body) as Map<String, dynamic>;
    if (isValidation &&
        firstValidationAnchor == null &&
        response.statusCode == 200) {
      firstValidationAnchor = DateTime.parse(
        payload['server_time_utc'] as String,
      );
      firstValidationId = payload['time_anchor_id'] as String;
      firstValidationTicks = elapsed.elapsedMilliseconds;
    }
    if (isSync) {
      final results = payload['scan_results'] as List?;
      final first = results == null || results.isEmpty
          ? null
          : results.first as Map;
      receipts.add((
        code: response.statusCode,
        reason: payload['reason'] as String? ?? first?['reason'] as String?,
        outcome: first?['status'] as String?,
      ));
      replyArrived?.complete();
      await holdReply?.future;
    }
    return http.StreamedResponse(
      Stream.value(response.bodyBytes),
      response.statusCode,
      headers: response.headers,
    );
  }

  @override
  void close() => _client.close();
}

class DropFirstSyncResponse {
  DropFirstSyncResponse._(this.listener);

  final ServerSocket listener;
  final sockets = <Socket>{};
  bool dropped = false;

  static Future<DropFirstSyncResponse> open() async {
    final relay = DropFirstSyncResponse._(
      await ServerSocket.bind(InternetAddress.loopbackIPv4, 0),
    );
    relay.listener.listen(relay._forward);
    addTearDown(relay.close);
    return relay;
  }

  Future<void> _forward(Socket downstream) async {
    sockets.add(downstream);
    try {
      final upstream = await Socket.connect(
        InternetAddress.loopbackIPv4,
        formalPort,
      );
      sockets.add(upstream);
      void destroy() {
        sockets.removeAll([downstream, upstream]);
        downstream.destroy();
        upstream.destroy();
      }

      downstream.listen(
        upstream.add,
        onError: (_) => destroy(),
        onDone: destroy,
      );
      upstream.listen(
        (bytes) {
          if (!dropped) {
            // PHP has handled and committed the request before emitting a reply.
            dropped = true;
            destroy();
          } else {
            downstream.add(bytes);
          }
        },
        onError: (_) => destroy(),
        onDone: () async {
          if (sockets.contains(downstream)) {
            await downstream.flush();
            destroy();
          }
        },
      );
    } on SocketException {
      sockets.remove(downstream);
      downstream.destroy();
    }
  }

  Future<void> close() async {
    await listener.close();
    for (final socket in sockets.toList()) {
      socket.destroy();
    }
    sockets.clear();
  }
}
