<?php

namespace App\Services;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\Program;
use App\Models\ProposalProcessStep;
use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProposalGovernanceService
{
    /**
     * Resolve the active school year.
     */
    public function resolveActiveSchoolYear(): ?SchoolYear
    {
        return SchoolYear::where('status', SchoolYear::STATUS_ACTIVE)->first();
    }

    private function resolveVerifiedRoster(Organization $organization, ?SchoolYear $schoolYear): ?OrganizationOfficerRoster
    {
        $activeYear = $this->resolveActiveSchoolYear();
        $schoolYear ??= $activeYear;

        // A proposal can outlive its School Year; its officer tasks then belong to the current officers.
        if ($schoolYear?->status === SchoolYear::STATUS_CLOSED) {
            $schoolYear = $activeYear;
        }

        if (! $schoolYear) {
            return null;
        }

        $rosters = OrganizationOfficerRoster::with('officers.user')
            ->where('organization_id', $organization->id)
            ->where('status', OrganizationOfficerRoster::STATUS_VERIFIED)
            ->latest('verified_at');

        if ($activeYear?->transition_started_at) {
            // Transition controls live on the outgoing (still active) School Year.
            $incomingYear = SchoolYear::query()->whereDate('starts_on', '>', $activeYear->starts_on)
                ->oldest('starts_on')->first();

            if ($schoolYear->is($activeYear) || $schoolYear->is($incomingYear)) {
                $incomingRoster = $incomingYear
                    ? (clone $rosters)->where('school_year_id', $incomingYear->id)->first()
                    : null;

                return $incomingRoster ?? ($activeYear->isTransitionOpen()
                    ? $rosters->where('school_year_id', $activeYear->id)->first()
                    : null);
            }
        }

        return $rosters->where('school_year_id', $schoolYear->id)->first();
    }

    /** @return Collection<int, OrganizationOfficer> */
    public function activeOfficers(Organization $organization, ?SchoolYear $schoolYear, string $role): Collection
    {
        $positions = match ($role) {
            'proponent' => [OrganizationOfficer::POSITION_SECRETARY, OrganizationOfficer::POSITION_PRESIDENT],
            'organization_head' => [OrganizationOfficer::POSITION_PRESIDENT],
            'adviser' => [OrganizationOfficer::POSITION_ADVISER],
        };
        $today = today();

        return ($this->resolveVerifiedRoster($organization, $schoolYear)?->officers ?? collect())
            ->filter(fn (OrganizationOfficer $officer): bool => $officer->status === OrganizationOfficer::STATUS_ACTIVE
                && in_array($officer->position_key, $positions, true)
                && ($officer->effective_start === null || $officer->effective_start <= $today)
                && ($officer->effective_end === null || $officer->effective_end >= $today))
            ->values();
    }

    public function resolveProponent(Organization $organization, ?SchoolYear $schoolYear = null, ?User $actor = null): ?User
    {
        return $this->resolveProponentOfficer($organization, $schoolYear, $actor)?->user ?? $actor;
    }

    public function resolveProponentOfficer(Organization $organization, ?SchoolYear $schoolYear, ?User $proponent): ?OrganizationOfficer
    {
        $officers = $this->activeOfficers($organization, $schoolYear, 'proponent');

        return $officers->firstWhere('user_id', $proponent?->id)
            ?? $officers->firstWhere('position_key', OrganizationOfficer::POSITION_SECRETARY)
            ?? $officers->firstWhere('position_key', OrganizationOfficer::POSITION_PRESIDENT);
    }

    public function resolveOrganizationHead(Organization $organization, ?SchoolYear $schoolYear = null): ?User
    {
        return $this->activeOfficers($organization, $schoolYear, 'organization_head')->first()?->user;
    }

    public function resolveDepartmentChairperson(Organization $organization, ?SchoolYear $schoolYear = null): ?User
    {
        $department = $organization->department ?? $organization->programs()->first()?->department;

        return $this->institutionalApprovers('dept_chair', $department?->id, ($schoolYear ?? $this->resolveActiveSchoolYear())?->id)
            ->first()?->user;
    }

    public function resolveCollegeDean(Organization $organization, ?SchoolYear $schoolYear = null): ?User
    {
        $college = $organization->department?->college ?? $organization->programs()->first()?->department?->college ?? $organization->college;

        return $this->institutionalApprovers('college_dean', $college?->id, ($schoolYear ?? $this->resolveActiveSchoolYear())?->id)
            ->first()?->user;
    }

    /** @return Builder<AdminAssignment> */
    public function institutionalApprovers(string $role, ?string $scopeId, ?string $schoolYearId): Builder
    {
        [$roleName, $scopeColumn] = match ($role) {
            'dept_chair' => ['Department Chairperson', 'department_id'],
            'college_dean' => ['College Dean', 'college_id'],
        };

        // After rollover, current-year approvers may take over tasks from the closed year.
        $activeYearId = SchoolYear::query()->whereKey($schoolYearId)->where('status', SchoolYear::STATUS_CLOSED)->exists()
            ? $this->resolveActiveSchoolYear()?->id
            : null;

        return AdminAssignment::query()
            ->currentlyEffective()
            ->where('role_name', $roleName)
            ->whereNotNull($scopeColumn)
            ->where($scopeColumn, $scopeId)
            ->whereIn('school_year_id', array_filter([$schoolYearId, $activeYearId]))
            ->when($activeYearId, fn (Builder $query) => $query->orderByRaw('case when school_year_id = ? then 0 else 1 end', [$activeYearId]))
            ->orderByDesc('is_primary_admin')
            ->latest('approved_at');
    }

    /** @return Builder<AdminAssignment> */
    public function universityApprovers(string $roleName, ?string $schoolYearId): Builder
    {
        return AdminAssignment::query()
            ->currentlyEffective()
            ->where('role_name', $roleName)
            ->whereNull('organization_id')
            ->whereNull('department_id')
            ->whereNull('college_id')
            ->when($roleName === 'Chief Security', fn (Builder $query) => $query->whereDoesntHave(
                'user.adminAssignments',
                fn (Builder $assignments) => $assignments->currentlyEffective()->where('role_name', AdminAssignmentService::OSA_ROLE),
            ))
            ->where(function (Builder $query) use ($roleName, $schoolYearId): void {
                if ($schoolYearId) {
                    $query->where('school_year_id', $schoolYearId);
                }

                if ($roleName === AdminAssignmentService::OSA_ROLE) {
                    $query->orWhereNull('school_year_id');
                } elseif (! $schoolYearId) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->orderByDesc('is_primary_admin')
            ->latest('approved_at');
    }

    /**
     * Resolve Program for the organization or proponent.
     */
    public function resolveProgram(Organization $organization, ?User $actor = null): ?Program
    {
        return $organization->programs()->first() ?? $actor?->program;
    }

    /**
     * Resolve the complete governance context and snapshots.
     *
     * @return array{
     *     school_year: ?SchoolYear,
     *     school_year_id: ?string,
     *     organization: Organization,
     *     department: ?Department,
     *     college: ?College,
     *     program: ?Program,
     *     proponent: ?User,
     *     organization_head: ?User,
     *     department_chairperson: ?User,
     *     college_dean: ?User,
     *     snapshots: array<string, mixed>
     * }
     */
    public function resolveGovernanceContext(Organization $organization, ?User $actor = null, ?SchoolYear $schoolYear = null): array
    {
        $schoolYear ??= $this->resolveActiveSchoolYear();
        $department = $organization->department ?? $organization->programs()->first()?->department;
        $college = $department?->college ?? $organization->college;
        $program = $this->resolveProgram($organization, $actor);

        $proponentOfficer = $this->resolveProponentOfficer($organization, $schoolYear, $actor);
        $proponent = $proponentOfficer?->user ?? $actor;
        $orgHead = $this->resolveOrganizationHead($organization, $schoolYear);
        $deptChair = $this->resolveDepartmentChairperson($organization, $schoolYear);
        $collegeDean = $this->resolveCollegeDean($organization, $schoolYear);

        $proponentName = $proponent?->name ?? $actor?->name;

        $snapshots = [
            'school_year_id' => $schoolYear?->id,
            'college_name_snapshot' => $college?->name,
            'department_name_snapshot' => $department?->name,
            'program_name_snapshot' => $program?->name,
            'organization_name_snapshot' => $organization->name,
            'proponent_name_snapshot' => $proponentName,
            'proponent_user_id' => $proponent?->id,
            'org_head_user_id' => $orgHead?->id,
            'dept_chair_user_id' => $deptChair?->id,
            'college_dean_user_id' => $collegeDean?->id,
            'metadata' => [
                'school_year_label' => $schoolYear?->label,
                'college_code' => $college?->code,
                'department_code' => $department?->code,
                'program_code' => $program?->code,
                'organization_acronym' => $organization->acronym,
                'proponent_email' => $proponent?->email ?? $actor?->email,
                'org_head_email' => $orgHead?->email,
                'dept_chair_email' => $deptChair?->email,
                'college_dean_email' => $collegeDean?->email,
            ] + (ProposalProcessStep::requiresOrganizationEndorsement($organization->type) ? [
                'proponent_position' => $proponentOfficer ? Str::headline($proponentOfficer->position_key) : null,
                'proponent_organization_type' => $organization->type,
            ] : []),
        ];

        return [
            'school_year' => $schoolYear,
            'school_year_id' => $schoolYear?->id,
            'organization' => $organization,
            'department' => $department,
            'college' => $college,
            'program' => $program,
            'proponent' => $proponent,
            'organization_head' => $orgHead,
            'department_chairperson' => $deptChair,
            'college_dean' => $collegeDean,
            'snapshots' => $snapshots,
        ];
    }
}
