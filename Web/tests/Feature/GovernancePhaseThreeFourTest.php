<?php

namespace Tests\Feature;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\Program;
use App\Models\ProposalProcessStep;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\EventProposalSubmissionGuard;
use App\Services\ParticipantPpaPacketService;
use App\Services\ProposalWorkflowAssignmentResolver;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsParticipantReviewers;
use Tests\TestCase;

class GovernancePhaseThreeFourTest extends TestCase
{
    use BuildsParticipantReviewers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_osa_manages_departments_and_department_owned_programs_in_the_workspace(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $college = College::factory()->create();
        $otherDepartment = Department::factory()->for($college)->create();
        Program::factory()->for($otherDepartment)->create(['code' => 'BSIS']);

        $this->get(route('dashboard.departments.workspace.index'))->assertRedirect();
        $this->actingAs($this->faculty())->get(route('dashboard.programs.workspace.index'))->assertForbidden();
        $this->actingAs($osa)->get(route('dashboard.departments.workspace.index'))->assertOk()->assertSee($college->name);
        $this->post(route('dashboard.departments.workspace.store'), [
            'name' => 'Information Technology', 'code' => ' it ', 'college_id' => $college->id,
        ])->assertRedirectToRoute('dashboard.departments.workspace.index')->assertSessionHasNoErrors();

        $department = Department::where('code', 'IT')->sole();
        $this->put(route('dashboard.departments.workspace.update', $department), [
            'name' => 'Computing', 'code' => 'it', 'college_id' => $college->id, 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->get(route('dashboard.programs.workspace.index'))->assertOk()->assertSee('Computing');

        $payload = ['name' => 'Information Systems', 'code' => ' bsis ', 'department_id' => $department->id];
        $this->post(route('dashboard.programs.workspace.store'), $payload)
            ->assertRedirectToRoute('dashboard.programs.workspace.index')->assertSessionHasNoErrors();
        $this->postJson(route('dashboard.programs.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('code');

        $program = Program::whereBelongsTo($department)->sole();
        $this->put(route('dashboard.programs.workspace.update', $program), [
            ...$payload, 'name' => 'Business Information Systems', 'status' => 'inactive',
        ])->assertRedirectToRoute('dashboard.programs.workspace.index')->assertSessionHasNoErrors();
        $this->getJson(route('dashboard.programs.index'))->assertOk()->assertJsonFragment([
            'id' => $program->id, 'status' => 'inactive', 'name' => 'Business Information Systems',
        ]);

        $this->put(route('dashboard.departments.workspace.update', $department), [
            'name' => 'Computing', 'code' => 'IT', 'college_id' => $college->id, 'status' => 'inactive',
        ])->assertSessionHasNoErrors();
        $this->getJson(route('dashboard.departments.index'))->assertOk()->assertJsonFragment([
            'id' => $department->id, 'status' => 'inactive',
        ]);
    }

    public function test_organization_coverage_errors_render_inside_the_create_and_edit_dialogs(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $college = College::factory()->create();
        $department = Department::factory()->for($college)->create();
        $otherDepartment = Department::factory()->for($college)->create();
        $program = Program::factory()->for($otherDepartment)->create();
        $organization = $this->organization($department);
        $url = route('dashboard.organizations.index');
        $payload = [
            'name' => 'Academic organization', 'acronym' => 'ACAD', 'type' => 'academic_unit',
            'college_id' => $college->id, 'department_id' => $department->id,
            'program_ids' => [$program->id], 'status' => 'active',
        ];

        $this->actingAs($osa)->from($url)->post(route('dashboard.organizations.store'), $payload)
            ->assertRedirect($url)->assertSessionHasErrors('program_ids', errorBag: 'organization');
        $this->get($url)->assertOk()->assertSee('All covered programs must belong to the organization department.');

        $this->from($url)->put(route('dashboard.organizations.update', $organization), [...$payload, 'department_id' => null])
            ->assertRedirect($url)->assertSessionHasErrors('department_id', errorBag: 'organization');
        $this->get($url)->assertOk()->assertSee('Department is required for society and academic unit organizations.');
    }

    public function test_osa_appoints_replaces_and_revokes_audited_year_bound_primary_appointees(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $faculty = $this->faculty();
        $replacement = $this->faculty();
        $year = SchoolYear::factory()->create();
        $otherYear = SchoolYear::factory()->create();
        $organization = $this->organization();
        $url = route('dashboard.institutional-appointments.store');
        $payload = [
            'appointment_email' => $faculty->email, 'appointment_role' => 'Organization Adviser',
            'appointment_year' => $year->id, 'appointment_scope' => $organization->id,
        ];

        $this->actingAs($faculty)->post($url, $payload)->assertForbidden();
        $this->actingAs($osa)->post($url, [...$payload, 'appointment_scope' => $year->id])
            ->assertSessionHasErrors('appointment_scope', errorBag: 'appointment');
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $first = AdminAssignment::where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)->sole();
        $this->delete(route('dashboard.school-years.workspace.destroy', $year))->assertSessionHasErrors('school_year');
        $this->assertModelExists($year);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, AdminAssignment::where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)->count());

        $this->post($url, [...$payload, 'appointment_year' => $otherYear->id])->assertSessionHasNoErrors();
        $this->post($url, [...$payload, 'appointment_email' => $replacement->email])->assertSessionHasNoErrors();
        $second = AdminAssignment::where('user_id', $replacement->id)->sole();
        $this->assertSame($organization->id, $second->organization_id);
        $this->assertSame($year->id, $second->school_year_id);
        $this->assertTrue($second->is_primary_admin);
        $this->assertSame(['Faculty'], $replacement->fresh()->getRoleNames()->all());
        $this->assertSame(AdminAssignment::STATUS_REVOKED, $first->fresh()->status);
        $this->assertDatabaseHas('admin_assignments', ['school_year_id' => $otherYear->id, 'status' => 'active']);
        $this->assertDatabaseHas('audit_logs', ['target_id' => $first->id, 'action' => 'revoke-admin-assignment', 'admin_id' => $osa->id]);
        $this->assertDatabaseHas('audit_logs', ['target_id' => $second->id, 'action' => 'create-admin-assignment', 'admin_id' => $osa->id]);

        $this->get(route('dashboard.admin-access', ['tab' => 'approvers']))->assertOk()->assertSee('Appoint approver')->assertSee($replacement->name);
        $this->post(route('dashboard.institutional-appointments.revoke', $second), ['reason' => 'End of designation'])
            ->assertSessionHasNoErrors();
        $this->assertSame('End of designation', $second->fresh()->revocation_reason);
        $this->assertDatabaseHas('audit_logs', ['target_id' => $second->id, 'action' => 'revoke-admin-assignment', 'admin_id' => $osa->id]);
    }

    public function test_workflow_resolves_exact_chair_dean_and_security_appointments(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $year = SchoolYear::factory()->create();
        $college = College::factory()->create();
        $department = Department::factory()->for($college)->create();
        $otherDepartment = Department::factory()->for($college)->create();
        $organization = $this->organization($department);
        $event = Event::factory()->for($organization)->for($year)->create();
        $service = app(AdminAssignmentService::class);
        $chair = $this->faculty();
        $dean = $this->faculty();
        $security = $this->faculty();

        $service->appointInstitutional($chair, 'Department Chairperson', $year, $department, $osa);
        $service->appointInstitutional($this->faculty(), 'Department Chairperson', $year, $otherDepartment, $osa);
        $service->appointInstitutional($dean, 'College Dean', $year, $college, $osa);
        $service->appointInstitutional($security, 'Chief Security', $year, null, $osa);

        foreach (['dept_chair' => $chair, 'college_dean' => $dean, 'chief_security' => $security] as $role => $assignee) {
            $this->assertSame($assignee->id, app(ProposalWorkflowAssignmentResolver::class)
                ->resolve($event, $this->requiredStep($role), $osa)['assigned_user_id']);
        }
    }

    public function test_workflow_rejects_missing_chief_security_even_with_role_holder_and_allow_unassigned_flag(): void
    {
        $actor = User::factory()->create();
        $event = Event::factory()->for($this->organization())->for(SchoolYear::factory())->create();
        $resolver = app(ProposalWorkflowAssignmentResolver::class);

        foreach ([false, true] as $roleOnly) {
            if ($roleOnly) {
                $actor->assignRole('Chief Security');
            }

            try {
                $resolver->resolve($event, $this->requiredStep('chief_security'), $actor);
                $this->fail('Chief Security resolved without an appointment.');
            } catch (WorkflowAssignmentResolutionException $exception) {
                $this->assertStringContainsString('Chief Security could not be resolved', $exception->getMessage());
            }
        }

        $osa = $this->grantOsaAuthority(User::factory()->create());
        app(AdminAssignmentService::class)->appointInstitutional($actor, 'Chief Security', $event->schoolYear, null, $osa);
        $this->assertSame($actor->id, $resolver->resolve($event, $this->requiredStep('chief_security'), $osa)['assigned_user_id']);
    }

    public function test_participant_osa_requires_an_effective_assignment(): void
    {
        $osa = User::factory()->create()->assignRole(AdminAssignmentService::OSA_ROLE);
        $event = Event::factory()->for($this->organization())->for(SchoolYear::factory())->create();
        $participantOrganization = $this->organization();
        // Participant PPAs open with President Endorsement; give the org a verified President so OSA is the unresolved step.
        $this->participantReviewers($participantOrganization, $event->schoolYear, User::factory()->create());
        $scope = EventParticipationScope::create([
            'event_id' => $event->id,
            'organization_id' => $participantOrganization->id,
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => 'non_academic_org',
            'participant_name_snapshot' => 'Participant organization',
            'ppa_required' => true,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
        $this->mock(EventProposalSubmissionGuard::class)->shouldReceive('assertParticipantSubmittable')->twice();
        $participantService = app(ParticipantPpaPacketService::class);
        $actor = $this->faculty();

        try {
            $participantService->submitPacket($scope, $actor);
            $this->fail('OSA resolved without an assignment.');
        } catch (WorkflowAssignmentResolutionException $exception) {
            $this->assertStringContainsString('OSA could not be resolved', $exception->getMessage());
        }

        $this->assertSame(EventParticipationScope::PPA_DRAFT, $scope->fresh()->ppa_status);
        $this->assertDatabaseCount('proposal_workflow_runs', 0);
        $this->grantOsaAuthority($osa);
        $participantService->submitPacket($scope->fresh(), $actor);
        $this->assertSame(EventParticipationScope::PPA_SUBMITTED, $scope->fresh()->ppa_status);
        $this->assertDatabaseHas('proposal_workflow_tasks', ['assigned_role' => 'osa', 'assigned_user_id' => $osa->id]);
    }

    private function organization(?Department $department = null): Organization
    {
        return Organization::create([
            'name' => fake()->company(),
            'acronym' => fake()->unique()->bothify('ORG-####'),
            'type' => $department ? 'academic_unit' : 'non_academic_org',
            'college_id' => $department?->college_id,
            'department_id' => $department?->id,
            'status' => 'active',
        ]);
    }

    private function faculty(): User
    {
        return User::factory()->create()->assignRole('Faculty');
    }

    private function requiredStep(string $role): ProposalProcessStep
    {
        return new ProposalProcessStep([
            'step_key' => $role,
            'title' => $role,
            'is_required' => true,
            'condition_config' => ['assigned_role' => $role, 'allow_unassigned_required' => true],
        ]);
    }
}
