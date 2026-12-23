<x-layouts.app :title="($event->title ?: 'Untitled proposal').' — Eventia'">
    @php
        $title = $event->title ?: 'Untitled proposal';
        $packet = $participating ? null : $summary['packet'];
        $hasAttendance = ($actions['canUseAttendanceRules'] ?? false) || ($actions['canUseScanners'] ?? false);
        $hasPermitHistory = $organized && $event->permitVersions->isNotEmpty();
        $showPermit = ! $readOnly && ! $participating && (($packet && $event->workflowRun) || $hasPermitHistory);
        $revisionNote = $actions['revisionNote'] ?? null;
        $participantScope = $actions['participantPpaScope'] ?? null;
        $participantRevisionNote = $participantScope?->ppa_status === 'revision_requested' ? $participantScope->review_remarks : null;
        $returnedTasks = ($nextExpectedAction['kind'] ?? null) === 'organizer_correction' ? $nextExpectedAction['tasks'] : collect();
        $hasRevisionAttention = ($actions['needsRevisionAttention'] ?? false) && ($revisionNote || $returnedTasks->isNotEmpty());
        $facts = $participating ? [] : [
            'Category' => ucfirst($event->proposal_category ?? 'activity'),
            'Parent event' => $event->parentEvent?->title ?? 'None',
            'Start time' => $summary['eventStartTime'],
            'End time' => $summary['eventEndTime'],
            'Event days' => $summary['eventDaysSummary'] ?: 'No event days recorded',
            'Location type' => $summary['locationType'] ? str($summary['locationType'])->replace('-', ' ')->title() : 'N/A',
            'Implementing office' => $packet?->implementing_office ?: ($summary['target']['implementing_office'] ?? 'N/A'),
            'Collaborating office' => $packet?->collaborating_office ?: ($summary['target']['collaborating_office'] ?? 'N/A'),
            'Target participants' => $packet?->beneficiaries ?: ($summary['target']['target_participants'] ?? 'N/A'),
            'Source of funds' => $packet?->source_of_fund ?: ($summary['budget']['source_of_fund'] ?? 'N/A'),
            'Budget' => $summary['budgetCost'],
            'Resolution number' => $event->resolution_number ?: 'N/A',
        ];
        // Event days already carry each day's times; separate start/end rows only help when no days exist.
        if ($facts && filled($summary['eventDaysSummary'])) {
            unset($facts['Start time'], $facts['End time']);
        }
        // Empty answers are listed once instead of filling the grid with "N/A" (brief: summaries lead with what is known).
        $missingFacts = collect($facts)->filter(fn ($value) => in_array(trim((string) $value), ['', 'N/A', 'None', '—'], true))->keys();
        $facts = collect($facts)->except($missingFacts->all())->all();
    @endphp
    <div class="space-y-6">
        <div>
            <x-breadcrumb :items="[
                $organized || $participating
                    ? \App\Support\Navigation\Breadcrumbs::eventsParent(auth()->user(), $readOnly ? ['school_year' => $event->school_year_id] : ($participating ? ['workspace' => 'participating'] : []))
                    : ['label' => 'Approvals', 'url' => \App\Support\Navigation\Breadcrumbs::back('dashboard.workflow-tasks.index')],
                ['label' => $title],
            ]" />
            <x-page-header :title="$title" :description="implode(' · ', [
                $summary['organizerName'] ?: 'No organizer',
                $summary['scheduleSummary'],
                $summary['location'] ?: 'No venue recorded',
            ])">
                <x-slot:actions>
                    @if($readOnly)
                        <span class="badge">{{ $event->schoolYear->label }} · Read-only</span>
                    @endif
                    <span class="badge badge-{{ str_replace('_', '-', $event->status) }}">
                        {{ str($event->status)->replace('_', ' ')->title() }}
                    </span>
                    @if(!$participating && in_array($event->status, ['approved', 'completed'], true))
                        <span class="text-sm text-text-secondary">Phase: {{ \App\Services\EventLifecycleService::phaseLabel($event->lifecycle_phase) }}</span>
                    @endif
                    @if($primaryUrl)
                        <a class="btn btn-primary" data-event-primary-action href="{{ $primaryUrl }}"
                           @if($primaryUrl === '#invitation') x-data="{ acknowledged: false }" x-show="!acknowledged" x-on:event-proposal-workflow-updated.window="acknowledged = true" @endif>{{ $primaryLabel }}</a>
                    @endif
                </x-slot:actions>
            </x-page-header>
        </div>

        @if($event->isCancelled())
            @include('dashboard.events.partials.cancelled-notice')
        @endif

        @if($hasRevisionAttention || $participantRevisionNote || ($actions['needsRulesAttention'] ?? false))
            <aside class="card space-y-2 p-4" aria-label="Needs attention">
                @if($hasRevisionAttention)
                    <p><strong>Revise the proposal</strong></p>
                    @if($revisionNote)<p class="break-words">{{ $revisionNote }}</p>@endif
                    @foreach($returnedTasks as $task)
                        @if($task->remarks && $task->remarks !== $revisionNote)
                            <p class="break-words">{{ $task->title }} · {{ $task->remarks }}</p>
                        @endif
                    @endforeach
                    <a class="text-link" href="{{ $packetEditUrl }}">Open corrections</a>
                @endif
                @if($participantRevisionNote)
                    <div class="rail-remark">
                        <p><strong>Revise the participant PPA</strong></p>
                        <p class="break-words">{{ $participantRevisionNote }}</p>
                        <a class="text-link" href="{{ $participantPpaUrl }}">Open participant PPA</a>
                    </div>
                @endif
                @if($actions['needsRulesAttention'] ?? false)
                    <p class="rail-remark">
                        @if($primaryUrl === '#attendance')
                            Define when arrivals count as late.
                        @else
                            <a class="text-link" href="#attendance">Set up attendance rules</a> to define when arrivals count as late.
                        @endif
                    </p>
                @endif
            </aside>
        @elseif($isOsa && ($actions['attendanceRulesMissing'] ?? false))
            <p class="status-nudge status-nudge--warning">Attendance rules not set by organizer</p>
        @endif

        @unless($participating)
            @unless($readOnly)
                <a class="to-decision" href="#approval-heading">Jump to approval</a>
            @endunless
            <div @class(['review-layout' => !$readOnly])>
                <section aria-labelledby="proposal-heading" class="card min-w-0 space-y-4 p-4 sm:p-5">
                    <div class="section-head">
                        <h2 id="proposal-heading">Proposal</h2>
                    </div>
                    <dl class="grid gap-4 break-words sm:grid-cols-2">
                        @foreach($facts as $label => $value)
                            <div class="min-w-0">
                                <dt class="proposal-detail-label">{{ $label }}</dt>
                                @if($label === 'Event days' && str_contains($value, ' | '))
                                    {{-- One line per day instead of a pipe-separated run (brief: readable schedules). --}}
                                    <dd class="proposal-detail-value">
                                        @foreach(explode(' | ', $value) as $day)
                                            <span class="block">{{ $day }}</span>
                                        @endforeach
                                    </dd>
                                @else
                                    <dd class="proposal-detail-value">{{ $value }}</dd>
                                @endif
                            </div>
                        @endforeach
                    </dl>
                    @if($missingFacts->isNotEmpty())
                        <p class="proposal-missing"><span>Not provided</span> {{ $missingFacts->implode(', ') }}</p>
                    @endif
                    <details class="disclosure">
                        <summary>Evaluation questions ({{ count($summary['evaluationQuestions']) }})</summary>
                        @if($summary['evaluationQuestions'])
                            <ol class="list-decimal space-y-2 pl-6 pt-3">
                                @foreach($summary['evaluationQuestions'] as $question)
                                    <li class="break-words">{{ $question }}</li>
                                @endforeach
                            </ol>
                        @else
                            <p class="pt-3 text-sm text-text-secondary">No evaluation questions recorded</p>
                        @endif
                    </details>
                    @unless($readOnly)
                    <div class="flex flex-wrap gap-2">
                        @if($packet)
                            <a class="btn btn-secondary" href="{{ route('dashboard.events.proposal-preview', $event) }}">Proposal preview</a>
                        @endif
                        @if($event->proposal_document_path)
                            <a class="btn btn-secondary" href="{{ route('dashboard.events.proposal-document', $event) }}">{{ $event->proposal_document_original_name ?: 'Proposal document' }}</a>
                        @endif
                        @if($actions['canEditProposal'] ?? false)
                            <a class="btn btn-secondary" href="{{ $packetEditUrl }}">Edit proposal</a>
                        @endif
                    </div>
                    @endunless
                </section>

                @unless($readOnly)
                <section aria-labelledby="approval-heading" class="card min-w-0 self-start space-y-3 p-4 sm:p-5">
                    <div class="section-head">
                        <h2 id="approval-heading">Approval</h2>
                    </div>
                    <p class="font-semibold">{{ $event->workflowRun ? $nextExpectedAction['heading'] : ($event->status === 'draft' ? 'Awaiting submission' : 'No approval workflow on record') }}</p>
                    @if($event->workflowRun && $nextExpectedAction['tasks']->isNotEmpty())
                        <ul class="list-inside list-disc break-words text-sm text-text-secondary">
                            @foreach($nextExpectedAction['tasks'] as $task)
                                <li>{{ $task->title }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <a class="text-link" href="{{ route('dashboard.events.checklist', $event) }}">Approval record</a>
                    @if($canAmendVenue)
                        <p><a class="text-link" href="{{ route('dashboard.events.checklist', $event) }}#change-approved-venue">Change the approved venue</a></p>
                    @endif
                    @if($canCancel)
                        <p><a class="text-link" href="{{ route('dashboard.events.checklist', $event) }}#cancel-event">Cancel or postpone this event</a></p>
                    @endif
                </section>
                @endunless
            </div>

        @endunless

        @if($participating)
            @if($actions['canAcknowledge'])
                <section id="invitation" aria-labelledby="invitation-heading" class="card min-w-0 space-y-4 p-4 sm:p-5">
                    <div class="section-head">
                        <h2 id="invitation-heading">Invitation</h2>
                    </div>
                    <livewire:dashboard.event-proposal-workflow :event-id="$event->id"
                        :is-participating-workspace="true" :inline-invitation="true" :primary-participant-scope-id="$actions['primaryParticipantScope']->id" />
                </section>
            @endif

            <section aria-labelledby="participation-heading" class="card min-w-0 space-y-4 p-4 sm:p-5">
                <div class="section-head">
                    <h2 id="participation-heading">Your participation</h2>
                </div>
                @if($participantScope)
                    <p class="flex flex-wrap items-center gap-2">
                        <span>Participant PPA</span>
                        <span class="badge badge-{{ str_replace('_', '-', $participantScope->ppa_status) }}">
                            {{ str($participantScope->ppa_status)->replace('_', ' ')->title() }}
                        </span>
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <a class="btn btn-secondary" href="{{ $participantPpaUrl }}">{{ $participantPpaLabel }}</a>
                        @if($participantScope->currentPermitVersion)
                            <a class="btn btn-secondary" href="{{ route('dashboard.participant-scopes.permit-certificate', [$event, $participantScope]) }}">Participant permit certificate</a>
                        @endif
                        @if($hasParticipantPermitHistory)
                            <a class="btn btn-secondary" href="{{ route('dashboard.participant-scopes.permit-history', [$event, $participantScope]) }}">Participant permit history</a>
                        @endif
                    </div>
                @else
                    <p>{{ $actions['primaryParticipantScope']->displayName() }}</p>
                @endif
            </section>
        @elseif($actions['canViewScopeRegister'] ?? false)
            <section id="participants" aria-labelledby="participants-heading" class="card min-w-0 space-y-4 p-4 sm:p-5">
                <div class="section-head">
                    <h2 id="participants-heading">Participants</h2>
                </div>
                <livewire:dashboard.event-participant-scopes :event-id="$event->id" />
            </section>
        @endif

        @if($hasAttendance || $canCorrectAttendance)
            <section id="attendance" aria-labelledby="attendance-heading" class="card min-w-0 space-y-4 p-4 sm:p-5">
                <div class="section-head">
                    <h2 id="attendance-heading">{{ $hasAttendance ? 'Attendance setup' : 'Attendance' }}</h2>
                </div>
                @if($canCorrectAttendance)
                    <div class="flex flex-wrap items-center gap-3">
                        <a class="btn btn-secondary" href="{{ route('dashboard.events.attendance-corrections', $event) }}">Correct attendance</a>
                        <p class="text-sm text-(--color-text-secondary)">Add a Time-In or Time-Out that a scanner missed.</p>
                    </div>
                @endif
                @if($actions['canUseAttendanceRules'] ?? false)
                    <livewire:dashboard.event-attendance-rules :event-id="$event->id" :is-participating-workspace="$participating" />
                @endif
                @if($actions['canUseScanners'] ?? false)
                    <h3 class="font-semibold">Scanner assignments</h3>
                    <livewire:dashboard.event-scanner-access :event-id="$event->id" :is-participating-workspace="$participating" />
                @endif
            </section>
        @endif

        @if($organized)
            <section aria-labelledby="results-heading" class="card min-w-0 space-y-4 p-4 sm:p-5">
                <div class="section-head">
                    <h2 id="results-heading">Results</h2>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if($actions['canViewResults'])
                        <a class="btn btn-secondary" href="{{ route('dashboard.events.analytics', $event) }}">Event analytics</a>
                    @endif
                    @foreach([
                        'attendance.pdf' => 'Attendance PDF',
                        'attendance.excel' => 'Attendance Excel',
                        'evaluations.pdf' => 'Evaluations PDF',
                        'evaluations.excel' => 'Evaluations Excel',
                    ] as $format => $label)
                        <a class="btn btn-secondary" href="{{ route('dashboard.events.exports.'.$format, $event) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        @if($showPermit)
            <section aria-labelledby="permit-heading" class="card min-w-0 space-y-4 p-4 sm:p-5">
                <div class="section-head">
                    <h2 id="permit-heading">Permit</h2>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if($packet && $event->workflowRun)
                        <a class="btn btn-secondary" href="{{ route('dashboard.events.permit-preview', $event) }}">Permit preview</a>
                    @endif
                    @if($hasPermitHistory && $event->currentPermitVersion)
                        <a class="btn btn-secondary" href="{{ route('dashboard.events.permit-certificate', $event) }}">Permit certificate</a>
                    @endif
                    @if($hasPermitHistory)
                        <a class="btn btn-secondary" href="{{ route('dashboard.events.permit-history', $event) }}">Permit history</a>
                    @endif
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
