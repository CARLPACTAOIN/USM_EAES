<?php

namespace App\Services;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Models\AuditLog;
use App\Models\CanonicalPpaAttachment;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventPermitVersion;
use App\Models\PermitCopyOwner;
use App\Models\ProposalProcessStep;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\ScannerSession;
use App\Models\User;
use App\Support\EventEvaluationForm;
use App\Support\VenueConfirmationEvidence;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EventPermitService
{
    public function __construct(
        private readonly EventProposalSubmissionGuard $submissionGuard,
        private readonly ParticipationScopeService $participationScopes,
        private readonly ScannerSessionService $scannerSessions,
        private readonly AdminScopeService $adminScopes,
        private readonly EventNotificationService $notifications,
        private readonly ProposalWorkflowService $proposalWorkflows,
        private readonly ProposalWorkflowAssignmentResolver $assignments,
        private readonly EventSessionScheduleService $sessionSchedules,
        private readonly ParticipantPermitService $participantPermits,
    ) {}

    /** @param array<string, string|null> $revisionResponses */
    public function submit(Event $event, User $actor, array $revisionResponses = [], bool $legacyReturnedTasksAddressed = false): Event
    {
        $this->authorizeOrganizer($event, $actor);
        $reopenedTasks = collect();
        $submitted = false;

        try {
            $submittedEvent = DB::transaction(function () use ($event, $actor, $revisionResponses, $legacyReturnedTasksAddressed, &$reopenedTasks, &$submitted): Event {
                $event = Event::query()->lockForUpdate()->findOrFail($event->id);

                if (in_array($event->status, [Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW], true)) {
                    if ($event->workflowRun()->exists()) {
                        return $event->fresh();
                    }
                }

                if (! in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_REVISION_REQUESTED], true)) {
                    throw new DomainException('Only draft or revision-requested proposals can be submitted.');
                }

                $this->submissionGuard->assertSubmittable($event);
                $isRevisionResubmission = $event->status === Event::STATUS_REVISION_REQUESTED;

                if ($isRevisionResubmission) {
                    $reopenedTasks = $this->proposalWorkflows->reopenReturnedTasksForResubmission($event, $revisionResponses, $legacyReturnedTasksAddressed, actor: $actor);
                }

                $this->materializeDraftSchedule($event);
                EventEvaluationForm::lockForSubmission($event, $actor);
                $event->update(['status' => Event::STATUS_SUBMITTED]);
                $this->participationScopes->ensureOrganizerScope($event)->update([
                    'ppa_status' => EventParticipationScope::PPA_SUBMITTED,
                    'submitted_by' => $actor->id,
                    'submitted_at' => now(),
                    'review_remarks' => null,
                ]);
                $this->proposalWorkflows->bindFirstSubmission($event, $actor);
                $this->audit($event, $actor, $event->pending_venue_amendment_reason ? 'venue-amendment-submitted' : 'event-proposal-submitted');
                if ($event->pending_venue_amendment_reason) {
                    $this->notifications->notifyPermitWorkflow($event, 'venue-amendment-submitted');
                } elseif ($reopenedTasks->isEmpty()) {
                    $this->notifications->notifyProposalSubmitted($event);
                }

                $submitted = true;

                return $event->fresh();
            });
        } catch (WorkflowAssignmentResolutionException $exception) {
            rescue(fn () => $this->proposalWorkflows->alertOsaAboutAssignmentFailure($event, $exception));

            throw $exception;
        }

        if ($submitted) {
            $this->proposalWorkflows->clearAssignmentFailureAlerts($submittedEvent);
            $this->notifyResubmittedWorkflowTasks($reopenedTasks);
        }

        return $submittedEvent;
    }

    private function materializeDraftSchedule(Event $event): void
    {
        $demographics = $event->target_demographics ?? [];
        if (! array_key_exists('event_days', $demographics)) {
            return;
        }

        try {
            $days = $this->sessionSchedules->validatedProposalDays($event);
        } catch (DomainException $exception) {
            if ($event->requiresVenueConfirmation()) {
                throw $exception;
            }

            return;
        }

        $this->sessionSchedules->replaceEventDays($event, $days);
        unset($demographics['event_days']);
        $event->update(['target_demographics' => $demographics]);
    }

    public function issueIfCompletedOrganizerOsaPermitGateDecision(ProposalWorkflowTask $task, User $actor): ?Event
    {
        $task->loadMissing(['processStep', 'workflowRun.event', 'workflowRun.participationScope']);

        if (! $this->isCompletedOrganizerOsaPermitGateDecision($task, $actor)) {
            return null;
        }

        $event = $task->workflowRun->event;

        return DB::transaction(function () use ($task, $event, $actor): Event {
            $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->id);
            $run = $lockedEvent->workflowRun()->lockForUpdate()->firstOrFail();
            $run->setRelation('event', $lockedEvent);
            $lockedTask = $run->tasks()->with('processStep')->lockForUpdate()->findOrFail($task->id);
            $lockedTask->setRelation('workflowRun', $run);

            if (! $this->isCompletedOrganizerOsaPermitGateDecision($lockedTask, $actor)) {
                throw new DomainException('Permit issuance requires the completed organizer OSA gate decision that approved the approval.');
            }
            if (! in_array($lockedEvent->status, [Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW, Event::STATUS_APPROVED], true)) {
                throw new DomainException('Proposal must be submitted or under review before permit issuance.');
            }
            if (! EventEvaluationForm::hasLockedForm($lockedEvent)) {
                throw new DomainException('A locked evaluation form with at least one question is required before approval.');
            }

            $this->submissionGuard->assertSubmittable($lockedEvent);

            if ($lockedEvent->status === Event::STATUS_APPROVED && $lockedEvent->currentPermitVersion()->exists()) {
                return $lockedEvent->fresh(['venue', 'permitVersions']);
            }

            if (! in_array($lockedEvent->status, [Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW], true)) {
                throw new DomainException('Proposal was already processed by another workflow decision.');
            }
            $lockedEvent->loadMissing(['canonicalPpaPacket.attachments', 'organization', 'venue']);
            $this->assertDigitalPermitGateSatisfied($lockedEvent, $run);

            $approvedAt = now();
            $versionNumber = $lockedEvent->permit_version + 1;
            $approvalMetadata = $run->approvalMetadataSnapshot();
            $verificationReference = $this->verificationReference($approvalMetadata, $lockedEvent, $versionNumber);

            $lockedEvent->permitVersions()->whereNull('superseded_at')->update(['superseded_at' => $approvedAt]);

            $offCampus = $lockedEvent->location_type === 'off-campus';
            $permitVersion = EventPermitVersion::create([
                'event_id' => $lockedEvent->id,
                'workflow_run_id' => $run->id,
                'version_number' => $versionNumber,
                'venue_id' => $lockedEvent->venue_id,
                'venue_name_snapshot' => $lockedEvent->venue?->label() ?: $lockedEvent->location_details,
                'venue_location_snapshot' => $lockedEvent->venue?->campus_location,
                'location_type' => $lockedEvent->location_type,
                'location_details' => $lockedEvent->location_details,
                'confirmation_office' => $offCampus ? $lockedEvent->venue_confirmation_office : null,
                'confirmation_date' => $offCampus ? $lockedEvent->venue_confirmation_date : null,
                'confirmation_reference_number' => $offCampus ? $lockedEvent->venue_confirmation_reference_number : null,
                'confirmation_document_path' => $offCampus ? $lockedEvent->venue_confirmation_document_path : null,
                'confirmation_document_original_name' => $offCampus ? $lockedEvent->venue_confirmation_document_original_name : null,
                'ppa_document_path' => $lockedEvent->proposal_document_path,
                'ppa_document_original_name' => $lockedEvent->proposal_document_original_name,
                'amendment_reason' => $lockedEvent->pending_venue_amendment_reason,
                'approved_by' => $actor->id,
                'approved_at' => $approvedAt,
                'verification_reference' => $verificationReference,
                'canonical_packet_snapshot' => $this->canonicalPacketSnapshot($lockedEvent),
                'proposal_snapshot' => $this->proposalSnapshot($lockedEvent),
                'permit_snapshot' => $this->permitSnapshot($lockedEvent, $versionNumber, $actor, $approvedAt, $verificationReference),
                'evidence_snapshot' => $this->evidenceSnapshot($lockedEvent),
                'approval_metadata_snapshot' => $approvalMetadata,
            ]);
            $this->createPermitCopyOwners($permitVersion, $lockedEvent, $approvedAt);
            $this->participantPermits->issueForEvent($lockedEvent);

            $isAmendment = filled($lockedEvent->pending_venue_amendment_reason);
            $lockedEvent->update([
                'status' => Event::STATUS_APPROVED,
                'lifecycle_phase' => 'scheduled',
                'permit_version' => $versionNumber,
                'pending_venue_amendment_reason' => null,
            ]);
            $this->participationScopes->ensureOrganizerScope($lockedEvent->fresh())->update([
                'ppa_status' => EventParticipationScope::PPA_APPROVED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $approvedAt,
                'approved_at' => $approvedAt,
                'review_remarks' => null,
            ]);
            $this->audit($lockedEvent, $actor, $isAmendment ? 'venue-amendment-approved' : 'event-proposal-approved', [
                'permit_version' => $versionNumber,
            ]);
            $this->audit($lockedEvent, $actor, 'permit-version-created', ['permit_version' => $versionNumber]);
            $this->notifications->notifyFinalPermitApproved($lockedEvent, $versionNumber, $isAmendment);

            return $lockedEvent->fresh(['venue', 'permitVersions']);
        });
    }

    public function canStartVenueAmendment(Event $event, User $actor): bool
    {
        if ($event->status !== Event::STATUS_APPROVED || $event->lifecycle_phase !== 'scheduled') {
            return false;
        }

        $firstEventDate = $event->eventDays->min('date') ?: $event->start_date;
        if (! $firstEventDate || now()->startOfDay()->greaterThanOrEqualTo($firstEventDate->copy()->startOfDay())) {
            return false;
        }

        try {
            $this->authorizeOrganizer($event, $actor);
        } catch (DomainException) {
            return false;
        }

        return true;
    }

    public function beginVenueAmendment(Event $event, User $actor, string $reason): Event
    {
        $this->authorizeOrganizer($event, $actor);

        return DB::transaction(function () use ($event, $actor, $reason): Event {
            // Scanner activation can hold an assignment lock while inserting a session that references the event.
            $event = Event::query()
                ->lock(DB::getDriverName() === 'pgsql' ? 'for no key update' : true)
                ->findOrFail($event->id);

            if ($event->status !== Event::STATUS_APPROVED || $event->lifecycle_phase !== 'scheduled') {
                throw new DomainException('Venue amendments may only begin for approved, scheduled events.');
            }

            $firstEventDate = $event->eventDays->min('date') ?: $event->start_date;
            if (! $firstEventDate || now()->startOfDay()->greaterThanOrEqualTo($firstEventDate->copy()->startOfDay())) {
                throw new DomainException('Venue amendments must begin before the first event day.');
            }

            if (blank(trim($reason))) {
                throw new DomainException('An amendment reason is required.');
            }

            $undo = $this->amendmentUndoState($event);
            $returnedTasks = $this->proposalWorkflows->returnVenueDependentTasksForAmendment($event, $actor, $reason);
            if ($run = $event->workflowRun()->first()) {
                $metadata = $run->metadata ?? [];
                data_set($metadata, 'venue_amendment.undo.event', $undo);
                $run->update(['metadata' => $metadata]);
            }

            $event->permitVersions()->whereNull('superseded_at')->update(['superseded_at' => now()]);
            $this->participantPermits->supersedeForEvent($event);
            $event->scannerSessions()->where(function ($query): void {
                $query->whereNull('closure_kind')->orWhere('closure_kind', '!=', ScannerSession::CLOSURE_SECURITY);
            })->get()
                ->each(fn (ScannerSession $session) => $this->scannerSessions->revoke($session, $actor, 'Venue amendment started; approved permit superseded.'));

            $packet = $event->canonicalPpaPacket()->first();
            VenueConfirmationEvidence::discardAfterCommit($event, $packet);
            if ($packet) {
                // The replacement venue is not chosen yet, so readiness and the submission guard must see it as missing (F-056).
                $packet->update([
                    'venue_id' => null,
                    'location_details' => null,
                    ...VenueConfirmationEvidence::EMPTY_ATTRIBUTES,
                    'venue_summary' => VenueConfirmationEvidence::withoutConfirmation($packet->venue_summary),
                ]);
                $packet->attachments()->where('attachment_type', CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION)->delete();
            }

            $event->update([
                'status' => Event::STATUS_REVISION_REQUESTED,
                'pending_venue_amendment_reason' => trim($reason),
                'venue_id' => null,
                'location_details' => null,
                ...VenueConfirmationEvidence::EMPTY_ATTRIBUTES,
                'proposal_document_path' => null,
                'proposal_document_original_name' => null,
            ]);
            $this->participationScopes->ensureOrganizerScope($event)->update([
                'ppa_status' => EventParticipationScope::PPA_REVISION_REQUESTED,
                'ppa_softcopy_path' => null,
                'ppa_softcopy_original_name' => null,
                'review_remarks' => 'Venue amendment: '.trim($reason),
            ]);
            $this->audit($event, $actor, 'permit-version-superseded', ['permit_version' => $event->permit_version]);
            $this->audit($event, $actor, 'venue-amendment-initiated', [
                'reason' => trim($reason),
                'returned_workflow_task_ids' => $returnedTasks->pluck('id')->values()->all(),
            ]);
            $this->notifications->notifyPermitWorkflow($event, 'venue-amendment-initiated');

            return $event->fresh();
        });
    }

    public function canUndoVenueAmendment(Event $event, User $actor): bool
    {
        if (blank($event->pending_venue_amendment_reason)
            || ! in_array($event->status, [Event::STATUS_REVISION_REQUESTED, Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW], true)
            || $event->workflowRun?->isClosed()
            || ! data_get($event->workflowRun?->metadata, 'venue_amendment.undo.run')) {
            return false;
        }

        try {
            $this->authorizeOrganizer($event, $actor);
        } catch (DomainException) {
            return $actor->hasEffectiveOsaAuthority();
        }

        return true;
    }

    /** Drops a venue change that is not approved yet and brings the approved permit, venue, and schedule back. */
    public function undoVenueAmendment(Event $event, User $actor): Event
    {
        return DB::transaction(function () use ($event, $actor): Event {
            $event = Event::query()
                ->lock(DB::getDriverName() === 'pgsql' ? 'for no key update' : true)
                ->findOrFail($event->id);
            $run = $event->workflowRun()->lockForUpdate()->first();
            $event->setRelation('workflowRun', $run);

            if (! $this->canUndoVenueAmendment($event, $actor)) {
                throw new DomainException('This venue change can no longer be cancelled.');
            }

            $undo = data_get($run->metadata, 'venue_amendment.undo.event');
            $packet = $event->canonicalPpaPacket()->first();
            $scope = $this->participationScopes->ensureOrganizerScope($event);
            $changedEvidence = VenueConfirmationEvidence::paths($event, $packet);

            foreach ([[$event, $undo['event']], [$packet, $undo['packet']], [$scope, $undo['scope']]] as [$model, $before]) {
                if ($model && $before) {
                    $model->setRawAttributes(array_replace($model->getAttributes(), $before))->save();
                }
            }
            if ($packet) {
                $packet->attachments()->where('attachment_type', CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION)->delete();
                foreach ($undo['attachments'] as $attributes) {
                    (new CanonicalPpaAttachment)->setRawAttributes($attributes)->save();
                }
            }

            $event->unsetRelation('eventDays');
            if ($this->sessionSchedules->proposalDays($event) != $undo['event_days']) {
                $this->sessionSchedules->replaceEventDays($event, $undo['event_days']);
            }

            $this->proposalWorkflows->restoreTasksAfterAmendment($run);
            $this->reissueApprovedPermit($event, $actor);
            VenueConfirmationEvidence::discardUnreferencedAfterCommit($changedEvidence);

            $this->audit($event, $actor, 'venue-amendment-cancelled', ['permit_version' => $event->permit_version]);
            $this->notifications->notifyPermitWorkflow($event, 'venue-amendment-cancelled');

            return $event->fresh();
        });
    }

    /** @return array<string, mixed> */
    private function amendmentUndoState(Event $event): array
    {
        $packet = $event->canonicalPpaPacket()->first();
        // Attendance rules can still change during a venue change, so only the approved proposal is restored.
        $eventFields = [
            'status', 'title', 'proposal_category', 'start_date', 'end_date', 'location_type', 'location_details', 'venue_id',
            ...array_keys(VenueConfirmationEvidence::EMPTY_ATTRIBUTES), 'target_demographics', 'budget_allocations', 'resolution_number',
            'proposal_document_path', 'proposal_document_original_name', 'evaluation_form_version_id', 'pending_venue_amendment_reason',
        ];

        return [
            'event' => Arr::only($event->getAttributes(), $eventFields),
            'event_days' => $this->sessionSchedules->proposalDays($event),
            'packet' => $packet ? Arr::except($packet->getAttributes(), ['id', 'created_at', 'updated_at']) : null,
            'attachments' => $packet?->attachments()->where('attachment_type', CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION)
                ->get()->map->getAttributes()->all() ?? [],
            'scope' => Arr::only($this->participationScopes->ensureOrganizerScope($event)->fresh()->getAttributes(), [
                'ppa_status', 'ppa_softcopy_path', 'ppa_softcopy_original_name', 'submitted_by', 'submitted_at',
                'reviewed_by', 'reviewed_at', 'review_remarks', 'approved_at',
            ]),
        ];
    }

    /** Issued permits never change, so the approved one comes back as a new version with the same content. */
    private function reissueApprovedPermit(Event $event, User $actor): void
    {
        $approved = $event->permitVersions()->reorder()->orderByDesc('version_number')->firstOrFail();
        $versionNumber = $event->permit_version + 1;
        $reference = preg_replace('/-R\d+$/', '', $approved->verification_reference)
            .'-R'.$versionNumber;
        $permit = $approved->replicate(['superseded_at'])->fill([
            'version_number' => $versionNumber,
            'amendment_reason' => "Venue change cancelled. Same approval as version {$approved->version_number}.",
            'verification_reference' => $reference,
            'permit_snapshot' => array_replace($approved->permit_snapshot, ['version_number' => $versionNumber, 'verification_reference' => $reference]),
        ]);
        $permit->save();
        $this->createPermitCopyOwners($permit, $event, now());
        $event->update(['permit_version' => $versionNumber]);
        $this->participantPermits->issueForEvent($event);
        $this->audit($event, $actor, 'permit-version-created', ['permit_version' => $versionNumber, 'reissued_from_version' => $approved->version_number]);
    }

    private function isCompletedOrganizerOsaPermitGateDecision(ProposalWorkflowTask $task, User $actor): bool
    {
        return $task->assigned_user_id === $actor->id
            && $task->assigned_role === 'osa'
            && $task->status === ProposalWorkflowTask::STATUS_APPROVED
            && $task->decision === ProposalWorkflowTask::DECISION_APPROVED
            && $task->decided_by === $actor->id
            && (bool) $task->processStep?->is_gate
            && $task->workflowRun->participationScope === null
            && $task->workflowRun->status === ProposalWorkflowRun::STATUS_APPROVED
            && $task->approvalTrails()->where('actor_id', $actor->id)->where('decision', ProposalWorkflowTask::DECISION_APPROVED)->exists();
    }

    private function assertDigitalPermitGateSatisfied(Event $event, ProposalWorkflowRun $run): void
    {
        $hasOpenRevisionCycle = $run->revisionCycles()
            ->whereIn('status', [
                ProposalRevisionCycle::STATUS_OPEN,
                ProposalRevisionCycle::STATUS_SUBMITTED,
            ])
            ->lockForUpdate()
            ->exists();

        if ($hasOpenRevisionCycle) {
            throw new DomainException('Digital Permit is locked while a revision cycle remains open.');
        }

        $requiredTasks = ProposalWorkflowTask::query()
            ->where('workflow_run_id', $run->id)
            ->where(fn ($query) => $query->whereHas('processStep', fn ($step) => $step->where('is_required', true))
                ->when(data_get($run->metadata, 'submitter_based_endorsement'), fn ($required) => $required->orWhere('assigned_role', 'organization_head')))
            ->with('processStep')
            ->lockForUpdate()
            ->get();

        $hasUnsatisfiedRequiredTask = $requiredTasks->contains(function (ProposalWorkflowTask $workflowTask) use ($event, $run): bool {
            if ($workflowTask->status === ProposalWorkflowTask::STATUS_APPROVED) {
                return $workflowTask->assigned_role === 'organization_head'
                    && (data_get($workflowTask->metadata, 'auto_approved_by_submission') || data_get($run->metadata, 'president_submission_trail_id'))
                    && ! $this->hasPresidentSubmissionEvidence($workflowTask, $run);
            }

            if (data_get($run->metadata, 'submitter_based_endorsement')
                && $this->assignments->normalizeRoleKey(data_get($workflowTask->processStep?->condition_config, 'assigned_role')) === 'organization_head') {
                return $workflowTask->status !== ProposalWorkflowTask::STATUS_NOT_REQUIRED
                    || (ProposalProcessStep::requiresOrganizationEndorsement(data_get($run->metadata, 'organization_type'))
                        && ! $this->hasPresidentSubmissionEvidence($workflowTask, $run));
            }

            if ($workflowTask->assigned_role === 'venue_custodian') {
                return $workflowTask->status !== ProposalWorkflowTask::STATUS_NOT_REQUIRED
                    || ($event->event_domain !== 'hr' && $event->location_type === 'on-campus');
            }

            if ($workflowTask->status === ProposalWorkflowTask::STATUS_NOT_REQUIRED) {
                if ($workflowTask->processStep?->excludesOrganizationType(data_get($run->metadata, 'organization_type'))) {
                    return false;
                }

                if (data_get($workflowTask->metadata, 'reason') === ProposalProcessStep::ORGANIZATION_TYPE_EXCLUDED) {
                    return true;
                }

            }

            return $workflowTask->status !== ProposalWorkflowTask::STATUS_NOT_REQUIRED
                || ! (bool) data_get($workflowTask->processStep?->condition_config, 'allow_not_required', false);
        });

        if ($hasUnsatisfiedRequiredTask) {
            throw new DomainException('Digital Permit is locked until all latest applicable required approval tasks are approved or validly marked Not Required.');
        }
    }

    private function hasPresidentSubmissionEvidence(ProposalWorkflowTask $task, ProposalWorkflowRun $run): bool
    {
        $trailId = data_get($run->metadata, 'president_submission_trail_id');
        $trail = $trailId ? $task->approvalTrails()->whereKey($trailId)->first() : null;
        $metadata = $trail?->metadata;

        return $trail?->workflow_run_id === $run->id
            && (($task->status === ProposalWorkflowTask::STATUS_NOT_REQUIRED
                    && $trail->decision === ProposalWorkflowTask::DECISION_NOT_REQUIRED
                    && $trail->resulting_status === ProposalWorkflowTask::STATUS_NOT_REQUIRED
                    && data_get($metadata, 'actor_kind') === 'system')
                || ($task->status === ProposalWorkflowTask::STATUS_APPROVED
                    && $trail->decision === ProposalWorkflowTask::DECISION_APPROVED
                    && $trail->resulting_status === ProposalWorkflowTask::STATUS_APPROVED
                    && $task->decided_by === $trail->actor_id
                    && data_get($metadata, 'actor_kind') === 'submission'))
            && $trail->assigned_role === 'organization_head'
            && filled($trail->actor_id)
            && data_get($metadata, 'reason') === ProposalProcessStep::SUBMITTED_BY_ORGANIZATION_HEAD
            && data_get($metadata, 'triggered_by') === $trail->actor_id
            && data_get($metadata, 'president_assignment.assigned_user_snapshot.id') === $trail->actor_id
            && data_get($metadata, 'president_assignment.source.type') === 'verified_officer_roster'
            && filled(data_get($metadata, 'president_assignment.source.id'))
            && data_get($metadata, 'organization_type') === data_get($run->metadata, 'organization_type');
    }

    /**
     * @param  list<array<string, mixed>>  $approvalMetadata
     */
    private function verificationReference(array $approvalMetadata, Event $event, int $versionNumber): string
    {
        $osaApproval = collect($approvalMetadata)
            ->filter(fn (array $metadata): bool => ($metadata['assigned_role'] ?? null) === 'osa')
            ->last();

        return (string) ($osaApproval['reference_id'] ?? data_get(
            collect($approvalMetadata)->last(),
            'reference_id',
            'DP-'.strtoupper(substr(str_replace('-', '', $event->id), 0, 12)).'-V'.$versionNumber,
        ));
    }

    /** @return array<string, mixed> */
    private function proposalSnapshot(Event $event): array
    {
        return [
            'event_id' => $event->id,
            'title' => $event->title,
            'proposal_category' => $event->proposal_category,
            'organization_id' => $event->organization_id,
            'organization_name' => $event->organization?->name,
            'organization_name_snapshot' => $event->organization_name_snapshot ?: data_get($event->governance_snapshots, 'organization_name_snapshot') ?: $event->organization?->name,
            'college_name_snapshot' => $event->college_name_snapshot ?: data_get($event->governance_snapshots, 'college_name_snapshot') ?: $event->organization?->college?->name,
            'department_name_snapshot' => $event->department_name_snapshot ?: data_get($event->governance_snapshots, 'department_name_snapshot') ?: $event->department?->name ?: $event->organization?->department?->name,
            'program_name_snapshot' => $event->program_name_snapshot ?: data_get($event->governance_snapshots, 'program_name_snapshot') ?: $event->program?->name,
            'proponent_name_snapshot' => $event->proponent_name_snapshot ?: data_get($event->governance_snapshots, 'proponent_name_snapshot') ?: $event->proponent?->name,
            'submitted_by_name' => $event->organizerParticipationScope?->submittedBy?->name,
            'school_year_id' => $event->school_year_id,
            'school_year_label' => data_get($event->governance_snapshots, 'metadata.school_year_label') ?: $event->schoolYear?->label,
            'start_date' => $event->start_date?->toDateString(),
            'end_date' => $event->end_date?->toDateString(),
            'location_type' => $event->location_type,
            'location_details' => $event->location_details,
            'governance_snapshots' => $event->governance_snapshots,
        ];
    }

    /** @return array<string, mixed> */
    private function permitSnapshot(Event $event, int $versionNumber, User $approver, \DateTimeInterface $approvedAt, string $verificationReference): array
    {
        return [
            'event_id' => $event->id,
            'title' => $event->title,
            'version_number' => $versionNumber,
            'verification_reference' => $verificationReference,
            'approved_by' => [
                'id' => $approver->id,
                'name' => $approver->name,
                'email' => $approver->email,
            ],
            'approved_at' => $approvedAt->format(DATE_ATOM),
            'venue' => [
                'id' => $event->venue_id,
                'name' => $event->venue?->label() ?: $event->location_details,
                'location' => $event->venue?->campus_location,
                'details' => $event->location_details,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function evidenceSnapshot(Event $event): array
    {
        $packet = $event->canonicalPpaPacket;
        $packet?->loadMissing('attachments');
        $offCampus = $event->location_type === 'off-campus';

        return [
            'venue_confirmation_office' => $offCampus ? $event->venue_confirmation_office : null,
            'venue_confirmation_date' => $offCampus ? $event->venue_confirmation_date?->toDateString() : null,
            'venue_confirmation_reference_number' => $offCampus ? $event->venue_confirmation_reference_number : null,
            'venue_confirmation_document_path' => $offCampus ? $event->venue_confirmation_document_path : null,
            'venue_confirmation_document_original_name' => $offCampus ? $event->venue_confirmation_document_original_name : null,
            'ppa_document_path' => $event->proposal_document_path,
            'ppa_document_original_name' => $event->proposal_document_original_name,
            'attachments' => $packet?->attachmentsForLocation($event->location_type)->map(fn ($attachment): array => [
                'attachment_type' => $attachment->attachment_type,
                'path' => $attachment->getRawOriginal('path'),
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => $attachment->size_bytes,
            ])->values()->all() ?? [],
        ];
    }

    /** @return array<string, mixed>|null */
    private function canonicalPacketSnapshot(Event $event): ?array
    {
        $packet = $event->canonicalPpaPacket;

        if (! $packet) {
            return null;
        }

        $snapshot = $packet->attributesToArray();
        $snapshot['supporting_document_path'] = $packet->supporting_document_path;
        $snapshot['venue_confirmation_document_path'] = $packet->venue_confirmation_document_path;
        $snapshot['attachments'] = $packet->attachmentsForLocation($event->location_type)
            ->map(fn (CanonicalPpaAttachment $attachment): array => $attachment->toArray() + ['path' => $attachment->path])
            ->all();

        if ($event->location_type !== 'off-campus') {
            $snapshot = array_replace($snapshot, VenueConfirmationEvidence::EMPTY_ATTRIBUTES, [
                'venue_summary' => VenueConfirmationEvidence::withoutConfirmation($packet->venue_summary),
            ]);
        }

        return $snapshot;
    }

    private function createPermitCopyOwners(EventPermitVersion $permitVersion, Event $event, \DateTimeInterface $assignedAt): void
    {
        $permitVersion->copyOwners()->createMany([
            [
                'event_id' => $event->id,
                'owner_type' => PermitCopyOwner::TYPE_OSA,
                'owner_name' => 'Office of Student Affairs',
                'owner_role' => 'Final permit approver and institutional custodian',
                'copy_label' => 'OSA official copy',
                'assigned_at' => $assignedAt,
            ],
            [
                'event_id' => $event->id,
                'owner_type' => PermitCopyOwner::TYPE_SECURITY,
                'owner_name' => 'Office of Security',
                'owner_role' => 'Security clearance and campus access custodian',
                'copy_label' => 'Office of Security official copy',
                'assigned_at' => $assignedAt,
            ],
            [
                'event_id' => $event->id,
                'owner_type' => PermitCopyOwner::TYPE_ORGANIZER,
                'owner_id' => $event->organization_id,
                'owner_name' => $event->organization_name_snapshot ?: $event->organization?->name ?: 'Organizing Society',
                'owner_role' => 'Organizing society or organization custodian',
                'copy_label' => 'Organizer official copy',
                'assigned_at' => $assignedAt,
            ],
        ]);
    }

    private function authorizeOrganizer(Event $event, User $actor): void
    {
        $scope = $this->adminScopes->forUser($actor);
        if (! $actor->can('create-proposals') || ! $scope || $scope->isSuperAdmin()
            || $scope->organizationId !== $event->organization_id || ! $scope->matchesEventSchoolYear($event)) {
            throw new DomainException('Only the event organizer can perform this action.');
        }
    }

    /**
     * @param  Collection<int, ProposalWorkflowTask>  $tasks
     */
    private function notifyResubmittedWorkflowTasks(Collection $tasks): void
    {
        $tasks->each(fn (ProposalWorkflowTask $task): int => $this->notifications->notifyWorkflowTaskResubmitted($task));
    }

    /** @param array<string, mixed> $details */
    private function audit(Event $event, User $actor, string $action, array $details = []): void
    {
        AuditLog::create([
            'target_id' => $event->id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => ['event_id' => $event->id] + $details,
        ]);
    }
}
