<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AdminAssignment;
use App\Models\EmployeeRosterEntry;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\AdminScopeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Read-only account page. Employee records are the source for staff details, so nothing is edited here (PRD Onboarding Separation).
 */
class AccountController extends Controller
{
    public function __construct(private readonly AdminScopeService $adminScopes) {}

    public function show(Request $request): View
    {
        $user = $request->user()->loadMissing(['employeeRosterEntry.college', 'employeeProfile.college']);
        $rosterEntry = $user->employeeRosterEntry;
        $profile = $user->employeeProfile;
        $rosterVerified = $rosterEntry?->status === EmployeeRosterEntry::STATUS_ACTIVE && $rosterEntry->verified_at !== null;

        return view('account.show', [
            'user' => $user,
            'accountType' => match ($user->user_type) {
                'student' => 'Student',
                'faculty' => 'Faculty',
                'staff' => 'Staff',
                default => 'Faculty or staff',
            },
            'employeeRecord' => $rosterEntry ?? $profile,
            'isVerified' => $rosterEntry ? $rosterVerified : $profile?->verification_status === 'verified',
            'responsibilities' => $this->responsibilitiesFor($user),
        ]);
    }

    /**
     * @return Collection<int, array{title: string, scope: string, year: ?string}>
     */
    private function responsibilitiesFor(User $user): Collection
    {
        $appointments = $user->adminAssignments()
            ->with(['organization', 'college', 'department', 'schoolYear'])
            ->currentlyEffective()
            ->where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)
            ->whereIn('role_name', array_keys(AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS))
            ->whereHas('schoolYear', fn ($year) => $year->where('status', '!=', SchoolYear::STATUS_CLOSED))
            ->get();

        // A verified roster can name an adviser who has no separate appointment.
        $adviserPositions = $user->organizationOfficers()
            ->with(['roster.organization', 'roster.schoolYear'])
            ->where('position_key', OrganizationOfficer::POSITION_ADVISER)
            ->where('status', OrganizationOfficer::STATUS_ACTIVE)
            ->where(fn ($term) => $term->whereNull('effective_start')->orWhereDate('effective_start', '<=', today()))
            ->where(fn ($term) => $term->whereNull('effective_end')->orWhereDate('effective_end', '>=', today()))
            ->whereHas('roster', fn ($roster) => $roster
                ->where('status', OrganizationOfficerRoster::STATUS_VERIFIED)
                ->whereHas('schoolYear', fn ($year) => $year->where('status', SchoolYear::STATUS_ACTIVE)))
            ->get()
            ->reject(fn (OrganizationOfficer $officer): bool => $appointments->contains(
                fn (AdminAssignment $assignment): bool => $assignment->role_name === 'Organization Adviser'
                    && $assignment->organization_id === $officer->roster->organization_id
                    && $assignment->school_year_id === $officer->roster->school_year_id
            ));

        return $this->adminScopes->availableAssignmentsFor($user)->toBase()
            ->concat($appointments)
            ->map(fn (AdminAssignment $assignment): array => [
                'title' => $assignment->role_name,
                'scope' => $assignment->organization?->name ?? $assignment->department?->name ?? $assignment->college?->name ?? 'University-wide',
                'year' => $assignment->schoolYear?->label,
            ])
            ->concat($adviserPositions->toBase()->map(fn (OrganizationOfficer $officer): array => [
                'title' => 'Organization Adviser',
                'scope' => $officer->roster->organization->name,
                'year' => $officer->roster->schoolYear->label,
            ]))
            ->values();
    }
}
