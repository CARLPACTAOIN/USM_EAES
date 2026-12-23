    @php
        $workspace = $workspace ?? 'organized';
        $isParticipatingWorkspace = $workspace === 'participating';
        $currentStatus = $this->status;
        $isOsaViewer = $user?->hasRole('Super Admin (OSA)') ?? false;
        $showSchoolYearFilter = !$isParticipatingWorkspace && $historicalSchoolYears->isNotEmpty();
        $routeParams = function (array $overrides = []) use ($workspace, $currentStatus, $search, $schoolYearId): array {
            return collect([
                'workspace' => $workspace !== 'organized' ? $workspace : null,
                'status' => $currentStatus !== '' ? $currentStatus : null,
                'q' => $search !== '' ? $search : null,
                'school_year' => $schoolYearId,
            ])->merge($overrides)->filter(fn ($value) => filled($value))->all();
        };
    @endphp

<div class="events-workspace"
     x-data="{
        eventSearch: @js($search),
        normalizedEventSearch() {
            return (this.eventSearch || '').toString().trim().toLowerCase();
        },
        eventRowVisible(searchText) {
            const needle = this.normalizedEventSearch();
            return !needle || (searchText || '').toString().toLowerCase().includes(needle);
        },
        visibleEventRows() {
            return Array.from(this.$root.querySelectorAll('[data-event-search]'))
                .filter((row) => this.eventRowVisible(row.dataset.eventSearch || ''))
                .length;
        }
     }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-display text-(--color-text-primary)">Events</h1>
            <p class="text-sm text-(--color-text-secondary) mt-1">
                @if($schoolYearId)
                    Browse read-only events and reports for the selected School Year
                @elseif($isOsaViewer)
                    {{ $isParticipatingWorkspace ? 'Participant PPAs from organizations invited to join an event' : 'Every submitted event proposal across the university' }}
                @else
                    {{ $isParticipatingWorkspace ? 'Submit invited participant PPAs and manage approved scoped scanners' : 'Manage owned PPA event proposals and participant invitations' }}
                @endif
            </p>
        </div>
        @if($canCreateProposals && !$schoolYearId)
            <div class="flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route('dashboard.proposal-drafts.start') }}">
                @csrf
                <button type="submit" class="btn btn-primary shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Start proposal
                </button>
            </form>
            @if($canCreateInternal)
                <a class="btn btn-secondary" href="{{ route('dashboard.internal-events.create') }}">Create internal event</a>
            @endif
            </div>
        @endif
    </div>

    <div class="events-nav-row mobile-scroll-pills mb-4" role="group" aria-label="Event proposal workspace">
        <a href="{{ route('dashboard.events', $routeParams(['workspace' => null])) }}"
           wire:click.prevent="setWorkspace('organized')"
           aria-pressed="{{ !$isParticipatingWorkspace ? 'true' : 'false' }}"
           class="view-tab {{ !$isParticipatingWorkspace ? 'is-current' : '' }}">
            {{ $isOsaViewer ? 'All events' : 'Organized events' }}
            <span class="ml-1 text-xs opacity-80">{{ $organizedEventsCount ?? 0 }}</span>
        </a>
        <a href="{{ route('dashboard.events', $routeParams(['workspace' => 'participating', 'school_year' => null])) }}"
           wire:click.prevent="setWorkspace('participating')"
           aria-pressed="{{ $isParticipatingWorkspace ? 'true' : 'false' }}"
           class="view-tab {{ $isParticipatingWorkspace ? 'is-current' : '' }}">
            {{ $isOsaViewer ? 'Participant PPAs' : 'Participating events' }}
            <span class="ml-1 text-xs opacity-80">{{ $participatingEventsCount ?? 0 }}</span>
        </a>
        <span wire:loading.flex
              wire:target="setWorkspace,setStatus,applyFilters,clearSearch,search,schoolYear,nextPage,previousPage,gotoPage"
              class="events-inline-loading">
            <svg class="h-3 w-3 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            Updating
        </span>
    </div>

    <div class="events-status-row mobile-scroll-pills mb-4" role="group" aria-label="Proposal status">
        <a href="{{ route('dashboard.events', $routeParams(['status' => null])) }}"
           wire:click.prevent="setStatus"
           aria-pressed="{{ $currentStatus === '' ? 'true' : 'false' }}"
           class="view-tab {{ $currentStatus === '' ? 'is-current' : '' }}">All</a>
        @foreach($statusFilters as $status)
        <a wire:key="status-filter-{{ $status }}"
           href="{{ route('dashboard.events', $routeParams(['status' => $status])) }}"
           wire:click.prevent="setStatus('{{ $status }}')"
           aria-pressed="{{ $currentStatus === $status ? 'true' : 'false' }}"
           class="view-tab {{ $currentStatus === $status ? 'is-current' : '' }}">
            {{ ucwords(str_replace('_', ' ', $status)) }}
        </a>
        @endforeach
    </div>
    {{-- Phones: the status row would scroll sideways and cut a label, so the same filter is a select. --}}
    <div class="events-status-select mb-4">
        <label for="events-status-select">Status</label>
        <select id="events-status-select" class="form-select" x-on:change="$wire.setStatus($event.target.value || null)">
            <option value="" @selected($currentStatus === '')>All statuses</option>
            @foreach($statusFilters as $status)
                <option value="{{ $status }}" @selected($currentStatus === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>
            @endforeach
        </select>
    </div>

    <form method="GET"
          action="{{ route('dashboard.events') }}"
          wire:submit.prevent="applyFilters"
          @class(['mb-4', 'events-search-inline' => !$showSchoolYearFilter, 'flex flex-wrap items-end gap-3' => $showSchoolYearFilter])
          role="search">
        <input type="hidden" name="workspace" value="{{ $workspace }}">
        <input type="hidden" name="status" value="{{ $currentStatus }}">

        @if($showSchoolYearFilter)
            <div class="flex flex-col gap-1">
                <label for="events-school-year" class="text-sm text-(--color-text-secondary)">School Year</label>
                <select id="events-school-year" name="school_year" wire:model.live="schoolYear" class="form-select">
                    <option value="">Active School Year</option>
                    @foreach($historicalSchoolYears as $year)
                        <option value="{{ $year->id }}" @selected($schoolYearId === $year->id)>{{ $year->label }} (read-only)</option>
                    @endforeach
                </select>
            </div>
            <noscript><button type="submit" class="btn btn-secondary">Apply filters</button></noscript>
        @endif

        <label for="events-workspace-search" class="sr-only">Search events</label>
        <div @class(['events-search-compact', 'max-w-64' => $showSchoolYearFilter])>
            <svg class="events-search-compact-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-4.35-4.35m1.1-5.15a6.25 6.25 0 11-12.5 0 6.25 6.25 0 0112.5 0z"/>
            </svg>
            <input id="events-workspace-search"
                   type="search"
                   name="q"
                   x-ref="eventSearchInput"
                   x-model.debounce.150ms="eventSearch"
                   wire:model.live.debounce.650ms="search"
                   autocomplete="off"
                   enterkeyhint="search"
                   placeholder="Search events"
                   class="events-search-compact-input">
            <button type="button"
                    x-show="normalizedEventSearch() !== ''"
                    x-cloak
                    @click="eventSearch = ''; $refs.eventSearchInput?.focus()"
                    wire:click="clearSearch"
                    class="events-search-clear"
                    aria-label="Clear event search">
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
    </form>

    @if($search !== '')
        <p class="events-search-summary" aria-live="polite">
            Showing {{ $events->total() }} matching {{ Str::plural('proposal', $events->total()) }}
        </p>
    @endif

    {{-- Events Table --}}
    <div class="card overflow-hidden events-table-card"
         wire:loading.class="opacity-60"
         wire:target="setWorkspace,setStatus,applyFilters,clearSearch,search,schoolYear,nextPage,previousPage,gotoPage">
        <div class="overflow-x-auto events-table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Organization</th>
                        <th>Dates</th>
                        <th>PPA</th>
                        <th>Status</th>
                        <th>Exports</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($events as $event)
                    @php
                        [
                            'revisionNote' => $revisionNote,
                            'primaryParticipantScope' => $primaryParticipantScope,
                            'approvedScopeCount' => $approvedScopeCount,
                            'participantScopeCount' => $participantScopeCount,
                            'isEventOrganizerAdmin' => $isEventOrganizerAdmin,
                            'canEditProposal' => $canEditProposal,
                            'attendanceRulesMissing' => $attendanceRulesMissing,
                            'needsRulesAttention' => $needsRulesAttention,
                            'canAcknowledge' => $canAcknowledge,
                            'canViewResults' => $canViewResults,
                        ] = $workspaceService->actionsFor($event, $user, $isParticipatingWorkspace);
                        [
                            'organizerName' => $organizerName,
                            'startDate' => $startDate,
                            'endDate' => $endDate,
                            'eventDays' => $eventDays,
                            'eventDaysSummary' => $eventDaysSummary,
                            'eventStartTime' => $eventStartTime,
                            'eventEndTime' => $eventEndTime,
                            'scheduleSummary' => $scheduleSummary,
                        ] = $workspaceService->eventSummary($event);
                        $workspaceUrl = $eventAccess->workspaceUrl($event, $user);
                        $readOnly = $schoolYearId !== null;
                    @endphp
                    <tr wire:key="events-workspace-row-{{ $event->id }}-{{ $workspace }}"
                        data-event-search="{{ Str::lower($event->title . ' ' . ($event->organization?->name ?? '') . ' ' . ($event->organization?->acronym ?? '') . ' ' . ($event->proposal_category ?? '') . ' ' . $event->status . ' ' . $scheduleSummary) }}"
                        x-show="eventRowVisible($el.dataset.eventSearch)">
                        <td data-label="Event">
                            @if($workspaceUrl)
                                <a class="text-link font-medium" href="{{ $workspaceUrl }}">{{ $event->title ?: ($event->isInternal() ? 'Untitled internal event' : 'Untitled proposal') }}</a>
                            @else
                                <p class="font-medium text-(--color-text-primary)">{{ $event->title ?: ($event->isInternal() ? 'Untitled internal event' : 'Untitled proposal') }}</p>
                            @endif
                            <p class="text-xs text-(--color-text-tertiary)">
                                {{ $event->isInternal() ? 'Internal' : ucfirst($event->proposal_category ?? 'activity') }} &middot; {{ $eventDays->count() }} day(s)
                            </p>
                            @if($readOnly)
                                <span class="badge">Read-only</span>
                            @endif
                            @if($event->parentEvent)
                                <p class="text-xs text-(--color-text-tertiary)">Parent: {{ Str::limit($event->parentEvent->title, 32) }}</p>
                            @endif
                            @if($event->status === 'revision_requested' && $revisionNote)
                                <p class="text-xs text-(--color-warning)">OSA note: {{ Str::limit($revisionNote, 80) }}</p>
                            @endif
                        </td>
                        <td data-label="Organization">
                            <span class="text-sm text-(--color-text-secondary)">{{ $event->organization?->acronym ?: ($organizerName ?: 'N/A') }}</span>
                        </td>
                        <td data-label="Dates">
                            <div class="date-cell" title="{{ $eventDaysSummary ?: $scheduleSummary }}">
                                <span class="date-cell-range">
                                    {{ $startDate?->format('M d') }}@if($endDate && $endDate->ne($startDate)) – {{ $endDate->format('M d') }}@endif, {{ $startDate?->format('Y') }}
                                </span>
                                <span class="date-cell-time">
                                    {{ $eventStartTime }} – {{ $eventEndTime }}
                                </span>
                                @if($eventDays->count() > 1)
                                    <span class="date-cell-days">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        {{ $eventDays->count() }} days
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td data-label="PPA" class="events-table-secondary">
                            @if($event->isInternal())
                                Members only
                            @else
                            @include('livewire.dashboard.events-workspace-packet', [
                                'event' => $event,
                                'isParticipatingWorkspace' => $isParticipatingWorkspace,
                                'primaryParticipantScope' => $primaryParticipantScope,
                                'approvedScopeCount' => $approvedScopeCount,
                                'participantScopeCount' => $participantScopeCount,
                            ])
                            @endif
                        </td>
                        <td data-label="Status">
                            @include('livewire.dashboard.events-workspace-status', [
                                'event' => $event,
                                'isParticipatingWorkspace' => $isParticipatingWorkspace,
                                'primaryParticipantScope' => $primaryParticipantScope,
                                'user' => $user,
                                'needsRulesAttention' => $needsRulesAttention,
                                'showRulesPendingNotice' => $isOsaViewer && !$isParticipatingWorkspace && $attendanceRulesMissing,
                                'rulesSetupUrl' => $workspaceUrl ? $workspaceUrl.'#attendance' : null,
                            ])
                        </td>
                        <td data-label="Exports" class="events-table-secondary">
                            @if($event->isInternal())
                                @if($canViewResults)
                                    <a class="text-link" href="{{ $workspaceUrl }}#results">Attendance</a>
                                @endif
                            @elseif(!$isParticipatingWorkspace)
                                <button type="button"
                                        class="btn btn-sm btn-secondary event-export-button"
                                        aria-haspopup="dialog"
                                        aria-controls="export-modal"
                                        title="Open export options"
                                        data-export-trigger
                                        data-export-title="{{ $event->title ?: ($event->isInternal() ? 'Untitled internal event' : 'Untitled proposal') }}"
                                        data-attendance-pdf="{{ route('dashboard.events.exports.attendance.pdf', $event->id) }}"
                                        data-attendance-excel="{{ route('dashboard.events.exports.attendance.excel', $event->id) }}"
                                        data-evaluations-pdf="{{ route('dashboard.events.exports.evaluations.pdf', $event->id) }}"
                                        data-evaluations-excel="{{ route('dashboard.events.exports.evaluations.excel', $event->id) }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0l4-4m-4 4l-4-4M5 21h14"/></svg>
                                    Export
                                </button>
                            @else
                                <span class="text-xs text-(--color-text-tertiary)">Event owner export</span>
                            @endif
                        </td>
                        <td data-label="Actions" class="text-right">
                            <div class="event-actions-cell">
                                <div class="event-primary-cta">
                                    @if($event->isInternal() && $canEditProposal)
                                        <a class="btn btn-sm btn-primary" href="{{ route('dashboard.internal-events.edit', $event) }}">Continue draft</a>
                                    @elseif($canEditProposal)
                                        <a class="btn btn-sm btn-primary" href="{{ route('dashboard.events.checklist', $event) }}">
                                            {{ $event->status === 'draft' ? 'Review' : 'Corrections' }}
                                        </a>
                                    @elseif($user->hasRole('Super Admin (OSA)') && !$isParticipatingWorkspace && in_array($event->status, ['submitted', 'under_review'], true))
                                        <a class="btn btn-sm btn-secondary" href="{{ route('dashboard.events.checklist', $event) }}">Review</a>
                                    @elseif($isEventOrganizerAdmin && in_array($event->status, ['submitted', 'under_review'], true))
                                        <a class="btn btn-sm btn-secondary" href="{{ route('dashboard.events.checklist', $event) }}">Track</a>
                                    @endif

                                    @if($canAcknowledge)
                                        <button type="button"
                                                class="btn btn-sm btn-primary"
                                                title="Acknowledge participant invitation"
                                                wire:click="openModal('workflow', '{{ $event->id }}')">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12.75l2.25 2.25L15.75 9M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            Acknowledge
                                        </button>
                                    @endif

                                    @if($canViewResults || $readOnly)
                                        <a href="{{ route('dashboard.events.analytics', $event) }}"
                                           wire:navigate
                                           class="btn btn-sm btn-secondary"
                                           title="View event analytics"
                                           style="background-color: var(--color-accent-subtle); color: var(--color-accent); border: 1px solid var(--color-accent-light);">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                                            Analytics
                                        </a>
                                    @endif
                                </div>

                                @if($workspaceUrl)
                                    <a class="btn btn-sm btn-secondary" href="{{ $workspaceUrl }}">Open</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state py-8">
                                <svg class="empty-state-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                <p class="empty-state-title">
                                    @if($search !== '')
                                        No matching proposals
                                    @else
                                        {{ $isParticipatingWorkspace ? ($isOsaViewer ? 'No participant PPAs found' : 'No participant invitations found') : 'No events found' }}
                                    @endif
                                </p>
                                <p class="empty-state-description">
                                    @if($search !== '')
                                        Try the event title, organization acronym, or proposal category.
                                    @elseif($schoolYearId)
                                        No events match the selected filters for this School Year.
                                    @elseif($isOsaViewer)
                                        {{ $isParticipatingWorkspace ? 'Participant PPAs appear here once an organization is invited to a submitted proposal.' : 'Proposals appear here once an organization submits one.' }}
                                    @else
                                        @if($isParticipatingWorkspace)
                                            Invited events appear here after the organizer submits the parent proposal.
                                        @elseif($canCreateProposals)
                                            Create your first event proposal to get started.
                                        @else
                                            Events you organize appear here.
                                            @can('access-workflow-tasks') Proposals waiting for your decision are in <a class="text-link" href="{{ route('dashboard.workflow-tasks.index') }}" wire:navigate>Approvals</a>.@endcan
                                        @endif
                                    @endif
                                </p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                    @if($events->count() > 0)
                    <tr x-show="normalizedEventSearch() !== '' && visibleEventRows() === 0" class="events-client-empty-row">
                        <td colspan="7">
                            <div class="empty-state py-8">
                                <svg class="empty-state-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                <p class="empty-state-title">No matching proposals</p>
                                <p class="empty-state-description">Try another title, organization, status, or category.</p>
                            </div>
                        </td>
                    </tr>
                    @endif
                </tbody>
            </table>
        </div>

        @if($events->hasPages())
        <div class="card-footer">
            {{ $events->links() }}
        </div>
        @endif
    </div>

    @if($activeEvent)
        <x-modal :id="'event-workflow-modal-'.$activeEvent->id"
                 title="Event invitation"
                 size="sm"
                 close-label="Close invitation"
                 :subtitle="$activeEvent->title"
                 wire:key="events-workspace-modal-{{ $activeEvent->id }}"
                 x-init="$nextTick(() => $dispatch('open-modal', { id: $el.id }))"
                 x-on:close="$wire.closeModal()">
            @livewire('dashboard.event-proposal-workflow', [
                'eventId' => $activeEvent->id,
                'isParticipatingWorkspace' => true,
                'primaryParticipantScopeId' => $activeEvent->participationScopes->first()?->id,
            ], key('event-proposal-workflow-'.$activeEvent->id))
        </x-modal>
    @endif

</div>
