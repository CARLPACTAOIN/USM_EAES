<x-layouts.app :title="'Officer rosters — Eventia'">
    @php
        $statusLabels = [
            'all' => 'All statuses',
            'no-roster' => 'No roster',
            'draft' => 'Draft',
            'submitted' => 'Submitted',
            'changes_requested' => 'Changes requested',
            'verified' => 'Verified',
            'locked' => 'Locked',
            'superseded' => 'Superseded',
        ];
        $statusFilter = request()->query('status');
        $statusFilter = is_string($statusFilter) && isset($statusLabels[$statusFilter]) ? $statusFilter : 'all';
        $rosterStatus = fn ($organization) => $locked->has($organization->id)
            ? 'locked'
            : ($rosters->get($organization->id)?->status ?? 'no-roster');
        $visibleOrganizations = $statusFilter === 'all'
            ? $organizations
            : $organizations->filter(fn ($organization) => $rosterStatus($organization) === $statusFilter);

        $ownOrganization = ! $isOsa && $organizations->count() === 1
            && auth()->user()->hasAnyRole(\App\Support\Navigation\SidebarNavigation::ADMIN_ROLES)
            && app(\App\Services\AdminScopeService::class)->forUser(auth()->user())?->organizationId === $organizations->first()->id
                ? $organizations->first()
                : null;
    @endphp

    @if($isOsa || $ownOrganization)
        <x-breadcrumb :items="[
            $isOsa
                ? ['label' => 'Organizations', 'url' => \App\Support\Navigation\Breadcrumbs::back('dashboard.organizations.index')]
                : ['label' => 'Organization', 'url' => route('dashboard.organizations.show', $ownOrganization)],
            ['label' => 'Officer rosters'],
        ]" />
    @endif

    <div class="admin-access-page">
        <x-page-header title="Officer rosters" :description="$schoolYear
            ? 'Check organization officer rosters and their status for '.$schoolYear->label.'.'
            : 'Check organization officer rosters and their status for the active School year.'" />

        @include('dashboard.officer-rosters.partials.year-switch', ['routeName' => 'dashboard.officer-roster-workspace.index', 'routeParams' => []])

        @if($schoolYear)
            <nav class="flex flex-wrap gap-x-4" aria-label="Roster status">
                @foreach($statusLabels as $value => $label)
                    <a href="{{ route('dashboard.officer-roster-workspace.index', array_filter(['status' => $value === 'all' ? null : $value, 'school_year' => request('school_year')])) }}"
                       @class(['view-tab', 'is-current' => $statusFilter === $value])
                       @if($statusFilter === $value) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <section class="card admin-access-table-card" aria-label="Organization rosters">
                <div class="admin-access-record-list">
                    @forelse($visibleOrganizations as $organization)
                        @php($status = $rosterStatus($organization))
                        <article class="admin-access-record-row">
                            <div class="admin-access-record-main">
                                <h2 class="font-semibold"><a class="text-link" href="{{ $schoolYear?->status === \App\Models\SchoolYear::STATUS_ACTIVE ? route('dashboard.organizations.show', $organization) : route('dashboard.officer-roster-workspace.show', [$organization, 'school_year' => $schoolYear->id]) }}">{{ $organization->name }}</a></h2>
                                <span class="admin-access-muted-line">{{ $organization->acronym }}</span>
                            </div>
                            <div><span class="admin-access-type-pill">{{ $status === 'no-roster' ? 'No roster' : str($status)->headline() }}</span></div>
                        </article>
                    @empty
                        <div class="empty-state py-8">
                            @if($statusFilter !== 'all')
                                <p class="empty-state-title">No organizations match this status</p>
                                <a class="text-link mt-2" href="{{ route('dashboard.officer-roster-workspace.index', array_filter(['school_year' => request('school_year')])) }}">Clear filters</a>
                            @else
                                <p class="empty-state-title">No organizations available</p>
                                <p class="empty-state-description">Organizations you can access will appear here with their roster status.</p>
                            @endif
                        </div>
                    @endforelse
                </div>
            </section>
        @else
            <section class="card empty-state py-8">
                <p class="empty-state-title">No active school year</p>
                <p class="empty-state-description">Organization rosters appear here once a school year is active.</p>
                <a class="btn btn-secondary mt-4" href="{{ route('dashboard.school-years.workspace.index') }}">Manage school years</a>
            </section>
        @endif
    </div>
</x-layouts.app>
