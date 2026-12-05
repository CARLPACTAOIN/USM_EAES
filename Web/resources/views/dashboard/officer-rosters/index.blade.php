<x-layouts.app :title="($isOsa ? 'Officer Rosters' : 'My Organizations').' - Eventia'">
    <div class="admin-access-page">
        <x-page-header :title="$isOsa ? 'Officer Rosters' : 'My Organizations'" :description="$schoolYear?->label ?? 'No active School Year'" />

        @if($schoolYear)
            <section class="card admin-access-table-card" aria-label="Organization rosters">
                <div class="admin-access-record-list">
                    @forelse($organizations as $organization)
                        @php($status = isset($locked[$organization->id]) ? 'locked' : ($rosters->get($organization->id)?->status ?? 'none'))
                        <article class="admin-access-record-row">
                            <div class="admin-access-record-main">
                                <h2 class="font-semibold">{{ $organization->name }}</h2>
                                <span class="admin-access-muted-line">{{ $organization->acronym }}</span>
                            </div>
                            <div><span class="admin-access-type-pill">{{ str($status)->headline() }}</span></div>
                            <div class="admin-access-record-actions">
                                <a class="btn btn-secondary btn-sm" href="{{ route('dashboard.officer-roster-workspace.show', $organization) }}" aria-label="View roster for {{ $organization->name }}">View roster</a>
                            </div>
                        </article>
                    @empty
                        <p class="p-4">No organizations available.</p>
                    @endforelse
                </div>
            </section>
        @else
            <section class="card p-4">
                <a class="btn btn-secondary" href="{{ route('dashboard.school-years.workspace.index') }}">Manage School Years</a>
            </section>
        @endif
    </div>
</x-layouts.app>
