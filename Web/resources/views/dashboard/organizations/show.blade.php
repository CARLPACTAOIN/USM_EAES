<x-layouts.app :title="$organization->name.' — Eventia'">
    @php
        $type = in_array($organization->type, ['usg', 'lsg', 'hr_unit'], true)
            ? str($organization->type)->replace('_', ' ')->upper()
            : str($organization->type)->headline();
        $college = $organization->resolvedCollege()?->name ?? 'University-wide';
        $programs = $organization->programs->sortBy('code');
        $rosterUrl = $schoolYear ? route('dashboard.officer-roster-workspace.show', $organization) : null;
    @endphp

    <div class="admin-access-page">
        <x-breadcrumb :items="[$breadcrumb, ['label' => $organization->name]]" />
        <x-page-header :title="$organization->name" :description="$organization->acronym.' · '.$type.' · '.$college">
            <x-slot:actions>
                <span class="badge {{ $organization->status === 'active' ? 'badge-approved' : 'badge-rejected' }}">{{ ucfirst($organization->status) }}</span>
            </x-slot:actions>
        </x-page-header>

        <section class="card" aria-labelledby="organization-profile">
            <div class="card-header">
                <h2 id="organization-profile" class="font-semibold">Profile</h2>
            </div>
            <div class="card-body space-y-5">
                <div class="flex flex-wrap items-start gap-5">
                    <x-organization-mark :organization="$organization" class="w-20 h-20 rounded-xl text-xl" />
                    <dl class="facts min-w-0 flex-1">
                        <div><dt>Name</dt><dd class="break-words">{{ $organization->name }}</dd></div>
                        <div><dt>Acronym</dt><dd>{{ $organization->acronym }}</dd></div>
                        <div><dt>Type</dt><dd>{{ $type }}</dd></div>
                        <div><dt>College</dt><dd>{{ $college }}</dd></div>
                        @if($organization->department)
                            <div><dt>Department</dt><dd>{{ $organization->department->name }}</dd></div>
                        @endif
                    </dl>
                </div>

                <div class="space-y-2">
                    <h3 class="text-sm font-semibold">Covered programs</h3>
                    @forelse($programs as $program)
                        <span class="badge whitespace-normal">{{ $program->code }} · {{ $program->name }}</span>
                    @empty
                        <p class="admin-access-muted-line">No covered programs.</p>
                    @endforelse
                </div>

                @if($canManageLogo)
                    @include('dashboard.organizations.logo-form')
                @endif
            </div>
        </section>

        <section class="card admin-access-table-card" aria-labelledby="organization-officers">
            <div class="admin-access-section-header flex-wrap gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 id="organization-officers" class="font-semibold">Officers</h2>
                        <span class="admin-access-type-pill">{{ $rosterStatus ? str($rosterStatus)->headline() : 'No roster' }}</span>
                    </div>
                    <p class="admin-access-muted-line">{{ $schoolYear?->label ?? 'No active school year' }}</p>
                </div>
                @if($rosterUrl)
                    <a class="btn btn-secondary btn-sm min-h-11" href="{{ $rosterUrl }}">Manage roster</a>
                @endif
            </div>
            <div class="admin-access-record-list">
                @forelse($officers as $officer)
                    <article class="admin-access-record-row">
                        <div class="admin-access-record-main">
                            <h3 class="font-semibold break-words">{{ $officer->user->name }}</h3>
                            <span class="admin-access-muted-line">{{ $officer->position_title }}</span>
                        </div>
                        <span class="admin-access-type-pill justify-self-start">{{ ucfirst($officer->status) }}</span>
                    </article>
                @empty
                    <p class="p-4">No current officers listed.</p>
                @endforelse
            </div>
            @if($rosterUrl)
                <div class="px-4 pb-4">
                    <a class="text-link inline-flex items-center min-h-11" href="{{ $rosterUrl }}#officer-change-requests">Officer change requests</a>
                </div>
            @endif
        </section>

        @if($isOsa)
            <section class="card admin-access-table-card" aria-labelledby="organization-assignments">
                <div class="admin-access-section-header flex-wrap gap-3">
                    <h2 id="organization-assignments" class="font-semibold">Admins and appointments</h2>
                    <a class="btn btn-secondary btn-sm min-h-11" href="{{ route('dashboard.admin-users', ['tab' => 'organization-admins']) }}">Access and appointments</a>
                </div>
                <div class="admin-access-record-list">
                    @forelse($assignments as $assignment)
                        <article class="admin-access-record-row">
                            <div class="admin-access-record-main">
                                <h3 class="font-semibold break-words">{{ $assignment->user->name }}</h3>
                                <span class="admin-access-muted-line">{{ $assignment->position_title ?? $assignment->role_name }}</span>
                            </div>
                            @if($assignment->position_title)
                                <span class="admin-access-type-pill justify-self-start">{{ $assignment->role_name }}</span>
                            @endif
                        </article>
                    @empty
                        <p class="p-4">No active assignments.</p>
                    @endforelse
                </div>
            </section>
        @endif

        <section class="card admin-access-table-card" aria-labelledby="organization-events">
            <div class="admin-access-section-header">
                <h2 id="organization-events" class="font-semibold">Events</h2>
            </div>
            <div class="admin-access-record-list">
                @if($internalCount !== null)
                    <p class="p-4">Published internal events ({{ $countYear->label }}) <strong>{{ $internalCount }}</strong></p>
                @endif
                @forelse($events as $event)
                    <article class="admin-access-record-row">
                        <h3 class="admin-access-record-main font-semibold break-words">
                            <x-event-workspace-title :event="$event" />
                        </h3>
                        @if($event->start_date)
                            <time class="admin-access-muted-line" datetime="{{ $event->start_date->toDateString() }}">{{ $event->start_date->format('M j, Y') }}</time>
                        @endif
                    </article>
                @empty
                    <p class="p-4">No events for this organization.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.app>
