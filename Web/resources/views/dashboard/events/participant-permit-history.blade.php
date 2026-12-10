<x-layouts.app title="Participant permit history — Eventia">
    <div class="space-y-6">
        <div>
        <x-breadcrumb :items="[
            \App\Support\Navigation\Breadcrumbs::eventsParent(auth()->user(), ['workspace' => 'participating']),
            \App\Support\Navigation\Breadcrumbs::event($event, auth()->user()),
            ['label' => 'Permit history'],
        ]" />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Participant permit history</h1>
                <p class="text-sm text-text-secondary">{{ $scope->displayName() }} · {{ $event->title }}</p>
            </div>
        </div>
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            @forelse($versions as $version)
                <article class="card space-y-3 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <h2 class="text-lg font-semibold">Permit v{{ $version->version_number }}</h2>
                        <span class="badge {{ $version->superseded_at ? 'badge-rejected' : 'badge-approved' }}">{{ $version->superseded_at ? 'Superseded' : 'Current' }}</span>
                    </div>
                    <p class="text-sm">Under permit {{ $version->parentPermitVersion->verification_reference }}</p>
                    <p class="text-sm">{{ $version->parentPermitVersion->venue_name_snapshot }}</p>
                    @if($version->amendment_reason)
                        <p class="text-sm">Amendment reason: {{ $version->amendment_reason }}</p>
                    @endif
                    <a class="btn btn-sm btn-primary" href="{{ route('dashboard.participant-scopes.permit-history.certificate', [$event, $scope, $version]) }}">Permit certificate</a>
                </article>
            @empty
                <p class="card p-5">A participant permit is issued once the parent event has a current permit.</p>
            @endforelse
        </div>
    </div>
</x-layouts.app>
