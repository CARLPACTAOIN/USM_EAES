<?php

namespace App\Services;

use App\Models\OrganizationMembership;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentProfileService
{
    public const OFFICER_ORGANIZATION_CHANGE_MESSAGE = 'Resolve your active office through an Officer Change Request before changing your organization.';

    public function officerMustStayInOrganization(User $user, string $organizationId, SchoolYear $schoolYear): bool
    {
        return $user->organization_id !== $organizationId
            && OrganizationOfficer::query()
                ->where('user_id', $user->id)
                ->where('status', OrganizationOfficer::STATUS_ACTIVE)
                ->whereIn('position_key', [OrganizationOfficer::POSITION_PRESIDENT, OrganizationOfficer::POSITION_SECRETARY])
                ->whereHas('roster', fn (Builder $query) => $query
                    ->where('school_year_id', $schoolYear->id)
                    ->where('status', OrganizationOfficerRoster::STATUS_VERIFIED))
                ->exists();
    }

    /**
     * @param  array{college_id: string, department_id: string, program_id: string, organization_id: string, year_level: string, student_id_number: string, qr_code_value: string}  $data
     */
    /**
     * Whether the student still has to confirm an organization for the active School Year
     * (PRD 1.2, 1.3: memberships are School-Year-specific). Returns that year, or null.
     */
    public function schoolYearAwaitingConfirmation(User $user): ?SchoolYear
    {
        $activeSchoolYear = SchoolYear::query()->where('status', SchoolYear::STATUS_ACTIVE)->first();

        if (! $activeSchoolYear) {
            return null;
        }

        $confirmed = $user->organizationMemberships()
            ->where('school_year_id', $activeSchoolYear->id)
            ->where('status', OrganizationMembership::STATUS_ACTIVE)
            ->exists();

        return $confirmed ? null : $activeSchoolYear;
    }

    public function update(User $user, array $data): User
    {
        $program = Program::findOrFail($data['program_id']);

        return DB::transaction(function () use ($user, $data, $program): User {
            $activeSchoolYear = SchoolYear::query()->where('status', SchoolYear::STATUS_ACTIVE)->lockForUpdate()->first();

            if (! $activeSchoolYear) {
                throw ValidationException::withMessages([
                    'school_year' => 'Student onboarding requires an active School Year.',
                ]);
            }

            if ($this->officerMustStayInOrganization($user->refresh(), $data['organization_id'], $activeSchoolYear)) {
                throw ValidationException::withMessages(['organization_id' => self::OFFICER_ORGANIZATION_CHANGE_MESSAGE]);
            }

            $user->update([
                'college_id' => $data['college_id'],
                'department_id' => $data['department_id'],
                'program_id' => $data['program_id'],
                'organization_id' => $data['organization_id'],
                'program_code' => $program->code,
                'year_level' => $data['year_level'],
                'student_id_number' => $data['student_id_number'],
                'qr_code_value' => $data['qr_code_value'],
            ]);

            $user->organizationMemberships()
                ->where('source', 'profile')
                ->where('membership_type', 'primary_academic')
                ->where(function ($query) use ($activeSchoolYear): void {
                    $query->where('school_year_id', $activeSchoolYear->id)
                        ->orWhereNull('school_year_id');
                })
                ->update(['status' => 'inactive']);

            $user->organizationMemberships()->updateOrCreate(
                [
                    'organization_id' => $data['organization_id'],
                    'membership_type' => 'primary_academic',
                    'source' => 'profile',
                    'school_year_id' => $activeSchoolYear->id,
                ],
                [
                    'college_id' => $data['college_id'],
                    'department_id' => $data['department_id'],
                    'program_id' => $data['program_id'],
                    'year_level' => $data['year_level'],
                    'status' => OrganizationMembership::STATUS_ACTIVE,
                    'verified_at' => now(),
                ]
            );

            return $user->fresh();
        });
    }
}
