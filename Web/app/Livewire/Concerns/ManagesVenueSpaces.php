<?php

namespace App\Livewire\Concerns;

use App\Models\Venue;
use App\Models\VenueBuilding;
use App\Services\VenueCatalogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Add, edit, retire, and reactivate spaces. Shared by the OSA Venues page and the Custodian's My spaces page.
 * The host limits which buildings can be reached; VenueCatalogService rechecks permission on every write.
 */
trait ManagesVenueSpaces
{
    #[Locked]
    public ?string $spaceBuildingId = null;

    #[Locked]
    public ?string $spaceId = null;

    #[Locked]
    public ?string $retiringSpaceId = null;

    public string $spaceName = '';

    public string $spaceInstructions = '';

    public ?string $notice = null;

    /** Buildings whose spaces the current user may manage, checked on every request. */
    abstract protected function manageableBuildings(): Builder;

    public function addSpace(string $buildingId): void
    {
        $building = $this->manageableBuildings()->findOrFail($buildingId);
        $this->resetSpaceForm();
        $this->spaceBuildingId = $building->id;
        $this->dispatch('open-modal', id: 'space-modal');
    }

    public function editSpace(string $spaceId): void
    {
        $space = $this->manageableSpace($spaceId);
        $this->resetSpaceForm();
        $this->spaceId = $space->id;
        $this->spaceBuildingId = $space->building_id;
        $this->spaceName = $space->name;
        $this->spaceInstructions = (string) $space->inquiry_instructions;
        $this->dispatch('open-modal', id: 'space-modal');
    }

    public function saveSpace(VenueCatalogService $catalog): void
    {
        $validated = $this->validate([
            'spaceName' => ['required', 'string', 'max:255'],
            'spaceInstructions' => ['nullable', 'string', 'max:2000'],
        ], [], ['spaceName' => 'space name', 'spaceInstructions' => 'inquiry instructions']);

        $data = [
            'name' => trim($validated['spaceName']),
            'inquiry_instructions' => filled($validated['spaceInstructions']) ? trim($validated['spaceInstructions']) : null,
        ];

        $this->withFieldNames(['name' => 'spaceName', 'inquiry_instructions' => 'spaceInstructions'], function () use ($catalog, $data): void {
            if ($this->spaceId) {
                $space = $catalog->updateSpace($this->manageableSpace($this->spaceId), auth()->user(), $data);
                $this->notice = $space->name.' was updated.';
            } else {
                $building = $this->manageableBuildings()->findOrFail($this->spaceBuildingId);
                $space = $catalog->createSpace($building, auth()->user(), $data);
                $this->notice = $building->is_active
                    ? $space->name.' was added. Organizers can choose it now.'
                    : $space->name.' was added. Organizers can choose it once the building is active.';
            }
        });

        $this->dispatch('close-modal', id: 'space-modal');
        $this->resetSpaceForm();
    }

    public function confirmRetireSpace(string $spaceId): void
    {
        $this->retiringSpaceId = $this->manageableSpace($spaceId)->id;
        $this->dispatch('open-modal', id: 'retire-space-modal');
    }

    public function retireSpace(VenueCatalogService $catalog): void
    {
        abort_unless($this->retiringSpaceId, 404);
        $space = $catalog->retireSpace($this->manageableSpace($this->retiringSpaceId), auth()->user());
        $this->notice = $space->name.' was retired. Its scheduled events were not cancelled.';
        $this->retiringSpaceId = null;
        $this->dispatch('close-modal', id: 'retire-space-modal');
    }

    public function reactivateSpace(string $spaceId, VenueCatalogService $catalog): void
    {
        $space = $catalog->reactivateSpace($this->manageableSpace($spaceId), auth()->user());
        $this->notice = $space->name.' was reactivated.';
    }

    protected function manageableSpace(string $spaceId): Venue
    {
        return Venue::query()
            ->whereIn('building_id', $this->manageableBuildings()->select('venue_buildings.id'))
            ->findOrFail($spaceId);
    }

    /** @return array{spaceBuilding: ?VenueBuilding, retiringSpace: ?Venue, retiringSpaceEvents: Collection} */
    protected function spaceDialogData(VenueCatalogService $catalog): array
    {
        $retiringSpace = $this->retiringSpaceId ? $this->manageableSpace($this->retiringSpaceId) : null;

        return [
            'spaceBuilding' => $this->spaceBuildingId ? $this->manageableBuildings()->find($this->spaceBuildingId) : null,
            'retiringSpace' => $retiringSpace,
            'retiringSpaceEvents' => $retiringSpace ? $catalog->upcomingEvents($retiringSpace) : collect(),
        ];
    }

    /** Shows service validation errors beside the matching form field. */
    protected function withFieldNames(array $fields, callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())->mapWithKeys(fn (array $messages, string $key) => [$fields[$key] ?? $key => $messages])->all()
            );
        }
    }

    private function resetSpaceForm(): void
    {
        $this->reset(['spaceId', 'spaceBuildingId', 'spaceName', 'spaceInstructions']);
        $this->resetErrorBag();
    }
}
