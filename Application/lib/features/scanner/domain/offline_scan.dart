import 'scan_sync_status.dart';
import 'scan_type.dart';

/// Longest QR value the server stores (`raw_scans.qr_code_value`).
const maxQrValueLength = 255;

/// Counts code points, as the server does. PostgreSQL text cannot hold NUL.
bool isStorableQrValue(String value) =>
    value.runes.length <= maxQrValueLength && !value.contains('\u0000');

String? scanRejectionMessage(String reason) => switch (reason) {
  'invalid_time_anchor' => 'Capture time evidence is invalid for this session.',
  'legacy_capture_after_cutover' =>
    'New captures require trusted time evidence.',
  'device_mismatch' => 'Scan belongs to another device.',
  'outside_scanner_session' => 'Capture was outside this scanner session.',
  'out_of_scope' => 'The attendee is outside this scanner scope.',
  'time_in_window_not_open' => 'The early check-in window has not opened.',
  'time_out_window_not_open' => 'Time-out opens when the event starts.',
  'time_in_window_closed' => 'Time-in is closed for this event.',
  'time_out_window_closed' => 'Time-out is closed for this event.',
  'session_time_in_window_closed' => 'Time-in is outside the session window.',
  'session_time_out_window_closed' => 'Time-out is outside the session window.',
  'session_window_closed' => 'Capture was outside the active session window.',
  'invalid_qr_value' =>
    'This is not a valid ID QR code. Scan the QR code on the student ID.',
  'not_stored' => 'The server did not store this scan.',
  _ => null,
};

class OfflineScan {
  const OfflineScan({
    this.localId,
    required this.eventId,
    this.eventParticipationScopeId,
    this.eventDayId,
    this.eventDaySessionId,
    this.studentId,
    required this.qrCodeValue,
    required this.scanType,
    required this.scannedAt,
    this.timeAnchorId,
    this.elapsedMsSinceAnchor,
    required this.deviceId,
    required this.manualEntry,
    required this.dedupKey,
    required this.resolutionStatus,
    this.syncedAt,
    this.syncStatus = ScanSyncStatus.pending,
    this.failureReason,
    this.retryCount = 0,
  });

  final int? localId;
  final String eventId;
  final String? eventParticipationScopeId;
  final String? eventDayId;
  final String? eventDaySessionId;
  final String? studentId;
  final String qrCodeValue;
  final ScanType scanType;
  final DateTime scannedAt;
  final String? timeAnchorId;
  final int? elapsedMsSinceAnchor;
  final String deviceId;
  final bool manualEntry;
  final String dedupKey;
  final String resolutionStatus;
  final DateTime? syncedAt;
  final ScanSyncStatus syncStatus;
  final String? failureReason;
  final int retryCount;

  factory OfflineScan.fromDb(Map<String, Object?> row) {
    return OfflineScan(
      localId: row['id'] as int?,
      eventId: row['event_id'] as String,
      eventParticipationScopeId: row['event_participation_scope_id'] as String?,
      eventDayId: row['event_day_id'] as String?,
      eventDaySessionId: row['event_day_session_id'] as String?,
      studentId: row['student_id'] as String?,
      qrCodeValue: row['qr_code_value'] as String,
      scanType: (row['scan_type'] as String) == ScanType.timeOut.apiValue
          ? ScanType.timeOut
          : ScanType.timeIn,
      scannedAt: DateTime.parse(row['scanned_at'] as String),
      timeAnchorId: row['time_anchor_id'] as String?,
      elapsedMsSinceAnchor: row['elapsed_ms_since_anchor'] as int?,
      deviceId: row['device_id'] as String,
      manualEntry: (row['manual_entry'] as int) == 1,
      dedupKey: row['dedup_key'] as String,
      resolutionStatus: row['resolution_status'] as String,
      syncedAt: row['synced_at'] == null
          ? null
          : DateTime.parse(row['synced_at'] as String),
      syncStatus: ScanSyncStatus.fromDb(row['sync_status'] as String?),
      failureReason: row['failure_reason'] as String?,
      retryCount: row['retry_count'] as int? ?? 0,
    );
  }

  Map<String, Object?> toDb() {
    return {
      'event_id': eventId,
      'event_participation_scope_id': eventParticipationScopeId,
      'event_day_id': eventDayId,
      'event_day_session_id': eventDaySessionId,
      'student_id': studentId,
      'qr_code_value': qrCodeValue,
      'scan_type': scanType.apiValue,
      'scanned_at': scannedAt.toUtc().toIso8601String(),
      'time_anchor_id': timeAnchorId,
      'elapsed_ms_since_anchor': elapsedMsSinceAnchor,
      'device_id': deviceId,
      'manual_entry': manualEntry ? 1 : 0,
      'dedup_key': dedupKey,
      'resolution_status': resolutionStatus,
      'synced_at': syncedAt?.toUtc().toIso8601String(),
      'sync_status': syncStatus.dbValue,
      'failure_reason': failureReason,
      'retry_count': retryCount,
    };
  }

  Map<String, Object?> toSyncJson() {
    return {
      'event_day_id': eventDayId,
      'event_day_session_id': eventDaySessionId,
      'event_participation_scope_id': eventParticipationScopeId,
      'qr_code_value': qrCodeValue,
      'scan_type': scanType.apiValue,
      'scanned_at': scannedAt.toUtc().toIso8601String(),
      'time_anchor_id': timeAnchorId,
      'elapsed_ms_since_anchor': elapsedMsSinceAnchor,
      'device_id': deviceId,
      'manual_entry': manualEntry,
      'dedup_key': dedupKey,
    };
  }

  OfflineScan copyWith({
    ScanSyncStatus? syncStatus,
    DateTime? syncedAt,
    String? failureReason,
    int? retryCount,
  }) {
    return OfflineScan(
      localId: localId,
      eventId: eventId,
      eventParticipationScopeId: eventParticipationScopeId,
      eventDayId: eventDayId,
      eventDaySessionId: eventDaySessionId,
      studentId: studentId,
      qrCodeValue: qrCodeValue,
      scanType: scanType,
      scannedAt: scannedAt,
      timeAnchorId: timeAnchorId,
      elapsedMsSinceAnchor: elapsedMsSinceAnchor,
      deviceId: deviceId,
      manualEntry: manualEntry,
      dedupKey: dedupKey,
      resolutionStatus: resolutionStatus,
      syncedAt: syncedAt ?? this.syncedAt,
      syncStatus: syncStatus ?? this.syncStatus,
      failureReason: failureReason ?? this.failureReason,
      retryCount: retryCount ?? this.retryCount,
    );
  }
}
