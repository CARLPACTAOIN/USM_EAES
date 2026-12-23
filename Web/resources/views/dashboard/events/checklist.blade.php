<x-layouts.app :title="($event->title ?: 'Untitled proposal').' — Eventia'">
    @php
        $taskStatusLabel = function (?string $status): string {
            return match ($status) {
                \App\Models\ProposalWorkflowTask::STATUS_BLOCKED => 'Waiting',
                \App\Models\ProposalWorkflowTask::STATUS_AVAILABLE => 'Ready for review',
                \App\Models\ProposalWorkflowTask::STATUS_IN_PROGRESS => 'In progress',
                \App\Models\ProposalWorkflowTask::STATUS_PAUSED => 'Paused',
                \App\Models\ProposalWorkflowTask::STATUS_APPROVED => 'Approved',
                \App\Models\ProposalWorkflowTask::STATUS_REJECTED => 'Rejected',
                \App\Models\ProposalWorkflowTask::STATUS_REVISION_REQUESTED => 'Revision requested',
                \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED => 'Not required',
                default => filled($status) ? str($status)->replace('_', ' ')->title()->toString() : 'Not started',
            };
        };
        $taskStatusClass = function (?string $status): string {
            return match ($status) {
                \App\Models\ProposalWorkflowTask::STATUS_APPROVED,
                \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED => 'badge-approved',
                \App\Models\ProposalWorkflowTask::STATUS_AVAILABLE => 'badge-info',
                \App\Models\ProposalWorkflowTask::STATUS_IN_PROGRESS => 'badge-pending',
                \App\Models\ProposalWorkflowTask::STATUS_PAUSED => 'border-violet-200 bg-violet-50 text-violet-700',
                \App\Models\ProposalWorkflowTask::STATUS_REVISION_REQUESTED => 'badge-revision-requested',
                \App\Models\ProposalWorkflowTask::STATUS_REJECTED => 'badge-rejected',
                default => 'badge-neutral',
            };
        };
        $satisfiedStatuses = [
            \App\Models\ProposalWorkflowTask::STATUS_APPROVED,
            \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED,
        ];
        $targetPreviewUrl = function (array $target) use ($event): string {
            return route('dashboard.events.proposal-preview', $event).'#'.($target['anchor'] ?? 'packet-content');
        };
        $targetEditorUrl = function (array $target) use ($event, $canEditPacket): ?string {
            return $canEditPacket && $event->status === \App\Models\Event::STATUS_REVISION_REQUESTED && filled($target['key'] ?? null)
                ? \App\Support\ProposalRevisionTargets::editorUrl($event, $target['key'])
                : null;
        };
        $openGates = $tasks
            ->filter(fn ($task) => ! in_array($task->status, $satisfiedStatuses, true))
            ->values();
    @endphp

    <div class="space-y-6">
        <div>
        <x-breadcrumb :items="[
            \App\Support\Navigation\Breadcrumbs::eventsParent(auth()->user()),
            \App\Support\Navigation\Breadcrumbs::event($event, auth()->user()),
            ['label' => 'Approval record'],
        ]" />
        <header class="page-header">
            <div>
                <h1>{{ $event->title ?: 'Untitled proposal' }}</h1>
                <p>{{ $workflowRun ? 'Follow each review step, respond to corrections, and find your approved permit.' : 'Submission readiness and the reviewers who approve it.' }}</p>
            </div>
            <div class="page-header-actions">
                @if($workflowRun && $event->canonicalPpaPacket)
                    <a class="btn btn-secondary" href="{{ route('dashboard.events.proposal-preview', $event) }}" target="_blank" rel="noopener">Proposal preview</a>
                    <a class="btn btn-secondary" href="{{ route('dashboard.events.permit-preview', $event) }}" target="_blank" rel="noopener">Permit preview</a>
                @endif
            </div>
        </header>
        </div>

        @unless($workflowRun)
            @livewire('dashboard.event-proposal-workflow', ['eventId' => $event->id], key('proposal-submission-'.$event->id))
        @else
            @livewire('dashboard.event-proposal-workflow', ['eventId' => $event->id], key('proposal-stage-'.$event->id))
            <div class="checklist-layout">
                <aside aria-labelledby="process-rail-heading">
                    <h2 id="process-rail-heading">Approval steps</h2>
                    <p>{{ str($workflowRun->status)->replace('_', ' ')->title() }}</p>

                    <nav class="mt-4" aria-label="Approval steps">
                        <ol class="route" role="list">
                            @foreach($tasks as $task)
                                @php
                                    $summary = $taskSummaries->get($task->id, []);
                                    $isFocused = $focusedTask?->id === $task->id;
                                @endphp
                                <li id="workflow-task-{{ $task->id }}" tabindex="-1" @class(['is-done' => in_array($task->status, [\App\Models\ProposalWorkflowTask::STATUS_APPROVED, \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED], true), 'is-current' => $isFocused || $task->status === \App\Models\ProposalWorkflowTask::STATUS_REVISION_REQUESTED])>
                                    <article>
                                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                            <div class="min-w-0">
                                                <h3>
                                                    @if($canAdministerTasks)
                                                        <a class="text-link" href="{{ route('dashboard.workflow-tasks.show', $task) }}">{{ $task->display_order }}. {{ $task->title }}</a>
                                                    @else
                                                        {{ $task->display_order }}. {{ $task->title }}
                                                    @endif
                                                </h3>
                                                @if($reason = data_get($task->metadata, 'auto_approved_by_submission')
                                                    ? \App\Models\ProposalProcessStep::PRESIDENT_SUBMISSION_APPROVAL_LABEL
                                                    : \App\Models\ProposalProcessStep::notRequiredLabel(data_get($task->metadata, 'reason')))
                                                    <p class="mt-1 text-xs text-(--color-text-secondary)">{{ $reason }}</p>
                                                @else
                                                    <p class="mt-1 text-xs text-(--color-text-secondary)">Assigned to {{ data_get($summary, 'assignee.name') }}</p>
                                                    <p class="text-xs text-(--color-text-tertiary)">{{ data_get($summary, 'assignee.role') }}</p>
                                                @endif
                                            </div>
                                            <span class="badge {{ $taskStatusClass($task->status) }}">
                                                {{ $task->needsReassignment() ? 'Paused: needs reassignment' : $taskStatusLabel($task->status) }}
                                            </span>
                                        </div>

                                        @if(data_get($summary, 'elapsed_label'))
                                            <p class="mt-2 text-xs text-(--color-text-tertiary)">Elapsed: {{ data_get($summary, 'elapsed_label') }}</p>
                                        @endif

                                        @if($task->status === \App\Models\ProposalWorkflowTask::STATUS_BLOCKED)
                                            <ul class="mt-2 space-y-1 text-xs text-slate-600" aria-label="Prerequisites blocking {{ $task->title }}">
                                                @foreach(data_get($summary, 'blockers', collect()) as $blocker)
                                                    <li>{{ $blocker }}</li>
                                                @endforeach
                                            </ul>
                                        @endif

                                        @if($task->remarks && in_array($task->status, [\App\Models\ProposalWorkflowTask::STATUS_REJECTED, \App\Models\ProposalWorkflowTask::STATUS_REVISION_REQUESTED], true))
                                            <div class="mt-3 rail-remark">
                                                <p class="font-semibold">Decision remarks</p>
                                                <p class="mt-1">{{ $task->remarks }}</p>
                                                @foreach($revisionTargets->get($task->id, []) as $target)
                                                    @php($editorUrl = $targetEditorUrl($target))
                                                    <div class="mt-2 flex flex-wrap gap-2">
                                                        <a class="text-link font-semibold" href="{{ $editorUrl ?? $targetPreviewUrl($target) }}">Review target: {{ $target['label'] }}</a>
                                                        @if($editorUrl)
                                                            <a class="text-link" href="{{ $targetPreviewUrl($target) }}" target="_blank" rel="noopener" aria-label="View {{ $target['label'] }} in proposal preview">View</a>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </article>
                                </li>
                            @endforeach
                        </ol>
                    </nav>
                </aside>

                <div class="checklist-main">
                    <section class="next-action" aria-labelledby="next-action-heading">
                        <p>Next expected action</p>
                        <h2 id="next-action-heading" class="mt-1 text-xl font-semibold text-(--color-text-primary)">{{ $nextExpectedAction['heading'] }}</h2>
                        <p class="mt-1 text-sm text-(--color-text-secondary)">{{ $nextExpectedAction['description'] }}</p>

                        @if($nextExpectedAction['tasks']->isNotEmpty())
                            <div class="mt-4 grid gap-3 md:grid-cols-2">
                                @foreach($nextExpectedAction['tasks'] as $task)
                                    @php($summary = $taskSummaries->get($task->id, []))
                                    <a class="rounded-md border border-(--color-border) p-3 text-left transition hover:border-sky-300 focus:outline-none focus:ring-2 focus:ring-sky-500" href="#workflow-task-{{ $task->id }}">
                                        <div class="flex items-start justify-between gap-3">
                                            <span class="text-sm font-semibold text-(--color-text-primary)">{{ $task->title }}</span>
                                            <span class="badge {{ $taskStatusClass($task->status) }}">{{ $task->needsReassignment() ? 'Paused: needs reassignment' : $taskStatusLabel($task->status) }}</span>
                                        </div>
                                        <p class="mt-2 text-xs text-(--color-text-secondary)">{{ data_get($summary, 'assignee.name') }} · {{ data_get($summary, 'assignee.role') }}</p>
                                        @if(data_get($summary, 'elapsed_label'))
                                            <p class="mt-1 text-xs text-(--color-text-tertiary)">Elapsed: {{ data_get($summary, 'elapsed_label') }}</p>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        @if($returnedTasks->isNotEmpty() && $canEditPacket)
                            <div class="submit-actions mt-4">
                                <a class="btn btn-secondary" href="{{ $packetEditUrl }}">Edit proposal</a>
                                <a class="next-action-link" href="#packet-actions-heading">Already edited? Resubmit below</a>
                            </div>
                        @endif
                        @foreach($actionableTasks->where('assigned_user_id', auth()->id()) as $task)
                            <a class="btn btn-secondary mt-4" href="{{ route('dashboard.workflow-tasks.show', $task) }}">Review and decide: {{ $task->title }}</a>
                        @endforeach
                    </section>

                    <section class="card p-5" aria-labelledby="proposal-status-heading">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 id="proposal-status-heading" class="font-semibold text-(--color-text-primary)">Proposal status</h2>
                                <p class="mt-1 text-sm text-(--color-text-secondary)">{{ in_array($event->status, ['approved', 'completed'], true) ? 'Key details of the approved proposal.' : 'Key details and the reviews still needed before a permit is issued.' }}</p>
                            </div>
                            <span class="rounded-full border border-slate-200 bg-slate-50 px-2 py-1 text-xs font-semibold text-slate-700">{{ str($event->status)->replace('_', ' ')->title() }}</span>
                        </div>
                        <dl class="mt-5 grid gap-3 sm:grid-cols-2">
                            <div><dt class="proposal-detail-label">Category</dt><dd class="proposal-detail-value">{{ ucfirst($packet?->proposal_category ?? $event->proposal_category ?? 'activity') }}</dd></div>
                            <div><dt class="proposal-detail-label">Venue / platform</dt><dd class="proposal-detail-value">{{ $event->venue?->displayName() ?? $packet?->location_details ?? $event->location_details ?? 'N/A' }}</dd></div>
                        </dl>

                        <div class="mt-5 border-t border-(--color-border) pt-4">
                            <p class="text-xs font-semibold text-slate-600">Reviews still needed</p>
                            @if($openGates->isEmpty())
                                <p class="mt-1 text-sm text-slate-700">Every required review is complete.</p>
                            @else
                                <ul class="mt-2 space-y-1 text-sm text-slate-700">
                                    @foreach($openGates as $gate)
                                        <li>{{ $gate->title }} — {{ $gate->needsReassignment() ? 'Paused: needs reassignment' : $taskStatusLabel($gate->status) }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </section>

                    @if($latestDecision)
                        <section class="card p-5" aria-labelledby="last-decision-heading">
                            <p>Last decision</p>
                            <h2 id="last-decision-heading" class="mt-1 font-semibold text-(--color-text-primary)">{{ str($latestDecision->decision)->replace('_', ' ')->title() }}</h2>
                            <p class="mt-1 text-sm text-(--color-text-secondary)">{{ data_get($latestDecision->metadata, 'actor_kind') === 'system' ? 'System' : ($latestDecision->actor?->name ?? 'Recorded approver') }} · {{ $latestDecision->decided_at?->format('M d, Y g:i A') }}</p>
                            @if($latestDecision->remarks)
                                <p class="mt-3 text-sm text-(--color-text-secondary)">{{ $latestDecision->remarks }}</p>
                            @endif
                        </section>
                    @endif

                    @if($canEditPacket || $returnedTasks->isNotEmpty())
                        <section class="card p-5" aria-labelledby="packet-actions-heading">
                            <h2 id="packet-actions-heading" class="font-semibold text-(--color-text-primary)">Your next step</h2>
                            <div class="packet-actions">
                                @if($canEditPacket)
                                    <a class="btn btn-secondary" href="{{ $packetEditUrl }}">Edit proposal</a>
                                @endif

                                @if($canEditPacket && $event->status === \App\Models\Event::STATUS_DRAFT)
                                    <form method="POST" action="{{ route('dashboard.events.submit', $event) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
                                    </form>
                                @endif
                            </div>
                            @if($returnedTasks->isNotEmpty())
                                <p class="mt-3 text-xs text-(--color-text-tertiary)">Edit the proposal first. Resubmitting sends it back to the reviewers who need to check your changes.</p>
                            @endif
                        </section>
                    @endif

                    <section class="card p-5" aria-labelledby="approval-trail-heading">
                        <h2 id="approval-trail-heading" class="font-semibold text-(--color-text-primary)">Decision history</h2>
                        <div class="mt-4 space-y-3">
                            @php($historyEntries = $workflowRun->approvalTrails->map(fn ($trail) => ['at' => $trail->decided_at, 'trail' => $trail])
                                ->concat(($venueAmendmentStarts ?? collect())->map(fn ($log) => ['at' => $log->created_at, 'amendment' => $log]))
                                ->sortByDesc(fn ($entry) => $entry['at']?->getTimestamp() ?? 0)->values())
                            @forelse($historyEntries as $entry)
                                @if(isset($entry['amendment']))
                                    <article class="rounded-md border border-amber-200 bg-amber-50 p-3">
                                        <p class="text-sm font-semibold text-(--color-text-primary)">Venue change started</p>
                                        <p class="text-xs text-(--color-text-tertiary)">{{ $entry['amendment']->admin?->name ?? 'Organizer' }} · {{ $entry['at']?->format('M d, Y g:i A') }}</p>
                                        @if(data_get($entry['amendment']->details, 'reason'))
                                            <p class="mt-2 text-sm text-(--color-text-secondary)">{{ data_get($entry['amendment']->details, 'reason') }}</p>
                                        @endif
                                        <p class="mt-1 text-xs text-(--color-text-tertiary)">The approved permit was superseded and the venue reviewers were asked to review again.</p>
                                    </article>
                                    @continue
                                @endif
                                @php($trail = $entry['trail'])
                                {{-- Step, decision, person and time lead; the reference ID is secondary (brief §3). --}}
                                <article id="approval-trail-{{ $trail->id }}" tabindex="-1" class="trail-entry">
                                    <div class="trail-entry-head">
                                        <p class="trail-entry-step">{{ $trail->workflowTask?->title ?? 'Approval decision' }}</p>
                                        <span class="badge {{ in_array($trail->decision, ['approved', 'not_required'], true) ? 'badge-approved' : ($trail->decision === 'rejected' ? 'badge-rejected' : 'badge-pending') }}">{{ str($trail->decision)->replace('_', ' ')->title() }}</span>
                                    </div>
                                    <p class="trail-entry-meta">{{ data_get($trail->metadata, 'actor_kind') === 'system' ? 'System' : ($trail->actor?->name ?? 'Recorded approver') }} · {{ $trail->decided_at?->format('M d, Y g:i A') }}</p>
                                    @if($trail->remarks)
                                        <p class="trail-entry-remarks">{{ $trail->remarks }}</p>
                                    @endif
                                    @if(data_get($trail->metadata, 'revision_target.label'))
                                        @php($target = data_get($trail->metadata, 'revision_target'))
                                        <a class="trail-entry-target text-link" href="{{ $targetEditorUrl($target) ?? $targetPreviewUrl($target) }}">Target: {{ $target['label'] }}</a>
                                    @endif
                                    <p class="trail-entry-ref">Reference {{ $trail->reference_id }}</p>
                                </article>
                            @empty
                                <p class="text-sm text-(--color-text-tertiary)">No approval decisions have been recorded yet.</p>
                            @endforelse
                        </div>
                    </section>
                </div>
            </div>
        @endunless
    </div>
</x-layouts.app>
