<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\OfficerChangeRequest;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Services\AdminAssignmentService;
use App\Services\OfficerRosters\OfficerRosterAuthorization;
use App\Services\OfficerRosterService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OfficerRosterWorkspaceController extends Controller
{
    public function __construct(
        private readonly OfficerRosterAuthorization $authorization,
        private readonly OfficerRosterService $rosters,
    ) {}

    public function index(Request $request): View
    {
        $schoolYear = $this->requestedSchoolYear($request);
        $yearOptions = $this->yearOptions();
        $isOsa = $request->user()->hasRole(AdminAssignmentService::OSA_ROLE);
        $organizations = $this->authorization->accessibleOrganizations($request->user(), $schoolYear)
            ->orderBy('name')->get();
        abort_unless($isOsa || $organizations->isNotEmpty(), 403);

        $rosters = $schoolYear?->officerRosters()->whereIn('organization_id', $organizations->modelKeys())
            ->get()->keyBy('organization_id') ?? collect();
        $locked = $this->authorization->rosterLocks($schoolYear)->pluck('organization_id')->flip();

        return view('dashboard.officer-rosters.index', compact('schoolYear', 'isOsa', 'organizations', 'rosters', 'locked', 'yearOptions'));
    }

    public function show(Request $request, Organization $organization): View
    {
        $schoolYear = $this->authorizeOrganization($request, $organization);
        $roster = $schoolYear->officerRosters()->where('organization_id', $organization->id)
            ->with(['officers.user', 'changeRequests.oldOfficer.user', 'changeRequests.newUser', 'changeRequests.decidedBy'])
            ->first();
        $actor = $request->user();
        $adviser = $this->authorization->designatedAdviser($organization, $schoolYear);
        $locked = $this->authorization->rosterLocks($schoolYear)->where('organization_id', $organization->id)->exists()
            || $roster?->status === OrganizationOfficerRoster::STATUS_LOCKED;
        $canPrepare = (! $roster || $roster->isEditable()) && $this->authorization->canPrepareRoster($actor, $organization, $schoolYear);
        $canDecide = $roster && $this->authorization->canVerifyRoster($actor, $roster);
        $canRequestChange = $roster?->isVerified() && $this->authorization->canRequestOfficerChange($actor, $organization, $schoolYear);
        $members = ($canPrepare && $adviser) || $canRequestChange ? $this->rosters->eligibleMembers($organization) : collect();
        $history = OrganizationOfficer::query()
            ->whereIn('status', [OrganizationOfficer::STATUS_REPLACED, OrganizationOfficer::STATUS_REVOKED, OrganizationOfficer::STATUS_EXPIRED])
            ->whereHas('roster', fn ($query) => $query->where('organization_id', $organization->id))
            ->with(['user', 'roster.schoolYear', 'replacementOfficer.user'])
            ->orderByDesc('effective_end')->get();

        return view('dashboard.officer-rosters.show', compact(
            'organization', 'schoolYear', 'roster', 'adviser', 'locked', 'canPrepare', 'canDecide', 'canRequestChange', 'members', 'history',
        ) + ['yearOptions' => $this->yearOptions()]);
    }

    public function downloadRosterEvidence(Request $request, Organization $organization): StreamedResponse
    {
        $schoolYear = $this->authorizeOrganization($request, $organization);
        $roster = $schoolYear->officerRosters()->where('organization_id', $organization->id)->firstOrFail();

        return $this->downloadEvidence($roster->evidence_file_path, $roster->evidence_file_name);
    }

    public function downloadChangeEvidence(Request $request, Organization $organization, OfficerChangeRequest $changeRequest): StreamedResponse
    {
        $schoolYear = $this->authorizeOrganization($request, $organization);
        abort_unless($changeRequest->organization_id === $organization->id
            && $changeRequest->roster->organization_id === $organization->id
            && $changeRequest->roster->school_year_id === $schoolYear->id, 404);

        return $this->downloadEvidence($changeRequest->evidence_file_path, $changeRequest->evidence_file_name);
    }

    private function authorizeOrganization(Request $request, Organization $organization): SchoolYear
    {
        $schoolYear = $this->requestedSchoolYear($request);
        abort_unless($schoolYear, 404, 'No active School Year found.');
        abort_unless($this->authorization->accessibleOrganizations($request->user(), $schoolYear)->whereKey($organization->id)->exists(), 403);

        return $schoolYear;
    }

    /**
     * The active School Year, or the incoming one while a transition is open (PRD 1.3, walkthrough F-085).
     */
    private function requestedSchoolYear(Request $request): ?SchoolYear
    {
        $incoming = SchoolYear::incomingDuringTransition();

        return $incoming && $request->query('school_year') === $incoming->id ? $incoming : SchoolYear::active();
    }

    /** @return list<array{year: SchoolYear, label: string}> */
    private function yearOptions(): array
    {
        $incoming = SchoolYear::incomingDuringTransition();
        $active = SchoolYear::active();

        return $incoming && $active
            ? [['year' => $active, 'label' => $active->label.' (current)'], ['year' => $incoming, 'label' => $incoming->label.' (incoming)']]
            : [];
    }

    private function downloadEvidence(?string $path, ?string $name): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->download($path, $name);
    }
}
