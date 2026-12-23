<x-modal id="space-modal" :title="$spaceId ? 'Edit space' : 'Add space'" :subtitle="$spaceBuilding?->name" size="md" :form="['wire:submit' => 'saveSpace']">
    <x-error-summary id="space-errors" title="Space was not saved." :when="$errors->hasAny(['spaceName', 'spaceInstructions'])" />
    <div>
        <label class="form-label" for="space-name">Space name</label>
        <input id="space-name" class="form-input @error('spaceName') form-input-error @enderror" wire:model="spaceName" maxlength="255" required aria-describedby="space-name-help">
        <p id="space-name-help" class="form-helper">The room, hall, or area only, such as Room 204. The building name is added for you.</p>
        @error('spaceName')<p class="form-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="form-label" for="space-instructions">Inquiry instructions (optional)</label>
        <textarea id="space-instructions" rows="3" class="form-input @error('spaceInstructions') form-input-error @enderror" wire:model="spaceInstructions" maxlength="2000" aria-describedby="space-instructions-help"></textarea>
        <p id="space-instructions-help" class="form-helper">Fill this in only if this space differs from the rest of the building.</p>
        @error('spaceInstructions')<p class="form-error">{{ $message }}</p>@enderror
    </div>
    <x-slot:footer>
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveSpace">{{ $spaceId ? 'Save changes' : 'Add space' }}</button>
    </x-slot:footer>
</x-modal>

<x-modal id="retire-space-modal" title="Retire this space?" :subtitle="$retiringSpace?->label()" size="md" :form="['wire:submit' => 'retireSpace']">
    @if($retiringSpaceEvents->isNotEmpty())
        <p>{{ $retiringSpaceEvents->count() }} upcoming {{ Str::plural('event', $retiringSpaceEvents->count()) }} {{ $retiringSpaceEvents->count() === 1 ? 'uses' : 'use' }} this space:</p>
        <ul class="max-h-60 space-y-2 overflow-y-auto">
            @foreach($retiringSpaceEvents as $event)
                <li wire:key="retire-event-{{ $event->id }}" class="border-b border-(--color-border) pb-2">
                    <p class="font-medium text-(--color-text-primary)">{{ $event->title }}</p>
                    <p class="text-sm text-(--color-text-secondary)">{{ $event->start_date?->format('M j, Y') ?? 'Date not set' }} · {{ Str::headline($event->status) }}</p>
                </li>
            @endforeach
        </ul>
        <p>These events are not cancelled. A proposal that is not yet approved must choose another space before it can be submitted again.</p>
    @else
        <p>No upcoming events use this space.</p>
    @endif
    <p>Organizers will no longer be able to choose it. You can reactivate it later.</p>
    <x-slot:footer>
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-destructive" wire:loading.attr="disabled" wire:target="retireSpace">Retire space</button>
    </x-slot:footer>
</x-modal>
