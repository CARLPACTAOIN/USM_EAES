<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Concerns\ManagesVenueSpaces;
use App\Models\VenueBuilding;
use App\Services\VenueAvailabilityService;
use App\Services\VenueCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class CustodianSpaces extends Component
{
    use ManagesVenueSpaces;

    protected function manageableBuildings(): Builder
    {
        return VenueBuilding::query()->inCustodyOf(auth()->user());
    }

    public function render(VenueAvailabilityService $availability, VenueCatalogService $catalog): View
    {
        // Checked on every Livewire request, so access ends as soon as the assignment does.
        $user = auth()->user();
        abort_unless($user && $availability->canViewCustodianSchedule($user), 403);

        return view('livewire.dashboard.custodian-spaces', [
            'buildings' => $this->manageableBuildings()
                ->with(['college', 'spaces' => fn ($query) => $query->orderByDesc('is_active')->orderBy('name')])
                ->orderByDesc('is_active')->orderBy('name')->get(),
            ...$this->spaceDialogData($catalog),
        ]);
    }
}
