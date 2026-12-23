<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Concerns\ManagesVenueSpaces;
use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Venue;
use App\Models\VenueBuilding;
use App\Services\VenueCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class VenueCatalog extends Component
{
    use ManagesVenueSpaces;

    /** The open building, or empty for the buildings list. */
    #[Url(history: true)]
    public string $building = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    #[Locked]
    public ?string $editingBuildingId = null;

    public string $name = '';

    public string $campusLocation = '';

    public string $collegeId = '';

    public string $managingOffice = '';

    public string $inquiryInstructions = '';

    public array $custodianAssignmentIds = [];

    #[Locked]
    public ?string $movingSpaceId = null;

    public string $targetBuildingId = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('manage-venues'), 403);
    }

    protected function manageableBuildings(): Builder
    {
        return VenueBuilding::query();
    }

    public function openBuilding(string $buildingId): void
    {
        $this->building = VenueBuilding::findOrFail($buildingId)->id;
        $this->notice = null;
    }

    public function closeBuilding(): void
    {
        $this->building = '';
        $this->notice = null;
    }

    public function addBuilding(): void
    {
        $this->resetBuildingForm();
        $this->dispatch('open-modal', id: 'building-modal');
    }

    public function editBuilding(string $buildingId): void
    {
        $building = VenueBuilding::findOrFail($buildingId);
        $this->resetBuildingForm();
        $this->editingBuildingId = $building->id;
        $this->name = $building->name;
        $this->campusLocation = $building->campus_location;
        $this->collegeId = (string) $building->college_id;
        $this->managingOffice = $building->managing_office;
        $this->inquiryInstructions = (string) $building->inquiry_instructions;
        $this->custodianAssignmentIds = $building->custodianAssignments()->currentVenueCustodian()
            ->pluck('admin_assignments.id')->all();
        $this->dispatch('open-modal', id: 'building-modal');
    }

    public function saveBuilding(VenueCatalogService $catalog): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'campusLocation' => ['required', 'string', 'max:255'],
            'collegeId' => ['nullable', 'uuid', 'exists:colleges,id'],
            'managingOffice' => ['required', 'string', 'max:255'],
            'inquiryInstructions' => ['nullable', 'string', 'max:2000'],
            'custodianAssignmentIds' => ['array'],
            'custodianAssignmentIds.*' => ['uuid', Rule::exists('admin_assignments', 'id')->where('role_name', 'Venue Custodian')->where('status', AdminAssignment::STATUS_ACTIVE)],
        ], [], [
            'name' => 'building name',
            'campusLocation' => 'campus location',
            'collegeId' => 'college',
            'managingOffice' => 'managing office',
            'inquiryInstructions' => 'inquiry instructions',
        ]);

        $data = [
            'name' => trim($validated['name']),
            'campus_location' => trim($validated['campusLocation']),
            'college_id' => filled($validated['collegeId']) ? $validated['collegeId'] : null,
            'managing_office' => trim($validated['managingOffice']),
            'inquiry_instructions' => filled($validated['inquiryInstructions']) ? trim($validated['inquiryInstructions']) : null,
        ];
        $custodians = array_values(array_unique($validated['custodianAssignmentIds']));

        $this->withFieldNames([
            'campus_location' => 'campusLocation',
            'college_id' => 'collegeId',
            'managing_office' => 'managingOffice',
            'inquiry_instructions' => 'inquiryInstructions',
            'custodian_assignment_ids' => 'custodianAssignmentIds',
        ], function () use ($catalog, $data, $custodians): void {
            if ($this->editingBuildingId) {
                $building = $catalog->updateBuilding(VenueBuilding::findOrFail($this->editingBuildingId), auth()->user(), $data, $custodians);
                $this->notice = $building->name.' was updated.';
            } else {
                $building = $catalog->createBuilding(auth()->user(), $data, $custodians);
                $this->building = $building->id;
                $this->notice = $building->name.' was added. Add its spaces, or leave that to its Custodian.';
            }
        });

        $this->dispatch('close-modal', id: 'building-modal');
        $this->resetBuildingForm();
    }

    public function retireBuilding(string $buildingId, VenueCatalogService $catalog): void
    {
        $building = $catalog->retireBuilding(VenueBuilding::findOrFail($buildingId), auth()->user());
        $this->notice = $building->name.' was retired. Its scheduled events were not cancelled.';
    }

    public function reactivateBuilding(string $buildingId, VenueCatalogService $catalog): void
    {
        $building = $catalog->reactivateBuilding(VenueBuilding::findOrFail($buildingId), auth()->user());
        $this->notice = $building->name.' was reactivated.';
    }

    public function startMove(string $spaceId): void
    {
        $this->resetErrorBag();
        $this->movingSpaceId = Venue::findOrFail($spaceId)->id;
        $this->targetBuildingId = '';
        $this->dispatch('open-modal', id: 'move-space-modal');
    }

    public function moveSpace(VenueCatalogService $catalog): void
    {
        abort_unless($this->movingSpaceId, 404);
        $space = Venue::findOrFail($this->movingSpaceId);
        $this->validate([
            'targetBuildingId' => ['required', 'uuid', Rule::exists('venue_buildings', 'id')->where('is_active', true), Rule::notIn([$space->building_id])],
        ], [], ['targetBuildingId' => 'building']);

        $target = VenueBuilding::findOrFail($this->targetBuildingId);
        $this->withFieldNames(['name' => 'targetBuildingId', 'building_id' => 'targetBuildingId'],
            fn () => $catalog->moveSpace($space, $target, auth()->user()));

        $this->notice = $space->name.' was moved to '.$target->name.'.';
        $this->reset(['movingSpaceId', 'targetBuildingId']);
        $this->dispatch('close-modal', id: 'move-space-modal');
    }

    public function render(VenueCatalogService $catalog): View
    {
        $withCustodians = ['college', 'custodianAssignments' => fn ($query) => $query->currentVenueCustodian()->with('user:id,name')];
        $openBuilding = $this->building !== ''
            ? VenueBuilding::query()->with([...$withCustodians, 'spaces' => fn ($query) => $query->orderByDesc('is_active')->orderBy('name')])->findOrFail($this->building)
            : null;

        return view('livewire.dashboard.venue-catalog', [
            'openBuilding' => $openBuilding,
            'openBuildingEventCount' => $openBuilding?->is_active
                ? $openBuilding->spaces->sum(fn (Venue $space) => $catalog->upcomingEvents($space)->count())
                : 0,
            'buildings' => $openBuilding ? collect() : $this->buildings($withCustodians),
            'colleges' => College::orderBy('name')->get(),
            'custodianOptions' => AdminAssignment::query()->with('user')->currentVenueCustodian()
                ->orderBy('created_at')->orderBy('id')->get()
                ->unique(fn (AdminAssignment $assignment) => $assignment->user_id.':'.$assignment->academic_year)
                ->merge(AdminAssignment::query()->with('user')->whereIn('id', array_filter($this->custodianAssignmentIds, 'is_string'))->currentVenueCustodian()->get())
                ->unique('id')->sortBy('user.name')->values(),
            'movingSpace' => $this->movingSpaceId ? Venue::with('building')->find($this->movingSpaceId) : null,
            'moveTargets' => $this->movingSpaceId ? VenueBuilding::query()->active()->orderBy('name')->orderBy('campus_location')->get() : collect(),
            ...$this->spaceDialogData($catalog),
        ]);
    }

    private function buildings(array $with)
    {
        $term = '%'.trim($this->search).'%';

        return VenueBuilding::query()
            ->with($with)
            ->withCount(['spaces as active_spaces_count' => fn ($query) => $query->where('is_active', true)])
            ->when($this->status !== 'all', fn ($query) => $query->where('is_active', $this->status !== 'retired'))
            ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', $term)
                ->orWhereLike('campus_location', $term)
                ->orWhereLike('managing_office', $term)
                ->orWhereHas('spaces', fn ($spaces) => $spaces->whereLike('name', $term))))
            ->orderBy('name')
            ->get();
    }

    private function resetBuildingForm(): void
    {
        $this->reset(['editingBuildingId', 'name', 'campusLocation', 'collegeId', 'managingOffice', 'inquiryInstructions', 'custodianAssignmentIds']);
        $this->resetErrorBag();
    }
}
