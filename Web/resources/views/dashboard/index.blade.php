@php
    $user = auth()->user();
    $isOsa = $user->hasRole('Super Admin (OSA)');
    $isHr = $user->hasRole('HR Admin');
    $office = $currentAdminScope?->organization?->name;
    $description = match (true) {
        $isOsa => 'Proposals, attendance issues, and access across the university.',
        $isHr => 'Employee events and the attendance recorded for them.',
        default => $office ? "Event work for {$office}." : 'Your organization’s event work.',
    };
    $ledger = [
        ['label' => $isOsa ? 'Awaiting review' : 'In review', 'value' => $stats['pending_proposals'], 'attention' => $isOsa],
        ['label' => 'Approved events', 'value' => $stats['approved_events']],
        ['label' => 'Unlinked scans', 'value' => $stats['pending_qr_links'], 'attention' => true],
        ['label' => 'Total events', 'value' => $stats['total_events']],
    ];
@endphp
<x-layouts.app :title="'Home — Eventia'">
    <x-page-header title="Home" :description="$description">
        <x-slot:actions>
            @if($isOsa)
                <a href="{{ route('dashboard.workflow-tasks.index') }}" class="btn btn-primary">Open approvals</a>
            @elseif($user->can('create-proposals'))
                <form method="POST" action="{{ route('dashboard.proposal-drafts.start') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Start proposal</button>
                </form>
                @if($canCreateInternal)
                    <a class="btn btn-secondary" href="{{ route('dashboard.internal-events.create') }}">Create internal event</a>
                @endif
            @else
                <a href="{{ route('dashboard.events') }}" class="btn btn-primary">Open events</a>
            @endif
            <div class="dashboard-header-actions">
                @livewire('dashboard.notification-bell', ['variant' => 'dashboard'], key('dashboard-notification-bell'))
            </div>
        </x-slot:actions>
    </x-page-header>

    @if($needsSchoolYear)
        <section class="card mb-6 p-5 flex flex-wrap items-center justify-between gap-4" aria-labelledby="school-year-prompt">
            <div>
                <h2 id="school-year-prompt" class="font-semibold">No active school year</h2>
                <p class="text-sm text-(--color-text-secondary)">Create or activate a school year to set the current cycle for Eventia.</p>
            </div>
            <a href="{{ route('dashboard.school-years.workspace.index') }}" class="btn btn-primary">Manage school years</a>
        </section>
    @endif

    <section aria-labelledby="waiting-for-you">
        <div class="section-head">
            <h2 id="waiting-for-you">Waiting for you</h2>
            @if($attentionItems->isNotEmpty())<p>{{ $attentionItems->count() }} {{ Str::plural('item', $attentionItems->count()) }}</p>@endif
        </div>
        {{-- Long lists show the first five; the rest stay one click away (still rendered without JavaScript). --}}
        @php($attentionLimit = 5)
        <ul class="record-list" role="list" x-data="{ all: false }">
            @forelse($attentionItems as $item)
                <li @if($loop->index >= $attentionLimit) x-show="all" @endif><div class="record" data-attention-kind="{{ $item['kind'] }}">
                    <span class="record-main">
                        <span class="record-kind">{{ $item['label'] }}</span>
                        <strong>
                            @if($item['event_url'] ?? null)
                                <a class="text-link" href="{{ $item['event_url'] }}">{{ Str::limit($item['title'] ?: 'Untitled proposal', 80) }}</a>
                            @else
                                {{ Str::limit($item['title'] ?: 'Untitled proposal', 80) }}
                            @endif
                        </strong>
                        @if($item['detail'])<span>{{ Str::limit($item['detail'], 120) }}</span>@endif
                    </span>
                    <a class="record-action text-link" href="{{ $item['url'] }}">{{ $item['action'] }}</a>
                </div>@isset($item['dismiss_url'])<form method="POST" action="{{ $item['dismiss_url'] }}" class="record-dismiss">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm" aria-label="Dismiss alert for {{ $item['title'] ?: 'Untitled proposal' }}" title="Dismiss after the reviewer is appointed">Dismiss</button>
                </form>@endisset</li>
                @if($loop->last && $loop->count > $attentionLimit)
                    <li class="record-more"><button type="button" class="text-link" x-show="!all" x-on:click="all = true">Show {{ $loop->count - $attentionLimit }} more</button></li>
                @endif
            @empty
                <li><div class="record-empty">
                    <strong>Nothing is waiting for you</strong>
                    {{ $isOsa ? 'Approval tasks and assignment problems will appear here.' : 'Approval tasks, returned proposals, attendance setup, and invitations will appear here.' }}
                </div></li>
            @endforelse
        </ul>
    </section>

    <x-ledger :items="$ledger" />

    <div class="workspace">
        <div>
            <section aria-labelledby="recent-events">
                <div class="section-head">
                    <h2 id="recent-events">Recent events</h2>
                    <a href="{{ route('dashboard.events') }}" class="text-link">View all</a>
                </div>
                <ul class="record-list" role="list">
                    @forelse($recentEvents as $event)
                        <li><div class="record">
                            <span class="record-date">@if($event->start_date)<b>{{ $event->start_date->format('j') }}</b>{{ $event->start_date->format('M Y') }}@else No date @endif</span>
                            <span class="record-main">
                                <strong><x-event-workspace-title :event="$event" /></strong>
                                <span>{{ $event->organization?->name ?? $event->organization?->acronym ?? 'No organizer' }}</span>
                            </span>
                            <span class="badge badge-{{ str_replace('_', '-', $event->status) }}">{{ ucwords(str_replace('_', ' ', $event->status)) }}</span>
                        </div></li>
                    @empty
                        <li><div class="record-empty">
                            <strong>No events yet</strong>
                            {{ $isOsa ? 'Submitted proposals will appear here.' : 'Create your first event proposal to get started.' }}
                        </div></li>
                    @endforelse
                </ul>
            </section>
        </div>

        <aside aria-labelledby="quick-actions">
            <div class="section-head"><h2 id="quick-actions">Shortcuts</h2></div>
            <ul class="aside-links" role="list">
                @unless($isOsa)
                    <li><a href="{{ route('dashboard.workflow-tasks.index') }}"><strong>Approvals</strong><span>Approval tasks assigned to you</span></a></li>
                @endunless
                @can('create-proposals')
                    <li><a href="{{ route('dashboard.venue-availability') }}"><strong>Venue availability</strong><span>Recorded use by date and time</span></a></li>
                @endcan
                <li><a href="{{ route('dashboard.pending-links') }}"><strong>Unlinked scans</strong><span>Match unknown scans to students</span></a></li>
                <li><a href="{{ route('dashboard.analytics') }}"><strong>Analytics</strong><span>Attendance and evaluation results</span></a></li>
                @if($isOsa)
                    <li><a href="{{ route('dashboard.admin-users') }}"><strong>Access and appointments</strong><span>Admin assignments, approvers, OSA staff, and overrides</span></a></li>
                @endif
            </ul>
        </aside>
    </div>
</x-layouts.app>
