<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EmployeeRosterEntry;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\ScannerSession;
use App\Models\User;
use App\Services\AttendanceSyncPersistenceService;
use App\Services\EventLifecycleService;
use App\Services\ParticipationScopeService;
use App\Services\QueueOutboxService;
use App\Services\ScannerSessionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AttendanceSyncController extends Controller
{
    /** Matches raw_scans.qr_code_value and the student profile limit. */
    private const MAX_QR_LENGTH = 255;

    public function __construct(
        private readonly ScannerSessionService $scannerSessions,
        private readonly ParticipationScopeService $participationScopes,
        private readonly AttendanceSyncPersistenceService $syncPersistence,
        private readonly QueueOutboxService $queueOutbox,
        private readonly EventLifecycleService $lifecycle,
    ) {}

    /**
     * Expose compressed student roster hydration payload for mobile clients.
     */
    public function hydrate(string $eventId): JsonResponse
    {
        $event = Event::findOrFail($eventId);
        $access = $this->scannerSessions->validateRequest(request(), $event);
        if (! $access['allowed']) {
            return $this->scannerDeniedResponse($access, $event);
        }

        /** @var EventParticipationScope $scope */
        $scope = $access['scope'];
        $students = $this->hydrationRoster($scope);
        $access['session']?->forceFill(['roster_downloaded_at' => now()])->save();

        return response()->json([
            'success' => true,
            'event_id' => $event->id,
            'event_phase' => $event->lifecycle_phase,
            'event_participation_scope_id' => $scope->id,
            'participation_scope' => $this->participationScopes->scopePayload($scope),
            'scanner_session' => $this->scannerSessions->scannerState($event, $access['session']),
            'roster' => $students,
        ]);
    }

    /**
     * Synchronize a batch of raw scans from the mobile device.
     */
    public function sync(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'event_id' => 'required|uuid|exists:events,id',
            'scans' => 'required|array|max:'.config('services.eaes.sync_batch_size', 200),
            'scans.*.dedup_key' => 'required|string',
            'scans.*.scan_type' => 'required|in:time_in,time_out',
            'scans.*.scanned_at' => 'required|date',
            'scans.*.device_id' => 'required|string',
            'scans.*.manual_entry' => 'required|boolean',
            'scans.*.qr_code_value' => 'required|string',
            'scans.*.event_day_session_id' => 'nullable|uuid|exists:event_day_sessions,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $event = Event::findOrFail($request->input('event_id'));
        $this->lifecycle->update($event);
        $outboxEntryId = null;
        $response = DB::transaction(function () use ($request, $event, &$outboxEntryId): JsonResponse {
            return $this->syncWithinTransaction($request, $event, $outboxEntryId);
        });
        if ($outboxEntryId) {
            $this->queueOutbox->dispatch($outboxEntryId);
        }

        return $response;
    }

    private function syncWithinTransaction(Request $request, Event $event, ?string &$outboxEntryId): JsonResponse
    {
        $eventId = $event->id;
        $tokenId = $request->user()?->currentAccessToken()?->id;
        $sessionIdentity = ScannerSession::where('event_id', $eventId)
            ->where('scanner_user_id', $request->user()?->id)->where('token_id', (string) $tokenId)
            ->first(['id', 'assignment_id']);
        if ($sessionIdentity?->assignment_id) {
            EventScannerAssignment::whereKey($sessionIdentity->assignment_id)->lockForUpdate()->first();
        }
        if ($sessionIdentity) {
            ScannerSession::whereKey($sessionIdentity->id)->lockForUpdate()->first();
        }
        $access = $this->scannerSessions->validateRequest($request, $event, forSync: true, refreshLifecycle: false);
        if (! $access['allowed']) {
            return $this->scannerDeniedResponse($access, $event);
        }

        $scansData = $request->input('scans');
        $session = $access['session'];
        /** @var EventParticipationScope $scope */
        $scope = $access['scope'];

        // Extract idempotency keys (dedup_keys) and filter out duplicates already present in the database
        $dedupKeys = collect($scansData)->pluck('dedup_key')->toArray();
        $existingDedupKeys = $session->confirmedReceipts()->whereIn('dedup_key', $dedupKeys)
            ->pluck('dedup_key')
            ->toArray();

        $anchorIds = collect($scansData)->pluck('time_anchor_id')
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values();
        $anchors = DB::table('scanner_time_anchors')->where('scanner_session_id', $session->id)
            ->whereIn('id', $anchorIds)->get()->keyBy('id');

        $legacyCutoverMs = (int) DB::table('scanner_time_cutover')->value('cutover_ms');

        $newScans = [];
        $rejectedScans = [];

        // Pre-fetch students by QR code to resolve student_id immediately on sync
        $qrValues = collect($scansData)
            ->whereNotIn('dedup_key', $existingDedupKeys)
            ->pluck('qr_code_value')
            ->filter(fn (string $value): bool => $this->isStorableQrValue($value))
            ->unique()
            ->toArray();

        $studentsByQr = User::whereIn('qr_code_value', $qrValues)
            ->get()
            ->keyBy('qr_code_value');

        // The phone sends a typed student ID as the scanned value when the student is not on its list.
        $studentsByNumber = User::whereIn('student_id_number', $qrValues)->get()->keyBy('student_id_number');

        $employeeUsersByQr = $event->isInternal() ? collect() : EmployeeRosterEntry::with('user')
            ->where(function ($query) use ($qrValues): void {
                $query->whereIn('qr_code_value', $qrValues)
                    ->orWhereIn('employee_id', $qrValues);
            })
            ->where('status', EmployeeRosterEntry::STATUS_ACTIVE)
            ->get()
            ->filter(fn (EmployeeRosterEntry $entry) => $entry->user !== null)
            ->flatMap(function (EmployeeRosterEntry $entry) {
                $keys = [$entry->employee_id];
                if ($entry->qr_code_value) {
                    $keys[] = $entry->qr_code_value;
                }

                return collect($keys)->mapWithKeys(fn (string $key) => [$key => $entry->user]);
            });

        $seenDedupKeys = [];
        foreach ($scansData as $scan) {
            // Skip already ingested scans
            if (in_array($scan['dedup_key'], $existingDedupKeys, true) || in_array($scan['dedup_key'], $seenDedupKeys, true)) {
                continue;
            }
            $seenDedupKeys[] = $scan['dedup_key'];

            if (! $this->isStorableQrValue($scan['qr_code_value'])) {
                $rejectedScans[] = ['dedup_key' => $scan['dedup_key'], 'reason' => 'invalid_qr_value', 'message' => 'This QR code is not a valid ID QR code.'];

                continue;
            }

            $anchorId = $scan['time_anchor_id'] ?? null;
            $elapsed = $scan['elapsed_ms_since_anchor'] ?? null;
            if ($anchorId !== null || $elapsed !== null) {
                $anchor = is_string($anchorId) ? $anchors->get($anchorId) : null;
                $derived = $anchor && is_int($elapsed) && $elapsed >= 0 && $elapsed <= now()->getTimestampMs() - (int) $anchor->issued_at_ms ? (int) $anchor->issued_at_ms + $elapsed : null;
                if ($derived === null || $derived !== Carbon::parse($scan['scanned_at'])->getTimestampMs() || $derived > now()->getTimestampMs()) {
                    $rejectedScans[] = ['dedup_key' => $scan['dedup_key'], 'reason' => 'invalid_time_anchor', 'message' => 'Capture time evidence is invalid for this session.'];

                    continue;
                }
            }
            if ($anchorId === null && $elapsed === null &&
                (! $session->issued_at || $session->issued_at->getTimestampMs() > $legacyCutoverMs || Carbon::parse($scan['scanned_at'], config('services.eaes.event_timezone', 'Asia/Manila'))->getTimestampMs() > $legacyCutoverMs)) {
                $rejectedScans[] = ['dedup_key' => $scan['dedup_key'], 'reason' => 'legacy_capture_after_cutover', 'message' => 'New captures require trusted time evidence.'];

                continue;
            }
            if ($session->device_id && $scan['device_id'] !== $session->device_id) {
                $rejectedScans[] = ['dedup_key' => $scan['dedup_key'], 'reason' => 'device_mismatch', 'message' => 'Scan belongs to another device.'];

                continue;
            }

            $scannedAt = Carbon::parse(
                $scan['scanned_at'],
                config('services.eaes.event_timezone', 'Asia/Manila')
            );
            if (($session->expires_at && $scannedAt->gt($session->expires_at)) ||
                ($session->routine_closed_at && $scannedAt->gte($session->routine_closed_at)) ||
                ($session->assignment?->routine_closed_at && $scannedAt->gte($session->assignment->routine_closed_at))) {
                $rejectedScans[] = ['dedup_key' => $scan['dedup_key'], 'reason' => 'outside_scanner_session', 'message' => 'Capture was outside this scanner session.'];

                continue;
            }
            $timestampGuard = $this->scannerSessions->validateScanTimestamp($event, $scannedAt, $scan['scan_type']);
            if ($timestampGuard) {
                $rejectedScans[] = [
                    'dedup_key' => $scan['dedup_key'],
                    'reason' => $timestampGuard['reason'],
                    'message' => $timestampGuard['message'],
                ];

                continue;
            }

            $resolvedSession = $this->scannerSessions->resolveScanSession($event, $scannedAt, $scan['scan_type']);

            // Resolve student_id
            $student = $studentsByQr->get($scan['qr_code_value']) ?: $employeeUsersByQr->get($scan['qr_code_value']);
            if ($scan['manual_entry']) {
                $student ??= $studentsByNumber->get($scan['qr_code_value']);
            }
            $studentId = $student ? $student->id : null;

            if ($studentId) {
                if (! $this->participationScopes->userBelongsToScope($student, $scope)) {
                    $rejectedScans[] = [
                        'dedup_key' => $scan['dedup_key'],
                        'reason' => 'out_of_scope',
                        'message' => 'The scanned user is outside the organization assigned to this scanner.',
                    ];

                    AuditLog::create([
                        'target_id' => $event->id,
                        'admin_id' => $request->user()->id,
                        'action' => 'scanner-out-of-scope-scan-rejected',
                        'details' => [
                            'event_id' => $event->id,
                            'event_participation_scope_id' => $scope->id,
                            'scanner_session_id' => $session->id,
                            'scanner_user_id' => $request->user()->id,
                            'student_id' => $studentId,
                            'dedup_key' => $scan['dedup_key'],
                        ],
                    ]);

                    continue;
                }

            }

            // Map event day dynamic lookup later in background resolution if day_id is not passed
            $newScans[] = [
                'id' => (string) Str::uuid(),
                'event_id' => $eventId,
                'event_participation_scope_id' => $scope->id,
                'event_day_id' => $resolvedSession['day']->id ?? ($scan['event_day_id'] ?? null),
                'event_day_session_id' => $resolvedSession['session']->id ?? ($scan['event_day_session_id'] ?? null),
                'scanner_session_id' => $session->id,
                'scanner_user_id' => $request->user()->id,
                'captured_by_organization_id' => $scope->organization_id ?: $event->organization_id,
                'captured_by_admin_scope' => $scope->participation_role,
                'student_id' => $studentId,
                'qr_code_value' => $scan['qr_code_value'],
                'scan_type' => $scan['scan_type'],
                'scanned_at' => $scannedAt->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s.v'),
                'time_anchor_id' => $anchorId,
                'elapsed_ms_since_anchor' => $elapsed,
                'server_received_at' => now(),
                'device_id' => $scan['device_id'],
                'manual_entry' => $scan['manual_entry'],
                'dedup_key' => $scan['dedup_key'],
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $persistenceResult = $this->syncPersistence->persistWithResolutionOutbox($event, $scope, $newScans);
        $persistedScans = $persistenceResult['scans'];
        $confirmedKeys = $newScans === []
            ? $existingDedupKeys
            : $session->confirmedReceipts()->whereIn('dedup_key', $dedupKeys)->pluck('dedup_key')->all();
        $results = $this->scanResults($dedupKeys, $persistedScans->pluck('dedup_key')->all(), $confirmedKeys, $rejectedScans);
        $rejectedCount = collect($results)->where('status', 'rejected')->count();

        if ($session->last_upload_rejected_count !== $rejectedCount) {
            $session->forceFill(['last_upload_rejected_count' => $rejectedCount])->save();
        }

        if ($persistedScans->isEmpty()) {
            $rejectionMessages = array_unique(array_column($rejectedScans, 'message'));

            return response()->json([
                'success' => true,
                'message' => match (count($rejectionMessages)) {
                    0 => 'All scans in batch were duplicates, skipped.',
                    1 => reset($rejectionMessages),
                    default => 'No new scans were stored. See the reason for each rejected scan.',
                },
                'scan_results' => $results,
                'confirmed_keys' => $confirmedKeys,
                'rejected_count' => count($rejectedScans),
                'rejected_scans' => $rejectedScans,
            ]);
        }

        $outboxEntryId = $persistenceResult['outbox_entry_id'];

        return response()->json([
            'success' => true,
            'message' => $rejectedScans === []
                ? 'Scans ingested successfully. Processing started in background.'
                : 'Some scans were stored. See the reason for each rejected scan.',
            'scan_results' => $results,
            'confirmed_keys' => $confirmedKeys,
            'ingested_count' => $persistedScans->count(),
            'duplicate_count' => count($scansData) - $persistedScans->count() - count($rejectedScans),
            'rejected_count' => count($rejectedScans),
            'rejected_scans' => $rejectedScans,
            'unresolved_count' => $persistedScans->whereNull('student_id')->count(),
        ]);
    }

    /**
     * PostgreSQL refuses these values, which would fail every other scan in the same insert.
     */
    private function isStorableQrValue(string $value): bool
    {
        return mb_strlen($value) <= self::MAX_QR_LENGTH && ! str_contains($value, "\0");
    }

    /** @return array<int, array{dedup_key: string, status: string, reason?: string}> */
    private function scanResults(array $keys, array $accepted, array $confirmed, array $rejected): array
    {
        $rejections = collect($rejected)->keyBy('dedup_key');

        return collect($keys)->unique()->map(function (string $key) use ($accepted, $confirmed, $rejections): array {
            if (in_array($key, $accepted, true)) {
                return ['dedup_key' => $key, 'status' => 'accepted'];
            }
            if (in_array($key, $confirmed, true)) {
                return ['dedup_key' => $key, 'status' => 'already_stored'];
            }

            return ['dedup_key' => $key, 'status' => 'rejected', 'reason' => $rejections->get($key)['reason'] ?? 'not_stored'];
        })->values()->all();
    }

    /**
     * @param  array{message: string, event_phase?: string, reason: string, status: int}  $access
     */
    private function scannerDeniedResponse(array $access, Event $event): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $access['message'],
            'event_status' => $event->status,
            'event_phase' => $event->lifecycle_phase,
            'reason' => $access['reason'],
        ], $access['status']);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function hydrationRoster(EventParticipationScope $scope): Collection
    {
        $scope->loadMissing('event');

        if ($scope->event?->event_domain === 'hr' || $scope->participant_type === 'hr_unit') {
            return EmployeeRosterEntry::query()
                ->where('status', EmployeeRosterEntry::STATUS_ACTIVE)
                ->when($scope->college_id, fn ($query, $collegeId) => $query->where('college_id', $collegeId))
                ->get()
                ->map(fn (EmployeeRosterEntry $entry) => [
                    'student_id' => $entry->user_id ?: $entry->id,
                    'qr_code_value' => $entry->qr_code_value ?: $entry->employee_id,
                    'name' => $entry->name,
                    'program_code' => $entry->office_department,
                    'student_id_number' => $entry->employee_id,
                ])
                ->values();
        }

        return $this->participationScopes
            ->audienceQuery($scope)
            ->whereNotNull('users.qr_code_value')
            ->select(
                'users.id as student_id',
                'users.qr_code_value',
                'users.name',
                'users.program_code',
                'users.student_id_number',
            )
            ->get();
    }
}
