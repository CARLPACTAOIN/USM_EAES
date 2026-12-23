<?php

namespace App\Services;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Organization;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\VenueBuilding;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Yearly approver appointments lapse when a School Year closes. This lists what the active year still
 * lacks and lets OSA re-appoint last year's people through the normal appointment rules.
 */
class SchoolYearSetupService
{
    private const CUSTODIAN = 'Venue Custodian';

    public function __construct(
        private readonly AdminAssignmentService $assignments,
        private readonly VenueCatalogService $venues,
    ) {}

    /**
     * @return Collection<int, array{key: string, role: string, scope: string, previous: Collection<int, AdminAssignment>}>
     */
    public function gaps(SchoolYear $year): Collection
    {
        $assignments = AdminAssignment::query()
            ->with(['user', 'schoolYear'])
            ->whereIn('role_name', array_keys(AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS))
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->get();
        $gaps = collect();

        foreach (AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS as $role => $column) {
            $forRole = $assignments->where('role_name', $role);

            foreach ($this->scopes($role) as $id => $name) {
                $held = $column ? $forRole->where($column, $id) : $forRole;

                if ($held->contains('school_year_id', $year->id)) {
                    continue;
                }

                $gaps->push([
                    'key' => $role.'|'.$id,
                    'role' => $role,
                    'scope' => $name,
                    'previous' => $this->lastYear($held->where('is_primary_admin', true), $year)->take(1)->values(),
                ]);
            }
        }

        $buildings = VenueBuilding::query()->where('is_active', true)
            ->whereDoesntHave('custodianAssignments', fn ($query) => $query->currentVenueCustodian())
            ->with(['custodianAssignments' => fn ($query) => $query->with(['user', 'schoolYear'])->where('status', AdminAssignment::STATUS_ACTIVE)])
            ->orderBy('name')->get();

        foreach ($buildings as $building) {
            $gaps->push([
                'key' => self::CUSTODIAN.'|'.$building->id,
                'role' => self::CUSTODIAN,
                'scope' => $building->name,
                'previous' => $this->lastYear($building->custodianAssignments, $year),
            ]);
        }

        return $gaps;
    }

    /**
     * Each role is carried over on its own, so one person who is no longer eligible does not stop the rest.
     *
     * @param  list<string>  $keys
     * @return array{carried: int, skipped: array<string, string>}
     */
    public function carryOver(SchoolYear $year, array $keys, User $actor): array
    {
        $carried = 0;
        $skipped = [];

        foreach ($this->gaps($year)->whereIn('key', $keys) as $gap) {
            if ($gap['previous']->isEmpty()) {
                continue;
            }

            try {
                DB::transaction(fn () => $gap['role'] === self::CUSTODIAN
                    ? $this->carryCustodians($gap, $year, $actor)
                    : $this->carryAppointment($gap, $year, $actor));
                $carried++;
            } catch (ValidationException $exception) {
                $skipped[$gap['key']] = "{$gap['role']}, {$gap['scope']}: ".collect($exception->errors())->flatten()->first();
            }
        }

        return ['carried' => $carried, 'skipped' => $skipped];
    }

    private function carryAppointment(array $gap, SchoolYear $year, User $actor): void
    {
        $previous = $gap['previous']->first();

        $this->assignments->appointInstitutional($previous->user, $gap['role'], $year, match ($gap['role']) {
            'Organization Adviser' => $previous->organization,
            'Department Chairperson' => $previous->department,
            'College Dean' => $previous->college,
            default => null,
        }, $actor);
    }

    private function carryCustodians(array $gap, SchoolYear $year, User $actor): void
    {
        $building = VenueBuilding::findOrFail(explode('|', $gap['key'], 2)[1]);

        $ids = $gap['previous']->map(function (AdminAssignment $previous) use ($year, $actor): string {
            // One yearly assignment covers every building the person looks after.
            $current = AdminAssignment::currentVenueCustodian()
                ->where('user_id', $previous->user_id)->where('school_year_id', $year->id)->first()
                ?? $this->assignments->createAssignment(
                    user: $previous->user,
                    roleName: self::CUSTODIAN,
                    organization: null,
                    college: null,
                    academicYear: $year->label,
                    termStart: null,
                    termEnd: null,
                    positionTitle: $previous->position_title,
                    approvedBy: $actor,
                    isPrimaryAdmin: false,
                );

            return $current->id;
        });

        $this->venues->updateBuilding($building, $actor, [], $ids->all());
    }

    /** @return iterable<string, string> */
    private function scopes(string $role): iterable
    {
        return match ($role) {
            'Organization Adviser' => Organization::query()
                ->whereIn('type', OrganizationManagementService::ORGANIZATION_TYPES)
                ->where('status', 'active')->orderBy('name')->pluck('name', 'id'),
            'Department Chairperson' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'College Dean' => College::query()->orderBy('name')->pluck('name', 'id'),
            default => ['university' => 'University-wide'],
        };
    }

    /**
     * Holders in the latest earlier year that had any. Revoked and expired people are never offered.
     *
     * @param  Collection<int, AdminAssignment>  $held
     * @return Collection<int, AdminAssignment>
     */
    private function lastYear(Collection $held, SchoolYear $year): Collection
    {
        $earlier = $held->filter(fn (AdminAssignment $assignment): bool => $assignment->user !== null
            && $assignment->schoolYear !== null
            && $assignment->schoolYear->starts_on->lt($year->starts_on));
        $latest = $earlier->max(fn (AdminAssignment $assignment) => $assignment->schoolYear->starts_on);

        return $earlier->filter(fn (AdminAssignment $assignment): bool => $assignment->schoolYear->starts_on->eq($latest))
            ->sortByDesc('approved_at')->unique('user_id')->values();
    }
}
