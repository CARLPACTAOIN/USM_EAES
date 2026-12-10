<?php

namespace App\Services\OfficerRosters;

use App\Models\AdminAssignment;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\OsaAuthorityOverride;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class OfficerRosterAuthorization
{
    public function canPrepareRoster(User $user, Organization $organization, ?SchoolYear $schoolYear = null): bool
    {
        return $user->hasEffectiveOsaAuthority()
            || $this->isOutgoingPresidentOrSecretary($user, $organization)
            || ($this->isEligibleAdviser($user, $organization, $schoolYear) && ! $this->outgoingOfficersAvailable($organization));
    }

    public function isOutgoingPresidentOrSecretary(User $user, Organization $organization): bool
    {
        return $this->outgoingOfficers($organization)->where('user_id', $user->id)->exists()
            || $this->legacyOfficers($organization)->where('user_id', $user->id)->exists();
    }

    public function outgoingOfficersAvailable(Organization $organization): bool
    {
        return $this->outgoingOfficers($organization)->exists()
            || $this->legacyOfficers($organization)->exists();
    }

    public function adviserAppointments(?SchoolYear $schoolYear): Builder
    {
        return AdminAssignment::query()->currentlyEffective()
            ->where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)
            ->where('role_name', 'Organization Adviser')
            ->where('school_year_id', $schoolYear?->id)
            ->whereNotNull('school_year_id')
            ->whereNotNull('organization_id')
            ->whereHas('schoolYear', fn (Builder $query) => $query->where('status', '!=', SchoolYear::STATUS_CLOSED));
    }

    public function designatedAdviser(Organization $organization, ?SchoolYear $schoolYear = null): ?User
    {
        return $this->adviserAppointments($schoolYear ?? SchoolYear::active())
            ->where('organization_id', $organization->id)
            ->with('user:id,name,email')
            ->orderByDesc('approved_at')
            ->orderBy('id')
            ->first()?->user;
    }

    public function isEligibleAdviser(User $user, Organization $organization, ?SchoolYear $schoolYear = null): bool
    {
        return $this->designatedAdviser($organization, $schoolYear)?->id === $user->id;
    }

    public function assertSchoolYearOpen(SchoolYear $schoolYear): void
    {
        if ($schoolYear->status === SchoolYear::STATUS_CLOSED) {
            throw ValidationException::withMessages([
                'school_year' => 'Rosters cannot be prepared or submitted for a closed School Year.',
            ]);
        }

        if ($schoolYear->status !== SchoolYear::STATUS_ACTIVE && ! SchoolYear::active()?->isTransitionOpen()) {
            throw ValidationException::withMessages([
                'school_year' => 'Rosters can only be prepared for an active School Year or during an open transition period.',
            ]);
        }
    }

    public function authorizePreparer(User $actor, Organization $organization, SchoolYear $schoolYear): void
    {
        if ($this->canPrepareRoster($actor, $organization, $schoolYear)) {
            return;
        }

        if ($this->isEligibleAdviser($actor, $organization, $schoolYear)) {
            throw ValidationException::withMessages([
                'preparer' => 'The Adviser can only initiate roster preparation when outgoing officers are unavailable.',
            ]);
        }

        abort(403, 'Only outgoing officers or the designated Adviser when officers are unavailable may prepare a roster.');
    }

    public function canVerifyRoster(User $user, OrganizationOfficerRoster $roster): bool
    {
        return $user->hasEffectiveOsaAuthority()
            || (! $this->isRosterLocked($roster) && $this->isEligibleAdviser($user, $roster->organization, $roster->schoolYear));
    }

    public function authorizeAdviser(User $user, OrganizationOfficerRoster $roster): void
    {
        abort_unless($this->canVerifyRoster($user, $roster), 403, 'Only the designated organization Adviser or OSA may decide this request.');
    }

    public function canRequestOfficerChange(User $user, Organization $organization, ?SchoolYear $schoolYear = null): bool
    {
        $schoolYear ??= SchoolYear::active();

        return $user->hasEffectiveOsaAuthority()
            || $this->isEligibleAdviser($user, $organization, $schoolYear)
            || $this->outgoingOfficers($organization)
                ->where('user_id', $user->id)
                ->whereHas('roster', fn (Builder $query) => $query->where('school_year_id', $schoolYear?->id))
                ->exists()
            || $this->legacyOfficers($organization)->where('user_id', $user->id)->exists();
    }

    public function authorizeChangeRequester(User $user, Organization $organization, SchoolYear $schoolYear): void
    {
        abort_unless($this->canRequestOfficerChange($user, $organization, $schoolYear), 403, 'Only authorized officers, the designated Adviser, or OSA may submit an officer change request.');
    }

    public function accessibleOrganizations(User $user, ?SchoolYear $schoolYear): Builder
    {
        $query = Organization::query();

        if ($user->hasEffectiveOsaAuthority()) {
            return $query;
        }

        $assignments = AdminAssignment::query()->currentlyEffective()
            ->where('user_id', $user->id)
            ->whereIn('role_name', [...AdminAssignmentService::OSA_ASSIGNABLE_ROLES, 'HR Admin']);
        $this->scopeAuthorityYear($assignments, $schoolYear);

        // Verified incoming officers act for the active year during the transition (F-086).
        $incoming = SchoolYear::incomingDuringTransition();
        if ($incoming && $schoolYear?->status === SchoolYear::STATUS_ACTIVE) {
            $assignments->orWhere(fn (Builder $query) => $query->currentlyEffective()
                ->where('user_id', $user->id)
                ->where('school_year_id', $incoming->id)
                ->where('source_type', AdminAssignment::SOURCE_VERIFIED_OFFICER));
        }

        // During a transition, outgoing officers reach their organization's incoming-year roster (F-085).
        $incoming = SchoolYear::incomingDuringTransition();
        $outgoingOrganizations = $incoming && $schoolYear?->is($incoming)
            ? $this->accessibleOrganizations($user, SchoolYear::active())->select('id')
            : null;

        return $query->where(function (Builder $query) use ($user, $schoolYear, $assignments, $outgoingOrganizations): void {
            $query->whereIn('id', $assignments->select('organization_id'))
                ->when($outgoingOrganizations, fn (Builder $query) => $query->orWhereIn('id', $outgoingOrganizations))
                ->orWhereIn('id', $this->adviserAppointments($schoolYear)->where('user_id', $user->id)->select('organization_id'))
                ->orWhereIn('id', OrganizationOfficerRoster::query()
                    ->whereIn('id', $this->outgoingOfficers()->where('user_id', $user->id)->select('officer_roster_id'))
                    ->select('organization_id'));
        });
    }

    public function rosterLocks(?SchoolYear $schoolYear): Builder
    {
        return OsaAuthorityOverride::query()->currentlyEffective()
            ->where('action', OsaAuthorityOverride::ACTION_LOCK)
            ->where('school_year_id', $schoolYear?->id)
            ->whereNotNull('school_year_id');
    }

    public function isRosterLocked(OrganizationOfficerRoster $roster): bool
    {
        return $roster->status === OrganizationOfficerRoster::STATUS_LOCKED
            || $this->rosterLocks($roster->schoolYear)->where('organization_id', $roster->organization_id)->exists();
    }

    private function outgoingOfficers(?Organization $organization = null): Builder
    {
        $activeYear = SchoolYear::active();

        return OrganizationOfficer::query()
            ->where('status', OrganizationOfficer::STATUS_ACTIVE)
            ->where(fn (Builder $term) => $term->whereNull('effective_start')->orWhereDate('effective_start', '<=', today()))
            ->where(fn (Builder $term) => $term->whereNull('effective_end')->orWhereDate('effective_end', '>=', today()))
            ->whereIn('position_key', [OrganizationOfficer::POSITION_PRESIDENT, OrganizationOfficer::POSITION_SECRETARY])
            ->whereHas('roster', function (Builder $query) use ($organization, $activeYear): void {
                $query->when($organization, fn (Builder $query) => $query->where('organization_id', $organization->id))
                    ->where('status', OrganizationOfficerRoster::STATUS_VERIFIED)
                    ->where(function (Builder $query) use ($activeYear): void {
                        $query->where('school_year_id', $activeYear?->id);

                        if ($activeYear?->isTransitionOpen()) {
                            $query->orWhere('school_year_id', SchoolYear::query()
                                ->select('id')->where('status', SchoolYear::STATUS_CLOSED)
                                ->where('starts_on', '<', $activeYear->starts_on)
                                ->orderByDesc('starts_on')->limit(1));
                        }
                    });
            });
    }

    private function legacyOfficers(Organization $organization): Builder
    {
        $query = AdminAssignment::query()->currentlyEffective()
            ->where('organization_id', $organization->id)
            ->whereNull('source_type')
            ->whereIn('role_name', AdminAssignmentService::OSA_ASSIGNABLE_ROLES)
            ->whereIn('position_title', ['President', 'Secretary']);

        return $this->scopeAuthorityYear($query, SchoolYear::active());
    }

    private function scopeAuthorityYear(Builder $query, ?SchoolYear $schoolYear): Builder
    {
        return $query->where(function (Builder $query) use ($schoolYear): void {
            $query->where('school_year_id', $schoolYear?->id);

            if ($schoolYear) {
                $query->orWhere(fn (Builder $legacy) => $legacy->whereNull('school_year_id')->where('academic_year', $schoolYear->label));
            } else {
                $query->whereRaw('1 = 0');
            }
        });
    }
}
