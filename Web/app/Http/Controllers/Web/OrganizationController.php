<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Services\AdminScopeService;
use App\Services\OfficerRosters\OfficerRosterAuthorization;
use App\Support\Navigation\Breadcrumbs;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function show(
        Request $request,
        Organization $organization,
        OfficerRosterAuthorization $authorization,
        AdminScopeService $adminScopes,
    ): View {
        $user = $request->user();
        $schoolYear = SchoolYear::active();
        $isOsa = $user->hasEffectiveOsaAuthority();

        abort_unless($isOsa || $authorization->accessibleOrganizations($user, $schoolYear)
            ->whereKey($organization->id)->exists(), 403);

        $canManageLogo = ! $isOsa && $adminScopes->forUser($user)?->organizationId === $organization->id;
        $organization->load(['college', 'department.college', 'programs']);
        $roster = $schoolYear ? $organization->officerRosters()
            ->whereBelongsTo($schoolYear)
            ->with(['officers' => fn ($officers) => $officers
                ->where('status', OrganizationOfficer::STATUS_ACTIVE)->with('user')])
            ->first() : null;
        $locked = $schoolYear && $authorization->rosterLocks($schoolYear)
            ->where('organization_id', $organization->id)->exists();
        $rosterStatus = $locked ? OrganizationOfficerRoster::STATUS_LOCKED : $roster?->status;

        $assignments = $isOsa ? $organization->adminAssignments()->currentlyEffective()
            ->with('user')->orderBy('role_name')->get() : collect();
        $countYear = $schoolYear;
        if ($isOsa && $request->filled('school_year_id')) {
            $selected = $request->validate(['school_year_id' => ['uuid', 'exists:school_years,id']]);
            $countYear = SchoolYear::findOrFail($selected['school_year_id']);
        }
        $events = $organization->events()->visibleTo($adminScopes->forUser($user))->orderByDesc('start_date')->latest()->limit(5)->get();

        return view('dashboard.organizations.show', [
            'organization' => $organization,
            'schoolYear' => $schoolYear,
            'rosterStatus' => $rosterStatus,
            'officers' => $roster?->officers ?? collect(),
            'isOsa' => $isOsa,
            'canManageLogo' => $canManageLogo,
            'assignments' => $assignments,
            'events' => $events,
            'countYear' => $countYear,
            'internalCount' => $isOsa && $countYear ? $organization->events()
                ->where('school_year_id', $countYear->id)->where('approval_mode', 'internal')
                ->whereIn('status', ['approved', 'completed'])->count() : null,
            'breadcrumb' => Breadcrumbs::organizationParent($isOsa, $canManageLogo),
        ]);
    }
}
