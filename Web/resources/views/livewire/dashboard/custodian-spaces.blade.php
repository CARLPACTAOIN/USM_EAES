<div class="space-y-6">
    @if($notice)<div class="toast toast-success" role="status">{{ $notice }}</div>@endif
    <x-page-header title="My spaces" description="Keep the list of rooms, halls, and areas that organizers can choose in your buildings." />

    @forelse($buildings as $building)
        <section class="card overflow-hidden" wire:key="building-{{ $building->id }}" aria-labelledby="building-{{ $building->id }}-name">
            <div class="flex flex-wrap items-start justify-between gap-3 p-5">
                <div class="min-w-0">
                    <h2 id="building-{{ $building->id }}-name" class="text-lg font-semibold">{{ $building->name }}</h2>
                    <p class="text-sm text-(--color-text-secondary)">{{ $building->campus_location }} · {{ $building->college?->name ?? 'University-wide' }} · {{ $building->managing_office }}</p>
                    @unless($building->is_active)
                        <p class="mt-1 text-sm text-(--color-text-secondary)"><span class="badge badge-rejected">Retired</span> Organizers cannot choose spaces here until OSA reactivates the building.</p>
                    @endunless
                </div>
                <button type="button" class="btn btn-primary" wire:click="addSpace('{{ $building->id }}')" aria-label="Add a space to {{ $building->name }}">Add space</button>
            </div>
            @include('livewire.dashboard.partials.venue-spaces-table', ['building' => $building])
        </section>
    @empty
        <section class="card">
            <div class="empty-state py-8">
                <p class="empty-state-title">No buildings are in your custody</p>
                <p class="empty-state-description">OSA assigns Custodians on the Venues page. Your buildings appear here once assigned.</p>
            </div>
        </section>
    @endforelse

    @if($buildings->isNotEmpty())
        <p class="text-sm text-(--color-text-secondary)">To correct a building’s own details, contact OSA.</p>
    @endif

    @include('livewire.dashboard.partials.venue-space-dialogs')
</div>
