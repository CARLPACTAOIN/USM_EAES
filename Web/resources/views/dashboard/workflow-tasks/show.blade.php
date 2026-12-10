<x-layouts.app :title="$task->title.' — Eventia'">
    @php
        $participationScope = $task->workflowRun->participationScope;
        $packet = $participationScope?->canonicalPpaPacket ?? $event->canonicalPpaPacket;
        $organizer = $event->organization?->name ?? 'No organizer';
        $participant = $participationScope?->organization?->name ?? 'Unknown participant organization';
        $stepRole = \App\Services\ProposalWorkflowAssignmentResolver::REVIEWER_ROLES[$task->assigned_role] ?? str($task->assigned_role ?: 'approver')->replace('_', ' ')->title();
        $decisionApproved = \App\Models\ProposalWorkflowTask::DECISION_APPROVED;
        $decisionRejected = \App\Models\ProposalWorkflowTask::DECISION_REJECTED;
        $decisionRevisionRequested = \App\Models\ProposalWorkflowTask::DECISION_REVISION_REQUESTED;
        $decisionNotRequired = \App\Models\ProposalWorkflowTask::DECISION_NOT_REQUIRED;
        $statusBlocked = \App\Models\ProposalWorkflowTask::STATUS_BLOCKED;
        $statusCompleted = in_array($task->status, [\App\Models\ProposalWorkflowTask::STATUS_APPROVED, \App\Models\ProposalWorkflowTask::STATUS_REJECTED, \App\Models\ProposalWorkflowTask::STATUS_REVISION_REQUESTED, \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED], true);
        $oldRevisionTarget = old('revision_target') ?: (old('revision_target_type') && old('revision_target_key') ? old('revision_target_type').':'.old('revision_target_key') : '');
        $isAssigned = $task->assigned_user_id === auth()->id();
        $isInspecting = auth()->user()?->hasRole('Super Admin (OSA)') && ! $isAssigned;
        $taskStatusLabel = function (?string $status): string {
            return match ($status) {
                \App\Models\ProposalWorkflowTask::STATUS_BLOCKED => 'Blocked',
                \App\Models\ProposalWorkflowTask::STATUS_AVAILABLE => 'Available',
                \App\Models\ProposalWorkflowTask::STATUS_IN_PROGRESS => 'Pending',
                \App\Models\ProposalWorkflowTask::STATUS_APPROVED => 'Approved',
                \App\Models\ProposalWorkflowTask::STATUS_REJECTED => 'Rejected',
                \App\Models\ProposalWorkflowTask::STATUS_REVISION_REQUESTED => 'Revision requested',
                \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED => 'Not required',
                default => filled($status) ? str($status)->replace('_', ' ')->title()->toString() : 'Unknown',
            };
        };
        $taskStatusClass = function (?string $status): string {
            return match ($status) {
                \App\Models\ProposalWorkflowTask::STATUS_APPROVED,
                \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED => 'badge-approved',
                \App\Models\ProposalWorkflowTask::STATUS_AVAILABLE => 'badge-info',
                \App\Models\ProposalWorkflowTask::STATUS_IN_PROGRESS => 'badge-pending',
                \App\Models\ProposalWorkflowTask::STATUS_REVISION_REQUESTED => 'badge-revision-requested',
                \App\Models\ProposalWorkflowTask::STATUS_REJECTED => 'badge-rejected',
                default => 'badge-neutral',
            };
        };
        $canonicalAttachments = $packet?->attachments ?? collect();
        $revisionCycle = $task->workflowRun->revisionCycles->first();
    @endphp

    <div class="space-y-4">
        <div>
        <x-breadcrumb :items="[
            ['label' => 'Approvals', 'url' => \App\Support\Navigation\Breadcrumbs::back('dashboard.workflow-tasks.index')],
            \App\Support\Navigation\Breadcrumbs::event($event, auth()->user()),
            ['label' => $task->title],
        ]" />
        <header class="page-header">
            <div>
                <h1>{{ $task->title }}</h1>
                @if($participationScope)
                    <p>{{ $participant }} participating in <x-event-workspace-title :event="$event" /> by {{ $organizer }}</p>
                @else
                    <p><x-event-workspace-title :event="$event" /> · {{ $organizer }}</p>
                @endif
                <p class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span>{{ $stepRole }}</span>
                    <span class="badge {{ $taskStatusClass($task->status) }}">{{ $task->needsReassignment() ? 'Paused: needs reassignment' : $taskStatusLabel($task->status) }}</span>
                    <span>{{ $task->available_at ? 'Available since '.$task->available_at->format('M d, Y g:i A') : 'Awaiting prerequisites' }}</span>
                </p>
            </div>
            <div class="page-header-actions">
                @if($packet)
                    <a class="btn btn-secondary" href="{{ route('dashboard.events.proposal-preview', $event) }}" target="_blank" rel="noopener">Proposal preview</a>
                    <a class="btn btn-secondary" href="{{ route('dashboard.events.permit-preview', $event) }}" target="_blank" rel="noopener">Permit preview</a>
                @endif
                @if($event->status === 'approved' && \App\Support\EventReportAccess::isAdviserViewer($event, auth()->user()))
                    <a class="btn btn-secondary" href="{{ route('dashboard.events.analytics', $event) }}">View event report</a>
                @endif
                @if($canDecide)<a class="btn btn-primary to-decision" href="#decision-controls-heading">Go to decision</a>@endif
            </div>
        </header>
        </div>
        <x-error-summary :fields="['revision_target_key' => 'revision-target-0', 'revision_target' => 'revision-target-0', 'revision_targets' => 'revision-target-0']" />

        <div class="review-layout workflow-task-review">
            <div class="space-y-6">
                @if($revisionCycle)
                    <section class="card p-5" aria-labelledby="revision-context-heading">
                        <h2 id="revision-context-heading" class="font-semibold text-(--color-text-primary)">What changed</h2>
                        <p class="mt-2 text-sm text-(--color-text-secondary)">{{ $revisionCycle->overall_remarks }}</p>
                        <div class="mt-4 space-y-3">
                            @foreach($revisionCycle->items as $item)
                                <article class="rounded-md border border-(--color-border) p-3 text-sm">
                                    <p class="font-semibold ">{{ $item->target_label }} · {{ str($item->status)->replace('_', ' ')->title() }}</p>
                                    @if($item->item_note)<p class="mt-1 text-(--color-text-secondary)">Requested: {{ $item->item_note }}</p>@endif
                                    @if($item->organizer_response)<p class="mt-1 text-slate-700">Organizer response: {{ $item->organizer_response }}</p>@endif
                                </article>
                            @endforeach
                        </div>
                        @php($presentedChanges = app(\App\Support\ProposalRevisionChangePresenter::class)->present($revisionCycle->changes))
                        @if($presentedChanges !== [])
                            <details class="disclosure mt-4">
                                <summary>What the organizer changed <span>({{ count($presentedChanges) }})</span></summary>
                                <dl class="mt-3 space-y-2 text-xs text-slate-700">
                                    @foreach($presentedChanges as $change)
                                        <div class="rounded border border-slate-200 p-2">
                                            <dt class="font-semibold">{{ $change['label'] }}</dt>
                                            <dd class="mt-1 break-words">Before: {{ $change['before'] }}</dd>
                                            <dd class="break-words">After: {{ $change['after'] }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </details>
                        @endif
                    </section>
                @endif
                <section class="card p-5" aria-labelledby="proposal-identity-heading">
                    <h2 id="proposal-identity-heading" class="font-semibold text-(--color-text-primary)">Proposal summary</h2>

                    <dl class="mt-4 fact-grid">
                        <div>
                            <dt class="proposal-detail-label">Proposal title</dt>
                            <dd class="proposal-detail-value">{{ $packet?->title ?? $event->title }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Category</dt>
                            <dd class="proposal-detail-value">{{ str($packet?->proposal_category ?? $event->proposal_category ?? 'activity')->replace('_', ' ')->title() }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">{{ $participationScope ? 'Participating organization' : 'Organizer' }}</dt>
                            <dd class="proposal-detail-value">{{ $participationScope ? $participant : $organizer }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Proponent lead</dt>
                            <dd class="proposal-detail-value">{{ $packet?->proponent_name ?? $event->proponent_name_snapshot ?? 'N/A' }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Submitted by</dt>
                            <dd class="proposal-detail-value">{{ ($participationScope ?? $event->organizerParticipationScope)?->submittedBy?->name ?? 'N/A' }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Schedule</dt>
                            <dd class="proposal-detail-value">
                                {{ $event->start_date?->format('M d, Y') }}
                                @if($event->end_date && ! $event->end_date->isSameDay($event->start_date))
                                    - {{ $event->end_date->format('M d, Y') }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Venue / platform</dt>
                            <dd class="proposal-detail-value">
                                {{ $event->venue?->displayName() ?? $packet?->location_details ?? $event->location_details ?? 'N/A' }}
                                <span class="ml-1 inline-block text-xs text-(--color-text-tertiary)">({{ str($packet?->location_type ?? $event->location_type ?? 'on-campus')->replace('-', ' ')->title() }})</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Total budget</dt>
                            <dd class="proposal-detail-value">PHP {{ $packet?->budget_cost ? number_format((float) $packet->budget_cost, 2) : '0.00' }}</dd>
                        </div>
                    </dl>
                </section>

                <details class="card disclosure p-5">
                    <summary><h2>Full proposal</h2></summary>
                    <div class="mt-4 space-y-5 text-sm">
                        <dl class="fact-grid">
                            <div>
                                <dt class="proposal-detail-label">Event status</dt>
                                <dd class="proposal-detail-value">{{ str($event->status)->replace('_', ' ')->title() }}</dd>
                            </div>
                            <div>
                                <dt class="proposal-detail-label">Proponent position</dt>
                                <dd class="proposal-detail-value">{{ $packet?->proponent_position ?? 'Officer' }}</dd>
                            </div>
                            <div>
                                <dt class="proposal-detail-label">Proponent contact</dt>
                                <dd class="proposal-detail-value">{{ $packet?->proponent_email ?? 'N/A' }} @if($packet?->proponent_contact_number) &bull; {{ $packet->proponent_contact_number }} @endif</dd>
                            </div>
                            <div>
                                <dt class="proposal-detail-label">Source of fund</dt>
                                <dd class="proposal-detail-value">{{ $packet?->source_of_fund ?: 'Not specified' }}</dd>
                            </div>
                            <div>
                                <dt class="proposal-detail-label">Expected delegates</dt>
                                <dd class="proposal-detail-value">{{ $packet?->delegate_count ?? $event->expected_attendees ?? 'N/A' }} participants</dd>
                            </div>
                        </dl>
                        <!-- Objectives & Rationale -->
                        <div class="rounded-lg border border-(--color-border) p-4">
                            <h3 class="font-semibold text-(--color-text-primary)">Rationale & objectives</h3>
                            <dl class="mt-3 grid gap-3">
                                <div>
                                    <dt class="proposal-detail-label">General objective</dt>
                                    <dd class="mt-1 text-(--color-text-secondary)">{{ $packet?->general_objective ?: ($packet?->objectives ?: 'No general objective provided.') }}</dd>
                                </div>
                                @if($packet?->rationale)
                                    <div>
                                        <dt class="proposal-detail-label">Rationale</dt>
                                        <dd class="mt-1 text-(--color-text-secondary)">{{ $packet->rationale }}</dd>
                                    </div>
                                @endif
                                @if(!empty($packet?->specific_objectives))
                                    <div>
                                        <dt class="proposal-detail-label">Specific objectives</dt>
                                        <dd class="mt-1">
                                            @if(is_array($packet->specific_objectives))
                                                <ul class="list-disc pl-5 space-y-1 text-(--color-text-secondary)">
                                                    @foreach($packet->specific_objectives as $objective)
                                                        <li>{{ is_array($objective) ? json_encode($objective) : $objective }}</li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                <p class="text-(--color-text-secondary)">{{ $packet->specific_objectives }}</p>
                                            @endif
                                        </dd>
                                    </div>
                                @endif
                            </dl>
                        </div>

                        <!-- Methodology & Program of Activities -->
                        <div class="rounded-lg border border-(--color-border) p-4">
                            <h3 class="font-semibold text-(--color-text-primary)">Methodology & program activities</h3>
                            <dl class="mt-3 grid gap-3">
                                @if($packet?->methodology)
                                    <div>
                                        <dt class="proposal-detail-label">Methodology / mechanics</dt>
                                        <dd class="mt-1 text-(--color-text-secondary)">{{ $packet->methodology }}</dd>
                                    </div>
                                @endif
                                @if(!empty($packet?->major_activities))
                                    <div>
                                        <dt class="proposal-detail-label">Major activities</dt>
                                        <dd class="mt-1">
                                            @if(is_array($packet->major_activities))
                                                <ul class="list-disc pl-5 space-y-1 text-(--color-text-secondary)">
                                                    @foreach($packet->major_activities as $activity)
                                                        <li>{{ is_array($activity) ? json_encode($activity) : $activity }}</li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                <p class="text-(--color-text-secondary)">{{ $packet->major_activities }}</p>
                                            @endif
                                        </dd>
                                    </div>
                                @endif
                                @if(!empty($packet?->program_activities))
                                    <div>
                                        <dt class="proposal-detail-label">Program schedule</dt>
                                        <dd class="mt-1">
                                            @if(is_array($packet->program_activities))
                                                <ul class="list-disc pl-5 space-y-1 text-(--color-text-secondary)">
                                                    @foreach($packet->program_activities as $item)
                                                        <li>{{ is_array($item) ? (($item['time'] ?? '').(isset($item['time'], $item['activity']) ? ' - ' : '').($item['activity'] ?? ($item['title'] ?? json_encode($item)))) : $item }}</li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                <p class="text-(--color-text-secondary)">{{ $packet->program_activities }}</p>
                                            @endif
                                        </dd>
                                    </div>
                                @endif
                            </dl>
                        </div>

                        <!-- Beneficiaries & Expected Outputs -->
                        <div class="rounded-lg border border-(--color-border) p-4">
                            <h3 class="font-semibold text-(--color-text-primary)">Beneficiaries & expected outputs</h3>
                            <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                                <div>
                                    <dt class="proposal-detail-label">Expected output</dt>
                                    <dd class="mt-1 text-(--color-text-secondary)">{{ $packet?->expected_output ?: 'Standard event outcomes and documentation.' }}</dd>
                                </div>
                                <div>
                                    <dt class="proposal-detail-label">Beneficiaries</dt>
                                    <dd class="mt-1 text-(--color-text-secondary)">{{ $packet?->beneficiaries ?: 'Students and general university community.' }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </details>

                <section class="card p-5" aria-labelledby="supporting-attachments-heading">
                    <h2 id="supporting-attachments-heading" class="font-semibold text-(--color-text-primary)">Attachments</h2>

                    <div class="mt-4 space-y-3">
                        @php($hasFiles = false)

                        @if($event->proposal_document_path)
                            @php($hasFiles = true)
                            <div class="flex items-center justify-between gap-3 rounded-md border border-(--color-border) p-3">
                                <div>
                                    <p class="text-sm font-semibold text-(--color-text-primary)">
                                        {{ $event->proposal_document_original_name ?: 'Official PPA proposal softcopy' }}
                                    </p>
                                    <p class="text-xs text-(--color-text-tertiary)">PPA proposal document</p>
                                </div>
                                <a class="btn btn-sm btn-secondary" href="{{ route('dashboard.events.proposal-document', $event) }}">
                                    Download
                                </a>
                            </div>
                        @endif

                        @if($event->venue_confirmation_document_path)
                            @php($hasFiles = true)
                            <div class="flex items-center justify-between gap-3 rounded-md border border-(--color-border) p-3">
                                <div>
                                    <p class="text-sm font-semibold text-(--color-text-primary)">
                                        {{ $event->venue_confirmation_document_original_name ?: 'Venue confirmation document' }}
                                    </p>
                                    <p class="text-xs text-(--color-text-tertiary)">
                                        Venue confirmation &bull; Ref: {{ $packet?->venue_confirmation_reference_number ?? $event->venue_confirmation_reference ?? 'N/A' }}
                                    </p>
                                </div>
                                <a class="btn btn-sm btn-secondary" href="{{ route('dashboard.events.venue-evidence', $event) }}">
                                    Download Evidence
                                </a>
                            </div>
                        @endif

                        @foreach($canonicalAttachments as $attachment)
                            @php($hasFiles = true)
                            <div class="flex items-center justify-between gap-3 rounded-md border border-(--color-border) p-3">
                                <div>
                                    <p class="text-sm font-semibold text-(--color-text-primary)">{{ $attachment->original_name }}</p>
                                    <p class="text-xs text-(--color-text-tertiary)">
                                        <span class="">{{ str($attachment->attachment_type)->replace('_', ' ') }}</span>
                                        @if($attachment->size_bytes)
                                            &bull; {{ number_format($attachment->size_bytes / 1024, 1) }} KB
                                        @endif
                                        @if($attachment->uploadedBy)
                                            &bull; Uploaded by {{ $attachment->uploadedBy->name }}
                                        @endif
                                    </p>
                                </div>
                                <a class="btn btn-sm btn-secondary" href="{{ route('dashboard.events.ppa-attachments', [$event, $attachment]) }}">
                                    Download
                                </a>
                            </div>
                        @endforeach

                        @unless($hasFiles)
                            <div class="rounded-md border border-dashed border-(--color-border) p-4 text-center">
                                <p class="text-sm text-(--color-text-secondary)">No additional supporting files attached to this packet.</p>
                            </div>
                        @endunless
                    </div>
                </section>

                <details class="card disclosure p-5">
                    <summary><h2>Approval trail</h2><span>({{ $task->workflowRun->approvalTrails->count() }})</span></summary>

                    <div class="mt-4 space-y-3">
                        @forelse($task->workflowRun->approvalTrails as $trail)
                            <div class="rounded-md border border-(--color-border) p-3 text-sm">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex items-center gap-2">
                                        <span class="badge {{ in_array($trail->decision, [$decisionApproved, $decisionNotRequired], true) ? 'badge-approved' : 'badge-pending' }}">
                                            {{ str($trail->decision)->replace('_', ' ')->title() }}
                                        </span>
                                        <p class="font-semibold text-(--color-text-primary)">{{ $trail->reference_id }}</p>
                                    </div>
                                    <span class="text-xs text-(--color-text-tertiary)">{{ $trail->decided_at?->format('M d, Y g:i A') }}</span>
                                </div>
                                <p class="mt-1 text-xs text-(--color-text-tertiary)">
                                    Decided by {{ data_get($trail->metadata, 'actor_kind') === 'system' ? 'System' : ($trail->actor?->name ?? 'System') }} &bull; Role: {{ str($trail->assigned_role ?: 'Approver')->replace('_', ' ')->title() }}
                                </p>
                                @if($reason = data_get($trail->metadata, 'actor_kind') === 'submission'
                                     ? \App\Models\ProposalProcessStep::PRESIDENT_SUBMISSION_APPROVAL_LABEL
                                     : \App\Models\ProposalProcessStep::notRequiredLabel(data_get($trail->metadata, 'reason')))
                                    <p class="mt-1 text-xs text-(--color-text-secondary)">{{ $reason }}</p>
                                @endif
                                @if(data_get($trail->metadata, 'revision_target.label'))
                                    <p class="mt-2 text-xs font-semibold text-rose-700">
                                        Target for correction: {{ data_get($trail->metadata, 'revision_target.label') }}
                                    </p>
                                @endif
                                <p class="mt-2 text-(--color-text-secondary)">
                                    {{ $trail->remarks ?: 'No remarks provided.' }}
                                </p>
                            </div>
                        @empty
                            <p class="text-sm text-(--color-text-secondary)">No approval trail decisions recorded yet.</p>
                        @endforelse
                    </div>
                </details>

                @if($task->assignmentHistory->isNotEmpty())
                    <details class="card disclosure p-5">
                        <summary><h2>Assignment history</h2><span>({{ $task->assignmentHistory->count() }})</span></summary>
                        <div class="mt-4 space-y-3">
                            @foreach($task->assignmentHistory as $history)
                                <div class="rounded-md border border-(--color-border) p-3 text-sm">
                                    <p class="font-semibold text-(--color-text-primary)">
                                        {{ $history->formerAssignee?->name ?? 'Unassigned' }} {{ $history->newAssignee?->name ?? 'Unknown' }}
                                    </p>
                                    <p class="text-xs text-(--color-text-tertiary)">
                                        Reassigned by {{ $history->actor?->name ?? 'System' }} &bull; {{ $history->reassigned_at?->format('M d, Y g:i A') }}
                                    </p>
                                    <p class="mt-2 text-(--color-text-secondary)">{{ $history->reason }}</p>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>

            <aside class="review-panel">
                <section class="card p-5" aria-labelledby="decision-controls-heading">
                    <h2 id="decision-controls-heading" class="font-semibold text-(--color-text-primary)">Your decision</h2>

                    @if($canDecide)
                        <form method="POST" action="{{ route('dashboard.workflow-tasks.decide', $task) }}" class="decision" x-data="{ outcome: @js(old('decision', '')), targets: @js(old('revision_targets.2.target') ? 3 : (old('revision_targets.1.target') ? 2 : 1)) }">
                            @csrf
                            <div>
                                <fieldset class="choice-list">
                                    <legend class="form-label">Review outcome</legend>
                                    <label><input type="radio" name="decision" value="{{ $decisionApproved }}" x-model="outcome" required><span><strong>Approved</strong><small>The proposal moves to the next step.</small></span></label>
                                    <label><input type="radio" name="decision" value="{{ $decisionRevisionRequested }}" x-model="outcome"><span><strong>Revision requested</strong><small>Returns to the organizer with your corrections.</small></span></label>
                                    <label><input type="radio" name="decision" value="{{ $decisionRejected }}" x-model="outcome"><span><strong>Rejected</strong><small>Stops this proposal. Remarks are required.</small></span></label>
                                    @if($task->assigned_role !== 'venue_custodian' && ! ($task->assigned_role === 'organization_head' && data_get($task->workflowRun->metadata, 'submitter_based_endorsement')) && (! $task->processStep?->is_required || data_get($task->processStep?->condition_config, 'allow_not_required')))
                                        <label><input type="radio" name="decision" value="{{ $decisionNotRequired }}" x-model="outcome"><span><strong>Not required</strong><small>This step does not apply to the proposal.</small></span></label>
                                    @endif
                                </fieldset>
                                @error('decision') <p class="form-error">{{ $message }}</p> @enderror
                            </div>

                            <div x-show="outcome === @js($decisionRevisionRequested)" x-cloak>
                                <label class="form-label">Revision target(s)</label>
                                <div class="space-y-3">
                                    @for($revisionIndex = 0; $revisionIndex < 3; $revisionIndex++)
                                        <div class="revision-target" x-show="targets > {{ $revisionIndex }}">
                                            <select id="revision-target-{{ $revisionIndex }}" name="revision_targets[{{ $revisionIndex }}][target]" class="form-input form-select" aria-label="Correction {{ $revisionIndex + 1 }}" :disabled="outcome !== @js($decisionRevisionRequested)">
                                                <option value="">Select target for revision requests</option>
                                                @foreach($revisionTargetGroups as $groupLabel => $revisionTargets)
                                                    <optgroup label="{{ $groupLabel }}">
                                                        @foreach($revisionTargets as $revisionTarget)
                                                            @php($revisionTargetValue = $revisionTarget['type'].':'.$revisionTarget['key'])
                                                            <option value="{{ $revisionTargetValue }}" @selected(old("revision_targets.{$revisionIndex}.target", $revisionIndex === 0 ? $oldRevisionTarget : '') === $revisionTargetValue)>{{ $revisionTarget['label'] }}</option>
                                                        @endforeach
                                                    </optgroup>
                                                @endforeach
                                            </select>
                                            <label class="mt-2 block text-xs font-semibold text-(--color-text-secondary)" for="revision-note-{{ $revisionIndex }}">Item instruction (optional)</label>
                                            <textarea id="revision-note-{{ $revisionIndex }}" name="revision_targets[{{ $revisionIndex }}][note]" class="form-input mt-1" rows="2" maxlength="2000">{{ old("revision_targets.{$revisionIndex}.note") }}</textarea>
                                        </div>
                                    @endfor
                                </div>
                                <button type="button" class="btn btn-ghost btn-sm" x-show="targets < 3" @click="targets++">Add another correction</button>
                                <p class="mt-1 text-xs text-(--color-text-tertiary)">Select every correction needed and add item-specific instructions. At least one is required for a revision request.</p>
                                @error('revision_target_key') <p class="form-error">{{ $message }}</p> @enderror
                                @error('revision_target') <p class="form-error">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="form-label" for="remarks">Remarks</label>
                                <textarea id="remarks" name="remarks" class="form-input @error('remarks') form-input-error @enderror" rows="4" maxlength="2000" placeholder="Required for reject and revision requests. Provide clear instructions or rationale.">{{ old('remarks') }}</textarea>
                                <p class="mt-1 text-xs text-(--color-text-tertiary)">Remarks are required before rejecting or returning for revision.</p>
                                @error('remarks') <p class="form-error">{{ $message }}</p> @enderror
                            </div>

                            <button type="submit" class="btn btn-primary w-full">Record decision</button>
                        </form>
                    @elseif($task->status === $statusBlocked)
                        <div class="mt-3 rounded-md border border-slate-200 bg-slate-50/80 p-4 text-sm text-slate-700">
                            <div class="flex items-center gap-2 font-semibold text-slate-800">
                                <span class="h-2 w-2 rounded-full bg-slate-400"></span>
                                Decision controls locked
                            </div>
                            <p class="mt-2 text-xs text-slate-600">
                                This step cannot be decided until preceding prerequisite approvals have been completed.
                            </p>
                            @if($task->processStep?->prerequisiteSteps?->isNotEmpty())
                                <div class="mt-3 border-t border-slate-200 pt-3">
                                    <p class="text-xs font-semibold text-slate-500">Prerequisite steps:</p>
                                    <ul class="mt-1 list-disc pl-5 text-xs space-y-1">
                                        @foreach($task->processStep->prerequisiteSteps as $prereq)
                                            <li>{{ $prereq->title }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @elseif($statusCompleted)
                        <div class="mt-3 rounded-md border border-emerald-200 bg-emerald-50/70 p-4 text-sm text-emerald-900">
                            <div class="flex items-center justify-between">
                                <p class="font-semibold">Decision completed</p>
                                <span class="badge {{ $taskStatusClass($task->status) }}">
                                    {{ $task->needsReassignment() ? 'Paused: needs reassignment' : $taskStatusLabel($task->status) }}
                                </span>
                            </div>
                            <dl class="mt-3 space-y-2 text-xs">
                                <div>
                                    <dt class="font-semibold text-emerald-800">Decided by</dt>
                                    <dd>{{ $task->decidedBy?->name ?? $task->assignedUser?->name ?? 'Approver' }}</dd>
                                </div>
                                <div>
                                    <dt class="font-semibold text-emerald-800">Recorded at</dt>
                                    <dd>{{ $task->decided_at?->format('M d, Y g:i A') ?? $task->completed_at?->format('M d, Y g:i A') ?? 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="font-semibold text-emerald-800">Remarks</dt>
                                    <dd class="italic">{{ $task->remarks ?: 'No remarks provided.' }}</dd>
                                </div>
                            </dl>
                            <p class="mt-3 text-xs text-emerald-700">
                                This approval task is complete and recorded in the approval trail.
                            </p>
                        </div>
                    @elseif($isInspecting)
                        <div class="mt-3 rounded-md border border-sky-200 bg-sky-50/70 p-4 text-sm text-sky-900">
                            <p class="font-semibold">Administrative inspection</p>
                            <p class="mt-1 text-xs text-sky-700">
                                You are viewing this task as Super Admin (OSA). Only the assigned approver can record a decision: <strong>{{ $task->assignedUser?->name ?? 'Unassigned' }}</strong>.
                            </p>
                        </div>
                    @else
                        <div class="mt-3 rounded-md border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600">
                            Decision controls are inactive for this task state.
                        </div>
                    @endif
                </section>

                <section aria-labelledby="workflow-process-rail-heading">
                    <h2 id="workflow-process-rail-heading">Approval steps</h2>
                    <ol class="route" role="list">
                        @forelse($task->workflowRun->tasks as $checkTask)
                            <li @class(['is-done' => in_array($checkTask->status, [\App\Models\ProposalWorkflowTask::STATUS_APPROVED, \App\Models\ProposalWorkflowTask::STATUS_NOT_REQUIRED], true), 'is-current' => $checkTask->id === $task->id]) @if($checkTask->id === $task->id) aria-current="step" @endif>
                                @if($canAdministerTasks)
                                    <a class="text-link font-semibold" href="{{ route('dashboard.workflow-tasks.show', $checkTask) }}">{{ $checkTask->title }}</a>
                                @else
                                    <strong>{{ $checkTask->title }}</strong>
                                @endif
                                @if($checkTask->id === $task->id)<span>Current workspace</span>@endif
                                <span>{{ $checkTask->assignedUser?->name ?? 'Unassigned' }} ({{ str($checkTask->assigned_role ?: 'approver')->replace('_', ' ')->title() }})</span>
                                <span class="badge {{ $taskStatusClass($checkTask->status) }}">{{ $checkTask->needsReassignment() ? 'Paused: needs reassignment' : $taskStatusLabel($checkTask->status) }}</span>
                            </li>
                        @empty
                            <li>No approval steps are available to display.</li>
                        @endforelse
                    </ol>
                </section>

                <!-- Assignment Snapshot Card -->
                <section class="card p-5" aria-labelledby="assignment-summary-heading">
                    <h2 id="assignment-summary-heading" class="font-semibold text-(--color-text-primary)">Assignment summary</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="proposal-detail-label">Assigned approver</dt>
                            <dd class="proposal-detail-value">{{ $task->assignedUser?->name ?? 'Unassigned' }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Assigned email</dt>
                            <dd class="proposal-detail-value">{{ $task->assignedUser?->email ?? 'N/A' }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Role</dt>
                            <dd class="proposal-detail-value">{{ str($task->assigned_role ?: 'approver')->replace('_', ' ')->title() }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Governance scope</dt>
                            <dd class="proposal-detail-value">{{ str($task->assigned_scope ?: 'university')->replace('_', ' ')->title() }}</dd>
                        </div>
                        <div>
                            <dt class="proposal-detail-label">Available since</dt>
                            <dd class="proposal-detail-value">{{ $task->available_at?->format('M d, Y g:i A') ?? 'Awaiting prerequisites' }}</dd>
                        </div>
                    </dl>
                </section>

                <!-- OSA Reassignment Controls -->
                @if($canReassign)
                    <section class="card p-5" aria-labelledby="reassign-task-heading">
                        <h2 id="reassign-task-heading" class="font-semibold text-(--color-text-primary)">Reassign</h2>
                        @if($eligibleReplacements->isEmpty())
                            <p class="mt-2 text-sm">No other eligible account. <a class="text-link" href="{{ route('dashboard.admin-access') }}">Appoint one in Access and appointments</a> first.</p>
                        @else
                            <p class="text-xs text-(--color-text-tertiary)">OSA administrative reassignment with mandatory audit trail reason.</p>
                            <form method="POST" action="{{ route('dashboard.workflow-tasks.reassign', $task) }}" class="mt-4 space-y-4">
                                @csrf
                                <div>
                                    <label class="form-label" for="new-assignee">Replacement approver <span class="text-rose-600">*</span></label>
                                    <select id="new-assignee" name="new_assignee_id" class="form-input @error('new_assignee_id') form-input-error @enderror" required>
                                        <option value="">Select replacement</option>
                                        @foreach($eligibleReplacements as $replacement)
                                            <option value="{{ $replacement->id }}" @selected(old('new_assignee_id') === $replacement->id)>
                                                {{ $replacement->name }} ({{ $replacement->email }})
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('new_assignee_id') <p class="form-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="form-label" for="reason">Reason for reassignment <span class="text-rose-600">*</span></label>
                                    <textarea id="reason" name="reason" class="form-input @error('reason') form-input-error @enderror" rows="3" maxlength="1000" placeholder="Provide institutional rationale for reassigning this step." required>{{ old('reason') }}</textarea>
                                    @error('reason') <p class="form-error">{{ $message }}</p> @enderror
                                </div>
                                <button type="submit" class="btn btn-primary w-full">Reassign task</button>
                            </form>
                        @endif
                    </section>
                @endif
            </aside>
        </div>
    </div>
</x-layouts.app>
