@php
    $missing = $submission['readiness']['missing_count'];
    $packet = $event->canonicalPpaPacket;
    $notStarted = $submission['readiness']['total_checks'] > 0 && ! $packet;
    $problems = $submission['routeProblems'];
    $source = $packet ?? $event;
    $start = $source->start_date?->format('M j, Y');
    $end = $source->end_date?->format('M j, Y');
    $budget = $packet?->budget_cost;
@endphp
<div class="submit-layout">
    <section @class(['submit-verdict', 'is-ready' => $submission['canSubmit']]) aria-labelledby="submit-verdict-heading">
        <div>
            <h2 id="submit-verdict-heading">
                @if($notStarted) Fill in the proposal form first
                @elseif($missing) {{ $missing }} {{ Str::plural('item', $missing) }} left before you can submit
                @elseif($problems) Complete, but waiting on OSA
                @elseif(! $submission['isOrganizer']) Ready for the organizer to submit
                @else Ready to submit
                @endif
            </h2>
            <p>
                @if(! $submission['isOrganizer']) Only the organizing group can edit or submit this proposal.
                @elseif($notStarted) Nothing can be checked until the form has been started.
                @elseif($missing) Complete the items marked below. Your draft is saved, so you can finish it any time.
                @elseif($submission['canAlertOsa']) Your form is finished. Submitting sends it if OSA has assigned the missing reviewers, or alerts OSA if not.
                @elseif($problems) Your form is finished. OSA needs to fix the reviewer setup before this can be sent.
                @else Once sent, you can’t edit the proposal unless a reviewer returns it for corrections.
                @endif
            </p>
            @if($packet && $missing)
                <div class="submit-progress">
                    <div class="packet-meter" role="progressbar" aria-label="Requirements complete" aria-valuemin="0" aria-valuemax="{{ $submission['readiness']['total_checks'] }}" aria-valuenow="{{ $submission['readiness']['passed_checks'] }}"><span style="width: {{ $submission['readiness']['score'] }}%"></span></div>
                    <span>{{ $submission['readiness']['passed_checks'] }} of {{ $submission['readiness']['total_checks'] }} complete</span>
                </div>
            @endif
        </div>
        @if($submission['isOrganizer'])
            <div class="submit-actions">
                @if($submission['canSubmit'] || $submission['canAlertOsa'])
                    <a class="btn btn-ghost" href="{{ $submission['editUrl'] }}" wire:loading.class="is-disabled" wire:target="submitProposal">Edit proposal</a>
                    <button type="button" class="btn btn-primary" wire:click="submitProposal" wire:loading.attr="disabled" wire:target="submitProposal">
                        <span wire:loading.remove wire:target="submitProposal">{{ $submission['canSubmit'] ? $submission['submitLabel'] : 'Try to submit' }}</span>
                        <span wire:loading wire:target="submitProposal" role="status">Submitting…</span>
                    </button>
                @elseif($missing)
                    <a class="btn btn-primary" href="{{ $submission['editUrl'] }}">{{ $notStarted ? 'Start the form' : 'Continue editing' }}</a>
                @else
                    <a class="btn btn-ghost" href="{{ $submission['editUrl'] }}">Edit proposal</a>
                    <button type="button" class="btn btn-secondary" wire:click="refreshWorkflow" wire:loading.attr="disabled" wire:target="refreshWorkflow">
                        <span wire:loading.remove wire:target="refreshWorkflow">Check again</span>
                        <span wire:loading wire:target="refreshWorkflow" role="status">Checking…</span>
                    </button>
                @endif
            </div>
        @endif
    </section>

    <div class="submit-main">
        @if($problems && ! $missing)
            @include('livewire.dashboard.proposal-workflow.route-problems')
        @endif

        @if($submission['sections'])
            <section aria-labelledby="requirements-heading">
                <h2 id="requirements-heading">Requirements</h2>
                <ul class="submit-requirements" role="list">
                    @foreach($submission['sections'] as $section)
                        <li @class(['is-complete' => ! $section['issues'] && $section['checked']])>
                            <div class="submit-requirement-head">
                                <div>
                                    <h3>{{ $section['title'] }}</h3>
                                    <p>{{ $section['description'] }}</p>
                                </div>
                                <span class="submit-requirement-state">
                                    @if($section['issues'])
                                        {{ count($section['issues']) }} missing
                                    @elseif($section['checked'])
                                        <svg aria-hidden="true" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg> Complete
                                    @else
                                        Not started
                                    @endif
                                </span>
                            </div>
                            @if($section['issues'])
                                <ul class="submit-issues" role="list">
                                    @foreach($section['issues'] as $issue)
                                        <li>
                                            <span>{{ $issue['message'] }}</span>
                                            @if($issue['url'])<a class="text-link" href="{{ $issue['url'] }}" aria-label="Fix: {{ $issue['message'] }}">Fix</a>@endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($problems && $missing)
            @include('livewire.dashboard.proposal-workflow.route-problems')
        @endif

        <section aria-labelledby="summary-heading">
            <h2 id="summary-heading">What reviewers will see</h2>
            <dl class="facts">
                <div><dt>Organizer</dt><dd>{{ $event->organization?->name ?? 'Not set' }}</dd></div>
                <div><dt>Category</dt><dd>{{ $source->proposal_category ? ucfirst($source->proposal_category) : 'Not set' }}</dd></div>
                <div><dt>Dates</dt><dd>{{ $start ? ($end && $end !== $start ? "$start to $end" : $start) : 'Not set' }}</dd></div>
                <div><dt>Venue</dt><dd>{{ $source->venue?->displayName() ?? ($source->location_details ?: 'Not set') }}</dd></div>
                <div><dt>Budget</dt><dd>{{ $budget === null ? 'Not set' : '₱'.number_format((float) $budget, 2).($packet?->source_of_fund ? ' from '.$packet->source_of_fund : '') }}</dd></div>
            </dl>
            @if($packet)
                <div class="proposal-links">
                    <a class="text-link" href="{{ route('dashboard.events.proposal-preview', $event) }}" target="_blank" rel="noopener">Preview proposal<span class="sr-only"> (opens in a new tab)</span></a>
                    <a class="text-link" href="{{ route('dashboard.events.permit-preview', $event) }}" target="_blank" rel="noopener">Preview permit<span class="sr-only"> (opens in a new tab)</span></a>
                    @if($event->venue_confirmation_document_path)
                        <a class="text-link" href="{{ route('dashboard.events.venue-evidence', $event) }}">Venue confirmation file</a>
                    @endif
                </div>
            @endif
        </section>
    </div>

    <aside class="submit-aside" aria-labelledby="after-heading">
        <h2 id="after-heading">After you submit</h2>
        <p>Reviewers are notified of their step. Each one can approve the proposal, return it for corrections, or reject it.</p>
        @if($submission['route'])
            <x-review-route :steps="$submission['route']" />
            <p>Some steps can run at the same time. When every required step is approved, OSA issues your digital permit.</p>
        @else
            <p>The review steps appear here once the proposal is submitted.</p>
        @endif
    </aside>
</div>
