<?php

namespace App\Services;

use App\Jobs\ResolveAttendanceJob;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\RawScan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a scan that was missed on event day (final audit M-03). The added scan carries its reason and
 * author, and goes through the normal attendance rules, so it can never set a status directly.
 */
class AttendanceCorrectionService
{
    private const DEVICE_ID = 'attendance-correction';

    public function __construct(
        private readonly ParticipationScopeService $participationScopes,
        private readonly ScannerSessionService $scannerSessions,
    ) {}

    /** @return Collection<int, EventParticipationScope> Scopes whose attendance this person may correct. */
    public function scopesFor(Event $event, User $user): Collection
    {
        if (! in_array($event->status, [Event::STATUS_APPROVED, Event::STATUS_COMPLETED], true) || $event->start_date?->isFuture()) {
            return collect();
        }

        return $event->participationScopes()->with(['event', 'organization'])->get()
            ->filter(fn (EventParticipationScope $scope): bool => $this->participationScopes->canManageScope($user, $scope)
                && ! $this->participationScopes->runtimeGuard($scope))
            ->values();
    }

    public function add(Event $event, EventParticipationScope $scope, User $student, User $actor, string $type, Carbon $time, string $reason): RawScan
    {
        if ($student->is($actor)) {
            $this->fail('student_id', 'Ask another officer to correct your own attendance.');
        }
        if (! $this->participationScopes->userBelongsToScope($student, $scope)) {
            $this->fail('student_id', "{$student->name} is not in this event's audience for {$scope->displayName()}.");
        }
        if ($time->isFuture()) {
            $this->fail('scanned_at', 'Enter a time that has already passed.');
        }
        $label = $type === 'time_in' ? 'Time-In' : 'Time-Out';
        $session = $this->scannerSessions->resolveScanSession($event, $time, $type)
            ?? $this->fail('scanned_at', "{$label} was not open at that time.");

        $scan = DB::transaction(function () use ($event, $scope, $student, $actor, $type, $time, $reason, $session, $label): RawScan {
            EventParticipationScope::whereKey($scope->id)->lockForUpdate()->firstOrFail();
            $scans = RawScan::where('event_id', $event->id)
                ->where('event_participation_scope_id', $scope->id)
                ->where('student_id', $student->id)
                ->where('event_day_id', $session['day']->id)
                ->where('event_day_session_id', $session['session']->id)
                ->orderBy('scanned_at')
                ->get();
            $timeIn = $scans->firstWhere('scan_type', 'time_in')?->scanned_at;
            $timeOut = $scans->where('scan_type', 'time_out')->whereNull('rejection_reason')->last()?->scanned_at;

            // The first Time-In and the last Time-Out count, so any other correction would do nothing.
            if ($type === 'time_in' && $timeIn?->lte($time)) {
                $this->fail('scanned_at', "{$student->name} already has a Time-In at {$timeIn->format('g:i A')} for this session.");
            }
            if ($type === 'time_out' && $timeOut?->gte($time)) {
                $this->fail('scanned_at', "{$student->name} already has a Time-Out at {$timeOut->format('g:i A')} for this session.");
            }
            if ($type === 'time_out' && ! $timeIn?->lte($time)) {
                $this->fail('scan_type', 'Add the missing Time-In first. A Time-Out needs a Time-In before it.');
            }

            $scan = RawScan::create([
                'event_id' => $event->id,
                'event_participation_scope_id' => $scope->id,
                'event_day_id' => $session['day']->id,
                'event_day_session_id' => $session['session']->id,
                'captured_by_organization_id' => $scope->organization_id ?: $event->organization_id,
                'captured_by_admin_scope' => $scope->participation_role,
                'student_id' => $student->id,
                'qr_code_value' => $student->qr_code_value ?: $student->student_id_number,
                'scan_type' => $type,
                'scanned_at' => $time,
                'server_received_at' => now(),
                'device_id' => self::DEVICE_ID,
                'manual_entry' => true,
                'dedup_key' => self::DEVICE_ID.'-'.Str::uuid(),
                'correction_reason' => $reason,
                'corrected_by' => $actor->id,
            ]);
            $this->audit($scan, $actor, 'attendance-correction-added', $reason, $label);

            return $scan;
        });

        ResolveAttendanceJob::dispatch($event->id, [$student->id], $scope->id)->afterCommit();

        return $scan;
    }

    /** Removes an added scan. Scans captured by a phone can never be removed here. */
    public function undo(RawScan $scan, User $actor): void
    {
        DB::transaction(function () use ($scan, $actor): void {
            EventParticipationScope::whereKey($scan->event_participation_scope_id)->lockForUpdate()->firstOrFail();
            $scan = RawScan::whereNotNull('correction_reason')->findOrFail($scan->id);
            $this->audit($scan, $actor, 'attendance-correction-removed', $scan->correction_reason, $scan->scan_type === 'time_in' ? 'Time-In' : 'Time-Out');

            // The record is rebuilt from the scans that remain.
            $this->record($scan->event, $scan->participationScope, $scan->student_id, $scan->event_day_id, $scan->event_day_session_id)->delete();
            $scan->delete();
        });

        ResolveAttendanceJob::dispatch($scan->event_id, [$scan->student_id], $scan->event_participation_scope_id)->afterCommit();
    }

    private function record(Event $event, EventParticipationScope $scope, string $studentId, string $dayId, ?string $sessionId)
    {
        return AttendanceRecord::where('event_id', $event->id)
            ->where('event_participation_scope_id', $scope->id)
            ->where('student_id', $studentId)
            ->where('event_day_id', $dayId)
            ->where('event_day_session_id', $sessionId);
    }

    private function audit(RawScan $scan, User $actor, string $action, string $reason, string $label): void
    {
        AuditLog::create([
            'target_id' => $scan->event_id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => [
                'raw_scan_id' => $scan->id,
                'student_id' => $scan->student_id,
                'event_participation_scope_id' => $scan->event_participation_scope_id,
                'scan' => $label,
                'time' => $scan->scanned_at->toDateTimeString(),
                'reason' => $reason,
            ],
        ]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
