<?php

namespace App\Services;

use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use App\Models\ScannerSession;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class EventLifecycleService
{
    public const PHASE_SCHEDULED = 'scheduled';

    public const PHASE_ACTIVE = 'active';

    public const PHASE_ENDED = 'ended';

    public const PHASE_EVALUATION_OPEN = 'evaluation_open';

    public const PHASE_EVALUATION_CLOSED = 'evaluation_closed';

    public const PHASE_PROCESSING = 'processing';

    public const PHASE_COMPLETED = 'completed';

    /**
     * Reader-facing phase names. "Processing" told reviewers nothing: the phase means evaluation has closed
     * but attendance is still being resolved (pending links, unlinked or unprocessed scans, open scanner sessions).
     */
    public static function phaseLabel(?string $phase): string
    {
        return match ($phase ?? self::PHASE_SCHEDULED) {
            self::PHASE_ACTIVE => 'In progress',
            self::PHASE_PROCESSING => 'Resolving attendance',
            default => str($phase ?? self::PHASE_SCHEDULED)->replace('_', ' ')->title()->toString(),
        };
    }

    public function __construct(
        private readonly EventSessionScheduleService $sessionSchedules,
        private readonly EmailDeliveryService $emails,
    ) {}

    public function update(Event $event, ?Carbon $now = null): bool
    {
        $event->loadMissing('eventDays');
        $now ??= now();

        $oldPhase = $event->lifecycle_phase ?: self::PHASE_SCHEDULED;
        $newPhase = $this->determinePhase($event, $now);

        $updates = [];
        if ($oldPhase !== $newPhase) {
            $updates['lifecycle_phase'] = $newPhase;
        }

        $evaluationOpen = $newPhase === self::PHASE_EVALUATION_OPEN;
        if ((bool) $event->evaluation_open !== $evaluationOpen) {
            $updates['evaluation_open'] = $evaluationOpen;
        }

        if ($event->status === 'approved' && $newPhase === self::PHASE_COMPLETED) {
            $updates['status'] = 'completed';
        }

        if ($updates === []) {
            return false;
        }

        $event->forceFill($updates)->save();
        $this->audit($event, 'event-lifecycle-phase-changed', [
            'from' => $oldPhase,
            'to' => $newPhase,
        ]);

        if ($newPhase === self::PHASE_COMPLETED) {
            $this->audit($event, 'event-marked-completed', ['event_id' => $event->id]);
        }

        if ($oldPhase !== $newPhase && $evaluationOpen && $this->emails->enabled()
            && ($closesAt = $this->evaluationClosesAt($event))
            && $this->emails->enqueueEvaluation($event, $closesAt, $now)) {
            $this->emails->dispatchAfterCommit();
        }

        return true;
    }

    public function determinePhase(Event $event, ?Carbon $now = null): string
    {
        $now ??= now();

        if ($event->status !== 'approved' && $event->status !== 'completed') {
            return $event->lifecycle_phase ?: self::PHASE_SCHEDULED;
        }

        [$firstStart, $finalEnd] = $this->eventBounds($event);
        if (! $firstStart || ! $finalEnd) {
            return self::PHASE_SCHEDULED;
        }

        $evaluationClosesAt = $this->evaluationDeadline($finalEnd);

        if ($now->lt($firstStart)) {
            return self::PHASE_SCHEDULED;
        }

        if ($this->isWithinAnyEventDay($event->eventDays, $now)) {
            return self::PHASE_ACTIVE;
        }

        if ($now->lt($finalEnd)) {
            return self::PHASE_SCHEDULED;
        }

        if (! $event->isInternal() && $now->lt($evaluationClosesAt)) {
            return self::PHASE_EVALUATION_OPEN;
        }

        $this->expirePastDueScannerSessions($event, $now);

        if (! $this->completionRequirementsSatisfied($event, $now)) {
            return self::PHASE_PROCESSING;
        }

        return self::PHASE_COMPLETED;
    }

    public function eventBounds(Event $event): array
    {
        $event->loadMissing('eventDays.sessions');
        $days = $event->eventDays->sortBy('date')->values();

        if ($days->isEmpty()) {
            return [null, null];
        }

        $starts = $days->flatMap(fn ($day) => $this->sessionSchedules->sessionsForDay($day)
            ->map(fn ($session) => $this->eventDayDateTime($day->date, $session->start_time)));
        $ends = $days->flatMap(fn ($day) => $this->sessionSchedules->sessionsForDay($day)
            ->map(fn ($session) => $this->eventDayDateTime($day->date, $session->end_time)));

        return [$starts->min(), $ends->max()];
    }

    public function evaluationClosesAt(Event $event): ?Carbon
    {
        if ($event->isInternal()) {
            return null;
        }

        [, $finalEnd] = $this->eventBounds($event);

        return $finalEnd ? $this->evaluationDeadline($finalEnd) : null;
    }

    public function scanWindow(Event $event): array
    {
        $windows = $this->scanWindows($event);

        return [
            $windows['time_in'][0],
            $windows['time_out'][1],
        ];
    }

    public function scanWindowForType(Event $event, string $scanType): array
    {
        $windows = $this->scanWindows($event);

        return $windows[$scanType] ?? $this->scanWindow($event);
    }

    public function scanWindows(Event $event): array
    {
        [$firstStart, $finalEnd] = $this->eventBounds($event);
        $earlyCheckinMinutes = (int) config('services.eaes.scan_early_checkin_buffer_min', 60);
        $checkoutGraceMinutes = (int) config('services.eaes.checkout_grace_period_min', 60);

        return [
            'time_in' => [
                $firstStart?->copy()->subMinutes($earlyCheckinMinutes),
                $finalEnd?->copy(),
            ],
            'time_out' => [
                $firstStart?->copy(),
                $finalEnd?->copy()->addMinutes($checkoutGraceMinutes),
            ],
        ];
    }

    public function syncGraceEndsAt(Event $event): ?Carbon
    {
        [, $finalEnd] = $this->eventBounds($event);

        return $finalEnd?->copy()->addHours((int) config('services.eaes.sync_grace_period_hours', 72));
    }

    /** When scans that nobody linked or flagged stop holding the event open. They can still be linked later. */
    public function unlinkedScanReviewEndsAt(Event $event): ?Carbon
    {
        [, $finalEnd] = $this->eventBounds($event);

        return $finalEnd?->copy()->addDays((int) config('services.eaes.unlinked_scan_review_days', 14));
    }

    public function completionRequirementsSatisfied(Event $event, ?Carbon $now = null): bool
    {
        $reviewEndsAt = $this->unlinkedScanReviewEndsAt($event);
        $reviewOpen = ! $reviewEndsAt || ($now ?? now())->lt($reviewEndsAt);

        $unprocessedScans = RawScan::where('event_id', $event->id)
            ->whereNotNull('student_id')
            ->whereNull('processed_at')
            ->exists();

        $activeSessions = $event->scannerSessions()
            ->where('status', ScannerSession::STATUS_ACTIVE)
            ->exists();

        return ! $unprocessedScans && ! $activeSessions && ! ($reviewOpen && $this->hasUndecidedScans($event));
    }

    /** Unlinked scans that are neither linked to a student nor flagged as not belonging to one. */
    private function hasUndecidedScans(Event $event): bool
    {
        return PendingStudentLink::where('event_id', $event->id)->where('status', 'pending')->exists()
            || RawScan::where('event_id', $event->id)
                ->whereNull('student_id')
                ->whereNotExists(fn ($flagged) => $flagged->from('pending_student_links')
                    ->whereColumn('pending_student_links.event_id', 'raw_scans.event_id')
                    ->whereColumn('pending_student_links.qr_code_value', 'raw_scans.qr_code_value')
                    ->where('pending_student_links.status', 'flagged')
                    ->where(fn ($scope) => $scope->whereNull('pending_student_links.event_participation_scope_id')
                        ->orWhereColumn('pending_student_links.event_participation_scope_id', 'raw_scans.event_participation_scope_id')))
                ->exists();
    }

    private function isWithinAnyEventDay(Collection $days, Carbon $now): bool
    {
        return $days->contains(function ($day) use ($now): bool {
            $start = $this->eventDayDateTime($day->date, $day->start_time);
            $end = $this->eventDayDateTime($day->date, $day->end_time);

            return $now->betweenIncluded($start, $end);
        });
    }

    private function eventDayDateTime(Carbon $date, string $time): Carbon
    {
        return Carbon::parse(
            $date->toDateString().' '.$time,
            config('services.eaes.event_timezone', 'Asia/Manila')
        );
    }

    private function expirePastDueScannerSessions(Event $event, Carbon $now): void
    {
        $event->scannerSessions()
            ->where('status', ScannerSession::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now)
            ->get()
            ->each(function (ScannerSession $session) use ($now): void {
                $expired = ScannerSession::whereKey($session->id)
                    ->where('status', ScannerSession::STATUS_ACTIVE)
                    ->where('expires_at', '<', $now)
                    ->update(['status' => ScannerSession::STATUS_EXPIRED]);
                if ($expired) {
                    $this->audit($session->event, 'scanner-session-expired', [
                        'scanner_session_id' => $session->id,
                    ]);
                }
            });
    }

    private function evaluationDeadline(Carbon $finalEnd): Carbon
    {
        return $finalEnd->copy()->addHours((int) config('services.eaes.evaluation_window_hours', 24));
    }

    private function audit(Event $event, string $action, array $details): void
    {
        $adminId = $event->organization?->adminAssignments()
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->orderByDesc('is_primary_admin')
            ->orderByDesc('approved_at')
            ->first()?->user_id
            ?? $event->rawScans()->whereNotNull('scanner_user_id')->first()?->scanner_user_id;

        if (! $adminId) {
            return;
        }

        AuditLog::create([
            'target_id' => $event->id,
            'admin_id' => $adminId,
            'action' => $action,
            'details' => $details + ['event_id' => $event->id],
        ]);
    }
}
