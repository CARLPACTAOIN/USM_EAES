<div class="space-y-6">
    <x-page-header title="Venue schedule" description="See when the venues in your custody are occupied and which events are using them." />

    @if($venues->isEmpty())
        <section class="card">
            <div class="empty-state py-8">
                <p class="empty-state-title">No venues are in your custody</p>
                <p class="empty-state-description">OSA assigns custodians on the Venues page. Your venues and their events appear here once assigned and added on My spaces.</p>
            </div>
        </section>
    @else
        <x-ledger :items="[
            ['label' => Str::plural('Venue', $venues->count()).' in your custody', 'value' => $venues->count()],
            ['label' => 'Occupied today', 'value' => $occupiedToday],
        ]" />

        <section class="space-y-3">
            <div class="max-w-md">
                <label class="form-label" for="schedule-venue">Venue</label>
                <select id="schedule-venue" class="form-input form-select" wire:model.live="venue">
                    <option value="">All venues in your custody</option>
                    @foreach($venues->groupBy('building_id') as $spaces)
                        <optgroup label="{{ $spaces->first()->building->name }} ({{ $spaces->first()->building->campus_location }})">
                            @foreach($spaces as $option)
                                <option value="{{ $option->id }}">{{ $option->label() }}{{ $option->is_active ? '' : ' (retired)' }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-wrap gap-x-4" role="group" aria-label="Dates">
                @foreach(\App\Livewire\Dashboard\CustodianVenueSchedule::RANGES as $value => $label)
                    <button type="button" @class(['view-tab', 'is-current' => $range === $value])
                            aria-pressed="{{ $range === $value ? 'true' : 'false' }}"
                            wire:click="$set('range', '{{ $value }}')">{{ $label }}</button>
                @endforeach
            </div>
        </section>

        <section class="card overflow-hidden">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>Date and time</th><th>Venue</th><th>Event</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($schedule as $entry)
                            <tr wire:key="schedule-{{ $entry['key'] }}">
                                <td>
                                    <p class="font-medium text-(--color-text-primary)">{{ \Carbon\Carbon::parse($entry['date'])->format('D, M j, Y') }}</p>
                                    <p class="text-sm">{{ \Carbon\Carbon::parse($entry['start_time'])->format('g:i A') }} to {{ \Carbon\Carbon::parse($entry['end_time'])->format('g:i A') }}</p>
                                    @if($entry['usage_status'] === 'used')
                                        <p class="text-xs text-(--color-text-tertiary)">With setup and cleanup: {{ \Carbon\Carbon::parse($entry['buffer_start_time'])->format('g:i A') }} to {{ \Carbon\Carbon::parse($entry['buffer_end_time'])->format('g:i A') }}</p>
                                    @endif
                                </td>
                                <td>
                                    <p>{{ $entry['venue_name'] }}</p>
                                    <p class="text-xs text-(--color-text-tertiary)">{{ $entry['campus_location'] }}</p>
                                </td>
                                <td>
                                    @if($entry['id'])
                                        <p>{{ $entry['title'] }}</p>
                                        <p class="text-xs text-(--color-text-secondary)">{{ $entry['organization'] ?? 'Organizer unavailable' }}</p>
                                    @else
                                        <p class="text-(--color-text-secondary)">Event details are private</p>
                                    @endif
                                </td>
                                <td>
                                    @if($entry['usage_status'] === 'used')
                                        <span class="badge badge-approved">Occupied</span>
                                    @else
                                        <span class="badge badge-pending">Tentative</span>
                                        <p class="mt-1 text-xs text-(--color-text-tertiary)">Not yet approved</p>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <div class="empty-state py-8">
                                        <p class="empty-state-title">No events recorded for these dates</p>
                                        <p class="empty-state-description">Submitted and approved events that use your venues appear here.</p>
                                        @if($venue !== '' || $range !== 'month')
                                            <button type="button" class="btn btn-secondary btn-sm mt-2" wire:click="clearFilters">Clear filters</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <p class="text-sm text-(--color-text-secondary)">This list covers events recorded in Eventia only. Bookings made outside Eventia do not appear.</p>
    @endif
</div>
