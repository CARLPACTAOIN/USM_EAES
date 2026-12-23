<?php

namespace App\Jobs;

use App\Models\AttendanceRecord;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\RawScan;
use App\Models\User;
use App\Services\EventAnalyticsCache;
use App\Services\EventSessionScheduleService;
use App\Services\ParticipationScopeService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ResolveAttendanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Unlimited, because every wait for another batch of the same event counts as an attempt.
     * A retryUntil() deadline would instead drop batches after a long worker outage.
     */
    public int $tries = 0;

    /** Real errors still stop the job. */
    public int $maxExceptions = 3;

    public int $timeout = 120;

    /** @var array<int, int> */
    public array $backoff = [5, 30, 90];

    protected string $eventId;

    /** @var array<int, string> */
    protected array $studentIds;

    protected ?string $eventParticipationScopeId;

    /**
     * Create a new job instance.
     *
     * @param  array<int, string>  $studentIds
     */
    public const TIME_OUT_BEFORE_TIME_IN = 'time_out_before_time_in';

    public function __construct(string $eventId, array $studentIds, ?string $eventParticipationScopeId = null)
    {
        $this->onQueue('attendance');
        $this->eventId = $eventId;
        $this->studentIds = $studentIds;
        $this->eventParticipationScopeId = $eventParticipationScopeId;
    }

    /**
     * @return array<int, WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->overlapKey()))
                ->releaseAfter(5)
                ->expireAfter(180),
        ];
    }

    public function handle(
        EventAnalyticsCache $analyticsCache,
        ?EventSessionScheduleService $sessionSchedules = null,
        ?ParticipationScopeService $participationScopesService = null
    ): void {
        $sessionSchedules ??= app(EventSessionScheduleService::class);
        $participationScopesService ??= app(ParticipationScopeService::class);

        if (empty($this->studentIds)) {
            return;
        }

        $eventId = $this->eventId;
        $studentIds = collect($this->studentIds)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
        $eventParticipationScopeId = $this->eventParticipationScopeId;

        // Fetch event parameters
        $event = Event::with(['eventDays.sessions', 'participationScopes'])->findOrFail($eventId);
        $eventDays = $event->eventDays;
        $participationScopes = $event->participationScopes->keyBy('id');

        DB::transaction(function () use ($eventId, $studentIds, $event, $eventDays, $eventParticipationScopeId, $participationScopes, $sessionSchedules, $participationScopesService): void {
            if ($eventParticipationScopeId) {
                EventParticipationScope::query()
                    ->whereKey($eventParticipationScopeId)
                    ->lockForUpdate()
                    ->firstOrFail();
            } else {
                Event::query()
                    ->whereKey($eventId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            // Acquire locks on affected rows to avoid write collisions
            AttendanceRecord::where('event_id', $eventId)
                ->whereIn('student_id', $studentIds)
                ->when($eventParticipationScopeId, fn ($query) => $query->where('event_participation_scope_id', $eventParticipationScopeId))
                ->lockForUpdate()
                ->get();

            // Fetch all raw scans for these students on this event
            $rawScans = RawScan::where('event_id', $eventId)
                ->whereIn('student_id', $studentIds)
                ->when($eventParticipationScopeId, fn ($query) => $query->where('event_participation_scope_id', $eventParticipationScopeId))
                ->orderBy('scanned_at', 'asc')
                ->get()
                ->groupBy(function (RawScan $scan) {
                    return $scan->student_id.'_'.($scan->event_participation_scope_id ?? '');
                });

            foreach ($studentIds as $studentId) {
                $student = User::find($studentId);

                $scopeKeys = $eventParticipationScopeId
                    ? [$studentId.'_'.$eventParticipationScopeId]
                    : $rawScans->keys()
                        ->filter(fn (string $key) => str_starts_with($key, $studentId.'_'))
                        ->values()
                        ->all();

                foreach ($scopeKeys as $scopeKey) {
                    $studentScans = $rawScans->get($scopeKey, collect());

                    if ($studentScans->isEmpty()) {
                        continue;
                    }

                    $scopeId = $studentScans->first()?->event_participation_scope_id;
                    $scope = $scopeId ? $participationScopes->get($scopeId) : null;

                    // Resolve participant eligibility against active School Year scope
                    $isEligible = true;
                    if ($student && $scope) {
                        $isEligible = $participationScopesService->userBelongsToScope($student, $scope);
                    } elseif ($student && ! $scope && $event->organization_id) {
                        $organizerScope = $participationScopesService->ensureOrganizerScope($event);
                        $isEligible = $participationScopesService->userBelongsToScope($student, $organizerScope);
                    }

                    if (! $isEligible) {
                        AttendanceRecord::where('event_id', $eventId)
                            ->where('student_id', $studentId)
                            ->when($scopeId, fn ($q) => $q->where('event_participation_scope_id', $scopeId))
                            ->delete();

                        RawScan::where('event_id', $eventId)
                            ->where('student_id', $studentId)
                            ->when($scopeId, fn ($query) => $query->where('event_participation_scope_id', $scopeId))
                            ->whereNull('processed_at')
                            ->update(['processed_at' => now()]);

                        continue;
                    }

                    // Group student scans by matching event-day session.
                    $scansBySession = [];
                    foreach ($studentScans as $scan) {
                        $matchedSession = $scan->event_day_session_id
                            ? null
                            : $sessionSchedules->resolveSessionForScan($event, Carbon::parse($scan->scanned_at), $scan->scan_type);

                        $dayId = $scan->event_day_id ?: ($matchedSession['day']->id ?? null);
                        $sessionId = $scan->event_day_session_id ?: ($matchedSession['session']->id ?? null);

                        if ($dayId) {
                            $scansBySession[$dayId.'_'.($sessionId ?? '')][] = $scan;
                        }
                    }

                    // Process EILO per session, using one implicit full-day session for legacy rows.
                    foreach ($eventDays as $day) {
                        foreach ($sessionSchedules->sessionsForDay($day) as $session) {
                            $sessionKey = $day->id.'_'.($session->id ?? '');
                            $sessionScans = collect($scansBySession[$sessionKey] ?? []);

                            $timeInScan = $sessionScans->where('scan_type', 'time_in')->first();

                            // Owner decision O-01 (2026-12-13): a Time-Out with no Time-In at or before
                            // it is rejected and kept in the raw scan log. The check runs on every
                            // resolution (PRD 5.1 out-of-order arrivals), so a Time-In uploaded later,
                            // e.g. from another scanner, restores the Time-Out.
                            $timeOutScans = $sessionScans->where('scan_type', 'time_out');
                            $beforeTimeIn = fn (RawScan $scan): bool => ! $timeInScan
                                || Carbon::parse($scan->scanned_at)->lt(Carbon::parse($timeInScan->scanned_at));
                            foreach ($timeOutScans as $scan) {
                                $reason = $beforeTimeIn($scan) ? self::TIME_OUT_BEFORE_TIME_IN : null;
                                if ($reason !== $scan->rejection_reason
                                    && ($reason !== null || $scan->rejection_reason === self::TIME_OUT_BEFORE_TIME_IN)) {
                                    $scan->update(['rejection_reason' => $reason]);
                                }
                            }
                            $timeOutScan = $timeOutScans->reject($beforeTimeIn)->last();

                            $timeIn = $timeInScan ? Carbon::parse($timeInScan->scanned_at) : null;
                            $timeOut = $timeOutScan ? Carbon::parse($timeOutScan->scanned_at) : null;

                            // If neither time_in nor time_out exists, skip creating/updating records for this session.
                            if (! $timeIn && ! $timeOut) {
                                continue;
                            }

                            // 1. Calculate official punctuality status from organizer policy, or scope fallback.
                            $attendanceStatus = 'absent';
                            $scope = $scopeId ? $participationScopes->get($scopeId) : null;
                            $lateCutoffMinutes = $event->lateCutoffMinutesFor($scope);

                            if ($timeIn) {
                                // Compare time portion
                                $scanTime = Carbon::createFromTimeString($timeIn->format('H:i:s'));
                                $sessionStartTime = Carbon::createFromTimeString($session->start_time);
                                $diffInMinutes = $sessionStartTime->diffInMinutes($scanTime, false); // Negative if early

                                if ($diffInMinutes <= 0) {
                                    $attendanceStatus = 'present_on_time';
                                } elseif ($diffInMinutes <= $lateCutoffMinutes) {
                                    $attendanceStatus = 'late';
                                } else {
                                    $attendanceStatus = 'late_cutoff';
                                }
                            }

                            // 2. Calculate Left-Early anomaly
                            $leftEarly = false;
                            if ($timeOut) {
                                $scanTimeOut = Carbon::createFromTimeString($timeOut->format('H:i:s'));
                                $sessionEndTime = Carbon::createFromTimeString($session->end_time);

                                // If they scan out earlier than end_time minus buffer threshold
                                $cutoffTime = $sessionEndTime->copy()->subMinutes($event->left_early_buffer_min);
                                if ($scanTimeOut->lt($cutoffTime)) {
                                    $leftEarly = true;
                                }
                            }

                            $completionStatus = $timeIn && $timeOut && ! $leftEarly ? 'complete' : 'partial';

                            // 3. Upsert Canonical Attendance Record
                            AttendanceRecord::updateOrCreate(
                                [
                                    'event_id' => $eventId,
                                    'event_participation_scope_id' => $scopeId,
                                    'event_day_id' => $day->id,
                                    'event_day_session_id' => $session->id,
                                    'student_id' => $studentId,
                                ],
                                [
                                    'time_in' => $timeIn,
                                    'time_out' => $timeOut,
                                    'society_status' => $attendanceStatus,
                                    'competition_status' => $attendanceStatus,
                                    'left_early' => $leftEarly,
                                    'completion_status' => $completionStatus,
                                ]
                            );

                            // Also, update the raw scans to associate them with the event_day/session ids if not done yet.
                            foreach ([$timeInScan, $timeOutScan] as $scan) {
                                if (! $scan) {
                                    continue;
                                }

                                $updates = [];
                                if (empty($scan->event_day_id)) {
                                    $updates['event_day_id'] = $day->id;
                                }
                                if (empty($scan->event_day_session_id) && $session->id) {
                                    $updates['event_day_session_id'] = $session->id;
                                }
                                if ($updates !== []) {
                                    $scan->update($updates);
                                }
                            }
                        }
                    }
                }

                RawScan::where('event_id', $eventId)
                    ->where('student_id', $studentId)
                    ->when($eventParticipationScopeId, fn ($query) => $query->where('event_participation_scope_id', $eventParticipationScopeId))
                    ->whereNull('processed_at')
                    ->update(['processed_at' => now()]);
            }
        });

        $analyticsCache->invalidateEvent($eventId);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Attendance resolution job failed.', [
            'event_id' => $this->eventId,
            'event_participation_scope_id' => $this->eventParticipationScopeId,
            'exception_class' => $exception ? $exception::class : null,
        ]);
    }

    private function overlapKey(): string
    {
        return 'attendance-resolution:'.$this->eventId.':'.($this->eventParticipationScopeId ?? 'legacy');
    }
}
