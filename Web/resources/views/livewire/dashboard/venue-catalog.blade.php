<div class="space-y-6">
    @if($notice)<div class="toast toast-success" role="status">{{ $notice }}</div>@endif
    <x-page-header title="Venues" description="Maintain venue details and inquiry guidance." />
    <section class="space-y-3">
        <p class="text-sm text-(--color-text-secondary)">Availability is confirmed outside Eventia.</p>
        <div>
            <label class="form-label" for="venue-search">Search venues</label>
            <input id="venue-search" class="form-input" type="search" placeholder="Name, location, or office"
                   wire:model.live.debounce.300ms="search">
        </div>
        <div class="flex flex-wrap gap-x-4" role="group" aria-label="Status">
            @foreach(['active' => 'Active', 'retired' => 'Retired', 'all' => 'All'] as $value => $label)
                <button type="button" @class(['view-tab', 'is-current' => $status === $value])
                        aria-pressed="{{ $status === $value ? 'true' : 'false' }}"
                        wire:click="$set('status', '{{ $value }}')">{{ $label }}</button>
            @endforeach
        </div>
    </section>
    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="card overflow-hidden">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>Venue</th><th>Managing office</th><th>Ownership</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                    <tbody>
                        @forelse($venues as $venue)
                            <tr wire:key="venue-{{ $venue->id }}">
                                <td>
                                    <button type="button" class="text-link text-left font-medium" wire:click="edit('{{ $venue->id }}')"
                                            aria-label="Edit {{ $venue->name }}">{{ $venue->name }}</button>
                                    <p class="text-xs text-(--color-text-tertiary)">{{ $venue->campus_location }}</p>
                                </td>
                                <td>
                                    <p>{{ $venue->managing_office }}</p>
                                    <p class="text-xs text-(--color-text-secondary)">Custodian: {{ $venue->custodianAssignments->pluck('user.name')->filter()->unique()->join(', ') ?: 'Unassigned' }}</p>
                                    <p class="text-xs text-(--color-text-tertiary)">{{ Str::limit($venue->inquiry_instructions, 70) ?: 'No inquiry instructions' }}</p>
                                </td>
                                <td>{{ $venue->college?->code ?? 'University-wide' }}</td>
                                <td><span class="badge {{ $venue->is_active ? 'badge-approved' : 'badge-rejected' }}">{{ $venue->is_active ? 'Active' : 'Retired' }}</span></td>
                                <td class="text-right">
                                    @if($venue->is_active)
                                        <button type="button" class="btn btn-sm btn-destructive" x-on:click="eventiaConfirm({ title: 'Retire this venue?', message: 'It will remain in permit history.', action: 'Retire venue', destructive: true }).then((ok) => ok && $wire.retire('{{ $venue->id }}'))">Retire</button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-primary" x-on:click="eventiaConfirm({ title: 'Reactivate this venue?', message: 'It becomes available for new proposals.', action: 'Reactivate venue' }).then((ok) => ok && $wire.reactivate('{{ $venue->id }}'))">Reactivate</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="empty-state py-8">
                                        @if(trim($search) !== '' || $status !== 'active')
                                            <p class="empty-state-title">No venues match the current filters</p>
                                            <button type="button" class="btn btn-secondary btn-sm mt-2"
                                                    x-on:click="$wire.$set('search', '', false); $wire.$set('status', 'active')">Clear filters</button>
                                        @else
                                            <p class="empty-state-title">No active venues</p>
                                            <p class="empty-state-description">Active venues appear here when you add or reactivate them.</p>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="card p-5"><h2 class="text-lg font-semibold">{{ $venueId ? 'Edit venue' : 'Add venue' }}</h2><form wire:key="venue-form-{{ $venueId ?? 'new' }}-{{ $formVersion }}" wire:submit="save" class="mt-4 space-y-4">
            <x-error-summary title="Venue was not saved." />
            <div><label class="form-label" for="venue-name">Venue name</label><input id="venue-name" class="form-input @error('name') form-input-error @enderror" wire:model="name" required>@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label" for="campus-location">Campus location</label><input id="campus-location" class="form-input @error('campusLocation') form-input-error @enderror" wire:model="campusLocation" required>@error('campusLocation')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label" for="owning-college">Owning college</label><select id="owning-college" class="form-input form-select" wire:model="collegeId" data-searchable><option value="">University-wide</option>@foreach($colleges as $college)<option value="{{ $college->id }}">{{ $college->code }} — {{ $college->name }}</option>@endforeach</select>@error('collegeId')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label" for="managing-office">Managing / confirming office</label><input id="managing-office" class="form-input @error('managingOffice') form-input-error @enderror" wire:model="managingOffice" required>@error('managingOffice')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label" for="venue-custodians">Eligible venue custodians</label><select id="venue-custodians" class="form-input form-select" wire:model="custodianAssignmentIds" multiple>@foreach($custodianAssignments as $assignment)<option value="{{ $assignment->id }}">{{ $assignment->user?->name }} — {{ $assignment->academic_year }}</option>@endforeach</select><p class="text-xs text-(--color-text-tertiary)">Select the accounts responsible for this venue. Inactive assignments are removed when you save.</p>@error('custodianAssignmentIds')<p class="form-error">{{ $message }}</p>@enderror @error('custodianAssignmentIds.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label" for="inquiry-instructions">External inquiry instructions</label><textarea id="inquiry-instructions" rows="4" class="form-input @error('inquiryInstructions') form-input-error @enderror" wire:model="inquiryInstructions"></textarea>@error('inquiryInstructions')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="flex justify-end gap-2">@if($venueId)<button type="button" class="btn btn-secondary" wire:click="cancelEdit">Cancel</button>@endif<button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ $venueId ? 'Save changes' : 'Create venue' }}</span><span wire:loading wire:target="save">Saving…</span></button></div>
        </form></section>
    </div>
</div>
