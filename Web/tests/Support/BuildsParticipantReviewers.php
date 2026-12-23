<?php

namespace Tests\Support;

use App\Models\AdminAssignment;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\ProposalWorkflowTaskService;

trait BuildsParticipantReviewers
{
    protected function participantReviewers(Organization $organization, SchoolYear $year, User $president, ?User $secretary = null): array
    {
        $adviser = User::factory()->create(['user_type' => 'faculty']);
        $adviser->assignRole('Faculty');
        $roster = OrganizationOfficerRoster::create([
            'organization_id' => $organization->id,
            'school_year_id' => $year->id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
            'verified_by' => $adviser->id,
            'verified_at' => now(),
        ]);
        foreach ([
            OrganizationOfficer::POSITION_PRESIDENT => $president,
            OrganizationOfficer::POSITION_ADVISER => $adviser,
            OrganizationOfficer::POSITION_SECRETARY => $secretary,
        ] as $position => $user) {
            if ($user) {
                OrganizationOfficer::create([
                    'officer_roster_id' => $roster->id,
                    'user_id' => $user->id,
                    'position_key' => $position,
                    'position_title' => ucfirst($position),
                    'status' => OrganizationOfficer::STATUS_ACTIVE,
                ]);
            }
        }

        $dean = User::factory()->create(['user_type' => 'faculty']);
        $this->appointTestReviewer($dean, 'College Dean', $year, ['college_id' => $organization->college_id]);
        $chair = null;
        if ($organization->department_id) {
            $chair = User::factory()->create(['user_type' => 'faculty']);
            $this->appointTestReviewer($chair, 'Department Chairperson', $year, [
                'department_id' => $organization->department_id,
                'college_id' => $organization->college_id,
            ]);
        }

        return compact('adviser', 'dean', 'chair', 'roster');
    }

    protected function appointTestReviewer(User $user, string $role, SchoolYear $year, array $scope = []): void
    {
        $user->assignRole($role);
        AdminAssignment::create($scope + [
            'user_id' => $user->id,
            'role_name' => $role,
            'source_type' => AdminAssignment::SOURCE_OSA_DESIGNATION,
            'position_title' => $role,
            'school_year_id' => $year->id,
            'academic_year' => $year->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => true,
            'approved_at' => now(),
        ]);
    }

    protected function approveParticipantReviewsBeforeOsa(ProposalWorkflowRun $run): ProposalWorkflowTask
    {
        $service = app(ProposalWorkflowTaskService::class);
        foreach ($run->tasks()->where('assigned_role', '!=', 'osa')->get() as $task) {
            if ($task->refresh()->status === ProposalWorkflowTask::STATUS_AVAILABLE) {
                $service->decide($task, $task->assignedUser, ProposalWorkflowTask::DECISION_APPROVED, 'Reviewed before the event started.');
            }
        }

        return $run->tasks()->where('assigned_role', 'osa')->sole();
    }
}
