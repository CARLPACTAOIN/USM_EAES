<?php

namespace App\Services\OfficerRosters;

use App\Models\AuditLog;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\OfficerAuthorityProjectionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfficerRosterVerificationManager
{
    public function __construct(
        private readonly OfficerRosterAuthorization $authorization,
        private readonly OfficerRosterOfficerSynchronizer $officers,
        private readonly OfficerAuthorityProjectionService $authorityProjections
    ) {}

    public function verifyRoster(OrganizationOfficerRoster $roster, User $adviser, ?string $remarks = null): OrganizationOfficerRoster
    {
        return DB::transaction(function () use ($roster, $adviser, $remarks): OrganizationOfficerRoster {
            $roster = $this->lockSubmittedRoster($roster, $adviser);
            $this->authorization->assertSchoolYearOpen($roster->schoolYear);
            $roster->load('officers.user');
            $this->officers->assertCompleteRoster($roster);
            $this->officers->validateExistingOfficers($roster, $roster->organization);

            $previousVerifiedRosters = OrganizationOfficerRoster::query()
                ->where('organization_id', $roster->organization_id)
                ->where('school_year_id', $roster->school_year_id)
                ->where('id', '!=', $roster->id)
                ->where('status', OrganizationOfficerRoster::STATUS_VERIFIED)
                ->get();

            foreach ($previousVerifiedRosters as $previousRoster) {
                $previousRoster->update(['status' => OrganizationOfficerRoster::STATUS_SUPERSEDED]);
                $previousRoster->officers()->where('status', OrganizationOfficer::STATUS_ACTIVE)->update([
                    'status' => OrganizationOfficer::STATUS_EXPIRED,
                    'effective_end' => now()->toDateString(),
                ]);
            }

            $roster->status = OrganizationOfficerRoster::STATUS_VERIFIED;
            $roster->verified_by = $adviser->id;
            $roster->verified_at = now();
            $roster->verification_remarks = $remarks;
            $roster->rejection_remarks = null;
            $roster->save();

            foreach ($roster->officers as $officer) {
                if ($officer->status === OrganizationOfficer::STATUS_ACTIVE && ! $officer->effective_start) {
                    $officer->effective_start = now()->toDateString();
                    $officer->save();
                }
            }

            $this->projectOfficerAuthority($roster, $adviser);

            AuditLog::create([
                'target_id' => $roster->id,
                'admin_id' => $adviser->id,
                'action' => 'verify-officer-roster',
                'details' => [
                    'organization_id' => $roster->organization_id,
                    'school_year_id' => $roster->school_year_id,
                    'remarks' => $remarks,
                ],
            ]);

            return $roster->load(['officers.user', 'verifiedBy', 'submittedBy']);
        });
    }

    public function requestChanges(OrganizationOfficerRoster $roster, User $adviser, string $remarks): OrganizationOfficerRoster
    {
        return DB::transaction(function () use ($roster, $adviser, $remarks): OrganizationOfficerRoster {
            $roster = $this->lockSubmittedRoster($roster, $adviser);

            if (trim($remarks) === '') {
                throw ValidationException::withMessages([
                    'remarks' => 'Remarks are required when requesting changes on an officer roster.',
                ]);
            }

            $roster->status = OrganizationOfficerRoster::STATUS_CHANGES_REQUESTED;
            $roster->rejection_remarks = $remarks;
            $roster->save();

            AuditLog::create([
                'target_id' => $roster->id,
                'admin_id' => $adviser->id,
                'action' => 'request-changes-officer-roster',
                'details' => [
                    'organization_id' => $roster->organization_id,
                    'school_year_id' => $roster->school_year_id,
                    'remarks' => $remarks,
                ],
            ]);

            return $roster->load(['officers.user', 'verifiedBy', 'submittedBy']);
        });
    }

    private function lockSubmittedRoster(OrganizationOfficerRoster $roster, User $actor): OrganizationOfficerRoster
    {
        SchoolYear::query()->lockForUpdate()->findOrFail($roster->school_year_id);
        $roster = OrganizationOfficerRoster::query()->lockForUpdate()->findOrFail($roster->id);
        $this->authorization->authorizeAdviser($actor, $roster);

        if (! $roster->isSubmitted()) {
            throw ValidationException::withMessages(['roster' => 'Only submitted officer rosters can be reviewed.']);
        }

        return $roster;
    }

    public function projectOfficerAuthority(OrganizationOfficerRoster $roster, User $adviser): void
    {
        $this->authorityProjections->synchronize($roster, $adviser);
    }
}
