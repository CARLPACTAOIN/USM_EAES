<div class="space-y-6">
    @if($notice)<div class="toast toast-success" role="status">{{ $notice }}</div>@endif

    @if($openBuilding)
        @php($custodianNames = $openBuilding->custodianAssignments->pluck('user.name')->filter()->unique()->join(', '))
        <div wire:key="building-detail-{{ $openBuilding->id }}" class="space-y-6">
            <button type="button" class="text-link" wire:click="closeBuilding">← All buildings</button>
            <x-page-header :title="$openBuilding->name" :description="$openBuilding->campus_location">
                <x-slot:actions>
                    <button type="button" class="btn btn-secondary" wire:click="editBuilding('{{ $openBuilding->id }}')">Edit building</button>
                    @if($openBuilding->is_active)
                        @php($retireMessage = ($openBuildingEventCount ? $openBuildingEventCount.' upcoming '.Str::plural('event', $openBuildingEventCount).' in this building will not be cancelled. ' : '').'Organizers will no longer be able to choose any of its spaces.')
                        <button type="button" class="btn btn-destructive" x-on:click="eventiaConfirm({ title: 'Retire this building?', message: @js($retireMessage), action: 'Retire building', destructive: true }).then((ok) => ok && $wire.retireBuilding('{{ $openBuilding->id }}'))">Retire</button>
                    @else
                        <button type="button" class="btn btn-primary" wire:click="reactivateBuilding('{{ $openBuilding->id }}')">Reactivate</button>
                    @endif
                </x-slot:actions>
            </x-page-header>

            <section class="card p-5" aria-label="Building details">
                <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><dt class="text-sm text-(--color-text-secondary)">Custodian</dt><dd class="font-medium">@if($custodianNames){{ $custodianNames }}@else<span class="badge badge-pending">No custodian</span>@endif</dd></div>
                    <div><dt class="text-sm text-(--color-text-secondary)">College</dt><dd class="font-medium">{{ $openBuilding->college?->name ?? 'University-wide' }}</dd></div>
                    <div><dt class="text-sm text-(--color-text-secondary)">Managing office</dt><dd class="font-medium">{{ $openBuilding->managing_office }}</dd></div>
                    <div><dt class="text-sm text-(--color-text-secondary)">Status</dt><dd><span class="badge {{ $openBuilding->is_active ? 'badge-approved' : 'badge-rejected' }}">{{ $openBuilding->is_active ? 'Active' : 'Retired' }}</span></dd></div>
                    <div class="sm:col-span-2 lg:col-span-4"><dt class="text-sm text-(--color-text-secondary)">Inquiry instructions</dt><dd>{{ $openBuilding->inquiry_instructions ?: 'None recorded' }}</dd></div>
                </dl>
                @unless($custodianNames)
                    <p class="mt-4 text-sm text-(--color-text-secondary)">Proposals that use this building cannot reach a Custodian until you assign one.</p>
                @endunless
            </section>

            <section class="card overflow-hidden" aria-labelledby="spaces-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <h2 id="spaces-heading" class="text-lg font-semibold">Spaces</h2>
                    <button type="button" class="btn btn-primary" wire:click="addSpace('{{ $openBuilding->id }}')">Add space</button>
                </div>
                @include('livewire.dashboard.partials.venue-spaces-table', ['building' => $openBuilding, 'canMove' => true])
            </section>
        </div>
    @else
        <div wire:key="building-list" class="space-y-6">
            <x-page-header title="Venues" description="Add buildings and assign their Custodians. Custodians keep the list of spaces in each building.">
                <x-slot:actions><button type="button" class="btn btn-primary" wire:click="addBuilding">Add building</button></x-slot:actions>
            </x-page-header>
            <section class="space-y-3">
                <div>
                    <label class="form-label" for="venue-search">Search buildings and spaces</label>
                    <input id="venue-search" class="form-input" type="search" placeholder="Building, space, location, or office" wire:model.live.debounce.300ms="search">
                </div>
                <div class="flex flex-wrap gap-x-4" role="group" aria-label="Status">
                    @foreach(['active' => 'Active', 'retired' => 'Retired', 'all' => 'All'] as $value => $label)
                        <button type="button" @class(['view-tab', 'is-current' => $status === $value])
                                aria-pressed="{{ $status === $value ? 'true' : 'false' }}"
                                wire:click="$set('status', '{{ $value }}')">{{ $label }}</button>
                    @endforeach
                </div>
            </section>
            <section class="card overflow-hidden">
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead><tr><th>Building</th><th>College</th><th>Custodian</th><th>Active spaces</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse($buildings as $building)
                                <tr wire:key="building-{{ $building->id }}">
                                    <td>
                                        <button type="button" class="text-link text-left font-medium" wire:click="openBuilding('{{ $building->id }}')">{{ $building->name }}</button>
                                        <p class="text-xs text-(--color-text-tertiary)">{{ $building->campus_location }}</p>
                                    </td>
                                    <td>{{ $building->college?->code ?? 'University-wide' }}</td>
                                    <td>
                                        @if($names = $building->custodianAssignments->pluck('user.name')->filter()->unique()->join(', '))
                                            {{ $names }}
                                        @else
                                            <span class="badge badge-pending">No custodian</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($building->active_spaces_count)
                                            {{ $building->active_spaces_count }}
                                        @else
                                            <span class="badge badge-pending">No spaces yet</span>
                                        @endif
                                    </td>
                                    <td><span class="badge {{ $building->is_active ? 'badge-approved' : 'badge-rejected' }}">{{ $building->is_active ? 'Active' : 'Retired' }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="empty-state py-8">
                                            @if(trim($search) !== '' || $status !== 'active')
                                                <p class="empty-state-title">No buildings match the current filters</p>
                                                <button type="button" class="btn btn-secondary btn-sm mt-2"
                                                        x-on:click="$wire.$set('search', '', false); $wire.$set('status', 'active')">Clear filters</button>
                                            @else
                                                <p class="empty-state-title">No active buildings</p>
                                                <p class="empty-state-description">Add a building, assign its Custodian, then add the spaces organizers can choose.</p>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @endif

    <x-modal id="building-modal" :title="$editingBuildingId ? 'Edit building' : 'Add building'" size="md" :form="['wire:submit' => 'saveBuilding']">
        <x-error-summary id="building-errors" title="Building was not saved." :when="! $errors->hasAny(['spaceName', 'spaceInstructions', 'targetBuildingId'])" />
        <div>
            <label class="form-label" for="building-name">Building name</label>
            <input id="building-name" class="form-input @error('name') form-input-error @enderror" wire:model="name" maxlength="255" required aria-describedby="building-name-help">
            <p id="building-name-help" class="form-helper">Outdoor areas count too, such as a field or a park.</p>
            @error('name')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label" for="campus-location">Campus location</label>
            <input id="campus-location" class="form-input @error('campusLocation') form-input-error @enderror" wire:model="campusLocation" maxlength="255" required>
            @error('campusLocation')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label" for="owning-college">College</label>
            <select id="owning-college" class="form-input form-select" wire:model="collegeId">
                <option value="">University-wide</option>
                @foreach($colleges as $college)<option value="{{ $college->id }}">{{ $college->code }} — {{ $college->name }}</option>@endforeach
            </select>
            @error('collegeId')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label" for="managing-office">Managing office</label>
            <input id="managing-office" class="form-input @error('managingOffice') form-input-error @enderror" wire:model="managingOffice" maxlength="255" required>
            @error('managingOffice')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <fieldset>
            <legend class="form-label">Custodians</legend>
            <div class="max-h-48 overflow-y-auto">
                @forelse($custodianOptions as $assignment)
                    <label class="flex min-h-11 items-center gap-3" wire:key="custodian-{{ $assignment->id }}">
                        <input type="checkbox" value="{{ $assignment->id }}" wire:model="custodianAssignmentIds">
                        <span>{{ $assignment->user?->name }} <span class="text-sm text-(--color-text-secondary)">{{ $assignment->academic_year }}</span></span>
                    </label>
                @empty
                    <p class="text-sm text-(--color-text-secondary)">No one holds a Venue Custodian role yet. Assign the role in Access and appointments first.</p>
                @endforelse
            </div>
            <p class="form-helper">Custodians review proposals for every space in this building and maintain its list of spaces.@if($editingBuildingId) If you remove someone, their open reviews pause until you reassign them.@endif</p>
            @error('custodianAssignmentIds')<p class="form-error">{{ $message }}</p>@enderror
            @error('custodianAssignmentIds.*')<p class="form-error">{{ $message }}</p>@enderror
        </fieldset>
        <div>
            <label class="form-label" for="inquiry-instructions">Inquiry instructions (optional)</label>
            <textarea id="inquiry-instructions" rows="3" class="form-input @error('inquiryInstructions') form-input-error @enderror" wire:model="inquiryInstructions" maxlength="2000" aria-describedby="inquiry-instructions-help"></textarea>
            <p id="inquiry-instructions-help" class="form-helper">Tell organizers how to book with the office. Eventia does not reserve venues.</p>
            @error('inquiryInstructions')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveBuilding">{{ $editingBuildingId ? 'Save changes' : 'Add building' }}</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="move-space-modal" title="Move to another building" :subtitle="$movingSpace?->label()" size="md" :form="['wire:submit' => 'moveSpace']">
        <x-error-summary id="move-errors" title="Space was not moved." :when="$errors->has('targetBuildingId')" />
        <div>
            <label class="form-label" for="move-target">New building</label>
            <select id="move-target" class="form-input form-select @error('targetBuildingId') form-input-error @enderror" wire:model="targetBuildingId" required>
                <option value="">Select a building</option>
                @foreach($moveTargets as $target)
                    @continue($target->id === $movingSpace?->building_id)
                    <option value="{{ $target->id }}">{{ $target->name }} ({{ $target->campus_location }})</option>
                @endforeach
            </select>
            @error('targetBuildingId')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <p>The new building’s Custodians take over this space. Open reviews held by the former Custodians pause until you reassign them. Issued permits do not change.</p>
        <x-slot:footer>
            <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="moveSpace">Move space</button>
        </x-slot:footer>
    </x-modal>

    @include('livewire.dashboard.partials.venue-space-dialogs')
</div>
