<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\DecideWorkflowTaskRequest;
use App\Http\Requests\ReassignWorkflowTaskRequest;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use App\Services\ProposalWorkflowTaskService;
use App\Services\VenueAvailabilityService;
use App\Support\EventDateWarnings;
use App\Support\ProposalRevisionTargets;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WorkflowTaskController extends Controller
{
    public function __construct(
        private readonly ProposalWorkflowTaskService $tasks,
        private readonly ProposalRevisionTargets $revisionTargets,
        private readonly VenueAvailabilityService $venueAvailability,
    ) {}

    public function index(Request $request): View
    {
        $reviewed = $request->query('tab') === 'reviewed';

        return view('dashboard.workflow-tasks.index', [
            'reviewed' => $reviewed,
            'tasks' => $reviewed ? $this->tasks->reviewedFor($request->user()) : $this->tasks->inboxFor($request->user()),
            'pausedTasks' => $reviewed ? collect() : $this->tasks->needsReassignmentFor($request->user()),
        ]);
    }

    public function show(Request $request, ProposalWorkflowTask $task): View
    {
        $task = $this->tasks->taskForUserOrFail($request->user(), $task);

        $canAdministerTasks = $this->tasks->userCanAdministerTask($request->user(), $task);
        $canReassign = $canAdministerTasks
            && ! $task->workflowRun->isClosed()
            && in_array($task->status, ProposalWorkflowTask::ACTIVE_STATUSES, true);

        $canDecide = $task->status === ProposalWorkflowTask::STATUS_AVAILABLE
            && $this->tasks->userCanViewTask($request->user(), $task);

        return view('dashboard.workflow-tasks.show', [
            'task' => $task,
            'event' => $task->workflowRun->event,
            'revisionTargetGroups' => $this->revisionTargets->optionsForTask($task),
            'canDecide' => $canDecide,
            'dateWarnings' => $canDecide ? EventDateWarnings::for($task->workflowRun->event) : [],
            'venueOverlaps' => $task->assigned_role === 'venue_custodian' && $canDecide
                ? $this->venueAvailability->overlapsFor($task->workflowRun->event)
                : null,
            'canAdministerTasks' => $canAdministerTasks,
            'canReassign' => $canReassign,
            'eligibleReplacements' => $canReassign
                ? $this->tasks->eligibleReplacements($task)->reject(fn (User $user): bool => $user->id === $task->assigned_user_id)
                : collect(),
        ]);
    }

    public function reassign(ReassignWorkflowTaskRequest $request, ProposalWorkflowTask $task): RedirectResponse
    {
        $validated = $request->validated();

        $this->tasks->reassign(
            $task,
            User::findOrFail($validated['new_assignee_id']),
            $request->user(),
            $validated['reason']
        );

        return redirect()
            ->route('dashboard.workflow-tasks.show', $task)
            ->with('success', 'Approval task reassigned with assignment history recorded.');
    }

    public function decide(DecideWorkflowTaskRequest $request, ProposalWorkflowTask $task): RedirectResponse
    {
        $validated = $request->validated();
        $revisionTargets = $this->revisionTargetInputs($validated);

        $this->tasks->decide(
            $task,
            $request->user(),
            $validated['decision'],
            $validated['remarks'] ?? null,
            $revisionTargets
        );

        return redirect()
            ->route('dashboard.workflow-tasks.show', $task)
            ->with('success', 'Approval task decision recorded in the approval trail.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{type: string|null, key: string|null}
     */
    private function revisionTargetInputs(array $validated): array
    {
        if (! empty($validated['revision_targets'])) {
            return collect($validated['revision_targets'])->filter(fn (array $target): bool => filled($target['target'] ?? null))->map(function (array $target): array {
                [$type, $key] = array_pad(explode(':', $target['target'], 2), 2, null);

                return ['type' => $type, 'key' => $key, 'note' => $target['note'] ?? null];
            })->all();
        }

        if (filled($validated['revision_target'] ?? null)) {
            [$type, $key] = array_pad(explode(':', (string) $validated['revision_target'], 2), 2, null);

            return [[
                'type' => $type,
                'key' => $key,
            ]];
        }

        return [[
            'type' => $validated['revision_target_type'] ?? null,
            'key' => $validated['revision_target_key'] ?? null,
        ]];
    }
}
