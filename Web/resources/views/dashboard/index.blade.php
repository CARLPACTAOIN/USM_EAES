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
        ['label' => 'Unresolved QR links', 'value' => $stats['pending_qr_links'], 'attention' => true],
        ['label' => 'Total events', 'value' => $stats['total_events']],
    ];
@endphp
<x-layouts.app :title="'Dashboard | Eventia'">
    <x-page-header title="Dashboard" :description="$description">
        <x-slot:actions>
            <a href="{{ route('dashboard.events') }}" class="btn btn-primary">{{ $isOsa ? 'Review proposals' : ($user->can('create-proposals') ? 'Create event proposal' : 'Open events') }}</a>
            <div class="dashboard-header-actions">
                @livewire('dashboard.notification-bell', ['variant' => 'dashboard'], key('dashboard-notification-bell'))
            </div>
        </x-slot:actions>
    </x-page-header>

    @if($needsSchoolYear)
        <section class="card mb-6 p-5 flex flex-wrap items-center justify-between gap-4" aria-labelledby="school-year-prompt">
            <div>
                <h2 id="school-year-prompt" class="font-semibold">No active School Year</h2>
                <p class="text-sm text-(--color-text-secondary)">Create or activate a School Year to set the current cycle for Eventia.</p>
            </div>
            <a href="{{ route('dashboard.school-years.workspace.index') }}" class="btn btn-primary">Manage School Years</a>
        </section>
    @endif

    <x-ledger :items="$ledger" />

    <div class="workspace">
        <div>
            @if(($needsActionItems ?? collect())->isNotEmpty())
                <section aria-labelledby="needs-action">
                    <div class="section-head"><h2 id="needs-action">Needs Action</h2></div>
                    <ul class="record-list" role="list">
                        @foreach($needsActionItems as $item)
                            <li><a href="{{ $item['url'] }}">
                                <span class="record-main">
                                    <strong>{{ $item['label'] }}</strong>
                                    <span>{{ Str::limit($item['event_title'], 64) }}, {{ $item['participant_name'] }}</span>
                                </span>
                                <span class="badge badge-{{ str_replace('_', '-', $item['status']) }}">{{ ucwords(str_replace('_', ' ', $item['status'])) }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section aria-labelledby="recent-events">
                <div class="section-head">
                    <h2 id="recent-events">Recent Events</h2>
                    <a href="{{ route('dashboard.events') }}" class="text-link">View all</a>
                </div>
                <ul class="record-list" role="list">
                    @forelse($recentEvents as $event)
                        <li><div class="record">
                            <span class="record-date">@if($event->start_date)<b>{{ $event->start_date->format('j') }}</b>{{ $event->start_date->format('M Y') }}@else No date @endif</span>
                            <span class="record-main">
                                <strong>{{ $event->title }}</strong>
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
            <div class="section-head"><h2 id="quick-actions">Quick Actions</h2></div>
            <ul class="aside-links" role="list">
                <li><a href="{{ route('dashboard.workflow-tasks.index') }}"><strong>Workflow tasks</strong><span>Approvals assigned to you</span></a></li>
                @can('create-proposals')
                    <li><a href="{{ route('dashboard.venue-availability') }}"><strong>Check venues</strong><span>Recorded use by date and time</span></a></li>
                @endcan
                <li><a href="{{ route('dashboard.pending-links') }}"><strong>Resolve QR links</strong><span>Match unknown scans to students</span></a></li>
                <li><a href="{{ route('dashboard.analytics') }}"><strong>Analytics</strong><span>Attendance and evaluation results</span></a></li>
                @if($isOsa)
                    <li><a href="{{ route('dashboard.admin-users') }}"><strong>Admin access</strong><span>Organizations, officers, and overrides</span></a></li>
                @endif
            </ul>
        </aside>
    </div>
</x-layouts.app>
