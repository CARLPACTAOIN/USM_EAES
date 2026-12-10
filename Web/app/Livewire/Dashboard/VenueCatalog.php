<?php

namespace App\Livewire\Dashboard;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Venue;
use App\Services\VenueCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class VenueCatalog extends Component
{
    #[Locked]
    public ?string $venueId = null;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    public string $name = '';

    public string $campusLocation = '';

    public string $collegeId = '';

    public string $managingOffice = '';

    public string $inquiryInstructions = '';

    public array $custodianAssignmentIds = [];

    public ?string $notice = null;

    #[Locked]
    public int $formVersion = 0;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('manage-venues'), 403);
    }

    public function edit(string $venueId): void
    {
        $this->authorizeAction();
        $venue = Venue::findOrFail($venueId);
        $this->venueId = $venue->id;
        $this->name = $venue->name;
        $this->campusLocation = $venue->campus_location;
        $this->collegeId = (string) ($venue->college_id ?? '');
        $this->managingOffice = $venue->managing_office;
        $this->inquiryInstructions = (string) ($venue->inquiry_instructions ?? '');
        $this->custodianAssignmentIds = $venue->custodianAssignments()->currentlyEffective()->where('role_name', 'Venue Custodian')->pluck('admin_assignments.id')->all();
    }

    public function save(VenueCatalogService $catalog): void
    {
        $this->authorizeAction();
        $validated = $this->validate([
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('venues', 'name')->where(fn ($query) => $query->where('campus_location', trim($this->campusLocation)))->ignore($this->venueId),
            ],
            'campusLocation' => ['required', 'string', 'max:255'],
            'collegeId' => ['nullable', 'uuid', 'exists:colleges,id'],
            'managingOffice' => ['required', 'string', 'max:255'],
            'inquiryInstructions' => ['nullable', 'string', 'max:2000'],
            'custodianAssignmentIds' => ['array'],
            'custodianAssignmentIds.*' => ['uuid', Rule::exists('admin_assignments', 'id')->where('role_name', 'Venue Custodian')->where('status', AdminAssignment::STATUS_ACTIVE)],
        ], [], [
            'campusLocation' => 'campus location',
            'collegeId' => 'owning college',
            'managingOffice' => 'managing office',
            'inquiryInstructions' => 'inquiry instructions',
        ]);

        $eligibleCount = AdminAssignment::query()->currentlyEffective()->where('role_name', 'Venue Custodian')
            ->whereIn('id', $validated['custodianAssignmentIds'])->count();
        if ($eligibleCount !== count(array_unique($validated['custodianAssignmentIds']))) {
            throw ValidationException::withMessages(['custodianAssignmentIds' => 'Select currently eligible Venue Custodian assignments.']);
        }

        $data = [
            'name' => trim($validated['name']),
            'campus_location' => trim($validated['campusLocation']),
            'college_id' => filled($validated['collegeId']) ? $validated['collegeId'] : null,
            'managing_office' => trim($validated['managingOffice']),
            'inquiry_instructions' => filled($validated['inquiryInstructions']) ? trim($validated['inquiryInstructions']) : null,
        ];

        if ($this->venueId) {
            $catalog->update(Venue::findOrFail($this->venueId), auth()->user(), $data, $validated['custodianAssignmentIds']);
            $this->notice = 'Venue updated.';
        } else {
            $catalog->create(auth()->user(), $data, $validated['custodianAssignmentIds']);
            $this->notice = 'Venue created.';
        }

        $this->resetForm();
    }

    public function retire(string $venueId, VenueCatalogService $catalog): void
    {
        $this->authorizeAction();
        $catalog->retire(Venue::findOrFail($venueId), auth()->user());
        $this->notice = 'Venue retired. Historical permits remain unchanged.';
    }

    public function reactivate(string $venueId, VenueCatalogService $catalog): void
    {
        $this->authorizeAction();
        $catalog->reactivate(Venue::findOrFail($venueId), auth()->user());
        $this->notice = 'Venue reactivated.';
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function render(): View
    {
        $venues = Venue::query()
            ->with(['college', 'custodianAssignments' => fn ($query) => $query->currentlyEffective()
                ->where('role_name', 'Venue Custodian')->with('user:id,name')])
            ->when($this->status !== 'all', fn ($query) => $query->where('is_active', $this->status === 'active'))
            ->when(trim($this->search) !== '', function ($query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function ($query) use ($term): void {
                    $query->whereLike('name', $term)
                        ->orWhereLike('campus_location', $term)
                        ->orWhereLike('managing_office', $term);
                });
            })
            ->orderBy('name')
            ->get();

        return view('livewire.dashboard.venue-catalog', [
            'venues' => $venues,
            'colleges' => College::orderBy('name')->get(),
            'custodianAssignments' => AdminAssignment::query()->with('user')->currentlyEffective()->where('role_name', 'Venue Custodian')->get(),
        ]);
    }

    private function authorizeAction(): void
    {
        abort_unless(auth()->user()?->can('manage-venues'), 403);
    }

    private function resetForm(): void
    {
        $this->reset(['venueId', 'name', 'campusLocation', 'collegeId', 'managingOffice', 'inquiryInstructions', 'custodianAssignmentIds']);
        $this->resetErrorBag();
        $this->formVersion++;
    }
}
