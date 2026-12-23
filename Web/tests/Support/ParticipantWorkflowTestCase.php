<?php

namespace Tests\Support;

use App\Models\CanonicalPpaPacket;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventParticipationScope;
use App\Models\EventPermitVersion;
use App\Models\Organization;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\EventPermitService;
use App\Services\ParticipantPpaPacketService;
use App\Services\ParticipationScopeService;
use App\Services\ProposalWorkflowTaskService;
use App\Support\EvaluationQuestions;
use App\Support\EventEvaluationForm;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class ParticipantWorkflowTestCase extends TestCase
{
    use BuildsParticipantReviewers, RefreshDatabase;

    protected SchoolYear $year;

    protected User $osa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->seed(RolePermissionSeeder::class);
        $this->year = SchoolYear::factory()->create([
            'status' => SchoolYear::STATUS_ACTIVE,
            'starts_on' => today()->subMonth(),
            'ends_on' => today()->addMonths(8),
        ]);
        $this->osa = app(AdminAssignmentService::class)->bootstrapOsa('osa.review@usm.edu.ph', 'Participant Review OSA')->user;
    }

    protected function createParticipantContext(string $type = 'lsg', bool $withReviewers = true): array
    {
        $college = College::factory()->create();
        $department = $type === 'society' ? Department::factory()->for($college)->create() : null;
        $organization = Organization::create([
            'name' => 'Participating Organization',
            'acronym' => 'PART',
            'status' => 'active',
            'type' => $type,
            'college_id' => $college->id,
            'department_id' => $department?->id,
        ]);
        $organizer = Organization::create(['type' => 'usg', 'name' => 'Parent Organizer', 'acronym' => 'PARENT', 'status' => 'active']);
        $event = Event::factory()->for($organizer)->create([
            'school_year_id' => $this->year->id,
            'status' => Event::STATUS_SUBMITTED,
            'location_type' => 'online',
            'location_details' => 'Initial meeting platform',
        ]);
        $organizerScope = app(ParticipationScopeService::class)->ensureOrganizerScope($event);
        $scope = EventParticipationScope::create([
            'event_id' => $event->id,
            'parent_scope_id' => $organizerScope->id,
            'school_year_id' => $this->year->id,
            'organization_id' => $organization->id,
            'college_id' => $college->id,
            'department_id' => $department?->id,
            'participant_type' => $type,
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'ppa_required' => true,
            'capture_mode' => 'self_scanning',
            'participant_name_snapshot' => $organization->name,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
        $president = $this->participantAdmin($organization, 'President');
        $secretary = $this->participantAdmin($organization, 'Secretary');
        $reviewers = $withReviewers ? $this->participantReviewers($organization, $this->year, $president, $secretary) : [];

        return compact('event', 'organizer', 'scope', 'organization', 'president', 'secretary') + $reviewers;
    }

    protected function participantAdmin(Organization $organization, string $position): User
    {
        $user = User::factory()->create();
        app(AdminAssignmentService::class)->createAssignment(
            user: $user,
            roleName: match ($organization->type) {
                'lsg' => 'LSG Admin',
                'usg' => 'USG Admin',
                default => 'Society Admin',
            },
            organization: $organization,
            college: $organization->college,
            academicYear: $this->year->label,
            termStart: $this->year->starts_on->toDateString(),
            termEnd: $this->year->ends_on->toDateString(),
            positionTitle: $position,
            approvedBy: $user,
            isPrimaryAdmin: $position === 'President',
        );

        return $user;
    }

    protected function participantData(User $actor): array
    {
        return [
            'proponent_name' => $actor->name,
            'proponent_position' => 'Organization officer',
            'proponent_email' => $actor->email,
            'delegate_count' => 8,
            'source_of_fund' => 'Organization funds',
            'budget_cost' => 0,
        ];
    }

    protected function prepareParent(array $fixture): User
    {
        ['event' => $event, 'organizer' => $organization] = $fixture;
        $actor = $this->participantAdmin($organization, 'President');
        $this->participantReviewers($organization, $this->year, $actor);
        $this->appointTestReviewer(User::factory()->create(), 'Chief Security', $this->year);
        $event->update(['status' => Event::STATUS_DRAFT, 'proponent_user_id' => $actor->id]);
        EventDay::create([
            'event_id' => $event->id, 'day_number' => 1, 'date' => $event->start_date,
            'start_time' => '08:00', 'end_time' => '12:00',
        ]);
        CanonicalPpaPacket::factory()->for($event)->create([
            'title' => $event->title,
            'proponent_contact_number' => '09170000000',
            'location_type' => $event->location_type,
            'location_details' => $event->location_details,
            'budget_cost' => 1500,
            'rationale' => 'Coordinate an inter-organization workshop.',
            'general_objective' => 'Provide a shared workshop.',
            'methodology' => 'Training and guided practice.',
            'expected_output' => 'Completed practice.',
            'beneficiaries' => 'Student participants.',
            'program_activities' => [[
                'date' => $event->start_date->toDateString(),
                'start_time' => '08:00', 'end_time' => '12:00', 'session_name' => 'Workshop',
                'activity' => 'Training', 'person_in_charge' => $actor->name,
            ]],
            'budget_breakdown' => [['item' => 'Materials', 'amount' => '1500.00']],
        ]);
        EventEvaluationForm::createForEvent($event, $actor, EvaluationQuestions::defaultSchema(), 'Evaluation');

        return $actor;
    }

    protected function approveParent(Event $event, User $organizer): EventPermitVersion
    {
        return $this->finishParentReviews(app(EventPermitService::class)->submit($event->fresh(), $organizer));
    }

    protected function finishParentReviews(Event $event): EventPermitVersion
    {
        $tasks = app(ProposalWorkflowTaskService::class);
        foreach ($event->workflowRun->tasks()->get() as $task) {
            if ($task->refresh()->status === 'available') {
                $tasks->decide($task, $task->assignedUser, 'approved');
            }
        }

        return $event->currentPermitVersion()->firstOrFail();
    }

    protected function approveParticipant(array $fixture): void
    {
        ['scope' => $scope, 'president' => $president] = $fixture;
        app(ParticipantPpaPacketService::class)->submitPacket($scope->fresh(), $president, $this->participantData($president));
        $task = $this->approveParticipantReviewsBeforeOsa($scope->workflowRun()->sole());
        app(ProposalWorkflowTaskService::class)->decide($task, $this->osa, 'approved');
    }
}
