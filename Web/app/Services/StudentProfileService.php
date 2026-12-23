<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\User;
use App\Support\PrivacyNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentProfileService
{
    public const OFFICER_ORGANIZATION_CHANGE_MESSAGE = 'Resolve your active office through an Officer Change Request before changing your organization.';

    public function __construct(private readonly UnlinkedScanLinker $scanLinker) {}

    private const OTHER_MEMBERSHIP_TYPES = ['secondary_org', 'non_academic'];

    public function officerMustStayInOrganization(User $user, string $organizationId, SchoolYear $schoolYear): bool
    {
        return $user->organization_id
            && $user->organization_id !== $organizationId
            && $this->hasActiveOffice($user, $user->organization_id, $schoolYear);
    }

    private function hasActiveOffice(User $user, string $organizationId, SchoolYear $schoolYear): bool
    {
        return OrganizationOfficer::query()
            ->where('user_id', $user->id)
            ->where('status', OrganizationOfficer::STATUS_ACTIVE)
            ->whereHas('roster', fn (Builder $query) => $query
                ->where('organization_id', $organizationId)
                ->where('school_year_id', $schoolYear->id)
                ->where('status', OrganizationOfficerRoster::STATUS_VERIFIED))
            ->exists();
    }

    /** Whether every profile field needed to record the student's attendance is filled in. */
    public function isComplete(User $user): bool
    {
        return $user->student_id_number
            && $user->qr_code_value
            && $user->year_level
            && $user->college_id
            && $user->department_id
            && $user->program_id
            && $user->organization_id;
    }

    /**
     * Whether the student still has to confirm an organization for the active School Year
     * (PRD 1.2, 1.3: memberships are School-Year-specific). Returns that year, or null.
     */
    public function schoolYearAwaitingConfirmation(User $user): ?SchoolYear
    {
        $activeSchoolYear = SchoolYear::active();

        if (! $activeSchoolYear) {
            return null;
        }

        return $this->primaryConfirmed($user, $activeSchoolYear) ? null : $activeSchoolYear;
    }

    private function primaryConfirmed(User $user, SchoolYear $schoolYear): bool
    {
        return $user->activeOrganizationMemberships()
            ->where('school_year_id', $schoolYear->id)
            ->where('membership_type', 'primary_academic')
            ->exists();
    }

    public function otherMemberships(User $user, SchoolYear $schoolYear): HasMany
    {
        return $user->activeOrganizationMemberships()
            ->where('school_year_id', $schoolYear->id)
            ->whereIn('membership_type', self::OTHER_MEMBERSHIP_TYPES);
    }

    public function availableOtherOrganizations(User $user, SchoolYear $schoolYear): Builder
    {
        return Organization::query()
            ->where('status', 'active')
            ->where('id', '!=', $user->organization_id)
            ->whereNotIn('id', $user->activeOrganizationMemberships()
                ->where('school_year_id', $schoolYear->id)
                ->select('organization_id'))
            ->where(fn (Builder $query) => $query
                ->where('type', 'usg')
                ->orWhere(fn (Builder $lsg) => $lsg->where('type', 'lsg')->where('college_id', $user->college_id))
                ->orWhere(fn (Builder $nonAcademic) => $nonAcademic
                    ->where('type', 'non_academic_org')
                    ->where(fn (Builder $college) => $college->whereNull('college_id')->orWhere('college_id', $user->college_id))));
    }

    public function addOtherOrganization(User $user, string $organizationId): void
    {
        DB::transaction(function () use ($user, $organizationId): void {
            $schoolYear = $this->lockSchoolYearForMembershipChange('other_organization_id');
            $user->refresh();

            if (! $user->college_id || ! $user->department_id || ! $user->program_id || ! $this->primaryConfirmed($user, $schoolYear)) {
                throw ValidationException::withMessages([
                    'other_organization_id' => 'Save your academic profile for this School Year before adding an organization.',
                ])->errorBag('otherOrganizations');
            }

            if ($user->activeOrganizationMemberships()->where('school_year_id', $schoolYear->id)->where('organization_id', $organizationId)->exists()) {
                throw ValidationException::withMessages([
                    'other_organization_id' => 'You already belong to this organization for this School Year.',
                ])->errorBag('otherOrganizations');
            }

            $organization = $this->availableOtherOrganizations($user, $schoolYear)->find($organizationId);

            if (! $organization) {
                throw ValidationException::withMessages([
                    'other_organization_id' => 'Choose an organization available to you.',
                ])->errorBag('otherOrganizations');
            }

            $user->organizationMemberships()->create([
                'organization_id' => $organization->id,
                'membership_type' => $organization->type === 'non_academic_org' ? 'non_academic' : 'secondary_org',
                'source' => 'profile',
                'school_year_id' => $schoolYear->id,
                'college_id' => $user->college_id,
                'department_id' => $user->department_id,
                'program_id' => $user->program_id,
                'year_level' => $user->year_level,
                'status' => OrganizationMembership::STATUS_ACTIVE,
                'verified_at' => now(),
            ]);
        });

        $this->scanLinker->matchStudent($user);
    }

    public function removeOtherOrganization(User $user, string $membershipId): void
    {
        DB::transaction(function () use ($user, $membershipId): void {
            $schoolYear = $this->lockSchoolYearForMembershipChange('remove_membership');
            $membership = $this->otherMemberships($user, $schoolYear)->findOrFail($membershipId);

            if ($this->hasActiveOffice($user, $membership->organization_id, $schoolYear)) {
                throw ValidationException::withMessages([
                    'remove_membership' => 'Ask your organization to record your departure through an Officer Change Request before removing this membership.',
                ])->errorBag('otherOrganizations');
            }

            $membership->update(['status' => 'inactive']);
        });
    }

    private function lockSchoolYearForMembershipChange(string $errorKey): SchoolYear
    {
        // Roster verification and primary profile saves also take this lock.
        return SchoolYear::query()->where('status', SchoolYear::STATUS_ACTIVE)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages([
                $errorKey => 'An active School Year is required to change your memberships.',
            ])->errorBag('otherOrganizations');
    }

    /**
     * @param  array{college_id: string, department_id: string, program_id: string, organization_id: string, year_level: string, student_id_number: string, qr_code_value: string}  $data
     */
    public function update(User $user, array $data): User
    {
        $program = Program::findOrFail($data['program_id']);

        $user = DB::transaction(function () use ($user, $data, $program): User {
            $activeSchoolYear = SchoolYear::query()->where('status', SchoolYear::STATUS_ACTIVE)->lockForUpdate()->first();

            if (! $activeSchoolYear) {
                throw ValidationException::withMessages([
                    'school_year' => 'Student onboarding requires an active School Year.',
                ]);
            }

            if ($this->officerMustStayInOrganization($user->refresh(), $data['organization_id'], $activeSchoolYear)) {
                throw ValidationException::withMessages(['organization_id' => self::OFFICER_ORGANIZATION_CHANGE_MESSAGE]);
            }

            if ($user->college_id !== $data['college_id']) {
                $this->leaveFormerCollegeOrganizations($user, $data['college_id'], $activeSchoolYear);
            }

            PrivacyNotice::accept($user);
            $firstIdentity = blank($user->student_id_number) || blank($user->qr_code_value);

            $user->update([
                'college_id' => $data['college_id'],
                'department_id' => $data['department_id'],
                'program_id' => $data['program_id'],
                'organization_id' => $data['organization_id'],
                'program_code' => $program->code,
                'year_level' => $data['year_level'],
                // Locked after the first save; only OSA can correct them (final audit H-08).
                'student_id_number' => $user->student_id_number ?: $data['student_id_number'],
                'qr_code_value' => $user->qr_code_value ?: $data['qr_code_value'],
            ]);

            if ($firstIdentity) {
                AuditLog::create([
                    'target_id' => $user->id,
                    'admin_id' => $user->id,
                    'action' => 'student-identity-registered',
                    'details' => $user->only(['student_id_number', 'qr_code_value']),
                ]);
            }

            $user->organizationMemberships()
                ->where('source', 'profile')
                ->where('membership_type', 'primary_academic')
                ->where(function ($query) use ($activeSchoolYear): void {
                    $query->where('school_year_id', $activeSchoolYear->id)
                        ->orWhereNull('school_year_id');
                })
                ->update(['status' => 'inactive']);

            // A legacy program-covered non-academic organization can become the primary.
            $this->otherMemberships($user, $activeSchoolYear)
                ->where('organization_id', $data['organization_id'])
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

        $this->scanLinker->matchStudent($user);

        return $user;
    }

    /** OSA moves a staff member whose address starts with "s." out of the student account type (final audit L-04). */
    public function moveToStaff(User $user, User $actor, string $reason): void
    {
        DB::transaction(function () use ($user, $actor, $reason): void {
            $user = User::lockForUpdate()->findOrFail($user->id);
            if ($user->student_id_number || $user->qr_code_value || $user->organizationMemberships()->exists() || AttendanceRecord::where('student_id', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'staff_reason' => 'This account already has student records, so it cannot become a staff account.',
                ]);
            }

            $user->update(['user_type' => 'faculty_or_staff_pending']);
            $user->removeRole('Student');
            $user->assignRole('Faculty');
            AuditLog::create([
                'target_id' => $user->id,
                'admin_id' => $actor->id,
                'action' => 'student-account-moved-to-staff',
                'details' => ['reason' => $reason],
            ]);
        });
    }

    /**
     * OSA corrects or clears a student's ID number and QR code. A cleared value can be registered again.
     *
     * @param  array{student_id_number: ?string, qr_code_value: ?string}  $identity
     */
    public function correctIdentity(User $student, User $actor, array $identity, string $reason): bool
    {
        $changed = DB::transaction(function () use ($student, $actor, $identity, $reason): bool {
            $student = User::lockForUpdate()->findOrFail($student->id);
            $before = $student->only(['student_id_number', 'qr_code_value']);
            $student->fill($identity);
            if (! $student->isDirty()) {
                return false;
            }

            $student->save();
            AuditLog::create([
                'target_id' => $student->id,
                'admin_id' => $actor->id,
                'action' => 'student-identity-corrected',
                'details' => ['before' => $before, 'after' => $student->only(['student_id_number', 'qr_code_value']), 'reason' => $reason],
            ]);

            return true;
        });

        if ($changed) {
            $this->scanLinker->matchStudent($student->refresh());
        }

        return $changed;
    }

    private function leaveFormerCollegeOrganizations(User $user, string $collegeId, SchoolYear $schoolYear): void
    {
        $memberships = $this->otherMemberships($user, $schoolYear)
            ->whereHas('organization', fn (Builder $query) => $query
                ->where('college_id', '!=', $collegeId)
                ->whereIn('type', ['lsg', 'non_academic_org'])
                ->orWhere(fn (Builder $lsg) => $lsg->where('type', 'lsg')->whereNull('college_id')))
            ->with('organization')
            ->get();

        foreach ($memberships as $membership) {
            if ($this->hasActiveOffice($user, $membership->organization_id, $schoolYear)) {
                throw ValidationException::withMessages([
                    'college_id' => "Resolve your active office in {$membership->organization->name} through an Officer Change Request before changing your college.",
                ]);
            }

            $membership->update(['status' => 'inactive']);
        }
    }
}
