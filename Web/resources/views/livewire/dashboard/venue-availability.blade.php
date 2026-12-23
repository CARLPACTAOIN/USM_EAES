<div class="space-y-6">
    <x-page-header title="Venue availability" description="Check recorded venue usage in Eventia proposals for the selected date and time.">
        <x-slot:actions><a href="{{ route('dashboard.events') }}" class="btn btn-secondary">Event proposals</a></x-slot:actions>
    </x-page-header>

    <section class="card p-5">
        <p class="mb-4 text-sm text-(--color-text-secondary)">{{ $availability['disclaimer'] }}</p>
        {{-- Phones: date and times first; the other filters fold behind "More filters" so results appear sooner.
             The toggle opens by itself when one of those filters is in use. Desktop shows every field. --}}
        <div class="grid gap-4 sm:grid-cols-2 md:grid-cols-3 availability-filters"
             x-data="{ more: @js($status !== 'all' || $source !== 'all' || filled($search)) }">
            <div class="availability-date">
                <label class="form-label" for="availability-date">Date</label>
                <input id="availability-date" type="date" class="form-input" wire:model.live="date" required>
            </div>
            <div>
                <label class="form-label" for="availability-start">Start time</label>
                <input id="availability-start" type="time" class="form-input" wire:model.live="startTime">
            </div>
            <div>
                <label class="form-label" for="availability-end">End time</label>
                <input id="availability-end" type="time" class="form-input" wire:model.live="endTime">
            </div>
            <button type="button" class="availability-more-toggle text-link" x-on:click="more = !more" :aria-expanded="more.toString()" aria-controls="availability-more-fields">
                <span x-text="more ? 'Fewer filters' : 'More filters'">More filters</span>
                @php($activeMore = ($status !== 'all' ? 1 : 0) + ($source !== 'all' ? 1 : 0) + (filled($search) ? 1 : 0))
                @if($activeMore)<span class="badge badge-neutral">{{ $activeMore }} active</span>@endif
            </button>
            <div id="availability-more-fields" class="availability-more-fields" x-show="more">
            <div>
                <label class="form-label" for="availability-status">Status</label>
                <select id="availability-status" class="form-input form-select" wire:model.live="status">
                    <option value="all">All statuses</option>
                    <option value="used">Used</option>
                    <option value="tentative">Tentative</option>
                    <option value="available">Available</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="availability-source">Venue source</label>
                <select id="availability-source" class="form-input form-select" wire:model.live="source">
                    <option value="all">Catalog and manual</option>
                    <option value="catalog">Catalog only</option>
                    <option value="manual">Manual only</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="availability-search">Search</label>
                <input id="availability-search" type="search" class="form-input" placeholder="Venue or office" wire:model.live.debounce.300ms="search">
            </div>
            </div>
        </div>
        <div class="mt-4 flex justify-end">
            <button type="button" class="btn btn-sm btn-ghost" wire:click="clearFilters">Clear filters</button>
        </div>
    </section>

    <x-ledger :items="[
        ['label' => 'Used, including one-hour buffers', 'value' => $availability['summary']['used']],
        ['label' => 'Tentative, not yet approved', 'value' => $availability['summary']['tentative']],
        ['label' => 'Available in the catalog', 'value' => $availability['summary']['available']],
    ]" />

    <section class="card overflow-hidden">
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Venue</th>
                        <th>Status</th>
                        <th>Recorded usage</th>
                        <th>Managing office</th>
                    </tr>
                </thead>
                <tbody>
                    @php($previousGroup = null)
                    @forelse(collect($availability['venues'])->groupBy(fn ($row) => $row['building_id'] ?? 'manual')->flatten(1) as $venue)
                        @php($group = $venue['building_id'] ?? 'manual')
                        @if($group !== $previousGroup && $venue['display_name'] !== ($venue['building_name'] ?? null))
                            <tr wire:key="availability-group-{{ $group }}" class="table-group-row">
                                <th colspan="4" scope="colgroup">{{ $venue['building_name'] ?? 'Other venue names typed in proposals' }}</th>
                            </tr>
                        @endif
                        @php($previousGroup = $group)
                        <tr wire:key="availability-{{ $venue['venue_id'] ?? md5($venue['normalized_name']) }}">
                            <td>
                                <p class="font-medium text-(--color-text-primary)">{{ $venue['display_name'] }}</p>
                                <p class="text-xs text-(--color-text-tertiary)">
                                    {{ $venue['source'] === 'catalog' ? 'Catalog venue' : 'Manual venue name' }}
                                    @if($venue['campus_location'])
                                        · {{ $venue['campus_location'] }}
                                    @endif
                                    @if($venue['college'])
                                        · {{ $venue['college'] }}
                                    @endif
                                </p>
                            </td>
                            <td>
                                @php($badgeClass = match ($venue['status']) {
                                    'used' => 'badge-approved',
                                    'tentative' => 'badge-pending',
                                    default => 'badge-draft',
                                })
                                <span class="badge {{ $badgeClass }}">{{ Str::headline($venue['status']) }}</span>
                                @if($venue['source'] === 'catalog' && ! $venue['is_active'])
                                    <p class="mt-1 text-xs text-(--color-text-tertiary)">Retired catalog venue</p>
                                @endif
                            </td>
                            <td>
                                @if($venue['events'] === [])
                                    <p class="text-sm text-(--color-text-secondary)">No system-recorded venue usage found for this date/time.</p>
                                @else
                                    <div class="space-y-2">
                                        @foreach($venue['events'] as $event)
                                            <div wire:key="venue-event-{{ $event['id'] ?? $loop->index }}" class="rounded-md border border-(--color-border) bg-(--color-surface-raised) p-3">
                                                <p class="font-medium text-(--color-text-primary)">{{ $event['title'] }}</p>
                                                <p class="text-xs text-(--color-text-secondary)">
                                                    @if($event['id'])
                                                        {{ $event['organization'] ?? 'Organizer unavailable' }} · {{ Str::headline($event['status']) }} ·
                                                    @endif
                                                    {{ $event['date'] }} {{ $event['start_time'] }}-{{ $event['end_time'] }}
                                                </p>
                                                @if($event['usage_status'] === 'used')
                                                    <p class="mt-1 text-xs text-(--color-text-tertiary)">Buffered window: {{ $event['buffer_start_time'] }}-{{ $event['buffer_end_time'] }}</p>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td>
                                <p class="text-sm text-(--color-text-primary)">{{ $venue['managing_office'] ?: 'Not recorded' }}</p>
                                <p class="mt-1 text-xs text-(--color-text-tertiary)">{{ $venue['inquiry_instructions'] ?: $availability['disclaimer'] }}</p>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="empty-state py-8">
                                    <p class="empty-state-title">No venues match this view</p>
                                    <p class="empty-state-description">Catalog venues and venue names recorded in Eventia proposals appear here for the selected date and time.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
