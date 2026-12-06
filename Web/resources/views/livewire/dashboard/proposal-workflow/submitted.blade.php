@php
    $tasks = ($event->workflowRun?->tasks ?? collect())->sortBy('display_order');
    $ownTask = $tasks->where('status', \App\Models\ProposalWorkflowTask::STATUS_AVAILABLE)->firstWhere('assigned_user_id', $user?->id);
    $names = $tasks->where('status', \App\Models\ProposalWorkflowTask::STATUS_AVAILABLE)
        ->map(fn ($task) => $task->assignedUser?->name ?? $task->title)->unique()->implode(', ');
@endphp
<section class="submit-verdict is-ready" role="status" tabindex="-1" x-data x-init="$nextTick(() => { $el.focus({ preventScroll: true }); window.scrollTo({ top: 0 }) })">
    <div>
        <h2>{{ $notice }}</h2>
        <p>{{ $ownTask ? "The first step is yours: {$ownTask->title}. Open it to keep the approval moving." : ($names ? "It’s now with {$names}. You’ll be notified about decisions and corrections." : 'You’ll be notified about decisions and corrections.') }}</p>
    </div>
    <div class="submit-actions">
        <a class="btn btn-ghost" href="{{ route('dashboard.events') }}">Back to proposals</a>
        @if($ownTask)
            <a class="btn btn-ghost" href="{{ route('dashboard.events.checklist', $event) }}">Track approval</a>
            <a class="btn btn-primary" href="{{ route('dashboard.workflow-tasks.show', $ownTask) }}">Open your step</a>
        @else
            <a class="btn btn-primary" href="{{ route('dashboard.events.checklist', $event) }}">Track approval</a>
        @endif
    </div>
</section>
<section class="submit-route" aria-labelledby="route-heading">
    <h2 id="route-heading">Who reviews it</h2>
    <x-review-route :steps="$tasks->map(fn ($task) => [
        'title' => $task->title,
        'reviewer' => $task->assignedUser?->name,
        'role' => data_get($task->metadata, 'assignment.role_label'),
        'not_required' => $task->status === \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED,
        'approved_on_submission' => data_get($task->metadata, 'auto_approved_by_submission', false),
        'submission_label' => \App\Models\ProposalProcessStep::PRESIDENT_SUBMISSION_APPROVAL_LABEL,
        'not_required_reason' => data_get($task->metadata, 'reason'),
        'unassigned' => false,
        'state' => $task->status === \App\Models\ProposalWorkflowTask::STATUS_AVAILABLE ? 'current' : null,
    ])" />
</section>
