<?php

namespace App\Livewire\Dashboard;

use App\Models\Organization;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Services\AdminAssignmentService;
use App\Services\OfficerRosters\OfficerRosterAuthorization;
use App\Services\OrganizationManagementService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class OrganizationsRegistry extends Component
{
    use WithPagination;

    #[Url(as: 'org_search', except: '')]
    public string $orgSearch = '';

    #[Url(as: 'org_type', except: '')]
    public string $orgType = '';

    #[Url(as: 'org_status', except: '')]
    public string $orgStatus = '';

    #[Locked]
    public array $collegePrograms = [];

    #[Locked]
    public ?string $editingOrganizationId = null;

    public function mount(array $collegePrograms = []): void
    {
        $this->authorizeOsa();

        $this->collegePrograms = $collegePrograms;
        // A failed organization update redirects back here: re-open its edit dialog.
        $failedEdit = session('org_edit_error_id');
        $this->editingOrganizationId = is_string($failedEdit) && Organization::whereKey($failedEdit)->exists() ? $failedEdit : null;
        $this->orgSearch = trim((string) request('org_search', $this->orgSearch));
        $this->orgType = (string) request('org_type', $this->orgType);
        $this->orgStatus = (string) request('org_status', $this->orgStatus);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['orgSearch', 'orgType', 'orgStatus'], true)) {
            $this->resetPage('orgsPage');
        }
    }

    public function clearOrgFilters(): void
    {
        $this->orgSearch = '';
        $this->orgType = '';
        $this->orgStatus = '';
        $this->resetPage('orgsPage');
    }

    public function editOrganization(string $organizationId): void
    {
        $this->authorizeOsa();
        $this->editingOrganizationId = Organization::findOrFail($organizationId)->id;
        $this->dispatch('open-modal', id: 'edit-org-modal');
    }

    public function render()
    {
        $this->authorizeOsa();

        $schoolYear = SchoolYear::active();
        $organizations = $this->organizationQuery($schoolYear)->paginate(8, pageName: 'orgsPage');
        $lockedRosters = $schoolYear
            ? app(OfficerRosterAuthorization::class)->rosterLocks($schoolYear)
                ->whereIn('organization_id', $organizations->getCollection()->modelKeys())
                ->pluck('organization_id')->flip()
            : collect();

        return view('livewire.dashboard.organizations-registry', [
            'organizations' => $organizations,
            'rosterStatuses' => $organizations->getCollection()->mapWithKeys(fn (Organization $organization) => [
                $organization->id => isset($lockedRosters[$organization->id])
                    ? OrganizationOfficerRoster::STATUS_LOCKED
                    : $organization->officerRosters->first()?->status,
            ]),
            'editingOrganization' => $this->editingOrganizationId
                ? Organization::with('programs')->find($this->editingOrganizationId)
                : null,
        ]);
    }

    private function organizationQuery(?SchoolYear $schoolYear): Builder
    {
        $orgSearch = trim($this->orgSearch);

        return Organization::with([
            'college',
            'programs',
            'officerRosters' => fn ($rosters) => $rosters->where('school_year_id', $schoolYear?->id),
        ])
            ->whereIn('type', OrganizationManagementService::ORGANIZATION_TYPES)
            ->when(in_array($this->orgType, OrganizationManagementService::ORGANIZATION_TYPES, true), function ($query) {
                $query->where('type', $this->orgType);
            })
            ->when(in_array($this->orgStatus, ['active', 'inactive'], true), function ($query) {
                $query->where('status', $this->orgStatus);
            })
            ->when($orgSearch !== '', function ($query) use ($orgSearch) {
                $needle = '%'.mb_strtolower($orgSearch).'%';
                $query->where(function ($inner) use ($needle) {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(acronym) LIKE ?', [$needle]);
                });
            })
            ->orderBy('name');
    }

    private function authorizeOsa(): void
    {
        abort_unless(auth()->user()?->hasRole(AdminAssignmentService::OSA_ROLE), 403);
    }
}
