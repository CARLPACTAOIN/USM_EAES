<x-layouts.app :title="'Workflow Tasks - Eventia'">
    <div class="space-y-6">
        <x-page-header title="Workflow Tasks" description="Assigned proposal tasks for your current approval authority." />

        <nav class="flex gap-2" aria-label="Workflow task views">
            <a class="btn {{ $reviewed ? 'btn-ghost' : 'btn-secondary' }}" href="{{ route('dashboard.workflow-tasks.index') }}" @if(! $reviewed) aria-current="page" @endif>Assigned</a>
            <a class="btn {{ $reviewed ? 'btn-secondary' : 'btn-ghost' }}" href="{{ route('dashboard.workflow-tasks.index', ['tab' => 'reviewed']) }}" @if($reviewed) aria-current="page" @endif>Reviewed</a>
        </nav>

        @if($pausedTasks->isNotEmpty())
            <section class="card p-5" aria-labelledby="needs-reassignment-heading">
                <h2 id="needs-reassignment-heading" class="font-semibold">Needs reassignment</h2>
                <ul class="mt-2 space-y-2">
                    @foreach($pausedTasks as $task)
                        <li><a class="text-link" href="{{ route('dashboard.workflow-tasks.show', $task) }}">{{ $task->title }}</a> · {{ $task->workflowRun->event->title }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Task</th>
                            <th>Proposal</th>
                            @if($reviewed)
                                <th>Decision</th>
                                <th>Decided</th>
                                <th>Event status</th>
                            @else
                                <th>Organizer</th>
                                <th>Status</th>
                                <th>Available</th>
                            @endif
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tasks as $task)
                            @php($event = $task->workflowRun->event)
                            <tr>
                                <td data-label="Task">
                                    <div class="font-semibold text-(--color-text-primary)">{{ $task->title }}</div>
                                    <div class="text-xs text-(--color-text-tertiary)">{{ str($task->assigned_role ?: 'approver')->replace('_', ' ')->title() }}</div>
                                </td>
                                <td data-label="Proposal">
                                    <div class="font-medium text-(--color-text-primary)">{{ $event->title }}</div>
                                    <div class="text-xs text-(--color-text-tertiary)">{{ $event->proposal_category ?: 'Activity' }}</div>
                                </td>
                                @if($reviewed)
                                    <td data-label="Decision">{{ str($task->decision ?? $task->status)->replace('_', ' ')->title() }}</td>
                                    <td data-label="Decided">{{ ($task->decided_at ?? $task->completed_at)?->format('M d, Y g:i A') ?? '—' }}</td>
                                    <td data-label="Event status">{{ str($event->status)->replace('_', ' ')->title() }}</td>
                                    <td data-label="Action" class="text-right">
                                        <a class="btn btn-sm btn-ghost" href="{{ route('dashboard.workflow-tasks.show', $task) }}">View task</a>
                                        @if($event->canonicalPpaPacket)
                                            <a class="btn btn-sm btn-ghost" href="{{ route('dashboard.events.proposal-preview', $event) }}">Proposal preview</a>
                                        @endif
                                        @if($event->status === \App\Models\Event::STATUS_APPROVED && $event->currentPermitVersion)
                                            <a class="btn btn-sm btn-ghost" href="{{ route('dashboard.events.permit-certificate', $event) }}">Permit certificate</a>
                                        @endif
                                    </td>
                                @else
                                    <td data-label="Organizer">{{ $event->organization?->acronym ?? $event->organization?->name ?? 'N/A' }}</td>
                                    <td data-label="Status"><span class="badge {{ $task->status === \App\Models\ProposalWorkflowTask::STATUS_BLOCKED ? 'badge-neutral' : 'badge-pending' }}">{{ str($task->status)->replace('_', ' ')->title() }}</span></td>
                                    <td data-label="Available">{{ $task->available_at?->format('M d, Y g:i A') ?? 'After prerequisites' }}</td>
                                    <td data-label="Action" class="text-right">
                                        <a class="btn btn-sm {{ $task->status === \App\Models\ProposalWorkflowTask::STATUS_BLOCKED ? 'btn-ghost' : 'btn-secondary' }}" href="{{ route('dashboard.workflow-tasks.show', $task) }}">{{ $task->status === \App\Models\ProposalWorkflowTask::STATUS_BLOCKED ? 'View' : 'Review' }}</a>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state">
                                        <p class="empty-state-title">{{ $reviewed ? 'No reviewed workflow tasks' : 'No active workflow tasks' }}</p>
                                        @unless($reviewed)
                                            <p class="empty-state-description">Assigned proposal approvals will appear here when a workflow reaches your step.</p>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($tasks->hasPages())
                <div class="border-t border-(--color-border) p-4">{{ $tasks->links() }}</div>
            @endif
        </div>
    </div>
</x-layouts.app>
