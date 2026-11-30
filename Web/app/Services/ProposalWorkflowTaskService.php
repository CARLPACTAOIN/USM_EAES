<?php

namespace App\Services;

use App\Models\AdminAssignment;
use App\Models\ApprovalTrail;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalRevisionItem;
use App\Models\ProposalRevisionItemTransition;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use App\Models\WorkflowTaskAssignmentHistory;
use App\Support\ProposalRevisionTargets;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProposalWorkflowTaskService
{
    public function __construct(
        private readonly EventNotificationService $notifications,
        private readonly EventPermitService $eventPermits,
        private readonly ProposalRevisionTargets $revisionTargets,
    ) {}

    public const ACTIVE_STATUSES = [
        ProposalWorkflowTask::STATUS_BLOCKED,
        ProposalWorkflowTask::STATUS_AVAILABLE,
        ProposalWorkflowTask::STATUS_IN_PROGRESS,
        ProposalWorkflowTask::STATUS_PAUSED,
    ];

    public const TERMINAL_STATUSES = [
        ProposalWorkflowTask::STATUS_APPROVED,
        ProposalWorkflowTask::STATUS_REJECTED,
        ProposalWorkflowTask::STATUS_REVISION_REQUESTED,
        ProposalWorkflowTask::STATUS_NOT_REQUIRED,
    ];

    private const SATISFIED_PREREQUISITE_STATUSES = [
        ProposalWorkflowTask::STATUS_APPROVED,
        ProposalWorkflowTask::STATUS_NOT_REQUIRED,
    ];

    private const CANONICAL_DECISIONS = [
        ProposalWorkflowTask::DECISION_APPROVED,
        ProposalWorkflowTask::DECISION_REJECTED,
        ProposalWorkflowTask::DECISION_REVISION_REQUESTED,
        ProposalWorkflowTask::DECISION_NOT_REQUIRED,
    ];

    /**
     * @return LengthAwarePaginator<int, ProposalWorkflowTask>
     */
    public function inboxFor(User $user, int $perPage = 15): LengthAwarePaginator
    {
        $tasks = ProposalWorkflowTask::query()
            ->with(['workflowRun.event.organization', 'assignedUser', 'processStep'])
            ->where('assigned_user_id', $user->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderByRaw('available_at is null')
            ->latest('available_at')
            ->orderBy('display_order')
            ->get()
            ->filter(fn (ProposalWorkflowTask $task): bool => $this->userCanViewTask($user, $task))
            ->values();

        $page = Paginator::resolveCurrentPage();
        $items = $tasks->forPage($page, $perPage)->values();

        return new Paginator($items, $tasks->count(), $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
        ]);
    }

    public function taskForUserOrFail(User $user, ProposalWorkflowTask $task): ProposalWorkflowTask
    {
        $this->pauseIneligibleCustodian($task);
        $task->load($this->detailRelations());

        abort_unless(
            $this->userCanViewTask($user, $task)
                || $this->userCanViewCompletedTask($user, $task)
                || $this->userCanAdministerTask($user, $task),
            403
        );

        return $task;
    }

    /**
     * @return Collection<int, User>
     */
    public function eligibleReplacements(ProposalWorkflowTask $task): Collection
    {
        $this->pauseIneligibleCustodian($task);
        $task->loadMissing('workflowRun.event');
        $roleKey = $task->assigned_role;
        $scope = data_get($task->metadata, 'assignment.scope', []);

        return match ($roleKey) {
            'osa' => User::role('Super Admin (OSA)')->orderBy('name')->get(),
            'chief_security' => User::role('Chief Security')->orderBy('name')->get(),
            'dept_chair' => $this->usersWithAdminAssignment('Department Chairperson', $scope),
            'college_dean' => $this->usersWithAdminAssignment('College Dean', $scope),
            'venue_admin' => $this->usersWithAdminAssignment('Venue Custodian', $scope),
            'venue_custodian' => $this->usersWithVenueCustodianAssignment($scope),
            default => $this->usersWithAdminAssignment($this->roleLabel($roleKey), $scope),
        };
    }

    public function reassign(ProposalWorkflowTask $task, User $replacement, User $actor, string $reason): WorkflowTaskAssignmentHistory
    {
        if (! $actor->hasRole('Super Admin (OSA)') || ! $actor->can('approve-proposals')) {
            abort(403, 'Only OSA can reassign workflow tasks.');
        }

        if (! in_array($task->status, self::ACTIVE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'task' => 'Only active workflow tasks can be reassigned.',
            ]);
        }

        if (! $this->eligibleReplacements($task)->contains('id', $replacement->id)) {
            throw ValidationException::withMessages([
                'new_assignee_id' => 'The selected replacement is not eligible for this workflow task.',
            ]);
        }

        if ($task->assigned_user_id === $replacement->id) {
            throw ValidationException::withMessages([
                'new_assignee_id' => 'The selected replacement is already assigned to this task.',
            ]);
        }

        return DB::transaction(function () use ($task, $replacement, $actor, $reason): WorkflowTaskAssignmentHistory {
            $lockedTask = ProposalWorkflowTask::with('workflowRun')
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();
            if (! in_array($lockedTask->status, self::ACTIVE_STATUSES, true)
                || ! $this->eligibleReplacements($lockedTask)->contains('id', $replacement->id)
                || $lockedTask->assigned_user_id === $replacement->id) {
                throw ValidationException::withMessages(['new_assignee_id' => 'The replacement is no longer eligible or the task is no longer active.']);
            }
            $formerAssigneeId = $lockedTask->assigned_user_id;
            $formerAssignee = $formerAssigneeId ? User::find($formerAssigneeId) : null;
            $metadata = $lockedTask->metadata ?? [];

            data_set($metadata, 'assignment.assigned_user_snapshot', [
                'id' => $replacement->id,
                'name' => $replacement->name,
                'email' => $replacement->email,
            ]);
            if ($lockedTask->assigned_role === 'venue_custodian') {
                $scope = data_get($metadata, 'assignment.scope', []);
                $assignment = AdminAssignment::query()->currentlyEffective()->where('user_id', $replacement->id)
                    ->where('role_name', 'Venue Custodian')
                    ->where(fn (Builder $q) => $q->whereNull('school_year_id')->when(! empty($scope['school_year_id']), fn (Builder $q) => $q->orWhere(fn (Builder $year) => $year->where('school_year_id', $scope['school_year_id'])->whereHas('schoolYear', fn (Builder $yearQuery) => $yearQuery->where('status', 'active')))))
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('venue_custodian_assignments')->whereColumn('venue_custodian_assignments.admin_assignment_id', 'admin_assignments.id')->where('venue_custodian_assignments.venue_id', $scope['venue_id'] ?? null))
                    ->orderByDesc('is_primary_admin')->firstOrFail();
                data_set($metadata, 'assignment.source', ['type' => 'venue_custodian_assignment', 'id' => $assignment->id, 'venue_id' => $scope['venue_id']]);
            }
            data_set($metadata, 'assignment.reassigned_by', [
                'id' => $actor->id,
                'name' => $actor->name,
            ]);
            data_set($metadata, 'assignment.reassigned_at', now()->toIso8601String());

            $history = WorkflowTaskAssignmentHistory::create([
                'workflow_task_id' => $lockedTask->id,
                'former_assignee_id' => $formerAssigneeId,
                'new_assignee_id' => $replacement->id,
                'actor_id' => $actor->id,
                'reason' => $reason,
                'reassigned_at' => now(),
                'metadata' => [
                    'assigned_role' => $lockedTask->assigned_role,
                    'assigned_scope' => $lockedTask->assigned_scope,
                    'event_id' => $lockedTask->workflowRun?->event_id,
                ],
            ]);

            $restoreStatus = $lockedTask->status === ProposalWorkflowTask::STATUS_PAUSED && data_get($metadata, 'custodian_eligibility.paused')
                ? data_get($metadata, 'custodian_eligibility.previous_status', ProposalWorkflowTask::STATUS_BLOCKED)
                : $lockedTask->status;
            if ($restoreStatus === ProposalWorkflowTask::STATUS_BLOCKED && data_get($metadata, 'custodian_eligibility.paused')) {
                $prerequisiteTasks = ProposalWorkflowTask::query()->where('workflow_run_id', $lockedTask->workflow_run_id);
                if (data_get($metadata, 'legacy_venue_amendment_gate')) {
                    $prerequisiteTasks->where('assigned_role', 'chief_security');
                    $allSatisfied = ! $prerequisiteTasks->whereNotIn('status', self::SATISFIED_PREREQUISITE_STATUSES)->exists();
                } else {
                    $prerequisiteIds = $lockedTask->processStep->dependencies()->pluck('prerequisite_step_id');
                    $satisfiedCount = $prerequisiteTasks->whereIn('process_step_id', $prerequisiteIds)->whereIn('status', self::SATISFIED_PREREQUISITE_STATUSES)->count();
                    $allSatisfied = $satisfiedCount === $prerequisiteIds->count();
                }
                if ($allSatisfied) {
                    $restoreStatus = ProposalWorkflowTask::STATUS_AVAILABLE;
                    $lockedTask->available_at = now();
                }
            }
            data_set($metadata, 'custodian_eligibility.paused', false);
            $lockedTask->update([
                'assigned_user_id' => $replacement->id,
                'metadata' => $metadata,
                'status' => $restoreStatus,
            ]);

            ProposalRevisionCycle::query()
                ->where('workflow_run_id', $lockedTask->workflow_run_id)
                ->where('confirmation_owner_id', $formerAssigneeId)
                ->whereIn('status', [ProposalRevisionCycle::STATUS_OPEN, ProposalRevisionCycle::STATUS_SUBMITTED])
                ->whereHas('items', fn (Builder $query) => $query->where('workflow_task_id', $lockedTask->id))
                ->update(['confirmation_owner_id' => $replacement->id]);

            $this->notifications->notifyWorkflowTaskReassigned(
                $lockedTask->fresh(['workflowRun.event']),
                $replacement,
                $formerAssignee,
                $reason,
                $history->id
            );

            return $history;
        });
    }

    /**
     * @param  array<int, array{type?: string|null, key?: string|null, note?: string|null}>  $revisionTargets
     */
    public function decide(ProposalWorkflowTask $task, User $actor, string $decision, ?string $remarks = null, array $revisionTargets = []): ApprovalTrail
    {
        $this->pauseIneligibleCustodian($task);
        $remarks = filled($remarks) ? trim((string) $remarks) : null;
        $normalizedRevisionTargets = $this->normalizeRevisionTargets($task, $decision, $revisionTargets);
        $normalizedRevisionTarget = $normalizedRevisionTargets[0] ?? null;

        $this->validateDecisionInput($task, $actor, $decision, $remarks, $normalizedRevisionTarget);

        $trail = DB::transaction(function () use ($task, $actor, $decision, $remarks, $revisionTargets): ApprovalTrail {
            $lockedTask = ProposalWorkflowTask::with(['workflowRun.event', 'workflowRun.participationScope', 'processStep'])
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();
            $normalizedRevisionTargets = $this->normalizeRevisionTargets($lockedTask, $decision, $revisionTargets);
            $normalizedRevisionTarget = $normalizedRevisionTargets[0] ?? null;

            $this->validateDecisionInput($lockedTask, $actor, $decision, $remarks, $normalizedRevisionTarget);

            $previousStatus = $lockedTask->status;
            $resultingStatus = $this->statusForDecision($decision);
            $decidedAt = now();
            $event = $lockedTask->workflowRun->event;
            $taskMetadata = $lockedTask->metadata ?? [];

            if ($normalizedRevisionTarget !== null) {
                data_set($taskMetadata, 'revision.target', $normalizedRevisionTarget);
                data_set($taskMetadata, 'revision.target_fingerprint', $this->revisionTargets->targetFingerprintForTask($lockedTask, $normalizedRevisionTarget));
                data_set($taskMetadata, 'revision.requested_by', [
                    'id' => $actor->id,
                    'name' => $actor->name,
                ]);
                data_set($taskMetadata, 'revision.requested_at', $decidedAt->toIso8601String());
            }

            $lockedTask->update([
                'status' => $resultingStatus,
                'decision' => $decision,
                'remarks' => $remarks,
                'decided_by' => $actor->id,
                'decided_at' => $decidedAt,
                'completed_at' => $decidedAt,
                'metadata' => $taskMetadata,
            ]);

            $trail = ApprovalTrail::create([
                'proposal_id' => $event->id,
                'workflow_run_id' => $lockedTask->workflow_run_id,
                'workflow_task_id' => $lockedTask->id,
                'actor_id' => $actor->id,
                'decision' => $decision,
                'remarks' => $remarks,
                'reference_id' => $this->referenceId($lockedTask),
                'previous_status' => $previousStatus,
                'resulting_status' => $resultingStatus,
                'assigned_role' => $lockedTask->assigned_role,
                'assigned_scope' => $lockedTask->assigned_scope,
                'decided_at' => $decidedAt,
                'metadata' => [
                    'actor' => [
                        'id' => $actor->id,
                        'name' => $actor->name,
                        'email' => $actor->email,
                    ],
                    'assignment' => data_get($lockedTask->metadata, 'assignment', []),
                    'event_status_before' => $event->status,
                    'participant_ppa_status_before' => $lockedTask->workflowRun->participationScope?->ppa_status,
                    'workflow_run_status_before' => $lockedTask->workflowRun->status,
                    'revision_target' => $normalizedRevisionTarget,
                    'revision_target_fingerprint' => data_get($taskMetadata, 'revision.target_fingerprint'),
                ],
            ]);

            AuditLog::create([
                'target_id' => $lockedTask->id,
                'admin_id' => $actor->id,
                'action' => 'workflow-task-decision',
                'details' => [
                    'proposal_id' => $event->id,
                    'workflow_run_id' => $lockedTask->workflow_run_id,
                    'decision' => $decision,
                    'previous_status' => $previousStatus,
                    'resulting_status' => $resultingStatus,
                    'approval_trail_id' => $trail->id,
                    'reference_id' => $trail->reference_id,
                    'revision_target' => $normalizedRevisionTarget,
                ],
            ]);

            $this->activateOrganizerReview($lockedTask->workflowRun, $event);

            $unblockedTasks = new Collection;
            if (in_array($resultingStatus, self::SATISFIED_PREREQUISITE_STATUSES, true)) {
                $this->confirmRevisionItems($lockedTask, $actor, $decidedAt);
                $unblockedTasks = $this->unblockSatisfiedDependents($lockedTask, $decidedAt);
                $this->markRunApprovedWhenComplete($lockedTask->workflowRun, $decidedAt, $actor);
                $lockedTask->workflowRun->refresh();
                $this->eventPermits->issueIfCompletedOrganizerOsaPermitGateDecision($lockedTask, $actor);
            } elseif ($resultingStatus === ProposalWorkflowTask::STATUS_REJECTED) {
                $this->markRunAndProposalRejected($lockedTask->workflowRun, $event, $decidedAt, $actor, $remarks);
            } elseif ($resultingStatus === ProposalWorkflowTask::STATUS_REVISION_REQUESTED) {
                $this->markRunAndProposalRevisionRequested($lockedTask->workflowRun, $event, $actor, $remarks);
                $this->openRevisionCycle($lockedTask, $actor, $remarks, $normalizedRevisionTargets, $decidedAt);
            }

            $freshTask = $lockedTask->fresh(['workflowRun.event.organization', 'assignedUser']);
            if ($decision === ProposalWorkflowTask::DECISION_APPROVED) {
                $this->notifications->notifyWorkflowTaskApproved($freshTask);
                $this->notifications->notifyWorkflowAdvanced($freshTask);
                foreach ($unblockedTasks as $unblockedTask) {
                    $this->notifications->notifyWorkflowTaskUnblocked($unblockedTask);
                }
            } elseif ($decision === ProposalWorkflowTask::DECISION_REJECTED) {
                $this->notifications->notifyWorkflowTaskRejected($freshTask);
            } elseif ($decision === ProposalWorkflowTask::DECISION_REVISION_REQUESTED) {
                $this->notifications->notifyWorkflowTaskRevisionRequested($freshTask);
            }

            return $trail;
        });

        return $trail;
    }

    public function userCanViewTask(User $user, ProposalWorkflowTask $task): bool
    {
        $this->pauseIneligibleCustodian($task);

        return $this->userCanViewTaskWithStatuses($user, $task, self::ACTIVE_STATUSES);
    }

    public function userCanViewCompletedTask(User $user, ProposalWorkflowTask $task): bool
    {
        return $this->userCanViewTaskWithStatuses($user, $task, self::TERMINAL_STATUSES);
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function userCanViewTaskWithStatuses(User $user, ProposalWorkflowTask $task, array $statuses): bool
    {
        if ($task->assigned_user_id !== $user->id) {
            return false;
        }

        if (! in_array($task->status, $statuses, true)) {
            return false;
        }

        $roleKey = (string) $task->assigned_role;

        if (in_array($roleKey, ['venue_admin', 'venue_custodian'], true)) {
            $task->loadMissing('workflowRun.event');
            $taskVenueId = data_get($task->metadata, 'assignment.scope.venue_id');
            if (! $taskVenueId || $taskVenueId !== $task->workflowRun?->event?->venue_id) {
                return false;
            }
        }
        if ($roleKey === 'venue_custodian') {
            return $this->usersWithVenueCustodianAssignment(data_get($task->metadata, 'assignment.scope', []))->contains('id', $user->id);
        }

        if (in_array($roleKey, ['dept_chair', 'college_dean', 'chief_security', 'venue_admin', 'osa'], true)) {
            return $this->hasMatchingInstitutionalAssignment($user, $task);
        }

        return true;
    }

    public function userCanAdministerTask(User $user, ?ProposalWorkflowTask $task = null): bool
    {
        return $user->hasRole('Super Admin (OSA)')
            && $user->can('approve-proposals');
    }

    public function userCanAccessEventTaskContext(User $user, Event $event): bool
    {
        if ($event->status === Event::STATUS_DRAFT) {
            return false;
        }

        if ($this->userCanAdministerTask($user)) {
            return true;
        }

        $tasks = ProposalWorkflowTask::query()
            ->where('assigned_user_id', $user->id)
            ->whereHas('workflowRun', function (Builder $query) use ($event): void {
                $query->where('event_id', $event->id)
                    ->orWhereHas('participationScope', fn (Builder $scopeQuery) => $scopeQuery->where('event_id', $event->id));
            })
            ->get();

        return $tasks->contains(function (ProposalWorkflowTask $task) use ($user): bool {
            return $this->userCanViewTask($user, $task) || $this->userCanViewCompletedTask($user, $task);
        });
    }

    /**
     * @return array<int, string>
     */
    private function detailRelations(): array
    {
        return [
            'assignedUser',
            'decidedBy',
            'processStep.dependencies.prerequisiteStep',
            'approvalTrails.actor',
            'assignmentHistory.formerAssignee',
            'assignmentHistory.newAssignee',
            'assignmentHistory.actor',
            'workflowRun.approvalTrails.actor',
            'workflowRun.tasks.assignedUser',
            'workflowRun.tasks.processStep',
            'workflowRun.revisionCycles.items',
            'workflowRun.revisionCycles.changes',
            'workflowRun.event.canonicalPpaPacket.attachments.uploadedBy',
            'workflowRun.event.organization',
            'workflowRun.event.department',
            'workflowRun.event.venue',
            'workflowRun.event.permitVersions.approver',
            'workflowRun.participationScope.canonicalPpaPacket.attachments.uploadedBy',
            'workflowRun.participationScope.organization',
        ];
    }

    private function hasMatchingInstitutionalAssignment(User $user, ProposalWorkflowTask $task): bool
    {
        $roleName = $this->roleNameForTask($task);

        if ($roleName === 'Super Admin (OSA)') {
            return $user->hasRole('Super Admin (OSA)');
        }

        if ($roleName === 'Chief Security') {
            return $user->hasRole('Chief Security');
        }

        $scope = data_get($task->metadata, 'assignment.scope', []);

        return AdminAssignment::query()
            ->where('user_id', $user->id)
            ->where('role_name', $roleName)
            ->currentlyEffective()
            ->where(function (Builder $query) use ($roleName, $scope): void {
                $this->scopeAssignmentQuery($query, $scope, $roleName);
            })
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return Collection<int, User>
     */
    private function usersWithAdminAssignment(string $roleName, array $scope): Collection
    {
        return User::query()
            ->whereHas('adminAssignments', function (Builder $query) use ($roleName, $scope): void {
                $query->where('role_name', $roleName)
                    ->currentlyEffective();

                $this->scopeAssignmentQuery($query, $scope, $roleName);
            })
            ->orderBy('name')
            ->get();
    }

    /** @param array<string, mixed> $scope
     * @return Collection<int, User>
     */
    private function usersWithVenueCustodianAssignment(array $scope): Collection
    {
        $venueId = $scope['venue_id'] ?? null;
        if (! $venueId) {
            return new Collection;
        }

        return User::query()->whereHas('adminAssignments', function (Builder $query) use ($venueId, $scope): void {
            $query->where('role_name', 'Venue Custodian')->currentlyEffective()
                ->whereExists(function ($query) use ($venueId): void {
                    $query->selectRaw('1')->from('venue_custodian_assignments')
                        ->whereColumn('venue_custodian_assignments.admin_assignment_id', 'admin_assignments.id')
                        ->where('venue_custodian_assignments.venue_id', $venueId);
                })
                ->where(function (Builder $query) use ($scope): void {
                    $query->whereNull('school_year_id');
                    if (! empty($scope['school_year_id'])) {
                        $query->orWhere(fn (Builder $year) => $year->where('school_year_id', $scope['school_year_id'])->whereHas('schoolYear', fn (Builder $yearQuery) => $yearQuery->where('status', 'active')));
                    }
                });
        })->orderBy('name')->get();
    }

    private function pauseIneligibleCustodian(ProposalWorkflowTask $task): void
    {
        if ($task->assigned_role !== 'venue_custodian' || ! in_array($task->status, [ProposalWorkflowTask::STATUS_AVAILABLE, ProposalWorkflowTask::STATUS_BLOCKED, ProposalWorkflowTask::STATUS_IN_PROGRESS], true)) {
            return;
        }

        DB::transaction(function () use ($task): void {
            $locked = ProposalWorkflowTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($locked->assigned_role !== 'venue_custodian'
                || ! in_array($locked->status, [ProposalWorkflowTask::STATUS_AVAILABLE, ProposalWorkflowTask::STATUS_BLOCKED, ProposalWorkflowTask::STATUS_IN_PROGRESS], true)
                || $this->usersWithVenueCustodianAssignment(data_get($locked->metadata, 'assignment.scope', []))->contains('id', $locked->assigned_user_id)) {
                $task->setRawAttributes($locked->getAttributes(), true);

                return;
            }
            $metadata = $locked->metadata ?? [];
            data_set($metadata, 'custodian_eligibility.paused', true);
            data_set($metadata, 'custodian_eligibility.previous_status', $locked->status);
            $locked->update(['status' => ProposalWorkflowTask::STATUS_PAUSED, 'metadata' => $metadata]);
            $task->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public function pauseIneligibleCustodianTasks(?string $userId = null): void
    {
        ProposalWorkflowTask::query()->where('assigned_role', 'venue_custodian')
            ->whereIn('status', [ProposalWorkflowTask::STATUS_AVAILABLE, ProposalWorkflowTask::STATUS_BLOCKED, ProposalWorkflowTask::STATUS_IN_PROGRESS])
            ->when($userId, fn (Builder $q) => $q->where('assigned_user_id', $userId))
            ->chunkById(100, function ($tasks): void {
                foreach ($tasks as $task) {
                    $this->pauseIneligibleCustodian($task);
                }
            });
    }

    /**
     * @param  array<string, mixed>  $scope
     */
    private function scopeAssignmentQuery(Builder $query, array $scope, string $roleName): void
    {
        $schoolYearId = $scope['school_year_id'] ?? null;
        $organizationId = $scope['organization_id'] ?? null;
        $departmentId = $scope['department_id'] ?? null;
        $collegeId = $scope['college_id'] ?? null;

        $query->where(function (Builder $scopeQuery) use ($schoolYearId): void {
            $scopeQuery->whereNull('school_year_id');

            if ($schoolYearId) {
                $scopeQuery->orWhere('school_year_id', $schoolYearId);
            }
        });

        if ($roleName === 'Department Chairperson' && $departmentId) {
            $query->where('department_id', $departmentId);

            return;
        }

        if ($roleName === 'College Dean' && $collegeId) {
            $query->where('college_id', $collegeId);

            return;
        }

        if ($organizationId) {
            $query->where('organization_id', $organizationId);
        }
    }

    private function roleNameForTask(ProposalWorkflowTask $task): string
    {
        return match ($task->assigned_role) {
            'dept_chair' => 'Department Chairperson',
            'college_dean' => 'College Dean',
            'chief_security' => 'Chief Security',
            'osa' => 'Super Admin (OSA)',
            'venue_admin' => 'Venue Custodian',
            default => $this->roleLabel($task->assigned_role),
        };
    }

    private function roleLabel(?string $roleKey): string
    {
        return filled($roleKey)
            ? str((string) $roleKey)->replace('_', ' ')->title()->toString()
            : 'Institutional Approver';
    }

    /**
     * @param  array{type: string, key: string, label: string, description: string, anchor: string}|null  $revisionTarget
     */
    private function validateDecisionInput(ProposalWorkflowTask $task, User $actor, string $decision, ?string $remarks, ?array $revisionTarget): void
    {
        if (! in_array($decision, self::CANONICAL_DECISIONS, true)) {
            throw ValidationException::withMessages([
                'decision' => 'Select a valid workflow task decision.',
            ]);
        }

        if ($task->assigned_user_id !== $actor->id || ! $this->userCanViewTask($actor, $task)) {
            abort(403, 'Only the resolved approver can decide this workflow task.');
        }

        if ($task->status !== ProposalWorkflowTask::STATUS_AVAILABLE) {
            throw ValidationException::withMessages([
                'task' => 'Only available workflow tasks can be decided.',
            ]);
        }

        if (in_array($decision, [
            ProposalWorkflowTask::DECISION_REJECTED,
            ProposalWorkflowTask::DECISION_REVISION_REQUESTED,
        ], true) && blank($remarks)) {
            throw ValidationException::withMessages([
                'remarks' => 'Remarks are required for rejected and revision requested decisions.',
            ]);
        }

        if ($decision === ProposalWorkflowTask::DECISION_REVISION_REQUESTED && $revisionTarget === null) {
            throw ValidationException::withMessages([
                'revision_target_key' => 'Select the packet section or attachment requirement that needs revision.',
            ]);
        }

        if ($decision === ProposalWorkflowTask::DECISION_NOT_REQUIRED && ! $this->taskAllowsNotRequired($task)) {
            throw ValidationException::withMessages([
                'decision' => 'Only optional workflow steps can be marked not required.',
            ]);
        }
    }

    private function taskAllowsNotRequired(ProposalWorkflowTask $task): bool
    {
        $task->loadMissing('processStep');

        if ($task->assigned_role === 'venue_custodian') {
            return false;
        }

        return ! (bool) $task->processStep?->is_required
            || (bool) data_get($task->processStep?->condition_config, 'allow_not_required', false);
    }

    private function statusForDecision(string $decision): string
    {
        return match ($decision) {
            ProposalWorkflowTask::DECISION_APPROVED => ProposalWorkflowTask::STATUS_APPROVED,
            ProposalWorkflowTask::DECISION_REJECTED => ProposalWorkflowTask::STATUS_REJECTED,
            ProposalWorkflowTask::DECISION_REVISION_REQUESTED => ProposalWorkflowTask::STATUS_REVISION_REQUESTED,
            ProposalWorkflowTask::DECISION_NOT_REQUIRED => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
        };
    }

    /**
     * @param  array{type?: string|null, key?: string|null}|null  $revisionTarget
     * @return array{type: string, key: string, label: string, description: string, anchor: string}|null
     */
    private function normalizeRevisionTarget(ProposalWorkflowTask $task, string $decision, ?array $revisionTarget): ?array
    {
        if ($decision !== ProposalWorkflowTask::DECISION_REVISION_REQUESTED) {
            return null;
        }

        $normalized = $this->revisionTargets->normalizeForTask(
            $task,
            $revisionTarget['type'] ?? null,
            $revisionTarget['key'] ?? null
        );

        if ($normalized === null && (filled($revisionTarget['type'] ?? null) || filled($revisionTarget['key'] ?? null))) {
            throw ValidationException::withMessages([
                'revision_target_key' => 'Select a valid packet revision target.',
            ]);
        }

        return $normalized;
    }

    /** @return array<int, array{type: string, key: string, label: string, description: string, anchor: string, note?: string|null}> */
    private function normalizeRevisionTargets(ProposalWorkflowTask $task, string $decision, array $revisionTargets): array
    {
        if ($decision !== ProposalWorkflowTask::DECISION_REVISION_REQUESTED) {
            return [];
        }

        if (array_key_exists('type', $revisionTargets) || array_key_exists('key', $revisionTargets)) {
            $revisionTargets = [$revisionTargets];
        }

        $targets = collect($revisionTargets)->map(function (array $target) use ($task): array {
            $normalized = $this->normalizeRevisionTarget($task, ProposalWorkflowTask::DECISION_REVISION_REQUESTED, $target);
            if ($normalized === null) {
                throw ValidationException::withMessages(['revision_targets' => 'Select at least one valid packet revision target.']);
            }
            $normalized['note'] = filled($target['note'] ?? null) ? trim($target['note']) : null;

            return $normalized;
        });

        if ($targets->isEmpty() || $targets->duplicates(fn (array $target): string => $target['type'].':'.$target['key'])->isNotEmpty()) {
            throw ValidationException::withMessages(['revision_targets' => 'Select one or more distinct valid packet revision targets.']);
        }

        return $targets->values()->all();
    }

    /** @param array<int, array{type: string, key: string, label: string, description: string, anchor: string, note?: string|null}> $targets */
    private function openRevisionCycle(ProposalWorkflowTask $task, User $actor, string $remarks, array $targets, \DateTimeInterface $openedAt): void
    {
        $run = $task->workflowRun;
        $openCycle = ProposalRevisionCycle::query()->where('workflow_run_id', $run->id)->whereIn('status', [ProposalRevisionCycle::STATUS_OPEN, ProposalRevisionCycle::STATUS_SUBMITTED])->lockForUpdate()->first();
        if ($openCycle) {
            throw ValidationException::withMessages(['task' => 'This workflow run already has an open revision cycle.']);
        }
        $cycle = ProposalRevisionCycle::create([
            'workflow_run_id' => $run->id, 'cycle_number' => ((int) ProposalRevisionCycle::where('workflow_run_id', $run->id)->max('cycle_number')) + 1,
            'status' => ProposalRevisionCycle::STATUS_OPEN, 'opened_by_task_id' => $task->id, 'organizer_user_id' => $run->started_by,
            'confirmation_owner_id' => $actor->id, 'overall_remarks' => $remarks, 'baseline' => $this->revisionTargets->packetSnapshotForTask($task), 'opened_at' => $openedAt,
        ]);
        foreach ($targets as $target) {
            $item = ProposalRevisionItem::create(['revision_cycle_id' => $cycle->id, 'workflow_task_id' => $task->id, 'target_type' => $target['type'], 'target_key' => $target['key'], 'target_label' => $target['label'], 'target_description' => $target['description'], 'target_anchor' => $target['anchor'], 'item_note' => $target['note'] ?? null, 'baseline' => $this->revisionTargets->packetSnapshotForTask($task), 'target_fingerprint' => $this->revisionTargets->targetFingerprintForTask($task, $target), 'status' => ProposalRevisionItem::STATUS_NEEDS_CORRECTION]);
            ProposalRevisionItemTransition::create(['revision_item_id' => $item->id, 'status' => ProposalRevisionItem::STATUS_NEEDS_CORRECTION, 'occurred_at' => $openedAt]);
        }
        ProposalWorkflowTask::query()->where('workflow_run_id', $run->id)->whereKeyNot($task->id)->whereIn('status', [ProposalWorkflowTask::STATUS_AVAILABLE, ProposalWorkflowTask::STATUS_IN_PROGRESS])->update(['status' => ProposalWorkflowTask::STATUS_PAUSED]);
    }

    private function referenceId(ProposalWorkflowTask $task): string
    {
        return 'AT-'.$task->id.'-'.Str::upper(Str::random(8));
    }

    private function confirmRevisionItems(ProposalWorkflowTask $task, User $actor, \DateTimeInterface $confirmedAt): void
    {
        $cycle = ProposalRevisionCycle::query()
            ->where('workflow_run_id', $task->workflow_run_id)
            ->where('confirmation_owner_id', $actor->id)
            ->where('status', ProposalRevisionCycle::STATUS_SUBMITTED)
            ->with('items')
            ->lockForUpdate()
            ->first();
        if (! $cycle) {
            return;
        }

        $cycle->items
            ->where('workflow_task_id', $task->id)
            ->where('status', ProposalRevisionItem::STATUS_SUBMITTED_FOR_CONFIRMATION)
            ->each(function (ProposalRevisionItem $item) use ($confirmedAt): void {
                $item->update(['status' => ProposalRevisionItem::STATUS_CONFIRMED, 'confirmed_at' => $confirmedAt]);
                ProposalRevisionItemTransition::create(['revision_item_id' => $item->id, 'status' => ProposalRevisionItem::STATUS_CONFIRMED, 'occurred_at' => $confirmedAt]);
            });

        if ($cycle->items->every(fn (ProposalRevisionItem $item): bool => $item->fresh()->status === ProposalRevisionItem::STATUS_CONFIRMED)) {
            $cycle->update(['status' => ProposalRevisionCycle::STATUS_COMPLETED, 'completed_at' => $confirmedAt]);
        }
    }

    /**
     * @return Collection<int, ProposalWorkflowTask>
     */
    private function unblockSatisfiedDependents(ProposalWorkflowTask $task, \DateTimeInterface $availableAt): Collection
    {
        $tasks = ProposalWorkflowTask::query()
            ->with(['workflowRun.event.organization', 'assignedUser'])
            ->where('workflow_run_id', $task->workflow_run_id)
            ->lockForUpdate()
            ->get()
            ->keyBy('process_step_id');

        $blockedTasks = $tasks->filter(
            fn (ProposalWorkflowTask $candidate): bool => $candidate->status === ProposalWorkflowTask::STATUS_BLOCKED
        );

        $dependencyPrerequisites = ProposalProcessStepDependency::query()
            ->whereIn('step_id', $blockedTasks->pluck('process_step_id'))
            ->get(['step_id', 'prerequisite_step_id'])
            ->groupBy('step_id')
            ->map(fn ($dependencies) => $dependencies->pluck('prerequisite_step_id'));

        /** @var Collection<int, ProposalWorkflowTask> $unblocked */
        $unblocked = new Collection;

        foreach ($blockedTasks as $blockedTask) {
            $prerequisiteStepIds = $dependencyPrerequisites->get($blockedTask->process_step_id, collect());
            $prerequisitesSatisfied = $prerequisiteStepIds->every(function (string $prerequisiteStepId) use ($tasks): bool {
                $prerequisiteTask = $tasks->get($prerequisiteStepId);

                return $prerequisiteTask !== null
                    && in_array($prerequisiteTask->status, self::SATISFIED_PREREQUISITE_STATUSES, true);
            });

            if (data_get($blockedTask->metadata, 'legacy_venue_amendment_gate')) {
                $prerequisitesSatisfied = $tasks->where('assigned_role', 'chief_security')
                    ->every(fn (ProposalWorkflowTask $security): bool => in_array($security->status, self::SATISFIED_PREREQUISITE_STATUSES, true));
            }
            if ($blockedTask->assigned_role === 'osa' && $tasks->contains(fn (ProposalWorkflowTask $candidate): bool => $candidate->assigned_role === 'venue_custodian' && ! in_array($candidate->status, self::SATISFIED_PREREQUISITE_STATUSES, true))) {
                $prerequisitesSatisfied = false;
            }

            if ($prerequisitesSatisfied) {
                $blockedTask->update([
                    'status' => ProposalWorkflowTask::STATUS_AVAILABLE,
                    'available_at' => $availableAt,
                ]);
                $unblocked->push($blockedTask);
            }
        }

        return $unblocked;
    }

    private function markRunApprovedWhenComplete(ProposalWorkflowRun $run, \DateTimeInterface $completedAt, User $actor): void
    {
        $hasOpenRequiredTask = ProposalWorkflowTask::query()
            ->where('workflow_run_id', $run->id)
            ->whereHas('processStep', fn (Builder $query): Builder => $query->where('is_required', true))
            ->whereNotIn('status', self::SATISFIED_PREREQUISITE_STATUSES)
            ->exists();

        if (! $hasOpenRequiredTask) {
            $run->update([
                'status' => ProposalWorkflowRun::STATUS_APPROVED,
                'completed_at' => $completedAt,
            ]);

            $this->markParticipantScopeApproved($run, $completedAt, $actor);
        }
    }

    private function activateOrganizerReview(ProposalWorkflowRun $run, Event $event): void
    {
        if ($run->participationScope || $event->status !== Event::STATUS_SUBMITTED) {
            return;
        }

        $event->update(['status' => Event::STATUS_UNDER_REVIEW]);

        EventParticipationScope::query()
            ->where('event_id', $event->id)
            ->where('participation_role', EventParticipationScope::ROLE_ORGANIZER)
            ->where('ppa_status', EventParticipationScope::PPA_SUBMITTED)
            ->update(['ppa_status' => EventParticipationScope::PPA_UNDER_REVIEW]);
    }

    private function markRunAndProposalRejected(ProposalWorkflowRun $run, Event $event, \DateTimeInterface $completedAt, User $actor, ?string $remarks): void
    {
        $run->update([
            'status' => ProposalWorkflowRun::STATUS_REJECTED,
            'completed_at' => $completedAt,
        ]);

        if ($scope = $this->participantScopeForRun($run)) {
            $scope->update([
                'ppa_status' => EventParticipationScope::PPA_REJECTED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $completedAt,
                'review_remarks' => $remarks,
                'approved_at' => null,
            ]);

            return;
        }

        $event->update([
            'status' => Event::STATUS_REJECTED,
        ]);
        $this->updateOrganizerScopeDecision($event, EventParticipationScope::PPA_REJECTED, $actor, $remarks, $completedAt);
    }

    private function markRunAndProposalRevisionRequested(ProposalWorkflowRun $run, Event $event, User $actor, ?string $remarks): void
    {
        $run->update([
            'status' => ProposalWorkflowRun::STATUS_REVISION_REQUESTED,
            'completed_at' => null,
        ]);

        if ($scope = $this->participantScopeForRun($run)) {
            $scope->update([
                'ppa_status' => EventParticipationScope::PPA_REVISION_REQUESTED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_remarks' => $remarks,
                'approved_at' => null,
            ]);

            return;
        }

        $event->update([
            'status' => Event::STATUS_REVISION_REQUESTED,
        ]);
        $this->updateOrganizerScopeDecision($event, EventParticipationScope::PPA_REVISION_REQUESTED, $actor, $remarks, now());
    }

    private function updateOrganizerScopeDecision(
        Event $event,
        string $status,
        User $actor,
        ?string $remarks,
        \DateTimeInterface $decidedAt,
    ): void {
        EventParticipationScope::query()
            ->where('event_id', $event->id)
            ->where('participation_role', EventParticipationScope::ROLE_ORGANIZER)
            ->update([
                'ppa_status' => $status,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $decidedAt,
                'review_remarks' => $remarks,
                'approved_at' => null,
            ]);
    }

    private function markParticipantScopeApproved(ProposalWorkflowRun $run, \DateTimeInterface $completedAt, User $actor): void
    {
        $scope = $this->participantScopeForRun($run);

        if (! $scope) {
            return;
        }

        $scope->update([
            'ppa_status' => EventParticipationScope::PPA_APPROVED,
            'reviewed_by' => $actor->id,
            'reviewed_at' => $completedAt,
            'review_remarks' => null,
            'approved_at' => $completedAt,
        ]);
    }

    private function participantScopeForRun(ProposalWorkflowRun $run): ?EventParticipationScope
    {
        if ($run->relationLoaded('participationScope')) {
            return $run->participationScope;
        }

        return $run->participationScope()->first();
    }
}
