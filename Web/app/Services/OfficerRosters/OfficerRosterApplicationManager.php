<?php

namespace App\Services\OfficerRosters;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Models\User;
use App\Notifications\EventWorkflowNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfficerRosterApplicationManager
{
    public function __construct(
        private readonly OfficerRosterAuthorization $authorization,
        private readonly OfficerRosterEvidenceHandler $evidence,
        private readonly OfficerRosterOfficerSynchronizer $officers
    ) {}

    /**
     * @param  array{officers?: array<int, array{user_id: string, position_key: string, position_title?: ?string}>, attestation_text?: ?string}  $data
     */
    public function saveDraft(
        Organization $organization,
        SchoolYear $schoolYear,
        array $data,
        User $actor,
        ?UploadedFile $evidenceFile = null
    ): OrganizationOfficerRoster {
        return DB::transaction(function () use ($organization, $schoolYear, $data, $actor, $evidenceFile): OrganizationOfficerRoster {
            $schoolYear = SchoolYear::query()->lockForUpdate()->findOrFail($schoolYear->id);
            $this->authorization->authorizePreparer($actor, $organization, $schoolYear);
            $this->authorization->assertSchoolYearOpen($schoolYear);
            $roster = $this->editableRoster($organization, $schoolYear, $actor);

            if (array_key_exists('attestation_text', $data)) {
                $roster->attestation_text = $data['attestation_text'];
            }

            $roster->save();

            if (isset($data['officers']) && is_array($data['officers'])) {
                $this->officers->syncOfficers($roster, $organization, $data['officers']);
            }

            if ($evidenceFile) {
                $this->evidence->applyRosterEvidence($roster, $evidenceFile);
                $roster->save();
            }

            $this->audit($roster, $actor, 'save-officer-roster-draft');

            return $roster->load('officers.user');
        });
    }

    /**
     * @param  array{officers?: array<int, array{user_id: string, position_key: string, position_title?: ?string}>, attestation_text?: ?string}  $data
     */
    public function submit(
        Organization $organization,
        SchoolYear $schoolYear,
        array $data,
        User $actor,
        ?UploadedFile $evidenceFile = null
    ): OrganizationOfficerRoster {
        return DB::transaction(function () use ($organization, $schoolYear, $data, $actor, $evidenceFile): OrganizationOfficerRoster {
            $schoolYear = SchoolYear::query()->lockForUpdate()->findOrFail($schoolYear->id);
            $this->authorization->authorizePreparer($actor, $organization, $schoolYear);
            $this->authorization->assertSchoolYearOpen($schoolYear);
            $roster = $this->editableRoster($organization, $schoolYear, $actor);

            if (array_key_exists('attestation_text', $data)) {
                $roster->attestation_text = $data['attestation_text'];
            }

            $officersList = $data['officers'] ?? null;
            if ($officersList !== null && is_array($officersList)) {
                $roster->save();
                $this->officers->syncOfficers($roster, $organization, $officersList);
            } else {
                $roster->loadMissing('officers.user');
                $this->officers->validateExistingOfficers($roster, $organization);
            }

            if (! $evidenceFile && empty($roster->evidence_file_path) && empty($roster->attestation_text)) {
                throw ValidationException::withMessages([
                    'evidence' => 'Supporting evidence file or official attestation statement is required prior to submission.',
                ]);
            }

            $this->officers->assertCompleteRoster($roster->load('officers'));
            $this->evidence->applyRosterEvidence($roster, $evidenceFile);

            $roster->status = OrganizationOfficerRoster::STATUS_SUBMITTED;
            $roster->submitted_by = $actor->id;
            $roster->submitted_at = now();
            $roster->save();
            $this->audit($roster, $actor, 'submit-officer-roster');

            // Tell the designated Adviser a roster is waiting for verification (walkthrough F-085).
            $this->authorization->designatedAdviser($organization, $schoolYear)?->notify(new EventWorkflowNotification([
                'notification_key' => 'officer-roster-submitted:'.$roster->id.':'.$roster->submitted_at->timestamp,
                'kind' => 'officer-roster-submitted',
                'title' => 'Officer roster ready for verification',
                'body' => ($organization->acronym ?: $organization->name).' submitted its '.$schoolYear->label.' officer roster.',
                'action_label' => 'Review roster',
                'action_url' => route('dashboard.officer-roster-workspace.show', $schoolYear->status === SchoolYear::STATUS_ACTIVE
                    ? [$organization]
                    : [$organization, 'school_year' => $schoolYear->id]),
                'severity' => 'info',
                'needs_action' => true,
            ]));

            return $roster->load('officers.user');
        });
    }

    private function audit(OrganizationOfficerRoster $roster, User $actor, string $action): void
    {
        AuditLog::create([
            'target_id' => $roster->id,
            'admin_id' => $actor->id,
            'action' => $action,
            'details' => $roster->only(['organization_id', 'school_year_id', 'status']),
        ]);
    }

    private function editableRoster(
        Organization $organization,
        SchoolYear $schoolYear,
        User $actor
    ): OrganizationOfficerRoster {
        $roster = OrganizationOfficerRoster::query()->lockForUpdate()->firstOrNew([
            'organization_id' => $organization->id,
            'school_year_id' => $schoolYear->id,
        ]);

        if ($roster->exists && ! $roster->isEditable()) {
            throw ValidationException::withMessages([
                'roster' => 'This roster has already been submitted and cannot be modified.',
            ]);
        }

        if (! $roster->exists) {
            $roster->created_by = $actor->id;
            $roster->status = OrganizationOfficerRoster::STATUS_DRAFT;
        }

        return $roster;
    }
}
