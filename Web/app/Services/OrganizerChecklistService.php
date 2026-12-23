<?php

namespace App\Services;

use App\Models\ApprovalTrail;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalRevisionItem;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use App\Support\ProposalRevisionTargets;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class OrganizerChecklistService
{
    public function __construct(
        private readonly ProposalWorkflowService $workflows,
        private readonly ProposalWorkflowTaskService $workflowTasks,
    ) {}

    /**
     * @return array{
     *     event: Event,
     *     packet: mixed,
     *     workflowRun: mixed,
     *     tasks: Collection<int, ProposalWorkflowTask>,
     *     taskSummaries: Collection<string, array<string, mixed>>,
     *     actionableTasks: Collection<int, ProposalWorkflowTask>,
     *     returnedTasks: Collection<int, ProposalWorkflowTask>,
     *     revisionTargets: Collection<string, Collection<int, array>>,
     *     latestDecision: ApprovalTrail|null,
     *     nextExpectedAction: array<string, mixed>,
     *     focusedTask: ProposalWorkflowTask|null,
     *     organizerScope: mixed,
     *     canAdministerTasks: bool,
     *     canEditPacket: bool,
     *     submitLabel: string,
     *     packetEditUrl: string
     * }
     */
    public function viewData(Event $event, User $user, ?string $focusTaskId = null): array
    {
        $event->loadMissing([
            'canonicalPpaPacket',
            'organization',
            'venue',
            'organizerParticipationScope',
            'workflowRun.approvalTrails.actor',
            'workflowRun.approvalTrails.workflowTask',
            'workflowRun.revisionCycles.items',
            'workflowRun.tasks.assignedUser',
            'workflowRun.tasks.processStep.dependencies.prerequisiteStep',
            'workflowRun.tasks.approvalTrails.actor',
        ]);

        /** @var Collection<int, ProposalWorkflowTask> $tasks */
        $tasks = ($event->workflowRun?->tasks ?? collect())->sortBy('display_order')->values();
        $tasksByStep = $tasks->keyBy('process_step_id');
        $returnedTasks = $tasks
            ->where('status', ProposalWorkflowTask::STATUS_REVISION_REQUESTED)
            ->values();
        $revisionItems = $event->workflowRun?->revisionCycles->firstWhere('status', ProposalRevisionCycle::STATUS_OPEN)?->items;
        $revisionTargets = $returnedTasks->mapWithKeys(function (ProposalWorkflowTask $task) use ($revisionItems): array {
            $targets = $revisionItems?->where('workflow_task_id', $task->id)->map(
                fn (ProposalRevisionItem $item): array => [
                    'key' => $item->target_key,
                    'label' => $item->target_label,
                    'anchor' => $item->target_anchor,
                ]
            );

            return [$task->id => $targets?->isNotEmpty() ? $targets : collect([data_get($task->metadata, 'revision.target')])->filter()];
        });
        $firstTargetKey = data_get($returnedTasks->first()?->metadata, 'revision.target.key')
            ?? data_get($revisionTargets->flatten(1)->first(), 'key');
        $actionableTasks = $tasks
            ->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)
            ->values();
        $focusedTask = filled($focusTaskId) ? $tasks->firstWhere('id', $focusTaskId) : null;
        $latestDecision = $event->workflowRun?->approvalTrails
            ->sortByDesc(fn (ApprovalTrail $trail): int => $trail->decided_at?->getTimestamp() ?? 0)
            ->first();

        return [
            'event' => $event,
            'packet' => $event->canonicalPpaPacket,
            'workflowRun' => $event->workflowRun,
            'tasks' => $tasks,
            'taskSummaries' => $tasks->mapWithKeys(fn (ProposalWorkflowTask $task): array => [
                $task->id => $this->taskSummary($task, $tasksByStep),
            ]),
            'actionableTasks' => $actionableTasks,
            'returnedTasks' => $returnedTasks,
            'revisionTargets' => $revisionTargets,
            'latestDecision' => $latestDecision,
            'venueAmendmentStarts' => AuditLog::query()
                ->with('admin')
                ->where('target_id', $event->id)
                ->where('action', 'venue-amendment-initiated')
                ->get(),
            'nextExpectedAction' => $this->nextExpectedAction($event, $tasks, $actionableTasks, $returnedTasks),
            'focusedTask' => $focusedTask,
            'organizerScope' => $event->organizerParticipationScope,
            'canAdministerTasks' => $this->workflowTasks->userCanAdministerTask($user),
            'canEditPacket' => $user->can('create-proposals')
                && ! $user->hasRole('Super Admin (OSA)')
                && in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_REVISION_REQUESTED], true),
            'submitLabel' => $this->workflows->submissionNeedsPresident($event, $user) ? 'Submit to President' : 'Submit proposal',
            'packetEditUrl' => $event->status === Event::STATUS_REVISION_REQUESTED && $firstTargetKey
                ? ProposalRevisionTargets::editorUrl($event, $firstTargetKey)
                : route('dashboard.proposal-drafts.edit', $event),
        ];
    }

    /**
     * @param  Collection<string, ProposalWorkflowTask>  $tasksByStep
     * @return array<string, mixed>
     */
    private function taskSummary(ProposalWorkflowTask $task, Collection $tasksByStep): array
    {
        $revisionRequestedAt = data_get($task->metadata, 'revision.requested_at');
        $elapsedSince = $task->status === ProposalWorkflowTask::STATUS_REVISION_REQUESTED
            ? ($revisionRequestedAt ? Carbon::parse($revisionRequestedAt) : $task->decided_at)
            : $task->available_at;

        return [
            'assignee' => $this->assignee($task),
            'blockers' => $task->status === ProposalWorkflowTask::STATUS_BLOCKED
                ? $this->blockers($task, $tasksByStep)
                : collect(),
            'elapsed_label' => $elapsedSince instanceof CarbonInterface
                ? $elapsedSince->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE)
                : null,
            'elapsed_since' => $elapsedSince,
        ];
    }

    /**
     * @return array{name: string, role: string}
     */
    private function assignee(ProposalWorkflowTask $task): array
    {
        $role = ProposalWorkflowAssignmentResolver::REVIEWER_ROLES[$task->assigned_role]
            ?? str($task->assigned_role ?: 'institutional approver')->replace('_', ' ')->title()->toString();
        $scope = filled($task->assigned_scope)
            ? ' · '.str($task->assigned_scope)->replace('_', ' ')->title()->toString()
            : '';

        return [
            'name' => $task->assignedUser?->name ?? $role,
            'role' => $role.$scope,
        ];
    }

    /**
     * @param  Collection<string, ProposalWorkflowTask>  $tasksByStep
     * @return Collection<int, string>
     */
    private function blockers(ProposalWorkflowTask $task, Collection $tasksByStep): Collection
    {
        $blockers = collect($task->processStep?->dependencies)
            ->map(function ($dependency) use ($tasksByStep): ?string {
                $prerequisite = $tasksByStep->get($dependency->prerequisite_step_id);

                if ($prerequisite && in_array($prerequisite->status, [
                    ProposalWorkflowTask::STATUS_APPROVED,
                    ProposalWorkflowTask::STATUS_NOT_REQUIRED,
                ], true)) {
                    return null;
                }

                $title = $prerequisite?->title ?? $dependency->prerequisiteStep?->title ?? 'an unresolved prerequisite';
                $status = $prerequisite ? $this->statusLabel($prerequisite->status) : 'not yet created';

                return "Waiting for {$title} ({$status}).";
            })
            ->filter()
            ->values();

        return $blockers->isNotEmpty()
            ? $blockers
            : collect(['Waiting for an earlier step.']);
    }

    /**
     * @param  Collection<int, ProposalWorkflowTask>  $tasks
     * @param  Collection<int, ProposalWorkflowTask>  $actionableTasks
     * @param  Collection<int, ProposalWorkflowTask>  $returnedTasks
     * @return array{kind: string, heading: string, description: string, tasks: Collection<int, ProposalWorkflowTask>}
     */
    private function nextExpectedAction(Event $event, Collection $tasks, Collection $actionableTasks, Collection $returnedTasks): array
    {
        if ($event->isCancelled()) {
            return [
                'kind' => 'cancelled',
                'heading' => 'Event cancelled',
                'description' => 'The review stopped when the event was cancelled.',
                'tasks' => collect(),
            ];
        }

        if ($returnedTasks->isNotEmpty()) {
            return [
                'kind' => 'organizer_correction',
                'heading' => 'Corrections needed',
                'description' => 'Edit the items reviewers returned, then resubmit the proposal.',
                'tasks' => $returnedTasks,
            ];
        }

        if ($actionableTasks->isNotEmpty()) {
            return [
                'kind' => 'institutional_action',
                'heading' => 'With reviewers now',
                'description' => 'These reviewers can decide now. Some steps can run at the same time.',
                'tasks' => $actionableTasks,
            ];
        }

        $rejectedTasks = $tasks->where('status', ProposalWorkflowTask::STATUS_REJECTED)->values();
        if ($rejectedTasks->isNotEmpty()) {
            return [
                'kind' => 'rejected',
                'heading' => 'Proposal rejected',
                'description' => 'Review the recorded decision and remarks below.',
                'tasks' => $rejectedTasks,
            ];
        }

        $pausedTasks = $tasks->where('status', ProposalWorkflowTask::STATUS_PAUSED)->values();
        if ($pausedTasks->isNotEmpty()) {
            return [
                'kind' => 'paused',
                'heading' => 'Review paused',
                'description' => 'OSA needs to assign an eligible reviewer before this step can continue.',
                'tasks' => $pausedTasks,
            ];
        }

        $blockedTasks = $tasks->where('status', ProposalWorkflowTask::STATUS_BLOCKED)->values();
        if ($blockedTasks->isNotEmpty()) {
            return [
                'kind' => 'blocked',
                'heading' => 'Waiting for earlier steps',
                'description' => 'Each waiting step names the review that must finish first.',
                'tasks' => $blockedTasks,
            ];
        }

        return [
            'kind' => 'complete',
            'heading' => 'Review complete',
            'description' => 'Every review step has been decided.',
            'tasks' => collect(),
        ];
    }

    private function statusLabel(?string $status): string
    {
        $status = match ($status) {
            ProposalWorkflowTask::STATUS_BLOCKED => 'waiting',
            ProposalWorkflowTask::STATUS_AVAILABLE => 'ready_for_review',
            default => $status,
        };

        return str($status ?: 'not_started')->replace('_', ' ')->title()->toString();
    }
}
