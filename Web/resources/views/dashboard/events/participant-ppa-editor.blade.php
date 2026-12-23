<x-layouts.app :title="$packet->title . ' · Participant PPA — Eventia'">
    @php
        $routes = [$event, $scope];
        $status = $scope->ppa_required ? $scope->ppa_status : 'not_required';
        $permit = $event->currentPermitVersion;
        $parent = $event->canonicalPpaPacket;
        $venue = $permit?->venue_name_snapshot ?: ($parent?->venue?->label() ?: ($event->venue?->label() ?: $packet->location_details));
        $objectives = is_array($packet->specific_objectives)
            ? implode("\n", $packet->specific_objectives)
            : ($packet->specific_objectives ?? '');
        $budget = old('budget_breakdown', $packet->budget_breakdown ?? []);
        $budget = collect(is_array($budget) ? $budget : [])->filter(fn ($row) => is_array($row))->values()
            ->map(fn ($row) => collect($row)->only(['item', 'amount', 'notes'])->map(fn ($value) => is_scalar($value) ? $value : '')->all())->all();
        $budgetCost = old('budget_cost', $packet->budget_cost);
        $proponentFields = [
            'proponent_name' => ['Name', 'text', 'name'],
            'proponent_position' => ['Position', 'text', 'organization-title'],
            'proponent_email' => ['Email', 'email', 'email'],
            'proponent_contact_number' => ['Contact number (optional)', 'tel', 'tel'],
            'delegate_count' => ['Delegate count', 'number', null],
        ];
    @endphp
    <div class="space-y-6 pb-12" @reveal-field="revealField($event.target)" x-data="ppaPacketWorkspace({
        explicitSave: true,
        initialScore: @js($readiness['score']),
        initialMissingCount: @js($readiness['missing_count']),
        initialIssues: @js($readiness['issues']),
        initialBudgetBreakdown: @js($budget),
        initialBudgetCost: @js(is_scalar($budgetCost) ? $budgetCost : ''),
        budgetErrors: @js($errors->getMessages()),
    })" @pageshow.window="submitting = false">
        <p class="sr-only" role="status" x-text="focusedIssue"></p>
        <div>
        <x-breadcrumb :items="[
            \App\Support\Navigation\Breadcrumbs::eventsParent(auth()->user(), ['workspace' => 'participating']),
            \App\Support\Navigation\Breadcrumbs::event($event, auth()->user()),
            ['label' => 'Participant PPA'],
        ]" />
        <header class="page-header packet-header">
            <div>
                <h1>{{ $packet->title }}</h1>
                <p>Participant PPA for {{ $scope->organization?->name ?: $scope->displayName() }}. {{ $isRevision ? 'Correct the returned items, then resubmit for review.' : 'Fill in your organization\'s part, then submit it for review.' }}</p>
                <span class="badge badge-{{ str_replace('_', '-', $status === 'not_required' ? 'draft' : $status) }} mt-2">{{ ucfirst(str_replace('_', ' ', $status)) }}</span>
            </div>
            <div class="page-header-actions">
                @if($canAcknowledge)
                    <form method="POST" action="{{ route('dashboard.events.participant-scopes.acknowledge', $routes) }}">
                        @csrf
                        <input type="hidden" name="return_to_packet" value="1">
                        <button class="btn btn-secondary">Acknowledge invitation</button>
                    </form>
                @endif
            </div>
        </header>
        </div>

        @if($scope->ppa_status === \App\Models\EventParticipationScope::PPA_APPROVED)
            <div class="flex flex-wrap gap-2">
                @if($scope->currentPermitVersion)
                    <a class="btn btn-secondary" href="{{ route('dashboard.participant-scopes.permit-certificate', [$event, $scope]) }}">Participant permit</a>
                @endif
                <a class="btn btn-secondary" href="{{ route('dashboard.participant-scopes.permit-history', [$event, $scope]) }}">Permit history</a>
            </div>
        @endif

        @if($isRevision)
            <section class="card revision-note p-5 space-y-3" aria-labelledby="participant-review-note">
                <h2 id="participant-review-note" class="font-semibold">Revision requested</h2>
                @php($reviewer = $revisionCycle?->openedByTask?->decidedBy?->name ?? $revisionCycle?->openedByTask?->assignedUser?->name)
                @if($revisionCycle?->openedByTask)
                    <h3 class="font-medium">{{ $revisionCycle->openedByTask->title }}@if($reviewer) · {{ $reviewer }}@endif</h3>
                @endif
                <p class="whitespace-pre-line">{{ $revisionCycle?->overall_remarks ?: ($scope->review_remarks ?: 'Make the requested corrections, then resubmit.') }}</p>
                @if(($revisionCycle?->items ?? collect())->isNotEmpty())
                    <ul class="space-y-1">
                        @foreach($revisionCycle->items as $item)
                            <li>
                                <a class="text-link" href="#participant-submit">{{ $item->target_label }}</a>
                                @if($item->item_note)<span> · {{ $item->item_note }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section class="rounded-lg border border-(--color-border) bg-(--color-surface-raised) p-5 sm:p-6 space-y-4" aria-labelledby="parent-event-heading">
            <h2 id="parent-event-heading" class="text-xl font-bold">From the parent event</h2>
            <dl class="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="font-semibold">Event title</dt>
                    <dd>{{ $packet->title }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">Organizer</dt>
                    <dd>{{ $event->organization_name_snapshot ?: ($event->organization?->name ?: $parent?->proponent_organization) ?: 'Unavailable' }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">Dates</dt>
                    <dd>
                        {{ $packet->start_date?->format('M j, Y') ?? 'Unscheduled' }}
                        @if($packet->end_date && !$packet->end_date->isSameDay($packet->start_date ?? $packet->end_date))
                            to {{ $packet->end_date->format('M j, Y') }}
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold">Venue</dt>
                    <dd>{{ $venue ?: ($packet->location_type === 'online' ? 'Online' : 'Pending confirmation') }}</dd>
                    @if($packet->venue_confirmation_office)
                        <dd>Confirmed by {{ $packet->venue_confirmation_office }}
                            @if($packet->venue_confirmation_reference_number)
                                ({{ $packet->venue_confirmation_reference_number }})
                            @endif
                        </dd>
                    @endif
                </div>
                <div>
                    <dt class="font-semibold">Parent permit</dt>
                    <dd>{{ $permit ? 'Issued · '.$permit->verification_reference : 'No current permit recorded' }}</dd>
                </div>
            </dl>

            <div class="border-t border-(--color-border) pt-4 text-sm">
                <h3 class="font-semibold">Schedule</h3>
                <ul class="mt-2 grid gap-x-8 gap-y-3 sm:grid-cols-2">
                    @forelse($eventDays as $day)
                        <li>
                            <p class="font-medium">{{ data_get($day, 'date') }}
                                @if(data_get($day, 'start_time') && data_get($day, 'end_time'))
                                    · {{ $day['start_time'] }} to {{ $day['end_time'] }}
                                @endif
                            </p>
                            <ul class="space-y-1 text-(--color-text-secondary)">
                                @foreach(data_get($day, 'sessions', []) ?? [] as $session)
                                    <li>
                                        {{ data_get($session, 'name') ?: 'Session '.$loop->iteration }}
                                        @if(data_get($session, 'start_time') && data_get($session, 'end_time'))
                                            · {{ $session['start_time'] }} to {{ $session['end_time'] }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @empty
                        <li>{{ $packet->schedule_summary ?: 'Schedule pending.' }}</li>
                    @endforelse
                </ul>
            </div>
        </section>

        @if($editable)
            <form method="POST" enctype="multipart/form-data" action="{{ route('dashboard.events.participant-scopes.submit', $routes) }}"
                novalidate @submit="submitParticipantForm($event)" class="card p-5 sm:p-6 space-y-8">
                @csrf
                <x-error-summary :fields="['budget_breakdown' => 'participant-budget-breakdown', 'ppa_softcopy' => 'participant-supporting-document']" />
                <section id="participant-participation-scope" tabindex="-1" class="space-y-4" aria-labelledby="participant-details-heading">
                    <h2 id="participant-details-heading" class="text-xl font-bold">Participant details</h2>
                    <p id="participant-proponent-organization" tabindex="-1" class="text-sm">{{ $packet->proponent_organization ?: $scope->displayName() }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach($proponentFields as $field => [$label, $type, $autocomplete])
                            <x-participant-ppa-field :field="$field" :label="$label" :type="$type"
                                :autocomplete="$autocomplete" :value="$packet->{$field}" />
                        @endforeach
                    </div>
                </section>

                <section class="space-y-4 border-t border-(--color-border) pt-6" aria-labelledby="participant-budget-heading">
                    <h2 id="participant-budget-heading" class="text-xl font-bold">Budget</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-participant-ppa-field field="source_of_fund" label="Source of fund" :value="$packet->source_of_fund" />
                        <x-participant-ppa-field field="budget_cost" label="Budget contribution (PHP)" type="number" :value="$packet->budget_cost" x-model="budgetCost">
                            <x-help-tip text="Enter the amount your organization will contribute. Itemize any contribution above ₱0." />
                        </x-participant-ppa-field>
                    </div>
                    <x-ppa-budget-items id="participant-budget-breakdown" total-label="budget contribution"
                        :form-fields="true" :invalid="$errors->first('budget_breakdown')" />
                </section>

                <section class="space-y-4 border-t border-(--color-border) pt-6" aria-labelledby="participant-support-heading">
                    <h2 id="participant-support-heading" class="text-xl font-bold">Additional details</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-participant-ppa-field field="rationale" label="Participation remarks (optional)" type="textarea" :value="$packet->rationale" />
                        <x-participant-ppa-field field="specific_objectives" label="Objectives (optional)" type="textarea" :value="$objectives">
                            <x-help-tip text="Enter one objective per line." />
                        </x-participant-ppa-field>
                    </div>
                    <x-participant-ppa-field field="supporting_document" label="Supporting file (optional)" type="file"
                        accept=".pdf,.doc,.docx" help="PDF, DOC, or DOCX up to 10 MB." />
                    @if($packet->supporting_document_original_name)
                        <p class="text-sm">
                            Attached <a class="text-link" href="{{ route('dashboard.events.participant-scopes.evidence', $routes) }}">{{ $packet->supporting_document_original_name }}</a>
                        </p>
                    @endif
                </section>

                <section id="participant-submit" tabindex="-1" class="space-y-4 border-t border-(--color-border) pt-6" aria-labelledby="participant-submit-heading">
                    <h2 id="participant-submit-heading" class="text-xl font-bold">{{ $isRevision ? 'Review and resubmit' : 'Review and submit' }}</h2>
                    <x-ppa-readiness-panel :readiness="$readiness" :show-attention="true" />
                    @foreach($revisionCycle?->items ?? [] as $item)
                        <x-participant-ppa-field :field="'revision_responses.'.$item->id"
                            :name="'revision_responses['.$item->id.']'" :label="$item->target_label . ' (response optional)'"
                            type="textarea" />
                    @endforeach
                    @if($needsLegacyConfirmation)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="returned_tasks_addressed" value="1" @checked(old('returned_tasks_addressed'))>
                            I addressed the returned tasks and corrected the proposal.
                        </label>
                    @endif
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" formaction="{{ route('dashboard.events.participant-scopes.draft', $routes) }}"
                            :disabled="submitting" class="btn btn-secondary">Save draft</button>
                        <button type="submit" :disabled="submitting" class="btn btn-primary">
                            {{ $isRevision ? ($submitLabel === 'Submit to President' ? 'Resubmit to President' : 'Resubmit for review') : $submitLabel }}
                        </button>
                    </div>
                    <p role="status" x-cloak x-show="submitting" class="text-sm">Sending proposal…</p>
                </section>
            </form>
        @else
            @if($packet->exists)
                <section class="card space-y-4 p-5 sm:p-6" aria-labelledby="participant-packet-heading">
                    <h2 id="participant-packet-heading" class="text-xl font-bold">Participant details</h2>
                    <dl class="grid gap-4 text-sm sm:grid-cols-2">
                        @foreach($proponentFields + ['source_of_fund' => ['Source of fund'], 'budget_cost' => ['Budget contribution (PHP)'], 'rationale' => ['Participation remarks']] as $field => [$label])
                            @if(filled($packet->{$field}))
                                <div><dt class="font-semibold">{{ $label }}</dt><dd>{{ $packet->{$field} }}</dd></div>
                            @endif
                        @endforeach
                        @if(filled($objectives))
                            <div><dt class="font-semibold">Objectives</dt><dd class="whitespace-pre-line">{{ $objectives }}</dd></div>
                        @endif
                    </dl>
                    @if(is_array($packet->budget_breakdown) && $packet->budget_breakdown)
                        <h3 class="font-semibold">Itemized budget breakdown</h3>
                        <ul class="space-y-1 text-sm">
                            @foreach($packet->budget_breakdown as $item)
                                <li>{{ $item['item'] ?? '' }} · ₱{{ number_format((float) ($item['amount'] ?? 0), 2) }}
                                    @if(filled($item['notes'] ?? null))
                                        ({{ $item['notes'] }})
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if($canDownloadEvidence && $packet->supporting_document_original_name)
                        <p class="text-sm"><a class="text-link" href="{{ route('dashboard.events.participant-scopes.evidence', $routes) }}">{{ $packet->supporting_document_original_name }}</a></p>
                    @endif
                </section>
            @endif
            @error('submission')
                <p class="event-workflow-feedback event-workflow-feedback--error" role="alert">{{ $message }}</p>
            @enderror
        @endif
    </div>
</x-layouts.app>
