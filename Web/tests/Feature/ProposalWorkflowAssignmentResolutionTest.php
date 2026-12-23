<?php

namespace Tests\Feature;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Livewire\Dashboard\EventProposalWorkflow;
use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\EventWorkflowNotification;
use App\Services\AdminAssignmentService;
use App\Services\EventNotificationService;
use App\Services\EventPermitService;
use App\Services\EventProposalSubmissionGuard;
use App\Services\ParticipantPpaPacketService;
use App\Services\ProposalGovernanceService;
use App\Services\ProposalSubmissionOverview;
use App\Services\ProposalWorkflowAssignmentResolver;
use App\Services\ProposalWorkflowService;
use App\Services\ProposalWorkflowTaskService;
use App\Services\SchoolYearLifecycleService;
use App\Support\ProposalRevisionTargets;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProposalWorkflowAssignmentResolutionTest extends TestCase
{
    use RefreshDatabase;

    private SchoolYear $schoolYear;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        University::create([
            'name' => 'University of Southern Mindanao',
            'domain' => 'usm.edu.ph',
        ]);

        $this->schoolYear = SchoolYear::create([
            'label' => '2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-03-31',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
    }

    public function test_society_workflow_tasks_resolve_real_approvers_and_snapshot_scope_context(): void
    {
        $context = $this->createGovernedOrganization('society', 'Computer Science Society', withDepartment: true);
        $this->createTemplateForOrganizationType('society', [
            ['organization_head_endorsement', 'Organization Head Endorsement', 'organization_head', 'organization'],
            ['adviser_endorsement', 'Adviser Endorsement', 'adviser', 'organization'],
            ['dept_chair_endorsement', 'Department Chair Endorsement', 'dept_chair', 'department'],
            ['college_dean_endorsement', 'College Dean Endorsement', 'college_dean', 'college'],
            ['security_clearance', 'Security Clearance', 'chief_security', 'university'],
            ['osa_review', 'OSA Review', 'osa', 'university'],
        ]);

        $event = $this->createEvent($context);
        $run = app(ProposalWorkflowService::class)->bindFirstSubmission($event, $context['secretary']);

        $tasks = $run->tasks()->get()->keyBy('step_key');

        $this->assertFalse($tasks->has('proponent_review'));
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks['organization_head_endorsement']->status);
        $this->assertSame($context['president']->id, $tasks['organization_head_endorsement']->assigned_user_id);
        $this->assertSame($context['adviser']->id, $tasks['adviser_endorsement']->assigned_user_id);
        $this->assertSame($context['chair']->id, $tasks['dept_chair_endorsement']->assigned_user_id);
        $this->assertSame($context['dean']->id, $tasks['college_dean_endorsement']->assigned_user_id);
        $this->assertSame($context['security']->id, $tasks['security_clearance']->assigned_user_id);
        $this->assertSame($context['osa']->id, $tasks['osa_review']->assigned_user_id);

        $chairSnapshot = $tasks['dept_chair_endorsement']->metadata['assignment'];
        $this->assertSame('dept_chair', $chairSnapshot['role_key']);
        $this->assertSame($context['department']->id, $chairSnapshot['scope']['department_id']);
        $this->assertSame('Department of Computer Science', $chairSnapshot['scope']['department_name']);
        $this->assertSame($context['chair']->id, $chairSnapshot['assigned_user_snapshot']['id']);
        $this->assertSame('Dr. Chairperson', $chairSnapshot['assigned_user_snapshot']['name']);

        $context['chair']->update(['name' => 'Renamed Chair']);
        $context['department']->update(['name' => 'Renamed Department']);

        $freshTask = $tasks['dept_chair_endorsement']->fresh();
        $this->assertSame($context['chair']->id, $freshTask->assigned_user_id);
        $this->assertSame('Dr. Chairperson', $freshTask->metadata['assignment']['assigned_user_snapshot']['name']);
        $this->assertSame('Department of Computer Science', $freshTask->metadata['assignment']['scope']['department_name']);
    }

    public function test_participant_workflow_tasks_resolve_from_participant_governance_context(): void
    {
        $organizer = $this->createGovernedOrganization('society', 'Organizer Society', withDepartment: true);
        $participant = $this->createGovernedOrganization('society', 'Participant Society', withDepartment: true);
        $participantSchoolYear = SchoolYear::create([
            'label' => '2027-2028',
            'starts_on' => '2027-06-01',
            'ends_on' => '2028-03-31',
            'status' => SchoolYear::STATUS_DRAFT,
        ]);
        $this->createVerifiedRoster($participant, $participantSchoolYear);
        $this->adminAssignment(
            $participant['chair'],
            'Department Chairperson',
            'Chairperson, Participant Department of Computer Science',
            college: $participant['college'],
            department: $participant['department'],
            schoolYear: $participantSchoolYear,
        );
        $this->adminAssignment(
            $participant['dean'],
            'College Dean',
            'Dean, Participant College of Science and Mathematics',
            college: $participant['college'],
            schoolYear: $participantSchoolYear,
        );
        $event = $this->createEvent($organizer);
        $scope = EventParticipationScope::create([
            'event_id' => $event->id,
            'school_year_id' => $participantSchoolYear->id,
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => 'society',
            'organization_id' => $participant['organization']->id,
            'college_id' => $participant['college']->id,
            'department_id' => $participant['department']->id,
            'participant_name_snapshot' => $participant['organization']->name,
            'ppa_required' => true,
            'ppa_status' => EventParticipationScope::PPA_SUBMITTED,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);

        $run = app(ProposalWorkflowService::class)->bindParticipantSubmission($scope, $participant['secretary']);
        $tasks = $run->tasks()->get()->keyBy('step_key');

        $this->assertSame($participant['president']->id, $tasks['participant_president_endorsement']->assigned_user_id);
        $this->assertSame($participant['adviser']->id, $tasks['participant_adviser_review']->assigned_user_id);
        $this->assertSame($participant['chair']->id, $tasks['participant_chair_review']->assigned_user_id);
        $this->assertSame($participant['dean']->id, $tasks['participant_dean_review']->assigned_user_id);

        $participantScope = $tasks['participant_chair_review']->metadata['assignment']['scope'];
        $this->assertSame($participant['organization']->id, $participantScope['organization_id']);
        $this->assertSame($participant['department']->id, $participantScope['department_id']);
        $this->assertSame($participant['college']->id, $participantScope['college_id']);
        $this->assertSame($participantSchoolYear->id, $participantScope['school_year_id']);
        $this->assertNotSame($event->school_year_id, $participantScope['school_year_id']);
        $this->assertNotSame($organizer['organization']->id, $participantScope['organization_id']);
        $this->assertNotSame($organizer['department']->id, $participantScope['department_id']);
    }

    public function test_lsg_usg_and_non_academic_events_resolve_their_configured_institutional_actors(): void
    {
        $cases = [
            'lsg' => [
                'name' => 'College Student Council',
                'with_department' => false,
                'steps' => [
                    ['lsg_head', 'LSG Head', 'organization_head', 'organization', 'president'],
                    ['lsg_dean', 'College Dean', 'college_dean', 'college', 'dean'],
                    ['lsg_osa', 'OSA Review', 'osa', 'university', 'osa'],
                ],
            ],
            'usg' => [
                'name' => 'University Student Government',
                'with_department' => false,
                'steps' => [
                    ['usg_head', 'USG Head', 'organization_head', 'organization', 'president'],
                    ['usg_osa', 'OSA Review', 'osa', 'university', 'osa'],
                ],
            ],
            'non_academic_org' => [
                'name' => 'Culture and Arts Guild',
                'with_department' => false,
                'steps' => [
                    ['office_head', 'President Endorsement', 'organization_head', 'organization', 'president'],
                    ['office_security', 'Security Clearance', 'chief_security', 'university', 'security'],
                    ['office_osa', 'OSA Review', 'osa', 'university', 'osa'],
                ],
            ],
        ];

        foreach ($cases as $organizationType => $case) {
            $context = $this->createGovernedOrganization($organizationType, $case['name'], $case['with_department']);
            $this->createTemplateForOrganizationType($organizationType, array_map(
                fn (array $step): array => array_slice($step, 0, 4),
                $case['steps'],
            ));

            $event = $this->createEvent($context);
            $run = app(ProposalWorkflowService::class)->bindFirstSubmission($event, $context['secretary']);
            $tasks = $run->tasks()->get()->keyBy('step_key');

            foreach ($case['steps'] as [$stepKey, , , , $expectedContextKey]) {
                if ($expectedContextKey === 'osa') {
                    $this->assertTrue($tasks[$stepKey]->assignedUser->hasRole('Super Admin (OSA)'), "{$organizationType} {$stepKey} did not resolve to OSA.");

                    continue;
                }

                if ($expectedContextKey === 'security') {
                    $this->assertTrue($tasks[$stepKey]->assignedUser->hasRole('Chief Security'), "{$organizationType} {$stepKey} did not resolve to Chief Security.");

                    continue;
                }

                $this->assertSame($context[$expectedContextKey]->id, $tasks[$stepKey]->assigned_user_id, "{$organizationType} {$stepKey} resolved incorrectly.");
            }
        }
    }

    public function test_chief_security_and_osa_resolve_to_distinct_accounts_with_distinct_permissions(): void
    {
        $context = $this->createGovernedOrganization('society', 'Security Distinction Society', withDepartment: false);
        $this->createTemplateForOrganizationType('society', [
            ['security_clearance', 'Security Clearance', 'chief_security', 'university'],
            ['osa_review', 'OSA Review', 'osa', 'university'],
        ]);

        $event = $this->createEvent($context);
        $run = app(ProposalWorkflowService::class)->bindFirstSubmission($event, $context['secretary']);
        $tasks = $run->tasks()->get()->keyBy('step_key');

        $this->assertNotSame($tasks['security_clearance']->assigned_user_id, $tasks['osa_review']->assigned_user_id);
        $this->assertSame('chief_security', $tasks['security_clearance']->assigned_role);
        $this->assertSame('osa', $tasks['osa_review']->assigned_role);
        $this->assertTrue($context['security']->can('approve-security-clearance'));
        $this->assertFalse($context['security']->can('approve-proposals'));
        $this->assertTrue($context['osa']->can('approve-proposals'));
        $this->assertFalse($context['osa']->can('approve-security-clearance'));
    }

    public function test_missing_required_approver_halts_workflow_creation(): void
    {
        $context = $this->createGovernedOrganization('society', 'Unrouted Society', withDepartment: false, includeSecurity: false);
        $this->createTemplateForOrganizationType('society', [
            ['security_clearance', 'Security Clearance', 'chief_security', 'university'],
            ['osa_review', 'OSA Review', 'osa', 'university'],
        ]);

        $event = $this->createEvent($context);

        try {
            app(ProposalWorkflowService::class)->bindFirstSubmission($event, $context['secretary']);
            $this->fail('Expected workflow assignment resolution to fail.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Chief Security', $exception->getMessage());
        }

        $this->assertSame(0, ProposalWorkflowRun::where('event_id', $event->id)->count());
        $this->assertSame(0, ProposalWorkflowTask::count());
    }

    public function test_route_preview_names_missing_reviewers_without_creating_a_run(): void
    {
        $context = $this->createGovernedOrganization('society', 'Preview Society', withDepartment: false, includeSecurity: false);
        $this->createTemplateForOrganizationType('society', [
            ['security_clearance', 'Security Clearance', 'chief_security', 'university'],
            ['osa_review', 'OSA Review', 'osa', 'university'],
        ]);
        $event = $this->createEvent($context);

        $overview = app(ProposalSubmissionOverview::class)->for($event, $context['secretary']);
        $steps = collect($overview['route'])->keyBy('title');

        $this->assertTrue($steps['Security Clearance']['unassigned']);
        $this->assertFalse($steps['OSA Review']['unassigned']);
        $this->assertSame($context['osa']->name, $steps['OSA Review']['reviewer']);
        $this->assertFalse($overview['canSubmit']);
        $this->assertNotEmpty($overview['routeProblems']);
        $this->assertSame(0, ProposalWorkflowRun::count());
        $this->assertSame(0, $context['osa']->fresh()->notifications()->count());
    }

    public function test_submit_failure_for_missing_reviewer_alerts_osa_and_leaves_the_draft(): void
    {
        $context = $this->createGovernedOrganization('society', 'Unrouted Submit Society', withDepartment: false, includeSecurity: false);
        $this->createTemplateForOrganizationType('society', [
            ['security_clearance', 'Security Clearance', 'chief_security', 'university'],
            ['osa_review', 'OSA Review', 'osa', 'university'],
        ]);
        $event = $this->createEvent($context);
        $event->update(['status' => Event::STATUS_DRAFT]);
        $this->mock(EventProposalSubmissionGuard::class, function ($mock): void {
            $mock->shouldReceive('assertSubmittable');
            $mock->shouldReceive('readiness')->andReturn(['total_checks' => 0, 'missing_count' => 0, 'is_submittable' => true, 'score' => 100, 'passed_checks' => 0, 'grouped_issues' => []]);
        });

        app(AdminAssignmentService::class)->createAssignment(
            user: $context['secretary'],
            roleName: 'Society Admin',
            organization: $context['organization'],
            college: $context['organization']->college,
            academicYear: SchoolYear::query()->value('label'),
            termStart: today()->subMonth()->toDateString(),
            termEnd: today()->addYear()->toDateString(),
            positionTitle: 'Secretary',
            approvedBy: $context['osa'],
            isPrimaryAdmin: true,
        );

        Livewire::actingAs($context['secretary'])
            ->test(EventProposalWorkflow::class, ['eventId' => $event->id])
            ->assertSee('Complete, but waiting on OSA')
            ->call('submitProposal')
            ->assertSet('notice', null)
            ->assertSee('Not submitted. No active Chief Security is assigned')
            ->assertSee('OSA has been notified')
            ->assertSee('Try to submit')
            ->call('submitProposal')
            ->assertDontSee('could not be resolved');

        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertSame(0, ProposalWorkflowRun::count());

        $notification = $context['osa']->fresh()->notifications()
            ->where('type', EventWorkflowNotification::class)
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame('proposal_workflow_assignment_failed', $notification->data['kind']);
        $this->assertSame($event->id, $notification->data['event_id']);
        $this->assertSame('chief_security', $notification->data['role_key']);
        $this->assertTrue($notification->data['needs_action']);
        $this->assertSame(1, $context['osa']->notifications()->where('type', EventWorkflowNotification::class)->count(), 'Retrying must not repeat the alert.');

        $security = User::factory()->create();
        $security->assignRole('Chief Security');
        $this->adminAssignment($security, 'Chief Security', 'Chief Security Officer');
        Livewire::actingAs($context['secretary'])
            ->test(EventProposalWorkflow::class, ['eventId' => $event->id])
            ->call('submitProposal')
            ->assertSet('notice', 'Proposal submitted for review.');
        $this->assertSame(0, $context['osa']->notifications()->get()->where('data.kind', 'proposal_workflow_assignment_failed')->count(), 'A submitted proposal clears its old alert.');
    }

    public function test_resubmission_with_a_missing_reviewer_alerts_osa_and_keeps_the_revision_open(): void
    {
        $context = $this->createGovernedOrganization('society', 'Resubmit Society', withDepartment: false);
        $event = $this->createEvent($context);
        $event->update(['status' => Event::STATUS_REVISION_REQUESTED]);
        app(AdminAssignmentService::class)->createAssignment(
            user: $context['secretary'],
            roleName: 'Society Admin',
            organization: $context['organization'],
            college: $context['organization']->college,
            academicYear: SchoolYear::query()->value('label'),
            termStart: today()->subMonth()->toDateString(),
            termEnd: today()->addYear()->toDateString(),
            positionTitle: 'Secretary',
            approvedBy: $context['osa'],
            isPrimaryAdmin: true,
        );
        $this->mock(EventProposalSubmissionGuard::class)->shouldReceive('assertSubmittable');
        $workflows = \Mockery::mock(ProposalWorkflowService::class, [
            app(ProposalWorkflowAssignmentResolver::class),
            app(EventNotificationService::class),
            app(ProposalRevisionTargets::class),
        ])->makePartial();
        $workflows->shouldReceive('reopenReturnedTasksForResubmission')->once()->andThrow($this->missingCustodian());
        $this->app->instance(ProposalWorkflowService::class, $workflows);

        try {
            app(EventPermitService::class)->submit($event, $context['secretary']);
            $this->fail('Expected resubmission to fail.');
        } catch (WorkflowAssignmentResolutionException) {
            $this->assertSame(Event::STATUS_REVISION_REQUESTED, $event->fresh()->status);
        }

        $this->assertOsaAlerted($context['osa'], $event);
    }

    public function test_participant_submission_with_a_missing_reviewer_alerts_osa_and_leaves_the_draft(): void
    {
        $organizer = $this->createGovernedOrganization('society', 'Host Society', withDepartment: true);
        $event = $this->createEvent($organizer);
        $scope = EventParticipationScope::create([
            'event_id' => $event->id,
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => 'society',
            'organization_id' => $organizer['organization']->id,
            'participant_name_snapshot' => 'Participant',
            'ppa_required' => true,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
        $this->mock(EventProposalSubmissionGuard::class)->shouldReceive('assertParticipantSubmittable');
        $this->partialMock(ProposalWorkflowAssignmentResolver::class)
            ->shouldReceive('resolve')
            ->andThrow($this->missingCustodian());

        try {
            app(ParticipantPpaPacketService::class)->submitPacket($scope, $organizer['secretary']);
            $this->fail('Expected participant submission to fail.');
        } catch (WorkflowAssignmentResolutionException) {
            $this->assertSame(EventParticipationScope::PPA_DRAFT, $scope->fresh()->ppa_status);
        }

        $this->assertOsaAlerted($organizer['osa'], $event);
    }

    public function test_dean_and_security_rejection_closes_the_other_open_task(): void
    {
        $context = $this->createGovernedOrganization('society', 'Parallel Review Society', withDepartment: true);
        $this->createTemplateForOrganizationType('society', [
            ['dean', 'Dean Review', 'college_dean', 'college'],
            ['security', 'Security Review', 'chief_security', 'university'],
            ['osa', 'OSA Review', 'osa', 'university'],
        ]);
        $replacementDean = User::factory()->create();
        $this->adminAssignment($replacementDean, 'College Dean', 'Dean', college: $context['college']);
        $replacementSecurity = User::factory()->create();
        $this->adminAssignment($replacementSecurity, 'Chief Security', 'Security Officer');

        $service = app(ProposalWorkflowTaskService::class);
        foreach (['dean' => 'security', 'security' => 'dean'] as $rejectingRole => $siblingRole) {
            $event = $this->createEvent($context);
            $run = app(ProposalWorkflowService::class)->bindFirstSubmission($event, $context['secretary']);
            $tasks = $run->tasks()->get()->keyBy('step_key');
            $head = $tasks['organization_head_endorsement'];
            $this->assertSame([$head->id], $tasks->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->pluck('id')->values()->all());
            foreach (['dean', 'security'] as $role) {
                $reviewerTask = $tasks[$role];
                $reviewerNotifications = $context[$role]->notifications();
                $this->assertFalse((clone $reviewerNotifications)->where('data->workflow_task_id', $reviewerTask->id)->exists());
                $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $reviewerTask->status);
                $this->assertFalse($service->inboxFor($context[$role])->getCollection()->where('status', 'available')->contains('id', $reviewerTask->id));
            }
            $service->decide($head, $context['president'], 'approved');
            $tasks = $run->tasks()->get()->keyBy('step_key');
            foreach (['dean', 'security'] as $role) {
                $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks[$role]->status);
                $this->assertTrue($context[$role]->notifications()->where('data->workflow_task_id', $tasks[$role]->id)->exists());
            }
            $sibling = $tasks[$siblingRole];
            $reviewer = $context[$siblingRole];
            $replacement = $siblingRole === 'dean' ? $replacementDean : $replacementSecurity;
            $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $sibling->status);
            $this->assertTrue($service->inboxFor($reviewer)->contains('id', $sibling->id));
            $this->assertTrue($service->eligibleReplacements($sibling)->contains('id', $replacement->id));

            $service->decide($tasks[$rejectingRole], $context[$rejectingRole], 'rejected', 'This proposal must be rejected.');

            $this->assertSame(ProposalWorkflowRun::STATUS_REJECTED, $run->fresh()->status);
            $this->assertSame(Event::STATUS_REJECTED, $event->fresh()->status);
            $this->assertFalse($service->inboxFor($reviewer)->contains('id', $sibling->id));
            // Exercise the locked decision path with a task whose cached run predates the rejection.
            foreach (['approved', 'revision_requested'] as $decision) {
                try {
                    $service->decide($sibling, $reviewer, $decision, 'A later decision.', [['type' => 'packet_section', 'key' => 'proponent']]);
                    $this->fail('A rejected run accepted a sibling decision.');
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                    $this->assertStringContainsString('This approval is closed', $exception->getMessage());
                }
            }

            $this->actingAs($context['osa'])
                ->get(route('dashboard.workflow-tasks.show', $sibling))
                ->assertOk()
                ->assertDontSee('Reassign task')
                ->assertDontSee('Go to decision');
            $this->post(route('dashboard.workflow-tasks.reassign', $sibling), [
                'new_assignee_id' => $replacement->id,
                'reason' => 'An otherwise eligible replacement.',
            ])->assertSessionHasErrors('task');
            $this->assertNull($sibling->fresh()->decision);
            $this->assertSame($reviewer->id, $sibling->fresh()->assigned_user_id);
            $this->assertSame(2, $run->approvalTrails()->count());
            $this->assertSame(0, $sibling->assignmentHistory()->count());
        }
    }

    public function test_replaced_officers_lose_pending_decisions_and_can_read_their_completed_tasks(): void
    {
        $context = $this->createGovernedOrganization('society', 'Officer Change Society', withDepartment: false);
        $this->createTemplateForOrganizationType('society', [
            ['head', 'President Review', 'organization_head', 'organization'],
            ['adviser', 'Adviser Review', 'adviser', 'organization'],
            ['osa', 'OSA Review', 'osa', 'university'],
        ]);
        $workflow = app(ProposalWorkflowService::class);
        $service = app(ProposalWorkflowTaskService::class);
        $previous = $workflow->bindFirstSubmission($this->createEvent($context), $context['secretary'])->tasks()->get()->keyBy('step_key');
        $pending = $workflow->bindFirstSubmission($this->createEvent($context), $context['secretary'])->tasks()->get()->keyBy('step_key');

        // Proponent reviews exist only on historical organizer routes and participant routes.
        foreach ([$previous, $pending] as $tasks) {
            $legacy = ProposalWorkflowRun::factory()->for($this->createEvent($context), 'event')->create();
            $tasks['proponent'] = ProposalWorkflowTask::factory()->for($legacy, 'workflowRun')->create([
                'assigned_role' => 'proponent',
                'assigned_user_id' => $context['secretary']->id,
                'status' => ProposalWorkflowTask::STATUS_AVAILABLE,
            ]);
        }

        foreach (['head' => 'president', 'proponent' => 'secretary', 'adviser' => 'adviser'] as $step => $position) {
            $former = $context[$position];
            $service->decide($previous[$step], $former, 'approved');
            $replacement = $this->replaceOfficer($context['organization'], $position);

            $this->assertSame($former->id, $pending[$step]->fresh()->assigned_user_id);
            $this->assertFalse($service->inboxFor($former)->contains('id', $pending[$step]->id));
            try {
                $service->decide($pending[$step], $former, 'approved');
                $this->fail('A former officer accepted a pending task decision.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
            $this->actingAs($former)
                ->get(route('dashboard.workflow-tasks.show', $previous[$step]))
                ->assertOk()
                ->assertSee('Approval trail');
            $this->post(route('dashboard.workflow-tasks.decide', $pending[$step]), ['decision' => 'approved'])->assertForbidden();
            $this->assertFalse($service->eligibleReplacements($pending[$step])->contains('id', $former->id));
            if ($position !== 'adviser') {
                $former->syncRoles(['Student']);
                $this->get(route('dashboard.workflow-tasks.show', $previous[$step]))->assertOk();
                $this->get(route('dashboard.workflow-tasks.show', $pending[$step]))->assertForbidden();
            }

            $this->actingAs($context['osa'])
                ->post(route('dashboard.workflow-tasks.reassign', $pending[$step]), [
                    'new_assignee_id' => $replacement->id,
                    'reason' => 'Verified officer replacement.',
                ])->assertRedirect(route('dashboard.workflow-tasks.show', $pending[$step]));

            $this->assertDatabaseHas('workflow_task_assignment_history', [
                'workflow_task_id' => $pending[$step]->id,
                'former_assignee_id' => $former->id,
                'new_assignee_id' => $replacement->id,
                'actor_id' => $context['osa']->id,
                'reason' => 'Verified officer replacement.',
            ]);
            $this->actingAs($replacement)
                ->post(route('dashboard.workflow-tasks.decide', $pending[$step]), ['decision' => 'approved'])
                ->assertRedirect(route('dashboard.workflow-tasks.show', $pending[$step]));
            $this->assertSame($replacement->id, $pending[$step]->fresh()->decided_by);
        }
    }

    public function test_first_submission_assigns_current_president_chair_and_dean_without_changing_snapshots(): void
    {
        $context = $this->createGovernedOrganization('society', 'Current Authority Society', withDepartment: true);
        $this->createTemplateForOrganizationType('society', [
            ['head', 'President Review', 'organization_head', 'organization'],
            ['chair', 'Chair Review', 'dept_chair', 'department'],
            ['dean', 'Dean Review', 'college_dean', 'college'],
            ['osa', 'OSA Review', 'osa', 'university'],
        ]);
        $event = $this->createEvent($context);
        $event->update(['status' => Event::STATUS_DRAFT]);
        $snapshotFields = ['org_head_user_id', 'dept_chair_user_id', 'college_dean_user_id', 'governance_snapshots'];
        $snapshots = $event->only($snapshotFields);
        $this->authorizeSecretarySubmission($context);

        $president = $this->replaceOfficer($context['organization'], OrganizationOfficer::POSITION_PRESIDENT);
        $chair = User::factory()->create();
        $dean = User::factory()->create();
        AdminAssignment::whereIn('user_id', [$context['chair']->id, $context['dean']->id])->update(['status' => AdminAssignment::STATUS_REVOKED]);
        $this->adminAssignment($chair, 'Department Chairperson', 'Chair', college: $context['college'], department: $context['department']);
        $this->adminAssignment($dean, 'College Dean', 'Dean', college: $context['college']);

        $submitted = app(EventPermitService::class)->submit($event, $context['secretary']);

        $this->assertSame(Event::STATUS_SUBMITTED, $submitted->status);
        $this->assertSameIgnoringObjectKeyOrder($snapshots, $submitted->only($snapshotFields));
        $tasks = $submitted->workflowRun->tasks()->get()->keyBy('step_key');
        foreach (['head' => $president, 'chair' => $chair, 'dean' => $dean] as $step => $current) {
            $this->assertSame($current->id, $tasks[$step]->assigned_user_id);
        }

        $this->replaceOfficer($context['organization'], OrganizationOfficer::POSITION_PRESIDENT);
        $boundRun = app(ProposalWorkflowService::class)->bindFirstSubmission($submitted, $context['secretary']);
        $this->assertTrue($boundRun->is($submitted->workflowRun));
        $this->assertSame($president->id, $tasks['head']->fresh()->assigned_user_id);
    }

    public function test_wrong_institutional_roles_and_school_years_fail_assignment_and_alert_osa(): void
    {
        foreach ([
            ['dept_chair', 'Academic Unit Admin', 'Department Chairperson', 'department'],
            ['college_dean', 'LSG Admin', 'College Dean', 'college'],
        ] as [$role, $wrongRole, $exactRole, $scope]) {
            $context = $this->createGovernedOrganization($scope === 'department' ? 'society' : 'lsg', $exactRole.' Test', withDepartment: true);
            $this->createTemplateForOrganizationType($context['organization']->type, [
                ['review', $exactRole.' Review', $role, $scope],
                ['osa', 'OSA Review', 'osa', 'university'],
            ]);
            $event = $this->createEvent($context);
            $event->update(['status' => Event::STATUS_DRAFT]);
            $this->authorizeSecretarySubmission($context);

            $incumbent = $context[$scope === 'department' ? 'chair' : 'dean'];
            AdminAssignment::where('user_id', $incumbent->id)->update(['status' => AdminAssignment::STATUS_REVOKED]);
            $impostor = User::factory()->create();
            $department = $scope === 'department' ? $context['department'] : null;
            $this->adminAssignment($impostor, $wrongRole, $exactRole, college: $context['college'], department: $department);
            $differentYear = SchoolYear::factory()->create();
            $this->adminAssignment($impostor, $exactRole, $exactRole, college: $context['college'], department: $department, schoolYear: $differentYear);

            try {
                app(EventPermitService::class)->submit($event, $context['secretary']);
                $this->fail('Expected missing exact-role assignee to block submission.');
            } catch (WorkflowAssignmentResolutionException $exception) {
                $this->assertStringContainsString($exactRole, $exception->getMessage());
                $scopeName = $scope === 'department' ? $context['department']->name : $context['college']->name;
                $this->assertStringContainsString("No active {$exactRole} for {$scopeName} is assigned", $exception->submitterMessage());
            }
            $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
            $this->assertNull($event->workflowRun()->first());
            $this->assertOsaAlerted($context['osa'], $event);

            $exact = $this->adminAssignment($incumbent, $exactRole, $exactRole, college: $context['college'], department: $department);
            $submitted = app(EventPermitService::class)->submit($event, $context['secretary']);
            $task = $submitted->workflowRun->tasks()->where('step_key', 'review')->sole();
            $service = app(ProposalWorkflowTaskService::class);
            $this->assertSame($incumbent->id, $task->assigned_user_id);
            $this->assertSame([$incumbent->id], $service->eligibleReplacements($task)->modelKeys());
            $head = $submitted->workflowRun->tasks()->where('assigned_role', 'organization_head')->sole();
            $service->decide($head, $context['president'], 'approved');
            $task->refresh();
            $this->assertTrue($service->userCanViewTask($incumbent, $task));
            $exact->update(['status' => AdminAssignment::STATUS_REVOKED]);
            $this->assertTrue($service->eligibleReplacements($task)->isEmpty());
            $this->assertFalse($service->userCanViewTask($incumbent, $task));
            try {
                $service->decide($task, $incumbent, 'approved');
                $this->fail('An inactive institutional assignment accepted a decision.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
    }

    public function test_vice_president_and_primary_admin_are_not_presidents(): void
    {
        $context = $this->createGovernedOrganization('society', 'Exact President Society', withDepartment: false);
        $roster = OrganizationOfficerRoster::where('organization_id', $context['organization']->id)->sole();
        $roster->officers()->where('position_key', OrganizationOfficer::POSITION_PRESIDENT)->update(['status' => OrganizationOfficer::STATUS_REVOKED]);
        OrganizationOfficer::factory()->for($roster, 'roster')->create([
            'user_id' => $context['president']->id,
            'position_key' => 'vice_president',
            'position_title' => 'Vice President',
        ]);
        $assignment = AdminAssignment::create([
            'user_id' => $context['president']->id,
            'role_name' => 'Society Admin',
            'organization_id' => $context['organization']->id,
            'school_year_id' => $this->schoolYear->id,
            'academic_year' => $this->schoolYear->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'position_title' => 'Vice President',
            'is_primary_admin' => false,
        ]);
        $this->assertNull(app(ProposalGovernanceService::class)->resolveOrganizationHead($context['organization'], $this->schoolYear));

        $assignment->update(['position_title' => 'Coordinator', 'is_primary_admin' => true]);
        $this->assertNull(app(ProposalGovernanceService::class)->resolveOrganizationHead($context['organization'], $this->schoolYear));

        $this->createTemplateForOrganizationType('society', [
            ['head', 'President Review', 'organization_head', 'organization'],
            ['osa', 'OSA Review', 'osa', 'university'],
        ]);
        $this->expectException(WorkflowAssignmentResolutionException::class);
        app(ProposalWorkflowService::class)->bindFirstSubmission($this->createEvent($context), $context['secretary']);
    }

    public function test_open_transition_resolves_outgoing_officers_until_close_or_incoming_verification(): void
    {
        $context = $this->createGovernedOrganization('society', 'Transition Society', withDepartment: false);
        $this->createTemplateForOrganizationType('society', [
            ['president', 'President Review', 'organization_head', 'organization'],
            ['adviser', 'Adviser Review', 'adviser', 'organization'],
            ['osa', 'OSA Review', 'osa', 'university'],
        ]);
        $incoming = SchoolYear::factory()->create([
            'status' => SchoolYear::STATUS_DRAFT,
            'starts_on' => $this->schoolYear->ends_on->copy()->addMonths(2),
            'ends_on' => $this->schoolYear->ends_on->copy()->addYear(),
        ]);
        $lifecycle = app(SchoolYearLifecycleService::class);
        $lifecycle->openTransition($this->schoolYear, [], $context['osa']);

        $workflow = app(ProposalWorkflowService::class);
        $service = app(ProposalWorkflowTaskService::class);
        $governance = app(ProposalGovernanceService::class);
        $outgoingEvent = $this->createEvent($context);
        $incomingEvent = $this->createEvent($context);
        $incomingEvent->update(['school_year_id' => $incoming->id, 'location_type' => 'online', 'venue_id' => null]);
        $outgoingTasks = $workflow->bindFirstSubmission($outgoingEvent, $context['secretary'])->tasks()->get()->keyBy('step_key');
        $incomingTasks = $workflow->bindFirstSubmission($incomingEvent, $context['secretary'])->tasks()->get()->keyBy('step_key');
        $this->assertSame($context['president']->id, $governance->resolveOrganizationHead($context['organization'], $incoming)->id);
        foreach (['president' => 'organization_head', 'adviser' => 'adviser'] as $step => $role) {
            $this->assertSame($context[$step]->id, $incomingTasks[$step]->assigned_user_id);
            $this->assertSame($context[$step]->id, $outgoingTasks[$step]->assigned_user_id);
            $this->assertSame($step === 'president', $service->userCanViewTask($context[$step], $outgoingTasks[$step]));
            $this->assertSame($context[$step]->id, $service->decide($incomingTasks[$step]->fresh(), $context[$step], 'approved')->actor_id);
        }

        $next = $context;
        foreach (['president', 'secretary', 'adviser'] as $position) {
            $next[$position] = User::factory()->create();
        }
        $this->createVerifiedRoster($next, $incoming);
        foreach (['president' => 'organization_head', 'adviser' => 'adviser'] as $step => $role) {
            $this->assertSame($next[$step]->id, $governance->activeOfficers($context['organization'], $this->schoolYear, $role)->sole()->user_id);
            $this->assertFalse($service->userCanViewTask($context[$step], $outgoingTasks[$step]->fresh()));
            $this->actingAs($context[$step])->post(route('dashboard.workflow-tasks.decide', $outgoingTasks[$step]), ['decision' => 'approved'])->assertForbidden();
        }

        $service->reassign($outgoingTasks['president'], $next['president'], $context['osa'], 'Incoming verified roster.');
        $this->assertSame($next['president']->id, $service->decide($outgoingTasks['president']->fresh(), $next['president'], 'approved')->actor_id);
        $this->assertFalse($service->userCanViewTask($context['adviser'], $outgoingTasks['adviser']->fresh()));
        $this->actingAs($context['adviser'])->post(route('dashboard.workflow-tasks.decide', $outgoingTasks['adviser']), ['decision' => 'approved'])->assertForbidden();
        $service->reassign($outgoingTasks['adviser']->fresh(), $next['adviser'], $context['osa'], 'Incoming verified roster.');
        $this->assertTrue($service->userCanViewTask($next['adviser'], $outgoingTasks['adviser']->fresh()));

        // A different organization has no incoming roster when OSA closes the transition.
        $withoutIncoming = $this->createGovernedOrganization('society', 'Outgoing Only Society', withDepartment: false);
        $pending = $workflow->bindFirstSubmission($this->createEvent($withoutIncoming), $withoutIncoming['secretary'])->tasks()->get()->keyBy('step_key');
        $lifecycle->closeTransition($this->schoolYear, $context['osa']);
        foreach (['president' => 'organization_head', 'adviser' => 'adviser'] as $step => $role) {
            $this->assertTrue($governance->activeOfficers($withoutIncoming['organization'], $incoming, $role)->isEmpty());
            $this->assertTrue($governance->activeOfficers($withoutIncoming['organization'], $this->schoolYear, $role)->isEmpty());
            $this->assertFalse($service->userCanViewTask($withoutIncoming[$step], $pending[$step]->fresh()));
            $this->actingAs($withoutIncoming[$step])->post(route('dashboard.workflow-tasks.decide', $pending[$step]), ['decision' => 'approved'])->assertForbidden();
        }
    }

    public function test_current_officials_can_take_over_tasks_after_school_year_rollover(): void
    {
        $context = $this->createGovernedOrganization('society', 'Rollover Society', withDepartment: true);
        $this->createTemplateForOrganizationType('society', [
            ['president', 'President Review', 'organization_head', 'organization'],
            ['adviser', 'Adviser Review', 'adviser', 'organization'],
            ['chair', 'Chair Review', 'dept_chair', 'department'],
            ['dean', 'Dean Review', 'college_dean', 'college'],
            ['osa', 'OSA Review', 'osa', 'university'],
        ]);
        $tasks = app(ProposalWorkflowService::class)
            ->bindFirstSubmission($this->createEvent($context), $context['secretary'])->tasks()->get()->keyBy('step_key');

        $nextYear = SchoolYear::factory()->create([
            'status' => SchoolYear::STATUS_DRAFT,
            'starts_on' => $this->schoolYear->ends_on->copy()->addMonths(2),
            'ends_on' => $this->schoolYear->ends_on->copy()->addYear(),
        ]);
        $next = $context;
        foreach (['president', 'secretary', 'adviser', 'chair', 'dean'] as $position) {
            $next[$position] = User::factory()->create();
        }
        $this->createVerifiedRoster($next, $nextYear);
        $this->adminAssignment($next['chair'], 'Department Chairperson', 'Chair', college: $context['college'], department: $context['department'], schoolYear: $nextYear);
        $this->adminAssignment($next['dean'], 'College Dean', 'Dean', college: $context['college'], schoolYear: $nextYear);
        app(SchoolYearLifecycleService::class)->activate($nextYear, $context['osa']);

        $service = app(ProposalWorkflowTaskService::class);
        $governance = app(ProposalGovernanceService::class);
        $closedYear = $this->schoolYear->fresh();
        $this->assertSame($next['chair']->id, $governance->resolveDepartmentChairperson($context['organization'], $closedYear)->id);
        $this->assertSame($next['dean']->id, $governance->resolveCollegeDean($context['organization'], $closedYear)->id);

        foreach (['president', 'adviser', 'chair', 'dean'] as $step) {
            $task = $tasks[$step]->fresh();
            if (in_array($step, ['president', 'adviser'], true)) {
                $this->assertFalse($service->userCanViewTask($context[$step], $task));
                try {
                    $service->decide($task, $context[$step], 'approved');
                    $this->fail('An outgoing officer decided a closed-year step.');
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
            $service->reassign($task, $next[$step], $context['osa'], 'School Year rollover.');
            $this->assertSame($next[$step]->id, $service->decide($task->fresh(), $next[$step], 'approved')->actor_id);
        }
    }

    public function test_current_custodian_can_take_over_the_same_venue_after_school_year_rollover(): void
    {
        $context = $this->createGovernedOrganization('society', 'Custodian Rollover', withDepartment: false);
        $this->createTemplateForOrganizationType('society', [['osa', 'OSA Review', 'osa', 'university']]);
        $event = $this->createEvent($context);
        $custodian = User::factory()->create();
        $old = $this->adminAssignment($custodian, 'Venue Custodian', 'Custodian');
        $event->venue->custodianAssignments()->sync([$old->id]);
        $task = app(ProposalWorkflowService::class)->bindFirstSubmission($event->fresh(), $context['president'])
            ->tasks()->where('assigned_role', 'venue_custodian')->sole();
        $this->assertSame($custodian->id, $task->assigned_user_id);

        $nextYear = SchoolYear::factory()->create([
            'status' => SchoolYear::STATUS_DRAFT,
            'starts_on' => $this->schoolYear->ends_on->copy()->addMonths(2),
            'ends_on' => $this->schoolYear->ends_on->copy()->addYear(),
        ]);
        $successor = User::factory()->create();
        $new = $this->adminAssignment($successor, 'Venue Custodian', 'Custodian', schoolYear: $nextYear);
        $event->venue->custodianAssignments()->attach($new->id);
        $elsewhere = User::factory()->create();
        $this->adminAssignment($elsewhere, 'Venue Custodian', 'Custodian', schoolYear: $nextYear);
        app(SchoolYearLifecycleService::class)->activate($nextYear, $context['osa']);

        $service = app(ProposalWorkflowTaskService::class);
        $this->assertFalse($service->userCanViewTask($custodian, $task));
        $this->assertSame(ProposalWorkflowTask::STATUS_PAUSED, $task->fresh()->status);
        $this->assertSame([$successor->id], $service->eligibleReplacements($task->fresh())->modelKeys());

        $service->reassign($task->fresh(), $successor, $context['osa'], 'School Year rollover.');
        $this->assertSame($successor->id, $service->decide($task->fresh(), $successor, 'approved')->actor_id);
        $this->assertSame($new->id, data_get($task->fresh()->metadata, 'assignment.source.id'));
    }

    public function test_rosterless_organizers_can_bind_routes_without_officer_tasks(): void
    {
        foreach (['administrative_office', 'academic_unit'] as $type) {
            $context = $this->createGovernedOrganization($type, $type.' Approval', withDepartment: false);
            OrganizationOfficerRoster::where('organization_id', $context['organization']->id)->delete();
            $this->createTemplateForOrganizationType($type, [
                ['dean', 'Dean Review', 'college_dean', 'college'],
                ['osa', 'OSA Review', 'osa', 'university'],
            ]);
            $run = app(ProposalWorkflowService::class)->bindFirstSubmission($this->createEvent($context), $context['secretary']);

            $this->assertSame($context['dean']->id, $run->tasks()->where('step_key', 'dean')->sole()->assigned_user_id);
        }
    }

    private function replaceOfficer(Organization $organization, string $position): User
    {
        $roster = OrganizationOfficerRoster::where('organization_id', $organization->id)->sole();
        $officer = $roster->officers()->where('position_key', $position)->where('status', OrganizationOfficer::STATUS_ACTIVE)->sole();
        $replacement = User::factory()->create();
        $replacement->assignRole($position === OrganizationOfficer::POSITION_ADVISER ? 'Faculty' : 'Society Admin');
        $officer->update(['status' => OrganizationOfficer::STATUS_REPLACED]);
        $newOfficer = OrganizationOfficer::factory()->for($roster, 'roster')->create([
            'user_id' => $replacement->id,
            'position_key' => $position,
            'position_title' => $officer->position_title,
        ]);
        if ($position !== OrganizationOfficer::POSITION_ADVISER) {
            AdminAssignment::create([
                'user_id' => $replacement->id,
                'role_name' => 'Society Admin',
                'organization_id' => $organization->id,
                'school_year_id' => $roster->school_year_id,
                'academic_year' => $roster->schoolYear->label,
                'source_type' => AdminAssignment::SOURCE_VERIFIED_OFFICER,
                'source_id' => $newOfficer->id,
                'is_primary_admin' => false,
                'status' => AdminAssignment::STATUS_ACTIVE,
            ]);
        }

        return $replacement;
    }

    /** @param array<string, mixed> $context */
    private function authorizeSecretarySubmission(array $context): void
    {
        $this->mock(EventProposalSubmissionGuard::class)->shouldReceive('assertSubmittable');
        app(AdminAssignmentService::class)->createAssignment(
            user: $context['secretary'],
            roleName: $context['organization']->type === 'lsg' ? 'LSG Admin' : 'Society Admin',
            organization: $context['organization'],
            college: $context['college'],
            academicYear: $this->schoolYear->label,
            termStart: today()->subMonth()->toDateString(),
            termEnd: today()->addYear()->toDateString(),
            positionTitle: 'Secretary',
            approvedBy: $context['osa'],
            isPrimaryAdmin: true,
        );
    }

    private function missingCustodian(): WorkflowAssignmentResolutionException
    {
        return new WorkflowAssignmentResolutionException('Missing.', 'venue_custodian', 'Venue Custodian', 'venue', 'Venue Approval');
    }

    private function assertOsaAlerted(User $osa, Event $event): void
    {
        $alerts = $osa->notifications()->get()->where('data.kind', 'proposal_workflow_assignment_failed');

        $this->assertCount(1, $alerts);
        $this->assertSame($event->id, $alerts->first()->data['event_id']);
    }

    /** @return array<string, mixed> */
    private function createGovernedOrganization(string $type, string $name, bool $withDepartment, bool $includeSecurity = true): array
    {
        $college = College::create([
            'university_id' => University::query()->value('id'),
            'name' => 'College of Science and Mathematics',
            'code' => 'CSM'.mb_strtoupper(str()->random(5)),
        ]);

        $department = $withDepartment
            ? Department::create([
                'college_id' => $college->id,
                'name' => 'Department of Computer Science',
                'code' => 'DCS',
                'status' => 'active',
            ])
            : null;

        $organization = Organization::create([
            'college_id' => $college->id,
            'department_id' => $department?->id,
            'name' => $name,
            'acronym' => str($name)->headline()->explode(' ')->map(fn (string $word): string => mb_substr($word, 0, 1))->join(''),
            'type' => $type,
            'status' => 'active',
        ]);

        $president = User::factory()->create(['name' => "{$name} President", 'college_id' => $college->id, 'department_id' => $department?->id]);
        $secretary = User::factory()->create(['name' => "{$name} Secretary", 'college_id' => $college->id, 'department_id' => $department?->id]);
        $adviser = User::factory()->create(['name' => "{$name} Adviser", 'college_id' => $college->id, 'department_id' => $department?->id, 'user_type' => 'faculty']);
        $chair = User::factory()->create(['name' => 'Dr. Chairperson', 'college_id' => $college->id, 'department_id' => $department?->id, 'user_type' => 'faculty']);
        $dean = User::factory()->create(['name' => 'Dr. Dean', 'college_id' => $college->id, 'user_type' => 'faculty']);
        $osa = User::factory()->create(['name' => 'OSA Approver', 'email' => uniqid('osa.').'@usm.edu.ph']);
        $security = $includeSecurity ? User::factory()->create(['name' => 'Chief Security', 'email' => uniqid('security.').'@usm.edu.ph']) : null;

        $president->assignRole('Society Admin');
        $secretary->assignRole('Society Admin');
        $adviser->assignRole('Faculty');
        $this->grantOsaAuthority($osa);
        $security?->assignRole('Chief Security');

        $roster = OrganizationOfficerRoster::create([
            'organization_id' => $organization->id,
            'school_year_id' => $this->schoolYear->id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
            'submitted_by' => $president->id,
            'submitted_at' => now()->subDays(4),
            'verified_by' => $adviser->id,
            'verified_at' => now()->subDays(3),
        ]);

        foreach ([
            [$president, OrganizationOfficer::POSITION_PRESIDENT, 'President'],
            [$secretary, OrganizationOfficer::POSITION_SECRETARY, 'Secretary'],
            [$adviser, OrganizationOfficer::POSITION_ADVISER, 'Faculty Adviser'],
        ] as [$user, $positionKey, $positionTitle]) {
            OrganizationOfficer::create([
                'officer_roster_id' => $roster->id,
                'user_id' => $user->id,
                'position_key' => $positionKey,
                'position_title' => $positionTitle,
                'status' => OrganizationOfficer::STATUS_ACTIVE,
                'effective_start' => $this->schoolYear->starts_on,
            ]);
        }

        if ($department) {
            $this->adminAssignment($chair, 'Department Chairperson', 'Chairperson, Department of Computer Science', college: $college, department: $department);
        }

        $this->adminAssignment($dean, 'College Dean', 'Dean, College of Science and Mathematics', college: $college);

        if ($security) {
            $this->adminAssignment($security, 'Chief Security', 'Chief Security Officer');
        }

        return compact('college', 'department', 'organization', 'president', 'secretary', 'adviser', 'chair', 'dean', 'osa', 'security');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function createVerifiedRoster(array $context, SchoolYear $schoolYear): OrganizationOfficerRoster
    {
        $roster = OrganizationOfficerRoster::create([
            'organization_id' => $context['organization']->id,
            'school_year_id' => $schoolYear->id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
            'submitted_by' => $context['president']->id,
            'submitted_at' => now()->subDays(2),
            'verified_by' => $context['adviser']->id,
            'verified_at' => now()->subDay(),
        ]);

        foreach ([
            [$context['president'], OrganizationOfficer::POSITION_PRESIDENT, 'President'],
            [$context['secretary'], OrganizationOfficer::POSITION_SECRETARY, 'Secretary'],
            [$context['adviser'], OrganizationOfficer::POSITION_ADVISER, 'Faculty Adviser'],
        ] as [$user, $positionKey, $positionTitle]) {
            OrganizationOfficer::create([
                'officer_roster_id' => $roster->id,
                'user_id' => $user->id,
                'position_key' => $positionKey,
                'position_title' => $positionTitle,
                'status' => OrganizationOfficer::STATUS_ACTIVE,
                'effective_start' => today(),
            ]);
        }

        return $roster;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $steps
     */
    private function createTemplateForOrganizationType(
        string $organizationType,
        array $steps,
        ?string $organizerRole = null,
    ): ProposalProcessTemplateVersion {
        $template = ProposalProcessTemplate::create([
            'name' => 'Workflow for '.$organizationType.' '.uniqid(),
            'status' => ProposalProcessTemplate::STATUS_ACTIVE,
        ]);

        $version = ProposalProcessTemplateVersion::create([
            'template_id' => $template->id,
            'version_number' => 1,
            'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
        ]);

        $organizerEndorsement = $organizerRole !== EventParticipationScope::ROLE_PARTICIPANT
            && ProposalProcessStep::requiresOrganizationEndorsement($organizationType);
        if ($organizerEndorsement) {
            $head = collect($steps)->first(fn (array $step): bool => $step[2] === 'organization_head')
                ?? ['organization_head_endorsement', 'President Endorsement', 'organization_head', 'organization'];
            $steps = [$head, ...array_filter($steps, fn (array $step): bool => $step[2] !== 'organization_head')];
        }

        $created = [];
        foreach ($steps as $index => [$stepKey, $title, $role, $scope]) {
            $created[$role] = ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => $stepKey,
                'title' => $title,
                'step_type' => ProposalProcessStep::TYPE_APPROVAL,
                'phase' => 'approval',
                'display_order' => ($index + 1) * 2,
                'is_required' => true,
                'is_gate' => $role === 'osa',
                'condition_config' => [
                    'assigned_role' => $role,
                    'assigned_scope' => $scope,
                ],
            ]);
        }

        if ($organizerRole !== EventParticipationScope::ROLE_PARTICIPANT && isset($created['osa'])) {
            $gate = ProposalProcessStep::create([
                'template_version_id' => $version->id, 'step_key' => 'venue_custodian_approval', 'title' => 'Venue Custodian',
                'step_type' => ProposalProcessStep::TYPE_APPROVAL, 'phase' => 'venue',
                'display_order' => $created['osa']->display_order - 1, 'is_required' => true,
                'condition_config' => ['assigned_role' => 'venue_custodian', 'assigned_scope' => 'venue'],
            ]);
            ProposalProcessStepDependency::create(['step_id' => $created['osa']->id, 'prerequisite_step_id' => $gate->id]);
            if (isset($created['chief_security'])) {
                ProposalProcessStepDependency::create(['step_id' => $gate->id, 'prerequisite_step_id' => $created['chief_security']->id]);
            }
        }

        if ($organizerEndorsement) {
            foreach ($version->steps()->doesntHave('dependencies')->get() as $step) {
                if (! $step->is($created['organization_head'])) {
                    $step->dependencies()->create(['prerequisite_step_id' => $created['organization_head']->id]);
                }
            }
        }

        ProposalTemplateApplicabilityRule::create([
            'template_version_id' => $version->id,
            'priority' => 100,
            'organization_type' => $organizationType,
            'organizer_role' => $organizerRole,
            'status' => ProposalTemplateApplicabilityRule::STATUS_ACTIVE,
        ]);

        $version->update([
            'status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        return $version->fresh();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function createEvent(array $context): Event
    {
        $venue = Venue::factory()->create();
        $custodian = User::factory()->create();
        $assignment = $this->adminAssignment($custodian, 'Venue Custodian', 'Custodian');
        $venue->custodianAssignments()->attach($assignment);

        return Event::create([
            'organization_id' => $context['organization']->id,
            'school_year_id' => $this->schoolYear->id,
            'department_id' => $context['department']?->id,
            'title' => $context['organization']->name.' Proposal',
            'proposal_category' => 'activity',
            'status' => Event::STATUS_SUBMITTED,
            'lifecycle_phase' => 'scheduled',
            'event_domain' => 'student_affairs',
            'start_date' => today()->addMonth(),
            'end_date' => today()->addMonth(),
            'location_type' => 'on-campus',
            'venue_id' => $venue->id,
            'college_name_snapshot' => $context['college']->name,
            'department_name_snapshot' => $context['department']?->name,
            'organization_name_snapshot' => $context['organization']->name,
            'proponent_name_snapshot' => $context['secretary']->name,
            'proponent_user_id' => $context['secretary']->id,
            'org_head_user_id' => $context['president']->id,
            'dept_chair_user_id' => $context['department'] ? $context['chair']->id : null,
            'college_dean_user_id' => $context['dean']->id,
            'governance_snapshots' => [
                'metadata' => [
                    'school_year_label' => $this->schoolYear->label,
                    'college_code' => $context['college']->code,
                    'department_code' => $context['department']?->code,
                    'organization_acronym' => $context['organization']->acronym,
                    'proponent_email' => $context['secretary']->email,
                    'org_head_email' => $context['president']->email,
                    'dept_chair_email' => $context['department'] ? $context['chair']->email : null,
                    'college_dean_email' => $context['dean']->email,
                ],
            ],
        ]);
    }

    private function adminAssignment(
        User $user,
        string $roleName,
        string $positionTitle,
        ?College $college = null,
        ?Department $department = null,
        ?SchoolYear $schoolYear = null,
    ): AdminAssignment {
        $schoolYear ??= $this->schoolYear;
        $isPrimary = ! AdminAssignment::query()
            ->where('role_name', $roleName)
            ->where('academic_year', $schoolYear->label)
            ->where('organization_id', null)
            ->where('college_id', $college?->id)
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->where('is_primary_admin', true)
            ->exists();

        return AdminAssignment::create([
            'user_id' => $user->id,
            'role_name' => $roleName,
            'position_title' => $positionTitle,
            'college_id' => $college?->id,
            'department_id' => $department?->id,
            'school_year_id' => $schoolYear->id,
            'academic_year' => $schoolYear->label,
            'term_start' => today()->subMonth()->toDateString(),
            'term_end' => today()->addYear()->toDateString(),
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => $isPrimary,
            'approved_at' => now(),
        ]);
    }

    public function test_every_missing_reviewer_is_named_before_and_at_submission(): void
    {
        $context = $this->createGovernedOrganization('society', 'Two Gaps Society', withDepartment: true, includeSecurity: false);
        AdminAssignment::where('user_id', $context['chair']->id)->update(['status' => AdminAssignment::STATUS_REVOKED]);
        $this->createTemplateForOrganizationType('society', [
            ['chair_review', 'Chair Review', 'dept_chair', 'department'],
            ['security_clearance', 'Security Clearance', 'chief_security', 'university'],
            ['osa_review', 'OSA Review', 'osa', 'university'],
        ]);
        $event = $this->createEvent($context);
        $event->update(['status' => Event::STATUS_DRAFT]);
        $this->authorizeSecretarySubmission($context);
        $department = $context['department']->name;

        $problems = app(ProposalSubmissionOverview::class)->reviewRoute($event, $context['secretary'])['problems'];
        $this->assertSame([
            "No Department Chairperson for {$department} is assigned yet (“Chair Review”).",
            'No Chief Security is assigned yet (“Security Clearance”).',
        ], $problems);

        try {
            app(EventPermitService::class)->submit($event, $context['secretary']);
            $this->fail('Missing reviewers must stop the submission.');
        } catch (WorkflowAssignmentResolutionException $exception) {
            $this->assertStringContainsString("2 reviewers are not assigned yet: Department Chairperson for {$department} (“Chair Review”); Chief Security (“Security Clearance”).", $exception->submitterMessage());
        }

        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertSame(0, ProposalWorkflowRun::count());
        $this->assertSame(2, $context['osa']->fresh()->notifications()->where('data->kind', 'proposal_workflow_assignment_failed')->count());
    }
}
