<?php

namespace App\Services;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Models\ApprovalTrail;
use App\Models\CanonicalPpaPacket;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalRevisionChange;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalRevisionItem;
use App\Models\ProposalRevisionItemTransition;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use App\Notifications\EventWorkflowNotification;
use App\Support\ProposalRevisionTargets;
use DomainException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProposalWorkflowService
{
    public function __construct(
        private readonly ProposalWorkflowAssignmentResolver $assignmentResolver,
        private readonly EventNotificationService $notifications,
        private readonly ProposalRevisionTargets $revisionTargets,
    ) {}

    /**
     * Bind an event proposal to an immutable published template workflow run on first submission.
     * Idempotent: returns existing run if already bound.
     */
    public function bindFirstSubmission(Event $event, User $actor): ProposalWorkflowRun
    {
        $existing = ProposalWorkflowRun::where('event_id', $event->id)
            ->whereNull('event_participation_scope_id')
            ->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($event, $actor): ProposalWorkflowRun {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $existing = ProposalWorkflowRun::where('event_id', $event->id)
                ->whereNull('event_participation_scope_id')
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $templateVersion = $this->resolveApplicableTemplateVersion($event);

            if ($event->event_domain !== 'hr') {
                app(VenueCustodianTemplateCutover::class)->assertSafeGraph($templateVersion);
            }

            return $this->createRunFromTemplate($event, $actor, $templateVersion);
        });
    }

    /**
     * Bind a participant scope packet to an immutable published participant template workflow run.
     * Idempotent: returns existing run if the scope is already bound.
     */
    public function bindParticipantSubmission(EventParticipationScope $scope, User $actor): ProposalWorkflowRun
    {
        $scope->loadMissing(['event.organization', 'organization']);

        $existing = ProposalWorkflowRun::where('event_participation_scope_id', $scope->id)->first();
        if ($existing) {
            return $existing;
        }

        $event = $scope->event;

        return DB::transaction(function () use ($scope, $event, $actor): ProposalWorkflowRun {
            Event::query()->lockForUpdate()->findOrFail($event->id);
            $existing = ProposalWorkflowRun::where('event_participation_scope_id', $scope->id)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $this->assertParticipantPresidentExists($scope);
            $templateVersion = $this->resolveApplicableParticipantTemplateVersion($scope);

            return $this->createRunFromTemplate($event, $actor, $templateVersion, $scope);
        });
    }

    /**
     * @return Collection<int, ProposalWorkflowTask>
     */
    /** @param array<string, string|null> $revisionResponses */
    public function reopenReturnedTasksForResubmission(Event $event, array $revisionResponses = [], bool $legacyReturnedTasksAddressed = false, ?EventParticipationScope $scope = null, ?User $actor = null): Collection
    {
        $run = ProposalWorkflowRun::query()
            ->where('event_id', $event->id)
            ->when($scope, fn ($query) => $query->where('event_participation_scope_id', $scope->id), fn ($query) => $query->whereNull('event_participation_scope_id'))
            ->lockForUpdate()
            ->first();

        if (! $run) {
            return collect();
        }
        if ($run->isClosed()) {
            throw new DomainException('This approval is closed.');
        }

        $returnedTasks = ProposalWorkflowTask::query()
            ->with(['assignedUser', 'processStep', 'workflowRun.event.organization'])
            ->where('workflow_run_id', $run->id)
            ->where('status', ProposalWorkflowTask::STATUS_REVISION_REQUESTED)
            ->lockForUpdate()
            ->orderBy('display_order')
            ->get();

        $organizationType = data_get($run->metadata, 'organization_type');
        $returnedTasks = $returnedTasks->reject(
            fn (ProposalWorkflowTask $task): bool => $task->processStep?->excludesOrganizationType($organizationType) === true
                || ($task->assigned_role === 'organization_head' && data_get($run->metadata, 'submitter_based_endorsement')
                    && ! ProposalProcessStep::requiresOrganizationEndorsement($organizationType))
        );

        if ($returnedTasks->isEmpty()) {
            throw new DomainException('Returned approval tasks must be addressed before resubmission.');
        }

        $run->loadMissing(['event.canonicalPpaPacket', 'participationScope.canonicalPpaPacket']);
        $packet = $run->participationScope?->canonicalPpaPacket ?: $run->event->canonicalPpaPacket;
        $cycle = ProposalRevisionCycle::query()
            ->where('workflow_run_id', $run->id)
            ->where('status', ProposalRevisionCycle::STATUS_OPEN)
            ->with('items')
            ->lockForUpdate()
            ->first();

        $reevaluateEndorsement = $actor && data_get($run->metadata, 'submitter_based_endorsement')
            && ProposalProcessStep::requiresOrganizationEndorsement($organizationType);

        if (! $cycle) {
            $latestReturnedAt = $returnedTasks
                ->map(fn (ProposalWorkflowTask $task) => $task->decided_at ?? $task->completed_at ?? $task->updated_at)
                ->filter()
                ->sortDesc()
                ->first();
            $latestPacketCorrectionAt = collect([$packet?->updated_at])
                ->filter()
                ->sortDesc()
                ->first();

            if (! $latestReturnedAt || ! $latestPacketCorrectionAt || $latestPacketCorrectionAt->lessThanOrEqualTo($latestReturnedAt)) {
                throw new DomainException('Edit the returned proposal before resubmitting the approval task.');
            }

            $reopened = $this->reopenLegacyReturnedTasks($returnedTasks, $legacyReturnedTasksAddressed, $run, $reevaluateEndorsement);
            if ($reevaluateEndorsement) {
                return $this->reopenAfterEndorsement($event, $run, $actor, $reopened);
            }

            return $reopened;
        }

        $this->recordRevisionChanges($cycle, $returnedTasks, $revisionResponses);

        $availableAt = now();
        $run->update([
            'status' => ProposalWorkflowRun::STATUS_IN_PROGRESS,
            'submitted_at' => $availableAt,
            'completed_at' => null,
        ]);

        $allTasks = ProposalWorkflowTask::query()
            ->with('processStep.dependencies')
            ->where('workflow_run_id', $run->id)
            ->lockForUpdate()
            ->get()
            ->keyBy('process_step_id');

        $isVenueAmendment = data_get($cycle->metadata, 'kind') === 'venue_amendment';
        $reevaluateEndorsement = ! $isVenueAmendment && $reevaluateEndorsement;
        $reactivated = new Collection;
        foreach ($allTasks as $task) {
            if (($reevaluateEndorsement && $task->assigned_role === 'organization_head')
                || data_get($task->metadata, 'reason') === ProposalProcessStep::NO_PARTICIPANT_ORGANIZATION_ROUTE
                || $task->processStep?->excludesOrganizationType($organizationType)
                || ($task->assigned_role === 'organization_head' && data_get($run->metadata, 'submitter_based_endorsement')
                    && ! ProposalProcessStep::requiresOrganizationEndorsement($organizationType))
                || ($isVenueAmendment && ! $this->isVenueDependentTask($task))) {
                continue;
            }
            $applicable = $task->assigned_role === 'venue_custodian'
                ? ($scope === null && $event->event_domain !== 'hr' && $event->location_type === 'on-campus')
                : $this->taskAppliesToPacket($task, $packet);
            $newlyApplicableCustodian = $task->assigned_role === 'venue_custodian'
                && $task->status === ProposalWorkflowTask::STATUS_NOT_REQUIRED && $applicable;
            $venueChanged = $task->assigned_role === 'venue_custodian'
                && data_get($task->metadata, 'assignment.scope.venue_id') !== $event->venue_id;
            if (($isVenueAmendment || $newlyApplicableCustodian || $venueChanged) && $applicable && $task->assigned_role === 'venue_custodian') {
                $resolverActor = $actor ?? ($run->started_by ? User::find($run->started_by) : null);
                if (! $resolverActor) {
                    throw new DomainException('An authorized organizer is required to resolve the Custodian.');
                }
                $assignment = $this->assignmentResolver->resolve($event, $task->processStep, $resolverActor);
                $metadata = $task->metadata ?? [];
                unset($metadata['eligibility'], $metadata['custodian_eligibility']);
                $metadata['assignment'] = $assignment['metadata']['assignment'];
                $task->update([
                    'assigned_user_id' => $assignment['assigned_user_id'],
                    'assigned_role' => $assignment['assigned_role'],
                    'assigned_scope' => $assignment['assigned_scope'],
                    'metadata' => $metadata,
                ]);
            }
            $reopenForReapproval = $newlyApplicableCustodian || $task->status === ProposalWorkflowTask::STATUS_REVISION_REQUESTED
                || (! $isVenueAmendment
                    && $task->processStep?->is_required
                    && $task->status === ProposalWorkflowTask::STATUS_APPROVED);
            if (! $applicable) {
                $previousStatus = $task->status;
                $updates = ['status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED, 'decision' => ProposalWorkflowTask::DECISION_NOT_REQUIRED, 'completed_at' => $availableAt];
                if ($task->assigned_role === 'venue_custodian') {
                    $metadata = $task->metadata ?? [];
                    unset($metadata['assignment'], $metadata['eligibility'], $metadata['custodian_eligibility']);
                    $metadata['system_not_required'] = true;
                    $updates += ['assigned_user_id' => null, 'metadata' => $metadata];
                }
                $task->update($updates);
                if ($task->assigned_role === 'venue_custodian' && $previousStatus !== ProposalWorkflowTask::STATUS_NOT_REQUIRED) {
                    $this->recordSystemNotRequired($event, $task, $actor ?? User::findOrFail($run->started_by), $previousStatus, $availableAt);
                }

                continue;
            }
            if ($reopenForReapproval) {
                $metadata = $task->metadata ?? [];
                data_set($metadata, 'revision.reopened_at', $availableAt->toIso8601String());
                $task->update(['status' => ProposalWorkflowTask::STATUS_BLOCKED, 'decision' => null, 'remarks' => null, 'decided_by' => null, 'decided_at' => null, 'completed_at' => null, 'available_at' => null, 'metadata' => $metadata]);
                $reactivated->push($task);
            }
            if ($task->needsReassignment()) {
                $metadata = $task->metadata ?? [];
                data_set($metadata, 'eligibility.paused', true);
                data_set($metadata, 'eligibility.previous_status', ProposalWorkflowTask::STATUS_BLOCKED);
                $task->update(['metadata' => $metadata, 'available_at' => null]);
            } elseif ($task->status === ProposalWorkflowTask::STATUS_PAUSED) {
                $task->update(['status' => ProposalWorkflowTask::STATUS_BLOCKED, 'available_at' => null]);
            }
        }

        if ($reevaluateEndorsement) {
            $reactivated = $this->reopenAfterEndorsement($event, $run, $actor, $reactivated);
        } else {
            $reactivated = $this->openReactivatedTasks($run, $allTasks, $reactivated, $availableAt);
        }

        $cycle->update(['status' => ProposalRevisionCycle::STATUS_SUBMITTED, 'resubmitted_at' => $availableAt, 'closed_at' => $availableAt]);

        return $reactivated->map->fresh(['assignedUser', 'workflowRun.event.organization']);
    }

    /**
     * Return venue-dependent workflow tasks to the organizer during a venue amendment.
     *
     * Prior Approval Trails are intentionally preserved. The live task rows are reopened on the
     * same Workflow Run after the organizer submits replacement venue evidence.
     *
     * @return Collection<int, ProposalWorkflowTask>
     */
    public function returnVenueDependentTasksForAmendment(Event $event, User $actor, string $reason): Collection
    {
        $run = ProposalWorkflowRun::query()
            ->where('event_id', $event->id)
            ->whereNull('event_participation_scope_id')
            ->lockForUpdate()
            ->first();

        if (! $run) {
            return collect();
        }
        if ($run->isClosed()) {
            throw new DomainException('This approval is closed.');
        }

        $tasks = ProposalWorkflowTask::query()
            ->with('processStep')
            ->where('workflow_run_id', $run->id)
            ->lockForUpdate()
            ->orderBy('display_order')
            ->get();

        if ($event->event_domain !== 'hr' && ! $tasks->contains('assigned_role', 'venue_custodian')) {
            $successor = $this->resolveApplicableTemplateVersion($event);
            $gate = $successor->steps->first(fn (ProposalProcessStep $step): bool => $this->assignmentResolver->normalizeRoleKey(data_get($step->condition_config, 'assigned_role')) === 'venue_custodian');
            if (! $gate || ! $gate->is_required) {
                throw new DomainException('A published Custodian successor template is required before this venue can be amended.');
            }
            $tasks->push(ProposalWorkflowTask::create([
                'workflow_run_id' => $run->id,
                'process_step_id' => $gate->id,
                'status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
                'display_order' => $gate->display_order,
                'step_key' => $gate->step_key,
                'step_type' => $gate->step_type,
                'title' => $gate->title,
                'description' => $gate->description,
                'assigned_role' => 'venue_custodian',
                'assigned_scope' => 'venue',
                'metadata' => ['legacy_venue_amendment_gate' => true],
            ]));
        }

        $returnedAt = now();
        $undo = [
            'run' => $run->getAttributes(),
            'tasks' => $tasks->mapWithKeys(fn (ProposalWorkflowTask $task): array => [$task->id => $task->fresh()->getAttributes()])->all(),
        ];
        $organizationType = data_get($run->metadata, 'organization_type');
        $returnedTasks = $tasks->filter(fn (ProposalWorkflowTask $task): bool => $this->isVenueDependentTask($task)
            && ! $task->processStep?->excludesOrganizationType($organizationType));

        if ($returnedTasks->isEmpty()) {
            return collect();
        }

        $this->openVenueAmendmentRevisionCycle($run, $returnedTasks, $event, $actor, $reason, $returnedAt);

        $runMetadata = $run->metadata ?? [];
        data_set($runMetadata, 'venue_amendment', [
            'reason' => trim($reason),
            'returned_by' => [
                'id' => $actor->id,
                'name' => $actor->name,
            ],
            'returned_at' => $returnedAt->toIso8601String(),
            'permit_version' => $event->permit_version,
            'undo' => $undo,
        ]);

        $run->update([
            'status' => ProposalWorkflowRun::STATUS_REVISION_REQUESTED,
            'completed_at' => null,
            'metadata' => $runMetadata,
        ]);

        $returnedTasks->each(function (ProposalWorkflowTask $task) use ($actor, $event, $reason, $returnedAt): void {
            $metadata = $task->metadata ?? [];
            data_set($metadata, 'venue_amendment_return', [
                'reason' => trim($reason),
                'returned_by' => [
                    'id' => $actor->id,
                    'name' => $actor->name,
                ],
                'returned_at' => $returnedAt->toIso8601String(),
                'permit_version' => $event->permit_version,
                'previous_status' => $task->status,
                'previous_decision' => $task->decision,
            ]);

            $task->update([
                'status' => ProposalWorkflowTask::STATUS_REVISION_REQUESTED,
                'decision' => null,
                'remarks' => 'Venue amendment: '.trim($reason),
                'decided_by' => null,
                'decided_at' => $returnedAt,
                'completed_at' => $returnedAt,
                'available_at' => null,
                'metadata' => $metadata,
            ]);
        });

        return $returnedTasks->map->fresh(['assignedUser', 'workflowRun.event.organization']);
    }

    /** Puts the approvals back exactly as they were before the venue change; its decision history stays. */
    public function restoreTasksAfterAmendment(ProposalWorkflowRun $run): void
    {
        $undo = data_get($run->metadata, 'venue_amendment.undo');
        $now = now();

        ProposalRevisionCycle::query()->where('workflow_run_id', $run->id)
            ->whereIn('status', [ProposalRevisionCycle::STATUS_OPEN, ProposalRevisionCycle::STATUS_SUBMITTED])
            ->update(['status' => ProposalRevisionCycle::STATUS_CLOSED, 'updated_at' => $now]);

        foreach ($run->tasks()->lockForUpdate()->get() as $task) {
            if ($before = $undo['tasks'][$task->id] ?? null) {
                $task->setRawAttributes(array_replace($task->getAttributes(), Arr::except($before, ['updated_at'])))->save();
            }
        }

        $run->setRawAttributes(array_replace($run->getAttributes(), Arr::except($undo['run'], ['updated_at'])))->save();
    }

    /**
     * Resolve the highest priority applicable published template version for the event.
     */
    public function resolveApplicableTemplateVersion(Event $event): ProposalProcessTemplateVersion
    {
        return $this->resolveApplicableTemplateVersionFor($event);
    }

    public function resolveApplicableParticipantTemplateVersion(EventParticipationScope $scope): ProposalProcessTemplateVersion
    {
        $scope->loadMissing(['event.organization', 'organization']);

        return $this->resolveApplicableTemplateVersionFor($scope->event, $scope);
    }

    /**
     * Resolve the highest priority applicable published template version for an event or participant scope.
     */
    private function resolveApplicableTemplateVersionFor(Event $event, ?EventParticipationScope $scope = null): ProposalProcessTemplateVersion
    {
        return $this->findApplicableTemplateVersion($event, $scope) ?? ($scope
            ? $this->ensureDefaultPublishedParticipantTemplate()
            : $this->ensureDefaultPublishedTemplate());
    }

    /**
     * Describe the review steps a first submission would create, without writing anything.
     *
     * @return list<array{title: string, reviewer: string|null, role: string|null, role_key: string|null, not_required: bool, not_required_reason?: string, approved_on_submission?: bool, scope_name?: string|null, unassigned: bool}>
     */
    public function previewOrganizerRoute(Event $event, User $actor): array
    {
        $templateVersion = $this->findApplicableTemplateVersion($event);

        if (! $templateVersion) {
            return [];
        }

        if ($event->event_domain !== 'hr') {
            app(VenueCustodianTemplateCutover::class)->assertSafeGraph($templateVersion);
        }

        $organizationType = $this->organizerTypeForApplicability($event, null);
        $steps = $templateVersion->steps()->with('dependencies')->orderBy('display_order')->get();
        $this->assertOrganizationEndorsementGraph($steps, $organizationType);

        return $steps
            ->map(function (ProposalProcessStep $step) use ($event, $actor, $organizationType): array {
                $preview = [
                    'title' => $step->title,
                    'reviewer' => null,
                    'role' => null,
                    'role_key' => $this->assignmentResolver->normalizeRoleKey(data_get($step->condition_config, 'assigned_role')),
                    'not_required' => false,
                    'unassigned' => false,
                ];

                $exclusion = $this->organizationTypeExclusion($step, $organizationType, $this->hrOrganizerType($event, null));
                if ($exclusion) {
                    return ['not_required' => true, 'not_required_reason' => $exclusion['reason']] + $preview;
                }

                if ($this->custodianStepIsExempt($step, $event, null)) {
                    return ['not_required' => true] + $preview;
                }

                try {
                    $assignment = $this->assignmentResolver->resolve($event, $step, $actor);
                } catch (WorkflowAssignmentResolutionException $exception) {
                    return ['role' => $exception->roleLabel, 'scope_name' => $exception->scopeName, 'unassigned' => true] + $preview;
                }

                if ($this->presidentSubmitted($assignment, $organizationType, $actor)) {
                    return ['approved_on_submission' => true] + $preview;
                }

                return [
                    'reviewer' => data_get($assignment, 'metadata.assignment.assigned_user_snapshot.name'),
                    'role' => data_get($assignment, 'metadata.assignment.role_label'),
                ] + $preview;
            })
            ->values()
            ->all();
    }

    private function organizerTypeForApplicability(Event $event, ?EventParticipationScope $scope): ?string
    {
        if ($event->event_domain === 'hr') {
            return null;
        }

        return $scope ? $scope->organization?->type : $event->organization?->type;
    }

    private function custodianStepIsExempt(ProposalProcessStep $step, Event $event, ?EventParticipationScope $scope): bool
    {
        return $this->assignmentResolver->normalizeRoleKey(data_get($step->condition_config, 'assigned_role')) === 'venue_custodian'
            && ($scope !== null || $event->event_domain === 'hr' || $event->location_type !== 'on-campus');
    }

    private function findApplicableTemplateVersion(Event $event, ?EventParticipationScope $scope = null): ?ProposalProcessTemplateVersion
    {
        $event->loadMissing(['organization']);
        $scope?->loadMissing(['organization']);

        $now = now();
        $rules = ProposalTemplateApplicabilityRule::query()
            ->where('status', ProposalTemplateApplicabilityRule::STATUS_ACTIVE)
            ->where(function ($query) use ($now): void {
                $query->whereNull('effective_start')->orWhere('effective_start', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('effective_end')->orWhere('effective_end', '>=', $now);
            })
            ->whereHas('templateVersion', function ($query): void {
                $query->where('status', ProposalProcessTemplateVersion::STATUS_PUBLISHED)
                    ->whereHas('template', function ($tQuery): void {
                        $tQuery->where('status', ProposalProcessTemplate::STATUS_ACTIVE);
                    });
            })
            ->with('templateVersion')
            ->orderByDesc('priority')
            ->get()
            // Equal priorities go to the newest publication, so a revision takes over from its source.
            ->sortBy([
                ['priority', 'desc'],
                ['templateVersion.published_at', 'desc'],
                ['templateVersion.version_number', 'desc'],
            ])
            ->values();

        $targetRole = $scope ? EventParticipationScope::ROLE_PARTICIPANT
            : ($event->canonicalPpaPacket?->activity_role === CanonicalPpaPacket::ROLE_CO_ORGANIZER ? 'co_organizer' : EventParticipationScope::ROLE_ORGANIZER);
        $subjectOrganization = $scope ? $scope->organization : $event->organization;
        $subjectCollegeId = $scope?->college_id ?: $subjectOrganization?->college_id;
        $subjectOrgType = $subjectOrganization?->type ?? $subjectOrganization?->organization_type;
        $rules = $rules->filter(fn (ProposalTemplateApplicabilityRule $rule): bool => ($rule->college_id === null || $rule->college_id === $subjectCollegeId)
            && ($rule->organization_type === null || $rule->organization_type === $subjectOrgType)
            && ($rule->event_domain === null || $rule->event_domain === $event->event_domain)
            && ($rule->location_type === null || $rule->location_type === $event->location_type)
            && ($rule->activity_category === null || $rule->activity_category === $event->proposal_category)
        );

        foreach ($rules as $rule) {
            if ($rule->is_default) {
                continue;
            }

            if (! $this->ruleMatchesOrganizerRole($rule, $targetRole)) {
                continue;
            }

            return $rule->templateVersion;
        }

        $defaultRule = $rules
            ->filter(fn (ProposalTemplateApplicabilityRule $rule): bool => $this->ruleMatchesOrganizerRole($rule, $targetRole))
            ->firstWhere('is_default', true);
        if (! $defaultRule && $targetRole === 'co_organizer') {
            $defaultRule = $rules->where('organizer_role', EventParticipationScope::ROLE_ORGANIZER)->firstWhere('is_default', true);
        }
        if ($defaultRule) {
            return $defaultRule->templateVersion;
        }

        return null;
    }

    /**
     * Ensure a default published template version exists with standard endorsement and approval steps.
     */
    public function ensureDefaultPublishedTemplate(): ProposalProcessTemplateVersion
    {
        return DB::transaction(function (): ProposalProcessTemplateVersion {
            $template = ProposalProcessTemplate::firstOrCreate(
                ['name' => ProposalProcessTemplate::STANDARD_ORGANIZER_NAME],
                [
                    'description' => 'Canonical multi-step approval workflow for student organization event proposals.',
                    'status' => ProposalProcessTemplate::STATUS_ACTIVE,
                ]
            );

            $template = ProposalProcessTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $publishedVersion = $template->publishedVersion;
            if ($publishedVersion) {
                return $publishedVersion;
            }

            $version = ProposalProcessTemplateVersion::create([
                'template_id' => $template->id,
                'version_number' => 1,
                'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
                'summary' => 'Initial standard approval workflow template version.',
            ]);

            $head = $version->steps()->create(OrganizerStepApplicabilityTemplateCutover::headAttributes());

            $step1 = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => 'adviser_endorsement',
                'title' => 'Adviser Endorsement',
                'description' => 'Endorsement by the organization faculty adviser.',
                'step_type' => ProposalProcessStep::TYPE_ENDORSEMENT,
                'phase' => 'endorsement',
                'display_order' => 2,
                'is_required' => true,
                'is_gate' => false,
                'condition_config' => ['assigned_role' => 'adviser', 'assigned_scope' => 'organization', 'organization_types' => OrganizerStepApplicabilityTemplateCutover::DEFAULT_TYPES['adviser']],
            ]);

            $step2 = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => 'dept_chair_endorsement',
                'title' => 'Department Chair Endorsement',
                'description' => 'Endorsement by the department chairperson.',
                'step_type' => ProposalProcessStep::TYPE_ENDORSEMENT,
                'phase' => 'endorsement',
                'display_order' => 3,
                'is_required' => true,
                'is_gate' => false,
                'condition_config' => ['assigned_role' => 'dept_chair', 'assigned_scope' => 'department', 'organization_types' => OrganizerStepApplicabilityTemplateCutover::DEFAULT_TYPES['dept_chair']],
            ]);

            $step3 = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => 'college_dean_endorsement',
                'title' => 'College Dean Endorsement',
                'description' => 'Endorsement by the college dean.',
                'step_type' => ProposalProcessStep::TYPE_ENDORSEMENT,
                'phase' => 'endorsement',
                'display_order' => 4,
                'is_required' => true,
                'is_gate' => false,
                'condition_config' => ['assigned_role' => 'college_dean', 'assigned_scope' => 'college', 'organization_types' => OrganizerStepApplicabilityTemplateCutover::DEFAULT_TYPES['college_dean']],
            ]);

            $step4 = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => 'security_clearance',
                'title' => 'Security Clearance',
                'description' => 'Clearance from the Office of Security for campus safety routing.',
                'step_type' => ProposalProcessStep::TYPE_CLEARANCE,
                'phase' => 'clearance',
                'display_order' => 5,
                'is_required' => true,
                'is_gate' => false,
                'condition_config' => ['assigned_role' => 'chief_security', 'assigned_scope' => 'university'],
            ]);

            $custodian = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => 'venue_custodian_approval',
                'title' => 'Venue Custodian Approval',
                'description' => 'Review use of the selected managed on-campus venue.',
                'step_type' => ProposalProcessStep::TYPE_APPROVAL,
                'phase' => 'venue',
                'display_order' => 6,
                'is_required' => true,
                'is_gate' => true,
                'condition_config' => ['assigned_role' => 'venue_custodian', 'assigned_scope' => 'venue', 'location_type' => 'on-campus'],
            ]);

            $step5 = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => 'osa_review_and_approval',
                'title' => 'OSA Review & Approval',
                'description' => 'Final review and permit issuance by the Office of Student Affairs.',
                'step_type' => ProposalProcessStep::TYPE_APPROVAL,
                'phase' => 'approval',
                'display_order' => 7,
                'is_required' => true,
                'is_gate' => true,
                'condition_config' => ['assigned_role' => 'osa', 'assigned_scope' => 'university'],
            ]);

            ProposalProcessStepDependency::create([
                'step_id' => $step1->id,
                'prerequisite_step_id' => $head->id,
            ]);

            // Dependencies
            ProposalProcessStepDependency::create([
                'step_id' => $step2->id,
                'prerequisite_step_id' => $step1->id,
            ]);

            ProposalProcessStepDependency::create([
                'step_id' => $step3->id,
                'prerequisite_step_id' => $step2->id,
            ]);

            ProposalProcessStepDependency::create([
                'step_id' => $step4->id,
                'prerequisite_step_id' => $step1->id,
            ]);

            ProposalProcessStepDependency::create([
                'step_id' => $custodian->id,
                'prerequisite_step_id' => $step4->id,
            ]);

            ProposalProcessStepDependency::create([
                'step_id' => $step5->id,
                'prerequisite_step_id' => $custodian->id,
            ]);

            ProposalProcessStepDependency::create([
                'step_id' => $step5->id,
                'prerequisite_step_id' => $step3->id,
            ]);

            ProposalProcessStepDependency::create([
                'step_id' => $step5->id,
                'prerequisite_step_id' => $step4->id,
            ]);

            // Default applicability rule
            ProposalTemplateApplicabilityRule::create([
                'template_version_id' => $version->id,
                'priority' => 0,
                'is_default' => true,
                'status' => ProposalTemplateApplicabilityRule::STATUS_ACTIVE,
            ]);

            // Publish version
            $version->update([
                'status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);

            return $version->fresh(['steps.dependencies']);
        });
    }

    public function ensureDefaultPublishedParticipantTemplate(): ProposalProcessTemplateVersion
    {
        return DB::transaction(function (): ProposalProcessTemplateVersion {
            $template = ProposalProcessTemplate::firstOrCreate(
                ['name' => 'Standard Participant PPA Workflow'],
                [
                    'description' => 'Canonical approval workflow for participant PPA packets under a parent event permit.',
                    'status' => ProposalProcessTemplate::STATUS_ACTIVE,
                ]
            );

            $template = ProposalProcessTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $publishedVersion = $template->publishedVersion;
            if ($publishedVersion && $publishedVersion->version_number >= 2) {
                return $publishedVersion;
            }

            $version = $template->versions()->create([
                'version_number' => 2,
                'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
                'summary' => 'Participant organization endorsement and institutional approval route.',
            ]);

            $route = [
                ['participant_president_endorsement', 'President Endorsement', 'organization_head', 'organization'],
                ['participant_adviser_review', 'Adviser Review', 'adviser', 'organization'],
                ['participant_chair_review', 'Department Chairperson Review', 'dept_chair', 'department'],
                ['participant_dean_review', 'College Dean Review', 'college_dean', 'college'],
                ['participant_osa_approval', 'Participant OSA Approval', 'osa', 'university'],
            ];
            $previous = null;
            foreach ($route as $index => [$key, $title, $role, $scope]) {
                $config = ['assigned_role' => $role, 'assigned_scope' => $scope];
                if (isset(OrganizerStepApplicabilityTemplateCutover::DEFAULT_TYPES[$role])) {
                    $config['organization_types'] = OrganizerStepApplicabilityTemplateCutover::DEFAULT_TYPES[$role];
                }
                $step = $version->steps()->create([
                    'step_key' => $key,
                    'title' => $title,
                    'step_type' => $index === 0 ? ProposalProcessStep::TYPE_ENDORSEMENT : ProposalProcessStep::TYPE_APPROVAL,
                    'phase' => 'participant_ppa',
                    'display_order' => $index + 1,
                    'is_required' => true,
                    'is_gate' => $role === 'osa',
                    'condition_config' => $config,
                ]);
                if ($previous) {
                    $step->dependencies()->create(['prerequisite_step_id' => $previous->id]);
                }
                $previous = $step;
            }

            $publishedVersion?->applicabilityRules()->update(['status' => ProposalTemplateApplicabilityRule::STATUS_INACTIVE]);

            ProposalTemplateApplicabilityRule::create([
                'template_version_id' => $version->id,
                'priority' => 0,
                'organizer_role' => EventParticipationScope::ROLE_PARTICIPANT,
                'is_default' => true,
                'status' => ProposalTemplateApplicabilityRule::STATUS_ACTIVE,
            ]);

            $version->update([
                'status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);

            return $version->fresh(['steps.dependencies']);
        });
    }

    private function createRunFromTemplate(
        Event $event,
        User $actor,
        ProposalProcessTemplateVersion $templateVersion,
        ?EventParticipationScope $scope = null,
    ): ProposalWorkflowRun {
        $steps = $templateVersion->steps()->with('dependencies')->orderBy('display_order')->get();
        $submittedAt = now();
        $organizationType = $this->organizerTypeForApplicability($event, $scope);
        $hrOrganizerType = $this->hrOrganizerType($event, $scope);
        $this->assertOrganizationEndorsementGraph($steps, $organizationType);

        $run = ProposalWorkflowRun::create([
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope?->id,
            'template_version_id' => $templateVersion->id,
            'status' => ProposalWorkflowRun::STATUS_IN_PROGRESS,
            'started_by' => $actor->id,
            'started_at' => $submittedAt,
            'submitted_at' => $submittedAt,
            'metadata' => [
                'proposal_subject' => $scope ? EventParticipationScope::ROLE_PARTICIPANT : EventParticipationScope::ROLE_ORGANIZER,
                'event_participation_scope_id' => $scope?->id,
            ] + ($organizationType === null ? [] : ['organization_type' => $organizationType])
                + ($steps->contains(fn ($step) => $this->isOrganizationHead($step)
                    && ($organizationType !== null || $this->organizationTypeExclusion($step, null, $hrOrganizerType) !== [])) ? ['submitter_based_endorsement' => true] : []),
        ]);

        $unresolved = [];
        foreach ($steps as $step) {
            $hasPrerequisites = $step->dependencies->isNotEmpty();

            $role = $this->assignmentResolver->normalizeRoleKey(data_get($step->condition_config, 'assigned_role'));
            if ($scope && in_array($role, ['venue_custodian', 'chief_security'], true)) {
                throw new DomainException('Participant routes cannot include Venue Custodian or Chief Security.');
            }

            $exemption = $scope && $organizationType === null && $role !== 'osa'
                ? ['reason' => ProposalProcessStep::NO_PARTICIPANT_ORGANIZATION_ROUTE]
                : $this->organizationTypeExclusion($step, $organizationType, $hrOrganizerType);
            $notRequired = $exemption !== [] || $this->custodianStepIsExempt($step, $event, $scope);
            try {
                $assignment = $notRequired
                    ? [
                        'assigned_user_id' => null,
                        'assigned_role' => $this->assignmentResolver->normalizeRoleKey(data_get($step->condition_config, 'assigned_role')),
                        'assigned_scope' => $exemption !== [] ? data_get($step->condition_config, 'assigned_scope') : 'venue',
                        'metadata' => [],
                    ]
                    : $this->assignmentResolver->resolve($event, $step, $actor, $scope);
            } catch (WorkflowAssignmentResolutionException $exception) {
                // Collected so the submitter and OSA see every missing reviewer at once.
                $unresolved[] = $exception;

                continue;
            }

            $autoApproved = $this->presidentSubmitted($assignment, $organizationType, $actor);

            $status = $hasPrerequisites ? ProposalWorkflowTask::STATUS_BLOCKED : ProposalWorkflowTask::STATUS_AVAILABLE;

            $createdTask = ProposalWorkflowTask::create([
                'workflow_run_id' => $run->id,
                'process_step_id' => $step->id,
                'status' => $notRequired ? ProposalWorkflowTask::STATUS_NOT_REQUIRED : $status,
                'display_order' => $step->display_order,
                'step_key' => $step->step_key,
                'step_type' => $step->step_type,
                'title' => $step->title,
                'description' => $step->description,
                'assigned_user_id' => $assignment['assigned_user_id'],
                'assigned_role' => $assignment['assigned_role'],
                'assigned_scope' => $assignment['assigned_scope'],
                'available_at' => ! $notRequired && ! $autoApproved && $status === ProposalWorkflowTask::STATUS_AVAILABLE ? $submittedAt : null,
                'metadata' => $assignment['metadata'] + [
                    'proposal_subject' => $scope ? EventParticipationScope::ROLE_PARTICIPANT : EventParticipationScope::ROLE_ORGANIZER,
                    'event_participation_scope_id' => $scope?->id,
                ],
            ]);
            if ($notRequired) {
                $this->recordSystemNotRequired($event, $createdTask, $actor, $status, $submittedAt, $exemption);
            } elseif ($autoApproved) {
                $this->recordPresidentSubmissionApproval($run, $createdTask, $actor, $status, $submittedAt, $this->presidentSubmissionEvidence($assignment, $organizationType));
            }
        }

        if ($unresolved !== []) {
            // The caller's transaction rolls the partly built run back.
            throw WorkflowAssignmentResolutionException::combine($unresolved);
        }

        $allTasks = $run->tasks()->with('processStep.dependencies')->get()->keyBy('process_step_id');
        $this->openReactivatedTasks($run, $allTasks, collect(), $submittedAt);

        $freshRun = $run->fresh(['tasks']);
        foreach ($freshRun->tasks as $createdTask) {
            if ($createdTask->assigned_user_id && ($event->event_domain === 'hr' || $createdTask->status === ProposalWorkflowTask::STATUS_AVAILABLE)) {
                $this->notifications->notifyWorkflowTaskAssigned($createdTask);
            }
        }

        return $freshRun;
    }

    private function ruleMatchesOrganizerRole(
        ProposalTemplateApplicabilityRule $rule,
        string $targetRole,
    ): bool {
        if ($targetRole === EventParticipationScope::ROLE_PARTICIPANT) {
            return $rule->organizer_role === EventParticipationScope::ROLE_PARTICIPANT;
        }

        if ($rule->organizer_role === EventParticipationScope::ROLE_PARTICIPANT) {
            return false;
        }

        return $rule->organizer_role === null
            || $rule->organizer_role === $targetRole;
    }

    private function assertOrganizationEndorsementGraph(Collection $steps, ?string $organizationType): void
    {
        if (ProposalProcessStep::requiresOrganizationEndorsement($organizationType)
            && ! app(OrganizerStepApplicabilityTemplateCutover::class)->hasEndorsementGraph($steps)) {
            throw new DomainException('The selected organizer workflow must start with one required President endorsement.');
        }
    }

    /** HR events ignore applicability lists, but their units have no President to endorse on a shared template. */
    private function hrOrganizerType(Event $event, ?EventParticipationScope $scope): ?string
    {
        return $scope === null && $event->event_domain === 'hr' ? $event->organization?->type : null;
    }

    private function organizationTypeExclusion(ProposalProcessStep $step, ?string $organizationType, ?string $hrOrganizerType = null): array
    {
        $isHead = $this->isOrganizationHead($step);
        if ($isHead) {
            $organizationType ??= $hrOrganizerType;
        }
        $excluded = $isHead && $organizationType !== null
            ? ! ProposalProcessStep::requiresOrganizationEndorsement($organizationType)
            : $step->excludesOrganizationType($organizationType);

        return $excluded ? ['reason' => ProposalProcessStep::ORGANIZATION_TYPE_EXCLUDED, 'organization_type' => $organizationType] : [];
    }

    private function isOrganizationHead(ProposalProcessStep $step): bool
    {
        return $this->assignmentResolver->normalizeRoleKey(data_get($step->condition_config, 'assigned_role')) === 'organization_head';
    }

    public function submissionNeedsPresident(Event $event, User $actor, ?EventParticipationScope $scope = null): bool
    {
        return $this->requiresSubmissionPresident($event, $scope)
            && $this->submissionPresident($event, $scope)?->id !== $actor->id;
    }

    public function assertParticipantPresidentExists(EventParticipationScope $scope): void
    {
        if ($this->requiresSubmissionPresident($scope->event, $scope) && ! $this->submissionPresident($scope->event, $scope)) {
            $step = OrganizerStepApplicabilityTemplateCutover::headAttributes();

            throw new WorkflowAssignmentResolutionException(
                'No active Organization Head is assigned to President Endorsement.',
                'organization_head',
                'Organization Head',
                'participant_president_endorsement',
                $step['title'],
            );
        }
    }

    private function requiresSubmissionPresident(Event $event, ?EventParticipationScope $scope): bool
    {
        $run = $scope ? $scope->workflowRun : $event->workflowRun;
        $type = $run ? data_get($run->metadata, 'organization_type') : $this->organizerTypeForApplicability($event, $scope);

        return ProposalProcessStep::requiresOrganizationEndorsement($type)
            && ($scope !== null || ! $event->pending_venue_amendment_reason)
            && (! $run || data_get($run->metadata, 'submitter_based_endorsement'));
    }

    private function submissionPresident(Event $event, ?EventParticipationScope $scope): ?User
    {
        $organization = $scope ? $scope->organization : $event->organization;

        return $organization
            ? app(ProposalGovernanceService::class)->resolveOrganizationHead($organization, $scope?->schoolYear ?? $event->schoolYear)
            : null;
    }

    private function presidentSubmitted(array $assignment, ?string $organizationType, User $actor): bool
    {
        return $assignment['assigned_role'] === 'organization_head'
            && ProposalProcessStep::requiresOrganizationEndorsement($organizationType)
            && $assignment['assigned_user_id'] === $actor->id;
    }

    private function presidentSubmissionEvidence(array $assignment, string $organizationType): array
    {
        return [
            'reason' => ProposalProcessStep::SUBMITTED_BY_ORGANIZATION_HEAD,
            'organization_type' => $organizationType,
            'president_assignment' => $assignment['metadata']['assignment'],
        ];
    }

    private function recordSystemNotRequired(Event $event, ProposalWorkflowTask $task, User $trigger, string $previousStatus, \DateTimeInterface $time, array $metadata = []): void
    {
        $evidence = ['triggered_by' => $trigger->id, 'recorded_at' => $time->format(DATE_ATOM)] + $metadata;
        $task->update([
            'status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
            'decision' => ProposalWorkflowTask::DECISION_NOT_REQUIRED,
            'completed_at' => $time,
            'metadata' => ['system_not_required' => true] + $evidence + ($task->metadata ?? []),
        ]);
        ApprovalTrail::create([
            'proposal_id' => $event->id,
            'workflow_run_id' => $task->workflow_run_id,
            'workflow_task_id' => $task->id,
            'actor_id' => $trigger->id,
            'decision' => ProposalWorkflowTask::DECISION_NOT_REQUIRED,
            'reference_id' => 'AT-'.$task->id.'-'.Str::uuid(),
            'previous_status' => $previousStatus,
            'resulting_status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
            'assigned_role' => $task->assigned_role,
            'assigned_scope' => $task->assigned_scope,
            'decided_at' => $time,
            'metadata' => ['actor_kind' => 'system'] + $evidence,
        ]);
    }

    private function recordPresidentSubmissionApproval(ProposalWorkflowRun $run, ProposalWorkflowTask $task, User $president, string $previousStatus, \DateTimeInterface $time, array $metadata): void
    {
        $evidence = ['triggered_by' => $president->id, 'recorded_at' => $time->format(DATE_ATOM)] + $metadata;
        $task->update([
            'status' => ProposalWorkflowTask::STATUS_APPROVED,
            'decision' => ProposalWorkflowTask::DECISION_APPROVED,
            'decided_by' => $president->id,
            'decided_at' => $time,
            'completed_at' => $time,
            'metadata' => ['auto_approved_by_submission' => true] + $evidence + ($task->metadata ?? []),
        ]);
        $trail = ApprovalTrail::create([
            'proposal_id' => $run->event_id,
            'workflow_run_id' => $run->id,
            'workflow_task_id' => $task->id,
            'actor_id' => $president->id,
            'decision' => ProposalWorkflowTask::DECISION_APPROVED,
            'reference_id' => 'AT-'.$task->id.'-'.Str::uuid(),
            'previous_status' => $previousStatus,
            'resulting_status' => ProposalWorkflowTask::STATUS_APPROVED,
            'assigned_role' => $task->assigned_role,
            'assigned_scope' => $task->assigned_scope,
            'decided_at' => $time,
            'metadata' => ['actor_kind' => 'submission'] + $evidence,
        ]);

        $run->update(['metadata' => ['president_submission_trail_id' => $trail->id] + $run->metadata]);
    }

    private function reopenAfterEndorsement(Event $event, ProposalWorkflowRun $run, User $actor, Collection $reactivated): Collection
    {
        $tasks = $run->tasks()->with('processStep.dependencies')->lockForUpdate()->get();
        $head = $tasks->firstWhere('assigned_role', 'organization_head');
        if (! $head) {
            return $reactivated;
        }
        $time = $run->submitted_at;
        $assignment = $this->assignmentResolver->resolve($event, $head->processStep, $actor, $run->participationScope);
        $organizationType = $run->metadata['organization_type'];
        $previousStatus = $head->status;
        $metadata = $run->metadata;
        unset($metadata['president_submission_trail_id']);
        $run->update(['metadata' => $metadata]);

        $headMetadata = $head->metadata ?? [];
        unset($headMetadata['auto_approved_by_submission'], $headMetadata['system_not_required'], $headMetadata['reason'], $headMetadata['triggered_by'], $headMetadata['recorded_at'], $headMetadata['president_assignment']);
        $head->update([
            'status' => ProposalWorkflowTask::STATUS_BLOCKED,
            'decision' => null,
            'remarks' => null,
            'decided_by' => null,
            'decided_at' => null,
            'completed_at' => null,
            'available_at' => null,
            'assigned_user_id' => $assignment['assigned_user_id'],
            'metadata' => $assignment['metadata'] + $headMetadata,
        ]);

        $reactivated = $reactivated->reject(fn (ProposalWorkflowTask $task): bool => $task->is($head))->values();
        if ($this->presidentSubmitted($assignment, $organizationType, $actor)) {
            $this->recordPresidentSubmissionApproval($run, $head, $actor, $previousStatus, $time, $this->presidentSubmissionEvidence($assignment, $organizationType));
        }

        foreach ($tasks->whereIn('status', [ProposalWorkflowTask::STATUS_AVAILABLE, ProposalWorkflowTask::STATUS_IN_PROGRESS]) as $task) {
            $task->update(['status' => ProposalWorkflowTask::STATUS_BLOCKED, 'available_at' => null]);
        }

        return $this->openReactivatedTasks($run, $tasks, $reactivated, $time)
            ->map->fresh(['assignedUser', 'workflowRun.event.organization'])
            ->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)
            ->values();
    }

    private function openReactivatedTasks(ProposalWorkflowRun $run, Collection $allTasks, Collection $reactivated, \DateTimeInterface $availableAt): Collection
    {
        $allTasks = $allTasks->keyBy('process_step_id');
        $endorsementPending = $run->organizationEndorsementIsPending($allTasks);
        foreach ($allTasks->where('status', ProposalWorkflowTask::STATUS_BLOCKED) as $task) {
            if ((! $endorsementPending || $task->assigned_role === 'organization_head')
                && $this->returnedTaskCanOpen($task, $allTasks, $reactivated->pluck('process_step_id'))) {
                $task->update(['status' => ProposalWorkflowTask::STATUS_AVAILABLE, 'available_at' => $availableAt]);
                if (! $reactivated->contains('id', $task->id)) {
                    $reactivated->push($task);
                }
            }
        }

        return $reactivated;
    }

    /**
     * @param  Collection<string, ProposalWorkflowTask>  $allTasksByStep
     * @param  Collection<int, string>  $returnedStepIds
     */
    private function returnedTaskCanOpen(ProposalWorkflowTask $task, Collection $allTasksByStep, Collection $returnedStepIds): bool
    {
        $task->loadMissing('processStep.dependencies');

        if ($task->assigned_role === 'osa' && $allTasksByStep->contains(fn (ProposalWorkflowTask $candidate): bool => $candidate->assigned_role === 'venue_custodian' && ! in_array($candidate->status, [ProposalWorkflowTask::STATUS_APPROVED, ProposalWorkflowTask::STATUS_NOT_REQUIRED], true))) {
            return false;
        }
        if (data_get($task->metadata, 'legacy_venue_amendment_gate')) {
            return $allTasksByStep->where('assigned_role', 'chief_security')->every(fn (ProposalWorkflowTask $security): bool => in_array($security->status, [ProposalWorkflowTask::STATUS_APPROVED, ProposalWorkflowTask::STATUS_NOT_REQUIRED], true));
        }

        return $task->processStep->dependencies->every(function (ProposalProcessStepDependency $dependency) use ($allTasksByStep, $returnedStepIds): bool {
            if ($returnedStepIds->contains($dependency->prerequisite_step_id)) {
                return false;
            }

            $prerequisiteTask = $allTasksByStep->get($dependency->prerequisite_step_id);

            return $prerequisiteTask?->satisfiesDependents($allTasksByStep) === true;
        });
    }

    /**
     * @param  Collection<int, ProposalWorkflowTask>  $returnedTasks
     * @param  array<string, string|null>  $revisionResponses
     */
    private function recordRevisionChanges(ProposalRevisionCycle $cycle, Collection $returnedTasks, array $revisionResponses): void
    {
        $task = $returnedTasks->first();
        if (! $task) {
            throw new DomainException('Returned approval tasks must be addressed before resubmission.');
        }

        $changes = $this->revisionTargets->changesSinceBaseline($task, $cycle->baseline ?? []);
        if ($changes === []) {
            throw new DomainException('Edit the returned proposal before resubmitting the approval task.');
        }

        if (array_diff(array_keys($revisionResponses), $cycle->items->pluck('id')->all()) !== []) {
            throw new DomainException('A revision response must belong to the active revision cycle.');
        }

        foreach ($changes as $change) {
            ProposalRevisionChange::create(['revision_cycle_id' => $cycle->id] + $change);
        }

        foreach ($cycle->items as $item) {
            $target = ['type' => $item->target_type, 'key' => $item->target_key];
            $changed = $this->revisionTargets->targetChangedSinceBaseline($task, $target, $item->target_fingerprint, $item->baseline ?? []);
            if (! $changed) {
                throw new DomainException("Update the targeted revision item ({$item->target_label}) before resubmitting.");
            }

            $item->update(['status' => ProposalRevisionItem::STATUS_CHANGE_DETECTED, 'addressed_at' => now()]);
            ProposalRevisionItemTransition::create(['revision_item_id' => $item->id, 'status' => ProposalRevisionItem::STATUS_CHANGE_DETECTED, 'occurred_at' => now()]);

            $item->update([
                'status' => ProposalRevisionItem::STATUS_SUBMITTED_FOR_CONFIRMATION,
                'addressed_at' => now(),
                'submitted_at' => now(),
                'organizer_response' => filled($revisionResponses[$item->id] ?? null) ? trim((string) $revisionResponses[$item->id]) : null,
            ]);
            ProposalRevisionItemTransition::create(['revision_item_id' => $item->id, 'status' => ProposalRevisionItem::STATUS_SUBMITTED_FOR_CONFIRMATION, 'occurred_at' => now()]);
        }
    }

    private function taskAppliesToPacket(ProposalWorkflowTask $task, ?CanonicalPpaPacket $packet): bool
    {
        $conditions = $task->processStep?->condition_config ?? [];
        foreach (['location_type', 'activity_role', 'proposal_category'] as $field) {
            if (! array_key_exists($field, $conditions)) {
                continue;
            }
            $expected = (array) $conditions[$field];
            $actual = $packet?->{$field};
            if (! in_array($actual, $expected, true)) {
                return false;
            }
        }

        return true;
    }

    /** @param Collection<int, ProposalWorkflowTask> $returnedTasks */
    private function reopenLegacyReturnedTasks(Collection $returnedTasks, bool $addressed, ProposalWorkflowRun $run, bool $waitForEndorsement): Collection
    {
        if (! $addressed) {
            throw new DomainException('Confirm that you addressed the returned approval tasks and corrected the proposal before resubmitting.');
        }
        foreach ($returnedTasks as $task) {
            $target = data_get($task->metadata, 'revision.target');
            if (is_array($target) && ! $this->revisionTargets->targetChangedSinceBaseline($task, $target, data_get($task->metadata, 'revision.target_fingerprint'))) {
                throw new DomainException('Update the targeted revision item ('.($target['label'] ?? 'targeted packet content').') before resubmitting.');
            }
        }
        $availableAt = now();
        $run->update(['status' => ProposalWorkflowRun::STATUS_IN_PROGRESS, 'submitted_at' => $availableAt, 'completed_at' => null]);
        $returnedTasks->each(function (ProposalWorkflowTask $task) use ($availableAt, $waitForEndorsement): void {
            if ($waitForEndorsement && $task->assigned_role === 'organization_head') {
                return;
            }
            $metadata = $task->metadata ?? [];
            data_set($metadata, 'revision.addressed_at', $availableAt->toIso8601String());
            $task->update([
                'status' => $waitForEndorsement ? ProposalWorkflowTask::STATUS_BLOCKED : ProposalWorkflowTask::STATUS_AVAILABLE,
                'decision' => null, 'remarks' => null, 'decided_by' => null, 'decided_at' => null, 'completed_at' => null,
                'available_at' => $waitForEndorsement ? null : $availableAt, 'metadata' => $metadata,
            ]);
        });

        return $returnedTasks->map->fresh(['assignedUser', 'workflowRun.event.organization']);
    }

    private function isVenueDependentTask(ProposalWorkflowTask $task): bool
    {
        $task->loadMissing('processStep');

        $role = (string) $task->assigned_role;

        return $role !== 'organization_head' && (in_array($role, ['venue_admin', 'venue_custodian', 'chief_security', 'osa'], true)
            || (bool) data_get($task->processStep?->condition_config, 'venue_dependent', false));
    }

    /**
     * @param  Collection<int, ProposalWorkflowTask>  $returnedTasks
     */
    private function openVenueAmendmentRevisionCycle(
        ProposalWorkflowRun $run,
        Collection $returnedTasks,
        Event $event,
        User $actor,
        string $reason,
        \DateTimeInterface $openedAt,
    ): void {
        $openCycle = ProposalRevisionCycle::query()
            ->where('workflow_run_id', $run->id)
            ->whereIn('status', [ProposalRevisionCycle::STATUS_OPEN, ProposalRevisionCycle::STATUS_SUBMITTED])
            ->lockForUpdate()
            ->first();

        if ($openCycle) {
            throw new DomainException('This approval already has an open revision cycle.');
        }

        $confirmationTask = $returnedTasks->firstWhere('assigned_role', 'osa') ?? $returnedTasks->last();

        if (! $confirmationTask) {
            throw new DomainException('Venue amendments require a venue-dependent approval task.');
        }

        $venueTarget = [
            'type' => ProposalRevisionTargets::TYPE_PACKET_SECTION,
            'key' => 'venue',
            'label' => 'Venue or platform details',
            'description' => 'Replacement venue details and any required confirmation evidence.',
            'anchor' => 'packet-section-venue',
        ];
        $baseline = $this->revisionTargets->packetSnapshotForTask($confirmationTask) ?? [];
        $cycle = ProposalRevisionCycle::create([
            'workflow_run_id' => $run->id,
            'cycle_number' => ((int) ProposalRevisionCycle::where('workflow_run_id', $run->id)->max('cycle_number')) + 1,
            'status' => ProposalRevisionCycle::STATUS_OPEN,
            'opened_by_task_id' => $confirmationTask->id,
            'organizer_user_id' => $run->started_by,
            'confirmation_owner_id' => $confirmationTask->assigned_user_id,
            'overall_remarks' => 'Venue amendment: '.trim($reason),
            'baseline' => $baseline,
            'opened_at' => $openedAt,
            'metadata' => [
                'kind' => 'venue_amendment',
                'reason' => trim($reason),
                'permit_version' => $event->permit_version,
            ],
        ]);
        $item = ProposalRevisionItem::create([
            'revision_cycle_id' => $cycle->id,
            'workflow_task_id' => $confirmationTask->id,
            'target_type' => $venueTarget['type'],
            'target_key' => $venueTarget['key'],
            'target_label' => $venueTarget['label'],
            'target_description' => $venueTarget['description'],
            'target_anchor' => $venueTarget['anchor'],
            'item_note' => trim($reason),
            'baseline' => $baseline,
            'target_fingerprint' => $this->revisionTargets->targetFingerprintForTask($confirmationTask, $venueTarget),
            'status' => ProposalRevisionItem::STATUS_NEEDS_CORRECTION,
        ]);
        ProposalRevisionItemTransition::create([
            'revision_item_id' => $item->id,
            'status' => ProposalRevisionItem::STATUS_NEEDS_CORRECTION,
            'occurred_at' => $openedAt,
        ]);
    }

    /**
     * Once a proposal goes through, OSA no longer needs the earlier "no reviewer" alerts for it.
     * They are deleted, not marked read, because a kept alert would stop a later failure from being reported.
     */
    public function clearAssignmentFailureAlerts(Event $event): void
    {
        DatabaseNotification::query()
            ->where('type', EventWorkflowNotification::class)
            ->where('data->kind', 'proposal_workflow_assignment_failed')
            ->where('data->event_id', $event->id)
            ->delete();
    }

    /** Call only after the failed submission has rolled back, or the alert is discarded with it. */
    public function alertOsaAboutAssignmentFailure(Event $event, WorkflowAssignmentResolutionException $exception): void
    {
        foreach ($exception->failures() as $failure) {
            $this->alertOsaAboutMissingReviewer($event, $failure);
        }
    }

    private function alertOsaAboutMissingReviewer(Event $event, WorkflowAssignmentResolutionException $exception): void
    {
        $key = "proposal_workflow_assignment_failed:{$event->id}:{$exception->stepKey}:{$exception->roleKey}";

        User::role('Super Admin (OSA)')->get()->each(function (User $recipient) use ($event, $exception, $key): void {
            $this->notifications->notifyUser($recipient, $key, [
                'kind' => 'proposal_workflow_assignment_failed',
                'event_id' => $event->id,
                'event_title' => $event->title,
                'step_key' => $exception->stepKey,
                'step_title' => $exception->stepTitle,
                'role_key' => $exception->roleKey,
                'role_label' => $exception->roleLabel,
                'title' => 'Workflow assignment failed',
                'body' => "No active {$exception->roleLabel}".(filled($exception->scopeName) ? " for {$exception->scopeName}" : '')." is assigned, so {$event->title} was not submitted.",
                'action_label' => 'Open event proposals',
                'action_url' => route('dashboard.events'),
                'severity' => 'warning',
                'needs_action' => true,
            ]);
        });
    }
}
