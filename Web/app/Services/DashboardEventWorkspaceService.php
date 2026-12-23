<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventParticipationScope;
use App\Models\SchoolYear;
use App\Models\User;
use App\Support\AdminScope;
use App\Support\EvaluationQuestions;
use App\Support\EventEvaluationForm;
use App\Support\EventReportAccess;
use App\Support\EventTenantScope;
use Carbon\Carbon;

class DashboardEventWorkspaceService
{
    public function __construct(
        private readonly AdminScopeService $adminScopes,
        private readonly ParticipationScopeService $participationScopes,
        private readonly EventLifecycleService $lifecycles
    ) {}

    public function eventsFor(User $user, string $workspace, ?string $status = null, ?string $search = null, int $perPage = 15, ?string $schoolYearId = null)
    {
        $query = $this->baseEventQuery();
        $workspace = $workspace === 'participating' ? 'participating' : 'organized';

        $this->applyListScope($query, $user, $workspace, $schoolYearId);

        if (filled($status)) {
            $query->where('status', $status);
        }

        $search = trim((string) $search);
        if ($search !== '') {
            $searchTerm = "%{$search}%";

            $query->where(function ($searchQuery) use ($searchTerm): void {
                $searchQuery
                    ->whereLike('title', $searchTerm)
                    ->orWhereLike('proposal_category', $searchTerm)
                    ->orWhereHas('organization', function ($organizationQuery) use ($searchTerm): void {
                        $organizationQuery
                            ->whereLike('name', $searchTerm)
                            ->orWhereLike('acronym', $searchTerm);
                    });
            });
        }

        $events = $query->latest()->orderByDesc('id')->paginate($this->normalizePerPage($perPage));

        if (! $schoolYearId || $user->hasEffectiveOsaAuthority()) {
            $this->ensureOrganizerScopesForDashboard($events->getCollection());
        }
        $this->annotateEventsForDashboard($events->getCollection(), $user, $workspace);

        return $events;
    }

    public function eventForWorkspace(User $user, string $workspace, string $eventId): Event
    {
        $workspace = $workspace === 'participating' ? 'participating' : 'organized';
        $event = $this->findWorkspaceEvent($user, $workspace, $eventId);
        abort_unless($event, 404);

        $events = collect([$event]);

        $this->ensureOrganizerScopesForDashboard($events);
        $this->annotateEventsForDashboard($events, $user, $workspace);

        return $event;
    }

    // The list and its dialogs still backfill organizer scopes for older records.
    public function eventForWorkspacePage(User $user, string $workspace, string $eventId): ?Event
    {
        $event = $workspace === 'participating'
            ? $this->baseEventQuery()->visibleTo(null)->where('status', '!=', Event::STATUS_DRAFT)->find($eventId)
            : $this->findWorkspaceEvent($user, $workspace, $eventId);

        if ($event) {
            $this->annotateEventsForDashboard(collect([$event]), $user, $workspace);
        }

        return $workspace === 'participating' && $event?->participationScopes->isEmpty() ? null : $event;
    }

    private function findWorkspaceEvent(User $user, string $workspace, string $eventId): ?Event
    {
        $query = $this->baseEventQuery();

        if ($workspace === 'participating') {
            $this->applyParticipatingEventScope($query, $user);
        } else {
            $this->applyEventTenantScope($query, $user);
        }

        return $query->find($eventId);
    }

    public function actionsFor(Event $event, User $user, bool $isParticipatingWorkspace): array
    {
        $currentAdminScope = $this->adminScopes->forUser($user);
        $eventScopes = $event->participationScopes;
        $organizerScope = $eventScopes
            ->firstWhere('participation_role', EventParticipationScope::ROLE_ORGANIZER);
        $revisionNote = $organizerScope?->review_remarks;
        $participantScopes = $eventScopes
            ->where('participation_role', EventParticipationScope::ROLE_PARTICIPANT)
            ->values();
        $primaryParticipantScope = $isParticipatingWorkspace ? $participantScopes->first() : null;
        $participantPpaScope = $isParticipatingWorkspace ? $participantScopes->firstWhere('current_admin_can_open_ppa', true) : null;
        $approvedScopes = $eventScopes
            ->filter(fn ($scope) => $scope->status === 'active' && (! $scope->ppa_required || in_array($scope->ppa_status, ['approved', 'not_required'], true)));
        $approvedScopeCount = $approvedScopes->count();
        $managedScannerScopes = $eventScopes->where('current_admin_can_manage_scope', true);
        $hasScannerHistory = $event->status !== 'draft'
            && $event->scannerAssignments->concat($event->scannerSessions)->contains(
                fn ($scanner) => $managedScannerScopes->contains('id', $scanner->event_participation_scope_id)
            );
        $hasAssignableScannerScope = in_array($event->status, ['approved', 'completed'], true)
            && $approvedScopes->contains('current_admin_can_manage_scope', true);
        $participantScopeCount = $participantScopes->count();
        $hasEventBoundary = $currentAdminScope?->canAccessEvent($event) ?? false;
        $isEventOrganizerAdmin = ! $isParticipatingWorkspace
            && $hasEventBoundary
            && $user->can('create-proposals')
            && $currentAdminScope?->organizationId
            && $event->organization_id === $currentAdminScope->organizationId;
        $canEditProposal = $isEventOrganizerAdmin && in_array($event->status, ['draft', 'revision_requested'], true);
        $canViewScopeRegister = ! $isParticipatingWorkspace && ($hasEventBoundary || $managedScannerScopes->isNotEmpty());
        $canUseAttendanceRules = ! $user->hasEffectiveOsaAuthority()
            && ($isParticipatingWorkspace
                ? $managedScannerScopes->isNotEmpty()
                : $isEventOrganizerAdmin && ($hasEventBoundary || $managedScannerScopes->isNotEmpty()));

        $needsRevisionAttention = $canEditProposal && $event->status === 'revision_requested';
        $attendanceRulesMissing = ! $event->attendance_policy_locked && $event->event_late_cutoff_min === null && in_array($event->status, ['draft', 'revision_requested', 'submitted', 'approved'], true);
        $needsRulesAttention = ! $event->isInternal() && $canUseAttendanceRules && $attendanceRulesMissing
            && (! $isParticipatingWorkspace || $managedScannerScopes->contains(fn (EventParticipationScope $scope): bool => $scope->late_cutoff_min === null));
        $isOsa = $user->hasEffectiveOsaAuthority();
        $canAcknowledge = ! $isOsa && ! $event->isCancelled() && $primaryParticipantScope?->current_admin_owns_scope && ! $primaryParticipantScope->invitation_acknowledged_at;
        $canUseScanners = ! $isOsa && $user->can('assign-scanners-own') && ($hasScannerHistory || $hasAssignableScannerScope);
        $canViewResults = ! $isParticipatingWorkspace && in_array($event->status, ['approved', 'completed'], true);

        return compact(
            'revisionNote', 'primaryParticipantScope', 'participantPpaScope', 'approvedScopeCount',
            'participantScopeCount', 'isEventOrganizerAdmin', 'canEditProposal', 'canUseAttendanceRules',
            'attendanceRulesMissing', 'needsRevisionAttention', 'needsRulesAttention', 'canAcknowledge',
            'canUseScanners', 'canViewResults', 'canViewScopeRegister',
        );
    }

    public function eventSummary(Event $event): array
    {
        $target = $event->target_demographics ?? [];
        $budget = $event->budget_allocations ?? [];
        $packet = $event->canonicalPpaPacket;
        $organizerName = $packet?->proponent_organization ?: ($event->organization_name_snapshot ?: $event->organization?->name);
        $startDate = $packet?->start_date ?? $event->start_date;
        $endDate = $packet?->end_date ?? $event->end_date;
        $locationType = $packet?->location_type ?? $event->location_type;
        $location = $packet?->location_details ?: ($event->location_details ?: $event->venue?->displayName());
        $formatScheduleValue = function ($value, string $format): string {
            if (blank($value)) {
                return 'N/A';
            }

            try {
                return Carbon::parse($value)->format($format);
            } catch (\Throwable) {
                return 'N/A';
            }
        };
        $materializedDays = $event->eventDays->map(fn ($day) => [
            'date' => $day->date?->toDateString(),
            'start_time' => $day->start_time,
            'end_time' => $day->end_time,
        ])->all();
        $eventDays = collect($target['event_days'] ?? ($materializedDays ?: data_get($packet?->schedule_summary, 'event_days', [])))
            ->sortBy('date')->values();
        $eventDaysSummary = $eventDays
            ->map(function ($day, $index) use ($formatScheduleValue) {
                $date = $formatScheduleValue($day['date'] ?? null, 'M d, Y');
                $start = $formatScheduleValue($day['start_time'] ?? null, 'g:i A');
                $end = $formatScheduleValue($day['end_time'] ?? null, 'g:i A');

                return 'D'.($index + 1).": $date $start - $end";
            })
            ->implode(' | ');
        $eventStartTime = $formatScheduleValue($eventDays->first()['start_time'] ?? null, 'g:i A');
        $eventEndTime = $formatScheduleValue($eventDays->last()['end_time'] ?? null, 'g:i A');
        $scheduleSummary = ($startDate?->format('M d, Y') ?? 'N/A')
            .(($endDate && $startDate && $endDate->ne($startDate)) ? ' - '.$endDate->format('M d, Y') : '');
        $eventEvaluationQuestions = EventEvaluationForm::proposedQuestions($event);
        $evaluationQuestions = collect($eventEvaluationQuestions)
            ->map(fn ($question) => $question['label'].($question['description'] ? ' - '.$question['description'] : '').' ('.($question['type'] === EvaluationQuestions::TYPE_OPEN_ENDED ? 'open-ended' : 'Likert scale').($question['required'] ? '' : ', optional').')')
            ->all();
        $budgetAmount = $packet?->budget_cost ?? ($budget['budget_cost'] ?? null);
        $budgetCost = filled($budgetAmount)
            ? 'PHP '.number_format((float) $budgetAmount, 2)
            : 'N/A';

        return compact(
            'target', 'budget', 'packet', 'organizerName',
            'startDate', 'endDate', 'locationType', 'location',
            'eventDays', 'eventDaysSummary', 'eventStartTime', 'eventEndTime',
            'scheduleSummary', 'evaluationQuestions', 'budgetCost',
        );
    }

    public function refreshLifecycleForDashboard(User $user): void
    {
        $today = Carbon::now(config('services.eaes.event_timezone', 'Asia/Manila'))->toDateString();
        $seenEventIds = [];

        foreach (['organized', 'participating'] as $workspace) {
            $query = Event::query()
                ->with(['eventDays', 'organization'])
                ->whereIn('status', ['approved', 'completed'])
                ->whereDate('start_date', '<=', $today)
                ->where(function ($lifecycleQuery): void {
                    $lifecycleQuery
                        ->whereNull('lifecycle_phase')
                        ->orWhere('lifecycle_phase', '!=', EventLifecycleService::PHASE_COMPLETED)
                        ->orWhere('status', 'approved');
                });

            if ($workspace === 'participating') {
                $this->applyParticipatingEventScope($query, $user);
            } else {
                $this->applyEventTenantScope($query, $user);
            }

            $query->chunkById(100, function ($events) use (&$seenEventIds): void {
                foreach ($events as $event) {
                    if (isset($seenEventIds[$event->id])) {
                        continue;
                    }

                    $seenEventIds[$event->id] = true;
                    $this->lifecycles->update($event);
                }
            });
        }
    }

    public function countsFor(User $user, ?string $schoolYearId = null): array
    {
        $organized = Event::query();
        $this->applyListScope($organized, $user, 'organized', $schoolYearId);

        $participating = Event::query();
        $this->applyListScope($participating, $user, 'participating', $schoolYearId);

        return [
            'organized' => $organized->count(),
            'participating' => $participating->count(),
        ];
    }

    public function historicalSchoolYearsFor(User $user)
    {
        $activeYear = SchoolYear::active();

        if (! $activeYear || $user->hasEffectiveOsaAuthority()) {
            return collect();
        }

        return SchoolYear::query()->where('status', SchoolYear::STATUS_CLOSED)
            ->whereIn('id', Event::query()->visibleTo(null)->select('school_year_id')
                ->whereIn('organization_id', EventReportAccess::historicalOrganizationIds($user, $activeYear))
                ->where('status', '!=', Event::STATUS_DRAFT))
            ->latest('starts_on')->get(['id', 'label']);
    }

    public function currentScopeFor(User $user): ?AdminScope
    {
        return $this->adminScopes->forUser($user);
    }

    public function statusFiltersFor(User $user): array
    {
        return $user->hasEffectiveOsaAuthority()
            ? [Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW, Event::STATUS_REVISION_REQUESTED, Event::STATUS_APPROVED, Event::STATUS_REJECTED, Event::STATUS_CANCELLED, Event::STATUS_COMPLETED]
            : [Event::STATUS_DRAFT, Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW, Event::STATUS_REVISION_REQUESTED, Event::STATUS_APPROVED, Event::STATUS_REJECTED, Event::STATUS_CANCELLED, Event::STATUS_COMPLETED];
    }

    private function baseEventQuery()
    {
        return Event::with([
            'organization',
            'schoolYear',
            'canonicalPpaPacket',
            'venue',
            'permitVersions.approver',
            'eventDays',
            'evaluationFormVersion',
            'parentEvent.organization',
            'workflowRun',
            'participationScopes.organization',
            'participationScopes.college',
            'participationScopes.delegatedOrganization',
            'participationScopes.currentPermitVersion',
            'scannerSessions' => function ($query): void {
                $query->with(['scannerUser', 'participationScope.organization'])
                    ->withCount([
                        'rawScans as pending_scans_count' => fn ($query) => $query->whereNull('processed_at'),
                        'rawScans as synced_scans_count',
                        'rawScans as failed_scans_count' => fn ($query) => $query->whereNotNull('rejection_reason'),
                    ])
                    ->latest();
            },
            'scannerAssignments' => function ($query): void {
                $query->with(['participationScope.organization', 'scannerUser.organization', 'assignedBy', 'revokedBy', 'scannerSessions'])
                    ->latest();
            },
        ]);
    }

    private function applyListScope($query, User $user, string $workspace, ?string $schoolYearId): void
    {
        $isOsa = $user->hasEffectiveOsaAuthority();
        $activeYear = $isOsa ? null : SchoolYear::active();

        if (! $isOsa && $schoolYearId && $workspace === 'organized') {
            $hostIds = $activeYear ? EventReportAccess::historicalOrganizationIds($user, $activeYear) : [];
            $query->visibleTo(null)->where('school_year_id', $schoolYearId)
                ->whereHas('schoolYear', fn ($year) => $year->where('status', SchoolYear::STATUS_CLOSED))
                ->whereIn('organization_id', $hostIds)
                ->where('status', '!=', Event::STATUS_DRAFT);

            return;
        }

        if ($workspace === 'participating') {
            $this->applyParticipatingEventScope($query, $user);
        } else {
            $this->applyEventTenantScope($query, $user);
        }

        if ($activeYear) {
            $query->where(fn ($events) => $events->where('school_year_id', $activeYear->id)->orWhereNull('school_year_id'));
        }
    }

    private function applyEventTenantScope($query, User $user): void
    {
        $scope = $this->adminScopes->forUser($user);

        EventTenantScope::apply($query, $user);

        if ($scope?->isSuperAdmin()) {
            $query->where('status', '!=', 'draft');
        }
    }

    private function applyParticipatingEventScope($query, User $user): void
    {
        $query->visibleTo(null);

        $scope = $this->adminScopes->forUser($user);

        if (! $scope) {
            $query->whereRaw('1 = 0');

            return;
        }

        EventTenantScope::applySchoolYear($query, $scope);

        $query
            ->where('status', '!=', 'draft')
            ->whereHas('participationScopes', function ($scopeQuery) use ($scope): void {
                $scopeQuery
                    ->where('participation_role', EventParticipationScope::ROLE_PARTICIPANT)
                    ->where('status', EventParticipationScope::STATUS_ACTIVE);

                $this->applyParticipantScopeBoundary($scopeQuery, $scope);
            });
    }

    private function applyParticipantScopeBoundary($query, AdminScope $scope): void
    {
        if ($scope->isSuperAdmin()) {
            return;
        }

        $query->where(function ($boundaryQuery) use ($scope): void {
            $hasBoundary = false;

            if ($scope->organizationId) {
                $hasBoundary = true;
                $boundaryQuery
                    ->where('organization_id', $scope->organizationId)
                    ->orWhere('delegated_to_organization_id', $scope->organizationId);
            }

            if ($scope->isLsgAdmin() && $scope->collegeId) {
                $hasBoundary = true;
                $boundaryQuery
                    ->orWhere('college_id', $scope->collegeId)
                    ->orWhereHas('organization', fn ($organizationQuery) => $organizationQuery->where('college_id', $scope->collegeId))
                    ->orWhereHas('delegatedOrganization', fn ($organizationQuery) => $organizationQuery->where('college_id', $scope->collegeId));
            }

            if (! $hasBoundary) {
                $boundaryQuery->whereRaw('1 = 0');
            }
        });
    }

    private function annotateEventsForDashboard($events, User $user, string $workspace): void
    {
        $adminScope = $this->adminScopes->forUser($user);

        $events->each(function (Event $event) use ($adminScope, $workspace, $user): void {
            $event->setAttribute('attendance_policy_locked', $this->attendancePolicyLocked($event));

            $event->participationScopes->each(function (EventParticipationScope $scope) use ($event, $adminScope, $workspace): void {
                $scope->setRelation('event', $event);
                $scope->setAttribute('current_admin_owns_scope', $this->adminScopeMatchesParticipantScope($adminScope, $scope));
                $scope->setAttribute('current_admin_can_manage_scope', $this->participationScopes->authorityCanManageScope($adminScope, $scope));
                if ($workspace === 'participating') {
                    $scope->setAttribute('current_admin_can_open_ppa',
                        (! $scope->organization_id || $scope->organization_id === $adminScope?->organizationId)
                        && $this->participationScopes->authorityCanManageScope($adminScope, $scope, forParticipantPpa: true));
                }
            });

            if ($workspace !== 'participating') {
                return;
            }

            $visibleScopes = $this->participationScopes->workspaceParticipantScopes($event, $user);
            $visibleScopeIds = $visibleScopes->pluck('id')->all();

            $event->setRelation('participationScopes', $visibleScopes);
            $event->setRelation('scannerAssignments', $event->scannerAssignments
                ->filter(fn ($assignment) => in_array($assignment->event_participation_scope_id, $visibleScopeIds, true))
                ->values());
            $event->setRelation('scannerSessions', $event->scannerSessions
                ->filter(fn ($session) => in_array($session->event_participation_scope_id, $visibleScopeIds, true))
                ->values());
        });
    }

    public function attendancePolicyLocked(Event $event): bool
    {
        $event->loadMissing('eventDays');
        $timezone = config('services.eaes.event_timezone', 'Asia/Manila');
        $eventStartDate = $event->start_date?->copy()->startOfDay();
        $eventEndDate = $event->end_date?->copy()->startOfDay() ?? $eventStartDate;
        $startsAt = $event->eventDays
            ->filter(function (EventDay $day) use ($eventStartDate, $eventEndDate): bool {
                if (! $eventStartDate || ! $eventEndDate || ! $day->date) {
                    return true;
                }

                $dayDate = $day->date->copy()->startOfDay();

                return $dayDate->betweenIncluded($eventStartDate, $eventEndDate);
            })
            ->map(function (EventDay $day) use ($timezone): ?Carbon {
                if (! $day->date || ! $day->start_time) {
                    return null;
                }

                return Carbon::parse($day->date->toDateString().' '.$day->start_time, $timezone);
            })
            ->filter()
            ->sortBy(fn (Carbon $date) => $date->timestamp)
            ->first();

        if (! $startsAt && $event->start_date) {
            $firstStartTime = $event->eventDays
                ->sortBy('day_number')
                ->first(fn (EventDay $day) => filled($day->start_time))
                ?->start_time;

            if ($firstStartTime) {
                $startsAt = Carbon::parse($event->start_date->toDateString().' '.$firstStartTime, $timezone);
            }
        }

        if (! $startsAt && $event->start_date) {
            $startsAt = Carbon::parse($event->start_date->toDateString(), $timezone)->startOfDay();
        }

        if ($startsAt) {
            return Carbon::now($timezone)->greaterThanOrEqualTo($startsAt);
        }

        return in_array($event->lifecycle_phase, [
            'active',
            'ended',
            'processing',
            'evaluation_open',
            'evaluation_closed',
            'completed',
        ], true);
    }

    private function ensureOrganizerScopesForDashboard($events): void
    {
        $events->each(function (Event $event): void {
            $hasOrganizerScope = $event->participationScopes
                ->contains('participation_role', EventParticipationScope::ROLE_ORGANIZER);

            if ($hasOrganizerScope || ($event->isInternal() && $event->status === Event::STATUS_DRAFT)) {
                return;
            }

            $this->participationScopes->ensureOrganizerScope($event->fresh(['organization']));
            $event->load([
                'participationScopes.organization',
                'participationScopes.college',
                'participationScopes.delegatedOrganization',
                'participationScopes.currentPermitVersion',
            ]);
        });
    }

    private function adminScopeMatchesParticipantScope(?AdminScope $adminScope, EventParticipationScope $scope): bool
    {
        if (! $adminScope) {
            return false;
        }

        if ($adminScope->isSuperAdmin()) {
            return true;
        }

        $scope->loadMissing(['organization', 'delegatedOrganization']);

        if ($scope->organization && $adminScope->canAccessOrganization($scope->organization)) {
            return true;
        }

        if ($scope->delegatedOrganization && $adminScope->canAccessOrganization($scope->delegatedOrganization)) {
            return true;
        }

        return $scope->college_id && $adminScope->isLsgAdmin() && $adminScope->collegeId === $scope->college_id;
    }

    private function normalizePerPage(int $perPage): int
    {
        return in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;
    }
}
