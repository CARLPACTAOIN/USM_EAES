<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventDaySession;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\ScannerSession;
use App\Models\User;
use App\Support\ScannerAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class ScannerSessionService
{
    public const DEVICE_LOSS_OUTCOMES = [
        'receipts_reconciled' => 'Confirmed receipts reviewed with no local-only loss reported',
        'local_scans_unrecoverable' => 'Local-only scans are unrecoverable',
        'loss_unknown' => 'Local scan loss could not be determined',
    ];

    public function __construct(
        private readonly EventLifecycleService $lifecycle,
        private readonly ParticipationScopeService $participationScopes,
        private readonly EventSessionScheduleService $sessionSchedules,
    ) {}

    public function createSession(
        Event $event,
        User $scannerUser,
        User $issuedBy,
        ?string $label = null,
        bool $revokeExisting = true,
        ?EventScannerAssignment $assignment = null
    ): array {
        return DB::transaction(function () use ($event, $scannerUser, $issuedBy, $label, $revokeExisting, $assignment): array {
            if ($assignment) {
                $assignment = EventScannerAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
                if (! $assignment->isActive()) {
                    throw ValidationException::withMessages(['assignment' => 'This scanner assignment is no longer active.']);
                }
            }
            if ($revokeExisting) {
                $event->scannerSessions()
                    ->where('scanner_user_id', $scannerUser->id)
                    ->where('status', ScannerSession::STATUS_ACTIVE)
                    ->get()
                    ->each(fn (ScannerSession $session) => $this->revoke(
                        $session,
                        $issuedBy,
                        'Scanner session replaced for the same event and scanner.'
                    ));
            }

            $expiresAt = $this->lifecycle->syncGraceEndsAt($event) ?? now()->addHours($this->syncGraceHours());
            $newToken = $scannerUser->createToken('scanner-'.$event->id, ['scan-qr-codes', 'manual-entry-id'], $this->tokenExpiresAt($expiresAt));

            $session = ScannerSession::create([
                'event_id' => $event->id,
                'assignment_id' => $assignment?->id,
                'event_participation_scope_id' => $assignment?->event_participation_scope_id,
                'scanner_user_id' => $scannerUser->id,
                'token_id' => (string) $newToken->accessToken->id,
                'issued_by' => $issuedBy->id,
                'label' => $label,
                'status' => ScannerSession::STATUS_ACTIVE,
                'issued_at' => now(),
                'expires_at' => $expiresAt,
            ]);

            $this->audit($event, $issuedBy, $revokeExisting ? 'scanner-session-replaced' : 'scanner-session-generated', [
                'scanner_session_id' => $session->id,
                'assignment_id' => $assignment?->id,
                'event_participation_scope_id' => $assignment?->event_participation_scope_id,
                'scanner_user_id' => $scannerUser->id,
                'label' => $label,
                'expires_at' => $expiresAt?->toIso8601String(),
            ]);

            return [$session, $newToken->plainTextToken];
        });
    }

    /** Outlives the scanner session, so a late phone still reads why its upload was refused. */
    private function tokenExpiresAt(?Carbon $sessionExpiresAt): Carbon
    {
        return ($sessionExpiresAt ?? now())->copy()->addDays((int) config('services.eaes.mobile_token_days', 30));
    }

    public function reissueTokenForSession(ScannerSession $session, string $deviceId): array
    {
        return DB::transaction(function () use ($session, $deviceId): array {
            $assignment = $session->assignment_id
                ? EventScannerAssignment::whereKey($session->assignment_id)->lockForUpdate()->firstOrFail()
                : null;
            $session = ScannerSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($session->status !== ScannerSession::STATUS_ACTIVE || ($assignment && ! $assignment->isActive())) {
                throw ValidationException::withMessages(['session' => 'This scanner session is no longer active.']);
            }
            if ($session->device_fingerprint_hash && ! hash_equals($session->device_fingerprint_hash, hash('sha256', $deviceId))) {
                throw ValidationException::withMessages(['device_id' => 'This scanner session belongs to another device.']);
            }
            $scannerUser = $session->scannerUser;
            if (! $scannerUser) {
                throw new \RuntimeException('Scanner session has no scanner user.');
            }

            $oldTokenId = $session->token_id;
            $newToken = $scannerUser->createToken('scanner-'.$session->event_id, ['scan-qr-codes', 'manual-entry-id'], $this->tokenExpiresAt($session->expires_at));
            $deviceHash = hash('sha256', $deviceId);

            $updates = [
                'token_id' => (string) $newToken->accessToken->id,
                'last_seen_at' => now(),
            ];

            if (! $session->activated_at) {
                $updates['activated_at'] = now();
            }

            if (! $session->device_fingerprint_hash) {
                $updates['device_id'] = $deviceId;
                $updates['device_fingerprint_hash'] = $deviceHash;
            }

            $session->update($updates);

            if ($oldTokenId) {
                PersonalAccessToken::find($oldTokenId)?->delete();
            }

            $this->audit($session->event, $session->issuer, 'scanner-session-token-reissued', [
                'scanner_session_id' => $session->id,
                'assignment_id' => $session->assignment_id,
                'scanner_user_id' => $session->scanner_user_id,
            ]);

            return [$session->fresh(), $newToken->plainTextToken];
        });
    }

    public function revoke(ScannerSession $session, User $user, string $reason = 'Revoked by admin.'): void
    {
        $this->closeSession($session, $user, ScannerSession::CLOSURE_SECURITY, $reason);
    }

    public function closeRoutine(ScannerSession $session, User $user, string $reason): void
    {
        $this->closeSession($session, $user, ScannerSession::CLOSURE_ROUTINE, $reason);
    }

    public function reportDeviceLoss(ScannerSession $session, User $actor, string $outcome): void
    {
        if (! isset(self::DEVICE_LOSS_OUTCOMES[$outcome])) {
            throw ValidationException::withMessages(['incidentOutcome' => 'Choose the device loss outcome.']);
        }

        DB::transaction(function () use ($session, $actor, $outcome): void {
            $assignment = EventScannerAssignment::whereKey($session->assignment_id)->lockForUpdate()->firstOrFail();
            $session = ScannerSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $assignment->loadMissing('participationScope');
            $scope = $assignment->participationScope ?? $session->participationScope;
            abort_unless($actor->can('assign-scanners-own') && $scope && $scope->event_id === $session->event_id
                && $assignment->id === $session->assignment_id && $assignment->event_id === $session->event_id
                && (! $session->event_participation_scope_id || $session->event_participation_scope_id === $scope->id)
                && $this->participationScopes->canManageScope($actor, $scope), 403);
            abort_unless($session->activated_at, 404);

            if ($session->device_loss_audit_log_id) {
                return;
            }

            $this->revoke($session, $actor, 'Device reported lost.');
            $incident = AuditLog::create([
                'target_id' => $session->event_id,
                'admin_id' => $actor->id,
                'action' => 'scanner-device-loss-reported',
                'details' => [
                    'event_id' => $session->event_id,
                    'event_participation_scope_id' => $scope->id,
                    'scanner_assignment_id' => $assignment->id,
                    'scanner_session_id' => $session->id,
                    'outcome' => $outcome,
                    'confirmed_receipts_count' => $session->confirmedReceipts()->count(),
                ],
            ]);
            $session->deviceLossIncident()->associate($incident)->save();
        });
    }

    private function closeSession(ScannerSession $session, User $user, string $kind, string $reason): void
    {
        DB::transaction(function () use ($session, $user, $kind, $reason): void {
            if ($session->assignment_id) {
                EventScannerAssignment::whereKey($session->assignment_id)->lockForUpdate()->firstOrFail();
            }
            $locked = ScannerSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->closure_kind === ScannerSession::CLOSURE_SECURITY ||
                ($locked->status === ScannerSession::STATUS_REVOKED && $kind === ScannerSession::CLOSURE_ROUTINE)) {
                return;
            }
            $closedAt = now();
            $locked->update([
                'status' => ScannerSession::STATUS_REVOKED,
                'closure_kind' => $kind,
                'revoked_at' => $closedAt,
                'revoked_by' => $user->id,
                'revocation_reason' => $reason,
            ]);
            if ($kind === ScannerSession::CLOSURE_ROUTINE) {
                DB::table('scanner_sessions')->where('id', $locked->id)->update(['routine_closed_at' => $closedAt->format('Y-m-d H:i:s.v')]);
            }
            $this->audit($locked->event, $user, $kind === ScannerSession::CLOSURE_ROUTINE ? 'scanner-session-closed' : 'scanner-session-revoked', [
                'scanner_session_id' => $locked->id,
                'closure_kind' => $kind,
                'reason' => $reason,
            ]);
        });
    }

    public function reviewLegacy(ScannerSession $session, User $actor, string $kind, string $reason): void
    {
        if (! in_array($kind, [ScannerSession::CLOSURE_ROUTINE, ScannerSession::CLOSURE_SECURITY], true) || blank(trim($reason))) {
            throw ValidationException::withMessages(['reviewReason' => 'Choose a disposition and provide a review reason.']);
        }
        DB::transaction(function () use ($session, $actor, $kind, $reason): void {
            $assignment = $session->assignment_id
                ? EventScannerAssignment::whereKey($session->assignment_id)->lockForUpdate()->firstOrFail()
                : null;
            $locked = ScannerSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->closure_kind !== ScannerSession::CLOSURE_LEGACY_UNRESOLVED) {
                throw ValidationException::withMessages(['reviewReason' => 'This session is not awaiting review.']);
            }
            if ($kind === ScannerSession::CLOSURE_ROUTINE && (! $locked->revoked_at ||
                ($assignment && in_array($assignment->closure_kind, [EventScannerAssignment::CLOSURE_SECURITY, EventScannerAssignment::CLOSURE_LEGACY_UNRESOLVED], true)))) {
                throw ValidationException::withMessages(['reviewReason' => 'Review the assignment first and ensure the original closure time is available.']);
            }
            $locked->update([
                'closure_kind' => $kind,
                'routine_closed_at' => $kind === ScannerSession::CLOSURE_ROUTINE ? $locked->revoked_at : null,
            ]);
            $this->audit($locked->event, $actor, 'scanner-session-legacy-reviewed', [
                'scanner_session_id' => $locked->id, 'closure_kind' => $kind, 'reason' => $reason,
            ]);
        });
    }

    /** @return array{server_time_utc: string, time_anchor_id: string} */
    public function issueTimeAnchor(ScannerSession $session): array
    {
        // Truncate to whole milliseconds once, so the stored issued_at_ms and the
        // server_time_utc sent to the scanner are the same instant
        // (getTimestampMs() rounds, while the ".v" format truncates).
        $now = now()->utc();
        $issued = $now->copy()->setMicrosecond(intdiv($now->microsecond, 1000) * 1000);
        $id = (string) Str::uuid();
        DB::table('scanner_time_anchors')->insert([
            'id' => $id, 'scanner_session_id' => $session->id,
            'issued_at_ms' => $issued->getTimestampMs(),
        ]);

        return ['server_time_utc' => $issued->format('Y-m-d\TH:i:s.v\Z'), 'time_anchor_id' => $id];
    }

    public function validateRequest(Request $request, Event $event, bool $forSync = false, bool $allowCompleted = false, bool $refreshLifecycle = true): array
    {
        if ($refreshLifecycle) {
            $this->lifecycle->update($event);
        }
        $event->refresh();

        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (! $user || ! $token instanceof PersonalAccessToken || ! ScannerAccess::canOpenScannerSession($user, $token)) {
            return $this->deny(403, 'This token is not authorized for scanner sessions.', 'unauthorized');
        }

        $session = ScannerSession::where('event_id', $event->id)
            ->where('scanner_user_id', $user->id)
            ->where('token_id', (string) $token?->id)
            ->first();

        $deviceId = $this->requestDeviceId($request);
        $deviceHash = $deviceId !== null ? hash('sha256', $deviceId) : null;
        if ($event->isInternal() && ($user->hasRole('Super Admin (OSA)')
            || (! $session?->assignment_id && ! ScannerAccess::canAccessEvent($user, $event)))) {
            return $this->deny(403, 'Unauthorized event boundary check.', 'event_boundary');
        }

        $boundDeviceContact = $deviceHash !== null && $session?->device_fingerprint_hash
            && hash_equals($session->device_fingerprint_hash, $deviceHash);
        if ($boundDeviceContact) {
            $session->update(['last_seen_at' => now()]);
        }

        // Scans taken before a cancellation may still be uploaded.
        if ($event->status !== 'approved' && $event->status !== 'completed' && ! ($forSync && $event->isCancelled())) {
            return $this->deny(423, 'Scanner session is locked until the event proposal is approved.', 'proposal_locked');
        }

        if (! $session) {
            if (! ScannerAccess::canAccessEvent($user, $event)) {
                return $this->deny(403, 'Unauthorized event boundary check.', 'event_boundary');
            }

            return $this->deny(403, 'Scanner token does not belong to this event session.', 'event_token_mismatch');
        }

        if (! ScannerAccess::canAccessEvent($user, $event) && ! $session->assignment_id) {
            return $this->deny(403, 'Unauthorized event boundary check.', 'event_boundary');
        }

        $syncDeadline = $forSync ? $this->lifecycle->syncGraceEndsAt($event) : null;
        $routineUpload = $syncDeadline !== null && $session->allowsRoutineUpload();
        if (in_array($session->closure_kind, [ScannerSession::CLOSURE_SECURITY, ScannerSession::CLOSURE_LEGACY_UNRESOLVED], true) ||
            ($session->status === ScannerSession::STATUS_REVOKED && ! $routineUpload)) {
            return $this->deny(401, 'This scanner session has been revoked by an admin.', 'revoked');
        }

        if ($this->isExpired($session)) {
            $expired = ScannerSession::whereKey($session->id)
                ->where('status', ScannerSession::STATUS_ACTIVE)
                ->update(['status' => ScannerSession::STATUS_EXPIRED]);
            if ($expired) {
                $this->audit($event, $session->issuer, 'scanner-session-expired', [
                    'scanner_session_id' => $session->id,
                ]);
            }

            return $this->deny(401, 'Scanner session expired. Contact the administrator for this organization about scans still on the device.', 'expired');
        }

        if ($syncDeadline && now()->gt($syncDeadline)) {
            return $this->deny(401, 'Scanner sync deadline expired. Contact the administrator for this organization about scans still on the device.', 'sync_grace_closed');
        }

        $assignmentGuard = $this->validateAssignmentState($session, $forSync, $routineUpload);
        if ($assignmentGuard) {
            return $assignmentGuard;
        }

        $scope = $this->scopeForSession($session, $event);
        if (! $scope) {
            return $this->deny(403, 'This scanner session has no approved participating organization.', 'participation_scope_missing');
        }

        $scopeGuard = $this->participationScopes->runtimeGuard($scope);
        if ($scopeGuard) {
            return $this->deny($scopeGuard['status'], $scopeGuard['message'], $scopeGuard['reason']);
        }

        if (! $allowCompleted && ! $forSync && ($event->status === 'completed' || $event->lifecycle_phase === EventLifecycleService::PHASE_COMPLETED)) {
            return $this->deny(423, 'Event is completed. New scanner activity is closed.', 'event_completed');
        }

        if ($forSync && $session->closure_kind === ScannerSession::CLOSURE_ROUTINE && $deviceHash === null) {
            return $this->deny(403, 'The original scanner device is required to upload.', 'device_mismatch');
        }
        if ($deviceHash !== null) {
            if ($session->device_fingerprint_hash && ! $boundDeviceContact) {
                return $this->deny(403, 'This scanner session is already bound to another device.', 'device_mismatch');
            }

            $updates = $boundDeviceContact ? [] : ['last_seen_at' => now()];
            if (! $session->device_fingerprint_hash) {
                $updates['device_id'] = $deviceId;
                $updates['device_fingerprint_hash'] = $deviceHash;
                $updates['activated_at'] = now();
                $this->audit($event, $session->issuer, 'scanner-session-device-bound', [
                    'scanner_session_id' => $session->id,
                ]);
            } elseif (! $session->activated_at) {
                $updates['activated_at'] = now();
            }

            if ($updates !== []) {
                $session->update($updates);
            }
        } else {
            $session->update(['last_seen_at' => now()]);
        }

        return ['allowed' => true, 'session' => $session, 'scope' => $scope];
    }

    public function validateScanTimestamp(Event $event, Carbon $scannedAt, ?string $scanType = null): ?array
    {
        [$scanStart, $scanEnd] = $scanType
            ? $this->lifecycle->scanWindowForType($event, $scanType)
            : $this->lifecycle->scanWindow($event);

        if ($scanStart && $scannedAt->lt($scanStart)) {
            return match ($scanType) {
                'time_in' => $this->deny(422, 'Time-in is not available before the early check-in window.', 'time_in_window_not_open'),
                'time_out' => $this->deny(422, 'Time-out is not available before the event starts.', 'time_out_window_not_open'),
                default => $this->deny(422, 'Event has not started yet. Scanning is not available.', 'event_not_started'),
            };
        }

        if ($scanEnd && $scannedAt->gt($scanEnd)) {
            return match ($scanType) {
                'time_in' => $this->deny(422, 'Time-in is closed for this event.', 'time_in_window_closed'),
                'time_out' => $this->deny(422, 'Time-out checkout window has closed, but pending valid scans can still be synced.', 'time_out_window_closed'),
                default => $this->deny(422, 'Event has ended. New scans are disabled, but pending valid scans can still be synced.', 'event_ended'),
            };
        }

        if ($scanType) {
            $matchedSession = $this->sessionSchedules->resolveSessionForScan($event, $scannedAt, $scanType);
            if (! $matchedSession) {
                return match ($scanType) {
                    'time_in' => $this->deny(422, 'Time-in is outside the active session window.', 'session_time_in_window_closed'),
                    'time_out' => $this->deny(422, 'Time-out is outside the active session window.', 'session_time_out_window_closed'),
                    default => $this->deny(422, 'Scanning is outside the active session window.', 'session_window_closed'),
                };
            }
        }

        return null;
    }

    /**
     * @return array{day: EventDay, session: EventDaySession, window_start: Carbon, window_end: Carbon}|null
     */
    public function resolveScanSession(Event $event, Carbon $scannedAt, string $scanType): ?array
    {
        return $this->sessionSchedules->resolveSessionForScan($event, $scannedAt, $scanType);
    }

    public function requestDeviceId(Request $request): ?string
    {
        $deviceId = $request->input('device_id')
            ?? $request->header('X-Device-Id')
            ?? collect($request->input('scans', []))->pluck('device_id')->first(fn ($id) => is_string($id) && $id !== '');

        return is_string($deviceId) && $deviceId !== '' ? $deviceId : null;
    }

    public function scannerState(Event $event, ScannerSession $session): array
    {
        [$scanStart, $scanEnd] = $this->lifecycle->scanWindow($event);
        $scanWindows = $this->lifecycle->scanWindows($event);
        $scope = $this->scopeForSession($session, $event);

        return [
            'id' => $session->id,
            'assignment_id' => $session->assignment_id,
            'event_participation_scope_id' => $scope?->id,
            'participation_scope' => $this->participationScopes->scopePayload($scope),
            'label' => $session->label,
            'status' => $session->status,
            'expires_at' => $session->expires_at,
            'scan_window_start' => $scanStart?->toIso8601String(),
            'scan_window_end' => $scanEnd?->toIso8601String(),
            'time_in_window_start' => $scanWindows['time_in'][0]?->toIso8601String(),
            'time_in_window_end' => $scanWindows['time_in'][1]?->toIso8601String(),
            'time_out_window_start' => $scanWindows['time_out'][0]?->toIso8601String(),
            'time_out_window_end' => $scanWindows['time_out'][1]?->toIso8601String(),
            'event_days' => $event->eventDays()
                ->with('sessions')
                ->orderBy('date')
                ->get()
                ->map(fn ($day): array => [
                    'id' => $day->id,
                    'date' => $day->date?->toDateString(),
                    'start_time' => substr((string) $day->start_time, 0, 5),
                    'end_time' => substr((string) $day->end_time, 0, 5),
                    'sessions' => $this->sessionSchedules->sessionsForDay($day)->map(fn ($session): array => [
                        'id' => $session->id,
                        'name' => $session->name,
                        'start_time' => substr((string) $session->start_time, 0, 5),
                        'end_time' => substr((string) $session->end_time, 0, 5),
                        'required_for_attendance' => (bool) $session->required_for_attendance,
                    ])->values()->all(),
                ])
                ->values()
                ->all(),
            'sync_grace_ends_at' => $this->lifecycle->syncGraceEndsAt($event)?->toIso8601String(),
        ];
    }

    private function validateAssignmentState(ScannerSession $session, bool $forSync, bool $routineUpload): ?array
    {
        if (! $session->assignment_id) {
            return null;
        }

        $assignment = $session->assignment;
        if (! $assignment) {
            return $this->deny(401, 'Scanner assignment is no longer available.', 'assignment_missing');
        }

        if ($assignment->event_participation_scope_id && ! $session->event_participation_scope_id) {
            $session->update(['event_participation_scope_id' => $assignment->event_participation_scope_id]);
        }

        if (in_array($assignment->closure_kind, [EventScannerAssignment::CLOSURE_SECURITY, EventScannerAssignment::CLOSURE_LEGACY_UNRESOLVED], true)) {
            return $this->deny(401, 'This scanner assignment is no longer active.', 'assignment_inactive');
        }

        if ($forSync ? $assignment->isActiveForSync() : $assignment->isActive()) {
            return null;
        }

        if ($assignment->status === EventScannerAssignment::STATUS_ACTIVE && $assignment->expires_at && $assignment->expires_at->isPast()) {
            $assignment->markExpired();
        }

        if ($routineUpload) {
            return null;
        }

        return $this->deny(
            401,
            'This scanner assignment is no longer active. Contact an event admin for access.',
            'assignment_inactive'
        );
    }

    private function isExpired(ScannerSession $session): bool
    {
        return $session->status === ScannerSession::STATUS_EXPIRED
            || ($session->expires_at && now()->greaterThan($session->expires_at));
    }

    private function scopeForSession(ScannerSession $session, Event $event): ?EventParticipationScope
    {
        if ($session->event_participation_scope_id) {
            return $session->participationScope ?: EventParticipationScope::find($session->event_participation_scope_id);
        }

        if ($session->assignment?->event_participation_scope_id) {
            $session->update(['event_participation_scope_id' => $session->assignment->event_participation_scope_id]);

            return $session->assignment->participationScope
                ?: EventParticipationScope::find($session->assignment->event_participation_scope_id);
        }

        $scope = $this->participationScopes->ensureOrganizerScope($event);
        $session->update(['event_participation_scope_id' => $scope->id]);

        return $scope;
    }

    private function deny(int $status, string $message, string $reason): array
    {
        return [
            'allowed' => false,
            'status' => $status,
            'message' => $message,
            'reason' => $reason,
        ];
    }

    private function audit(Event $event, User $admin, string $action, array $details): void
    {
        AuditLog::create([
            'target_id' => $event->id,
            'admin_id' => $admin->id,
            'action' => $action,
            'details' => $details + ['event_id' => $event->id],
        ]);
    }

    private function syncGraceHours(): int
    {
        return (int) config('services.eaes.sync_grace_period_hours', 72);
    }
}
