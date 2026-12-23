<?php

namespace App\Services;

use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\College;
use App\Models\Department;
use App\Models\Organization;
use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class AdminAssignmentService
{
    public const OSA_ROLE = 'Super Admin (OSA)';

    public const INSTITUTIONAL_APPOINTMENTS = [
        'Organization Adviser' => 'organization_id',
        'Department Chairperson' => 'department_id',
        'College Dean' => 'college_id',
        'Chief Security' => null,
    ];

    private const INSTITUTIONAL_TERM = 'Institutional';

    public const ADMIN_ROLES = [
        self::OSA_ROLE,
        'USG Admin',
        'LSG Admin',
        'Society Admin',
        'Academic Unit Admin',
        'Office Event Admin',
        'HR Admin',
        'Venue Custodian',
    ];

    public const OSA_ASSIGNABLE_ROLES = [
        'USG Admin',
        'LSG Admin',
        'Society Admin',
        'Academic Unit Admin',
        'Office Event Admin',
    ];

    public const OSA_DIRECT_ASSIGNABLE_ROLES = [...self::OSA_ASSIGNABLE_ROLES, 'Venue Custodian'];

    public static function nonInstitutionalEmailMessage(): string
    {
        $domain = ltrim((string) config('services.eaes.allowed_email_domain', 'usm.edu.ph'), '@');

        return "Use a USM email address (@{$domain}). Eventia does not give access to other email accounts.";
    }

    /**
     * PRD Feature 1.1: only USM accounts may hold Eventia authority.
     */
    public static function assertInstitutionalAccount(User $user, string $field = 'email'): void
    {
        if (! $user->hasInstitutionalEmail()) {
            throw ValidationException::withMessages([$field => self::nonInstitutionalEmailMessage()]);
        }
    }

    public function bootstrapOsa(string $email, string $name): AdminAssignment
    {
        return DB::transaction(function () use ($email, $name) {
            $this->lockOsaRole();

            if ($this->activeOsaAssignments()->exists()) {
                throw ValidationException::withMessages(['osa' => 'An active OSA assignment already exists.']);
            }

            if (! User::isInstitutionalEmail($email)) {
                throw ValidationException::withMessages(['osa' => self::nonInstitutionalEmailMessage()]);
            }

            $user = User::whereRaw('LOWER(email) = ?', [$email])->first() ?? User::create([
                'email' => $email,
                'name' => $name,
                'password' => Str::random(64),
                'user_type' => 'faculty_or_staff_pending',
            ]);

            return $this->assignOsa($user, $user, sourceType: 'bootstrap');
        }, attempts: 5);
    }

    public function appointOsa(User $user, User $actor): AdminAssignment
    {
        return DB::transaction(function () use ($user, $actor): AdminAssignment {
            $this->lockOsaRole();

            if (! $actor->fresh()?->hasEffectiveOsaAuthority()) {
                throw ValidationException::withMessages(['osa' => 'Only OSA staff can appoint OSA staff.']);
            }

            return $this->assignOsa($user, $actor);
        }, attempts: 5);
    }

    private function assignOsa(User $user, User $actor, ?string $sourceType = null): AdminAssignment
    {
        return $this->createAssignment(
            user: $user,
            roleName: self::OSA_ROLE,
            organization: null,
            college: null,
            academicYear: self::INSTITUTIONAL_TERM,
            termStart: null,
            termEnd: null,
            positionTitle: null,
            approvedBy: $actor,
            isPrimaryAdmin: false,
            sourceType: $sourceType,
        );
    }

    public function appointInstitutional(
        User $user,
        string $roleName,
        SchoolYear $schoolYear,
        Organization|Department|College|null $scope,
        User $actor,
    ): AdminAssignment {
        $scopeColumn = self::INSTITUTIONAL_APPOINTMENTS[$roleName] ?? null;
        $actualColumn = match (true) {
            $scope instanceof Organization => 'organization_id',
            $scope instanceof Department => 'department_id',
            $scope instanceof College => 'college_id',
            default => null,
        };

        if (! array_key_exists($roleName, self::INSTITUTIONAL_APPOINTMENTS) || $scopeColumn !== $actualColumn) {
            throw ValidationException::withMessages(['appointment_role' => 'Select an institutional role and its matching scope.']);
        }

        self::assertInstitutionalAccount($user, 'appointment_email');

        return DB::transaction(function () use ($user, $roleName, $schoolYear, $scope, $actor, $scopeColumn): AdminAssignment {
            $schoolYear = SchoolYear::query()->lockForUpdate()->findOrFail($schoolYear->id);

            if (! $actor->fresh()?->hasEffectiveOsaAuthority()) {
                throw ValidationException::withMessages(['appointment_role' => 'Only OSA staff can appoint institutional approvers.']);
            }

            $isSecurity = $roleName === 'Chief Security';

            if (! $user->hasRole('Faculty') && ! ($isSecurity && $user->hasRole('Chief Security'))) {
                throw ValidationException::withMessages([
                    'appointment_email' => $isSecurity
                        ? 'Select an existing Faculty or Chief Security account.'
                        : 'Select an existing Faculty account.',
                ]);
            }

            if ($isSecurity && $user->hasRole(self::OSA_ROLE)) {
                throw ValidationException::withMessages(['appointment_email' => 'Chief Security and OSA must use separate accounts.']);
            }

            if ($schoolYear->status === SchoolYear::STATUS_CLOSED) {
                throw ValidationException::withMessages(['appointment_year' => 'Select an active or draft School Year.']);
            }

            $current = AdminAssignment::query()
                ->where('role_name', $roleName)
                ->where('school_year_id', $schoolYear->id)
                ->where('status', AdminAssignment::STATUS_ACTIVE)
                ->where('is_primary_admin', true)
                ->when(
                    $scopeColumn,
                    fn (Builder $query) => $query->where($scopeColumn, $scope?->id),
                    fn (Builder $query) => $query->whereNull(['organization_id', 'department_id', 'college_id']),
                )
                ->get();

            if ($current->count() === 1
                && $current->first()->user_id === $user->id
                && $current->first()->source_type === AdminAssignment::SOURCE_OSA_DESIGNATION) {
                return $current->first();
            }

            foreach ($current as $previous) {
                $this->revokeAssignment($previous, $actor, 'Replaced by a new institutional appointment.');
            }

            $assignment = AdminAssignment::create([
                'user_id' => $user->id,
                'role_name' => $roleName,
                'organization_id' => $scope instanceof Organization ? $scope->id : null,
                'department_id' => $scope instanceof Department ? $scope->id : null,
                'college_id' => $scope instanceof College ? $scope->id : null,
                'school_year_id' => $schoolYear->id,
                'academic_year' => $schoolYear->label,
                'source_type' => AdminAssignment::SOURCE_OSA_DESIGNATION,
                'status' => AdminAssignment::STATUS_ACTIVE,
                'is_primary_admin' => true,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            $this->syncUserProjection($user->fresh());

            AuditLog::create([
                'target_id' => $assignment->id,
                'admin_id' => $actor->id,
                'action' => 'create-admin-assignment',
                'details' => $assignment->only([
                    'user_id', 'role_name', 'organization_id', 'department_id', 'college_id',
                    'school_year_id', 'academic_year', 'source_type', 'is_primary_admin',
                ]) + ['replaced_assignment_ids' => $current->modelKeys()],
            ]);

            return $assignment;
        }, attempts: 5);
    }

    public function revokeInstitutional(AdminAssignment $assignment, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($assignment, $actor, $reason): void {
            SchoolYear::query()->lockForUpdate()->find($assignment->school_year_id);
            $assignment->refresh();

            abort_unless($assignment->source_type === AdminAssignment::SOURCE_OSA_DESIGNATION, 404);
            abort_unless($actor->fresh()?->hasEffectiveOsaAuthority(), 403);

            if ($assignment->status === AdminAssignment::STATUS_ACTIVE) {
                $this->revokeAssignment($assignment, $actor, $reason);
            }
        }, attempts: 5);
    }

    public function createAssignment(
        User $user,
        string $roleName,
        ?Organization $organization,
        ?College $college,
        string $academicYear,
        ?string $termStart,
        ?string $termEnd,
        ?string $positionTitle,
        User $approvedBy,
        bool $isPrimaryAdmin = true,
        ?Department $department = null,
        ?string $sourceType = null,
    ): AdminAssignment {
        $this->assertAdminRole($roleName);
        self::assertInstitutionalAccount($user, $roleName === self::OSA_ROLE ? 'osa_email' : 'email');

        return DB::transaction(function () use (
            $user,
            $roleName,
            $organization,
            $college,
            $academicYear,
            $termStart,
            $termEnd,
            $positionTitle,
            $approvedBy,
            $isPrimaryAdmin,
            $department,
            $sourceType,
        ) {
            if ($roleName === self::OSA_ROLE) {
                $this->lockOsaRole();
                $active = $this->activeOsaAssignments();

                if ($sourceType === 'bootstrap' ? $active->exists() : $active->where('user_id', $user->id)->exists()) {
                    throw ValidationException::withMessages(['osa' => 'An active OSA assignment already exists.']);
                }
            }

            $schoolYear = SchoolYear::firstWhere('label', $academicYear);

            if ($roleName === 'Venue Custodian') {
                [$termStart, $termEnd] = $this->prepareCustodianAssignment($user, $schoolYear, $termStart, $termEnd);
                $isPrimaryAdmin = false;
            } else {
                $schoolYear = in_array($academicYear, [self::INSTITUTIONAL_TERM, AdminAssignment::YEAR_UNASSIGNED], true)
                    ? null
                    : ($schoolYear ?? SchoolYear::active());

                if ($isPrimaryAdmin) {
                    $this->assertPrimarySlotAvailable($roleName, $organization, $college, $academicYear);
                }
            }

            $assignment = AdminAssignment::create([
                'user_id' => $user->id,
                'role_name' => $roleName,
                'organization_id' => $organization?->id,
                'college_id' => $college?->id ?: $organization?->college_id,
                'department_id' => $roleName === self::OSA_ROLE ? null : ($department?->id ?: ($organization?->department_id ?: $user->department_id)),
                'school_year_id' => $schoolYear?->id,
                'academic_year' => $academicYear,
                'term_start' => $termStart,
                'term_end' => $termEnd,
                'position_title' => $positionTitle,
                'source_type' => $sourceType,
                'status' => AdminAssignment::STATUS_ACTIVE,
                'is_primary_admin' => $isPrimaryAdmin,
                'approved_by' => $approvedBy->id,
                'approved_at' => now(),
            ]);

            $this->syncUserProjection($user->fresh());

            AuditLog::create([
                'target_id' => $assignment->id,
                'admin_id' => $approvedBy->id,
                'action' => 'create-admin-assignment',
                'details' => [
                    'user_id' => $user->id,
                    'role_name' => $roleName,
                    'organization_id' => $assignment->organization_id,
                    'college_id' => $assignment->college_id,
                    'academic_year' => $academicYear,
                    'source_type' => $sourceType,
                    'is_primary_admin' => $isPrimaryAdmin,
                ],
            ]);

            return $assignment;
        });
    }

    /** Validate a custodian grant while holding the target user's lock in the caller's transaction. */
    public function prepareCustodianAssignment(User $user, ?SchoolYear $schoolYear, ?string $termStart, ?string $termEnd, string $personField = 'email'): array
    {
        if (! $schoolYear) {
            throw ValidationException::withMessages(['academic_year' => 'Select an existing School Year for the Custodian assignment.']);
        }

        $start = $termStart === null ? $schoolYear->authorityStartsOn() : Carbon::parse($termStart)->startOfDay();
        $end = $termEnd === null ? $schoolYear->ends_on : Carbon::parse($termEnd)->startOfDay();
        $errors = [];

        if ($start->lt($schoolYear->authorityStartsOn())) {
            $errors['term_start'] = 'The term start must be on or after the School Year starts.';
        }
        if ($end->gt($schoolYear->ends_on)) {
            $errors['term_end'] = 'The term end must be on or before the School Year ends.';
        } elseif ($end->lt($start)) {
            $errors['term_end'] = 'The term end must be on or after the term start.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        User::whereKey($user->id)->lockForUpdate()->firstOrFail();

        if (AdminAssignment::query()
            ->where('user_id', $user->id)
            ->where('role_name', 'Venue Custodian')
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->where(fn (Builder $query) => $query->where('school_year_id', $schoolYear->id)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('school_year_id')->where('academic_year', $schoolYear->label)))
            ->exists()) {
            throw ValidationException::withMessages([$personField => 'This person already has an active Venue Custodian assignment for this School Year.']);
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    public function revokeAssignment(AdminAssignment $assignment, User $revokedBy, ?string $reason = null): void
    {
        DB::transaction(function () use ($assignment, $revokedBy, $reason) {
            if ($assignment->role_name === self::OSA_ROLE) {
                $this->lockOsaRole();
                $assignment->refresh();

                if ($assignment->status !== AdminAssignment::STATUS_ACTIVE || ! $revokedBy->fresh()?->hasEffectiveOsaAuthority()) {
                    throw ValidationException::withMessages(['osa' => 'Only OSA staff can revoke active OSA assignments.']);
                }

                if ($this->activeOsaAssignments()->whereKeyNot($assignment->id)->doesntExist()) {
                    throw ValidationException::withMessages(['osa' => 'The last active OSA assignment cannot be revoked.']);
                }
            }

            $assignment->update([
                'status' => AdminAssignment::STATUS_REVOKED,
                'revoked_by' => $revokedBy->id,
                'revoked_at' => now(),
                'revocation_reason' => $reason,
            ]);

            if (in_array($assignment->role_name, ['Department Chairperson', 'College Dean', 'Chief Security', 'Venue Custodian'], true)) {
                app(ProposalWorkflowTaskService::class)->pauseIneligibleApproverTasks($assignment->user_id);
            }

            $this->syncUserProjection($assignment->user->fresh());

            AuditLog::create([
                'target_id' => $assignment->id,
                'admin_id' => $revokedBy->id,
                'action' => 'revoke-admin-assignment',
                'details' => [
                    'user_id' => $assignment->user_id,
                    'role_name' => $assignment->role_name,
                    'reason' => $reason,
                ],
            ]);
        });
    }

    public function expireAssignment(AdminAssignment $assignment, User $expiredBy): void
    {
        if ($assignment->role_name === self::OSA_ROLE) {
            throw ValidationException::withMessages(['osa' => 'Use Revoke OSA to end an OSA assignment.']);
        }

        DB::transaction(function () use ($assignment, $expiredBy) {
            $assignment->update(['status' => AdminAssignment::STATUS_EXPIRED]);

            if (in_array($assignment->role_name, ['Department Chairperson', 'College Dean', 'Chief Security', 'Venue Custodian'], true)) {
                app(ProposalWorkflowTaskService::class)->pauseIneligibleApproverTasks($assignment->user_id);
            }

            $this->syncUserProjection($assignment->user->fresh());

            AuditLog::create([
                'target_id' => $assignment->id,
                'admin_id' => $expiredBy->id,
                'action' => 'expire-admin-assignment',
                'details' => [
                    'user_id' => $assignment->user_id,
                    'role_name' => $assignment->role_name,
                ],
            ]);
        });
    }

    public function syncUserProjection(User $user): void
    {
        $activeAssignments = $user->adminAssignments()
            ->where(fn (Builder $query) => $query->currentlyEffective()
                // Keep the permission projection ready for ordinary assignments scheduled to start later.
                ->orWhere(fn (Builder $scheduled) => $scheduled
                    ->where('status', AdminAssignment::STATUS_ACTIVE)
                    ->whereDate('term_start', '>', today())
                    ->where(fn (Builder $term) => $term->whereNull('term_end')->orWhereColumn('term_end', '>=', 'term_start'))
                    ->whereNotIn('role_name', [self::OSA_ROLE, 'Venue Custodian'])
                    ->where(fn (Builder $source) => $source->whereNull('source_type')
                        ->orWhere('source_type', '!=', AdminAssignment::SOURCE_OSA_OVERRIDE))))
            ->orderByDesc('is_primary_admin')
            ->orderByDesc('approved_at')
            ->get();

        foreach (self::ADMIN_ROLES as $roleName) {
            if ($activeAssignments->contains('role_name', $roleName)) {
                $user->assignRole($roleName);
            } elseif ($user->hasRole($roleName)) {
                $user->removeRole($roleName);
            }
        }

        $user->unsetRelation('roles');
    }

    private function lockOsaRole(): void
    {
        // The role row exists even before the first assignment, so bootstrap and succession share a lock.
        if (! Role::where('name', self::OSA_ROLE)->where('guard_name', 'web')->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['osa' => 'The OSA role must be configured before provisioning OSA staff.']);
        }
    }

    public function activeOsaAssignments(): Builder
    {
        return AdminAssignment::query()->effectiveOsa();
    }

    private function assertAdminRole(string $roleName): void
    {
        if (! in_array($roleName, self::ADMIN_ROLES, true)) {
            throw ValidationException::withMessages(['role_name' => 'Invalid administrative role.']);
        }
    }

    private function assertPrimarySlotAvailable(string $roleName, ?Organization $organization, ?College $college, string $academicYear): void
    {
        $exists = AdminAssignment::query()
            ->where('role_name', $roleName)
            ->where('academic_year', $academicYear)
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->where('is_primary_admin', true)
            ->where('organization_id', $organization?->id)
            ->where('college_id', $college?->id ?: $organization?->college_id)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'is_primary_admin' => 'An active primary admin already exists for this role and scope in the selected academic year.',
            ]);
        }
    }
}
