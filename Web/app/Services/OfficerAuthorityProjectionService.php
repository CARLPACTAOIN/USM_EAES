<?php

namespace App\Services;

use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OfficerAuthorityProjectionService
{
    public function __construct(private readonly AdminAssignmentService $assignments) {}

    public function synchronize(OrganizationOfficerRoster $roster, User $approvedBy): void
    {
        DB::transaction(function () use ($roster, $approvedBy): void {
            $roster->load(['organization', 'schoolYear', 'officers.user']);

            $authorityOfficers = $roster->officers
                ->where('status', OrganizationOfficer::STATUS_ACTIVE)
                ->whereIn('position_key', [
                    OrganizationOfficer::POSITION_PRESIDENT,
                    OrganizationOfficer::POSITION_SECRETARY,
                ]);
            $sourceIds = $authorityOfficers->pluck('id');

            $staleAssignments = AdminAssignment::query()
                ->where('source_type', AdminAssignment::SOURCE_VERIFIED_OFFICER)
                ->where('organization_id', $roster->organization_id)
                ->where('school_year_id', $roster->school_year_id)
                ->where('status', AdminAssignment::STATUS_ACTIVE)
                ->when($sourceIds->isNotEmpty(), fn ($query) => $query->whereNotIn('source_id', $sourceIds))
                ->get();

            foreach ($staleAssignments as $staleAssignment) {
                $this->revoke($staleAssignment, $approvedBy, 'Officer record is no longer active.');
                $this->audit($staleAssignment, $roster, $approvedBy, 'revoke-officer-authority');
            }

            $legacyAssignments = AdminAssignment::query()
                ->where('organization_id', $roster->organization_id)
                ->where('academic_year', $roster->schoolYear->label)
                ->where('status', AdminAssignment::STATUS_ACTIVE)
                ->whereNull('source_type')
                ->where(function ($query): void {
                    $query->where('is_primary_admin', true)
                        ->orWhereIn('position_title', ['President', 'Secretary']);
                })
                ->get();

            foreach ($legacyAssignments as $legacyAssignment) {
                $legacyAssignment->update([
                    'status' => AdminAssignment::STATUS_EXPIRED,
                    'revoked_by' => $approvedBy->id,
                    'revoked_at' => now(),
                    'revocation_reason' => 'Superseded by verified Officer Roster authority.',
                ]);
                $this->audit($legacyAssignment, $roster, $approvedBy, 'revoke-officer-authority');
            }

            foreach ($authorityOfficers as $officer) {
                $assignment = AdminAssignment::query()->firstOrNew(
                    [
                        'source_type' => AdminAssignment::SOURCE_VERIFIED_OFFICER,
                        'source_id' => $officer->id,
                    ]
                );
                $granted = ! $assignment->exists || $assignment->status !== AdminAssignment::STATUS_ACTIVE;
                $assignment->fill([
                    'user_id' => $officer->user_id,
                    'role_name' => $this->roleNameFor($roster),
                    'organization_id' => $roster->organization_id,
                    'college_id' => $roster->organization->college_id,
                    'department_id' => $roster->organization->department_id,
                    'school_year_id' => $roster->school_year_id,
                    'academic_year' => $roster->schoolYear->label,
                    'term_start' => $officer->effective_start ?? $roster->schoolYear->starts_on,
                    // The School Year lifecycle governs an open-ended officer term, including rollover.
                    'term_end' => $officer->effective_end,
                    'position_title' => $officer->position_title,
                    'status' => AdminAssignment::STATUS_ACTIVE,
                    'is_primary_admin' => $officer->position_key === OrganizationOfficer::POSITION_PRESIDENT,
                    'revoked_by' => null,
                    'revoked_at' => null,
                    'revocation_reason' => null,
                ]);

                if ($granted) {
                    $assignment->approved_by = $approvedBy->id;
                    $assignment->approved_at = now();
                }

                $assignment->save();

                if ($granted) {
                    $this->audit($assignment, $roster, $approvedBy, 'grant-officer-authority');
                }

                $this->assignments->syncUserProjection($assignment->user);
            }

            // PRD 1.3: outgoing officers keep authority only until the incoming roster is adviser-verified (F-086).
            $outgoingAssignments = collect();
            $activeYear = SchoolYear::active();
            if ($activeYear && SchoolYear::incomingDuringTransition()?->id === $roster->school_year_id) {
                $outgoingAssignments = AdminAssignment::query()
                    ->where('source_type', AdminAssignment::SOURCE_VERIFIED_OFFICER)
                    ->where('organization_id', $roster->organization_id)
                    ->where('school_year_id', $activeYear->id)
                    ->where('status', AdminAssignment::STATUS_ACTIVE)
                    ->get();

                foreach ($outgoingAssignments as $outgoingAssignment) {
                    $outgoingAssignment->update([
                        'status' => AdminAssignment::STATUS_EXPIRED,
                        'revoked_by' => $approvedBy->id,
                        'revoked_at' => now(),
                        'revocation_reason' => 'Incoming officers were verified during the School Year transition.',
                    ]);
                    $this->audit($outgoingAssignment, $roster, $approvedBy, 'end-outgoing-officer-authority');
                }
            }

            foreach ($staleAssignments->merge($legacyAssignments)->merge($outgoingAssignments)->pluck('user')->filter()->unique('id') as $user) {
                $this->assignments->syncUserProjection($user->fresh());
            }
        });
    }

    private function audit(AdminAssignment $assignment, OrganizationOfficerRoster $roster, User $actor, string $action): void
    {
        AuditLog::create([
            'target_id' => $assignment->id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => [
                ...$assignment->only(['user_id', 'role_name', 'status', 'source_id', 'revocation_reason']),
                'organization_id' => $roster->organization_id,
                'school_year_id' => $roster->school_year_id,
                'officer_roster_id' => $roster->id,
            ],
        ]);
    }

    private function revoke(AdminAssignment $assignment, User $revokedBy, string $reason): void
    {
        $assignment->update([
            'status' => AdminAssignment::STATUS_REVOKED,
            'revoked_by' => $revokedBy->id,
            'revoked_at' => now(),
            'revocation_reason' => $reason,
        ]);
    }

    private function roleNameFor(OrganizationOfficerRoster $roster): string
    {
        return match ($roster->organization->type) {
            'usg' => 'USG Admin',
            'lsg' => 'LSG Admin',
            'academic_unit' => 'Academic Unit Admin',
            'administrative_office' => 'Office Event Admin',
            'hr_unit' => 'HR Admin',
            default => 'Society Admin',
        };
    }
}
