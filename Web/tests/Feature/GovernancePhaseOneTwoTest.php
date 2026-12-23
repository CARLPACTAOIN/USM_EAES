<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\AdminScopeService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovernancePhaseOneTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_bootstrap_reuses_an_existing_account_and_refuses_a_second_run(): void
    {
        $existing = User::factory()->create(['email' => 'osa@usm.edu.ph']);

        $this->artisan('eaes:create-first-osa', ['email' => 'OSA@usm.edu.ph', 'name' => 'OSA Lead'])
            ->assertSuccessful();

        $assignment = $existing->adminAssignments()->sole();
        $this->assertSame('bootstrap', $assignment->source_type);
        $this->assertNull($assignment->school_year_id);
        $this->assertTrue($existing->fresh()->hasRole(AdminAssignmentService::OSA_ROLE));
        $this->actingAs($existing->fresh())->get(route('dashboard.admin-users'))->assertOk();
        $this->assertSame('bootstrap', AuditLog::where('target_id', $assignment->id)->sole()->details['source_type']);

        $this->artisan('eaes:create-first-osa', ['email' => 'second@usm.edu.ph', 'name' => 'Second OSA'])
            ->expectsOutput('An active OSA assignment already exists.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'second@usm.edu.ph']);
    }

    public function test_osa_requires_an_effective_assignment_even_when_the_role_remains(): void
    {
        $osa = User::factory()->create();
        $osa->assignRole(AdminAssignmentService::OSA_ROLE);
        $scopes = app(AdminScopeService::class);

        $this->assertNull($scopes->forUser($osa));
        $this->assertTrue($scopes->lacksAuthorityAssignment($osa));
        $this->actingAs($osa)->get(route('dashboard.admin-users'))->assertForbidden();
        $this->get(route('dashboard.officer-roster-workspace.index'))->assertForbidden();

        $assignment = $osa->adminAssignments()->create([
            'role_name' => AdminAssignmentService::OSA_ROLE,
            'academic_year' => AdminAssignment::YEAR_UNASSIGNED,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);

        $this->assertSame($assignment->id, $scopes->forUser($osa)?->assignment?->id);
        $this->assertFalse($scopes->lacksAuthorityAssignment($osa));
        $this->get(route('dashboard.admin-users'))->assertOk();

        $assignment->update(['term_end' => today()->subDay()]);
        $this->assertNull($scopes->forUser($osa));
        $this->get(route('dashboard.admin-users'))->assertForbidden();

        $assignment->update(['term_end' => null, 'term_start' => today()->addDay()]);
        $this->assertTrue($scopes->lacksAuthorityAssignment($osa));
        $this->get(route('dashboard.admin-users'))->assertForbidden();
    }

    public function test_osa_api_scope_requires_effective_authority(): void
    {
        $osa = User::factory()->create()->assignRole(AdminAssignmentService::OSA_ROLE);

        $this->withToken($osa->createToken('test')->plainTextToken)
            ->getJson('/api/v1/events')
            ->assertForbidden();
    }

    public function test_osa_appointment_and_revocation_update_roles_and_audit(): void
    {
        $osa = $this->bootstrapOsa();
        $staff = User::factory()->create();

        $this->actingAs($osa)->from(route('dashboard.admin-users'))
            ->post(route('dashboard.admin-users.osa.appoint'), ['osa_email' => $staff->email])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'osa-staff']))
            ->assertSessionHasNoErrors();

        $assignment = $staff->adminAssignments()->sole();
        $this->assertTrue($staff->fresh()->hasRole(AdminAssignmentService::OSA_ROLE));
        $this->assertNull($assignment->school_year_id);

        $this->get(route('dashboard.admin-users', ['tab' => 'osa-staff']))
            ->assertOk()
            ->assertSee('Add OSA staff')
            ->assertSee($staff->email)
            ->assertSee('wire:click="confirmRevoke(\''.$assignment->id.'\')"', false);

        $this->post(route('dashboard.admin-users.osa.revoke', $assignment), ['reason' => 'Staff handover.'])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'osa-staff']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($staff->fresh()->hasRole(AdminAssignmentService::OSA_ROLE));
        $this->assertSame(AdminAssignment::STATUS_REVOKED, $assignment->fresh()->status);
        foreach (['create-admin-assignment', 'revoke-admin-assignment'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['admin_id' => $osa->id, 'target_id' => $assignment->id, 'action' => $action]);
        }
    }

    public function test_last_osa_cannot_self_revoke_expire_or_use_authority_override(): void
    {
        $osa = $this->bootstrapOsa();
        $assignment = $osa->adminAssignments()->sole();

        $this->actingAs($osa)->from(route('dashboard.admin-users'))
            ->post(route('dashboard.admin-users.osa.revoke', $assignment))
            ->assertSessionHasErrorsIn('osa', ['osa' => 'The last active OSA assignment cannot be revoked.']);

        $this->postJson(route('dashboard.admin-assignments.revoke', $assignment))
            ->assertUnprocessable()->assertJsonValidationErrors('osa');

        $this->postJson(route('dashboard.admin-assignments.expire', $assignment))
            ->assertUnprocessable()->assertJsonValidationErrors('osa');

        $this->postJson(route('dashboard.osa-authority-overrides.store'), [
            'action' => 'revoke',
            'assignment_id' => $assignment->id,
            'reason' => 'Attempt to revoke OSA by override',
        ])->assertUnprocessable()->assertJsonValidationErrors('assignment_id');

        $this->assertSame(AdminAssignment::STATUS_ACTIVE, $assignment->fresh()->status);
        $this->assertTrue($osa->fresh()->hasRole(AdminAssignmentService::OSA_ROLE));
    }

    public function test_osa_can_step_down_with_a_successor_and_loses_access(): void
    {
        $osa = $this->bootstrapOsa();
        $successor = User::factory()->create();
        $assignment = $osa->adminAssignments()->sole();

        $this->actingAs($successor)->post(route('dashboard.admin-users.osa.appoint'), ['osa_email' => $successor->email])
            ->assertForbidden();

        $this->actingAs($osa)->post(route('dashboard.admin-users.osa.appoint'), ['osa_email' => $successor->email])
            ->assertSessionHasNoErrors();

        $this->post(route('dashboard.admin-users.osa.revoke', $assignment))
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse($osa->fresh()->hasRole(AdminAssignmentService::OSA_ROLE));
        $this->assertTrue($successor->fresh()->hasRole(AdminAssignmentService::OSA_ROLE));
    }

    public static function invalidYears(): array
    {
        return [
            'format' => [['label' => 'AY 2026'], 'label'],
            'consecutive' => [['label' => '2026-2028'], 'label'],
            'start outside label' => [['starts_on' => '2025-07-01'], 'starts_on'],
            'end outside label' => [['ends_on' => '2028-02-01'], 'ends_on'],
            'end before start' => [['ends_on' => '2026-06-01'], 'ends_on'],
            'end equal to start' => [['ends_on' => '2026-07-01'], 'ends_on'],
        ];
    }

    #[DataProvider('invalidYears')]
    public function test_school_year_validation_rejects_invalid_input(array $overrides, string $field): void
    {
        $osa = $this->bootstrapOsa();
        $this->actingAs($osa)
            ->postJson(route('dashboard.school-years.store'), $overrides + $this->yearData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_drafts_can_be_created_edited_and_deleted_with_overlap_validation(): void
    {
        $osa = $this->bootstrapOsa();
        $workspace = route('dashboard.school-years.workspace.index');
        $data = $this->yearData();

        $this->actingAs($osa)->from($workspace)
            ->post(route('dashboard.school-years.workspace.store'), $data)
            ->assertRedirect($workspace)
            ->assertSessionHasNoErrors();

        $draft = SchoolYear::where('label', $data['label'])->sole();
        $other = ['label' => '2027-2028', 'starts_on' => '2027-06-30', 'ends_on' => '2028-06-30'];
        $this->postJson(route('dashboard.school-years.store'), $other)
            ->assertUnprocessable()->assertJsonValidationErrors('starts_on');

        $this->post(route('dashboard.school-years.workspace.store'), ['starts_on' => '2027-07-01'] + $other)
            ->assertRedirect($workspace)->assertSessionHasNoErrors();
        $next = SchoolYear::where('label', $other['label'])->sole();

        $this->put(route('dashboard.school-years.workspace.update', $next), $other)
            ->assertSessionHasErrors('starts_on');

        $this->put(route('dashboard.school-years.workspace.update', $draft), ['starts_on' => '2026-07-02'] + $data)
            ->assertRedirect($workspace)->assertSessionHasNoErrors();
        $this->assertSame('2026-07-02', $draft->fresh()->starts_on->toDateString());

        $this->delete(route('dashboard.school-years.workspace.destroy', $draft))
            ->assertRedirect($workspace)->assertSessionHasNoErrors();
        $this->assertModelMissing($draft);
    }

    public function test_active_and_closed_years_cannot_be_edited_or_deleted(): void
    {
        $osa = $this->bootstrapOsa();
        $active = SchoolYear::factory()->active($osa)->create($this->yearData());
        $closed = SchoolYear::factory()->closed($osa)->create();

        $this->actingAs($osa)->from(route('dashboard.school-years.workspace.index'));

        foreach ([$active, $closed] as $year) {
            $this->put(route('dashboard.school-years.workspace.update', $year), [
                'label' => $year->label,
                'starts_on' => $year->starts_on->toDateString(),
                'ends_on' => $year->ends_on->toDateString(),
            ])->assertSessionHasErrors('school_year');

            $this->delete(route('dashboard.school-years.workspace.destroy', $year))
                ->assertSessionHasErrors('school_year');
            $this->assertModelExists($year);
        }
    }

    public function test_activation_requires_current_confirmation_and_closes_the_previous_year_even_outside_dates(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 1));
        $osa = $this->bootstrapOsa();
        $previous = SchoolYear::factory()->active($osa)->create($this->yearData());
        $next = SchoolYear::factory()->create(['label' => '2027-2028', 'starts_on' => '2027-07-01', 'ends_on' => '2028-06-30']);
        $workspace = route('dashboard.school-years.workspace.index');
        $activation = route('dashboard.school-years.workspace.activate', $next);

        $this->actingAs($osa)->get($workspace)->assertOk()
            ->assertSee('Today is outside this school year')
            ->assertSee('will close')
            ->assertSee($previous->label);

        $this->from($workspace)->postJson($activation, ['previous_active_id' => $previous->id])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation_label');
        $this->post($activation, ['confirmation_label' => $previous->label, 'previous_active_id' => $previous->id])
            ->assertSessionHasErrors('confirmation_label');
        $this->post($activation, ['confirmation_label' => $next->label, 'previous_active_id' => ''])
            ->assertSessionHasErrors('school_year');

        $this->assertSame(SchoolYear::STATUS_ACTIVE, $previous->fresh()->status);

        $this->post($activation, ['confirmation_label' => $next->label, 'previous_active_id' => $previous->id])
            ->assertRedirect(route('dashboard.school-years.workspace.setup', $next))->assertSessionHasNoErrors();

        $this->assertSame(SchoolYear::STATUS_CLOSED, $previous->fresh()->status);
        $this->assertTrue(SchoolYear::active()->is($next));

        $this->post(route('dashboard.school-years.workspace.transition.open', $next), ['transition_ends_at' => '2027-08-01'])
            ->assertRedirect($workspace)->assertSessionHasNoErrors();
        $this->assertTrue($next->fresh()->isTransitionOpen());

        $this->post(route('dashboard.school-years.workspace.transition.close', $next), ['reason' => 'Handover completed.'])
            ->assertRedirect($workspace)->assertSessionHasNoErrors();
        $this->assertFalse($next->fresh()->isTransitionOpen());
    }

    public function test_only_osa_sees_dashboard_setup_prompt_and_only_with_no_active_year(): void
    {
        $osa = $this->bootstrapOsa();
        $hr = User::factory()->create();
        app(AdminAssignmentService::class)->createAssignment($hr, 'HR Admin', null, null, '2026-2027', null, null, null, $osa);

        $workspace = route('dashboard.school-years.workspace.index');
        $this->actingAs($hr)->get($workspace)->assertForbidden();
        $this->actingAs($hr)->get(route('dashboard'))
            ->assertOk()->assertDontSee('No active school year')->assertDontSee($workspace);

        $this->actingAs($osa)->get(route('dashboard'))
            ->assertOk()->assertSee('No active school year')->assertSee($workspace);

        $draft = SchoolYear::factory()->create($this->yearData());
        $this->post(route('dashboard.school-years.workspace.activate', $draft), [
            'confirmation_label' => $draft->label,
            'previous_active_id' => '',
        ])->assertRedirect(route('dashboard.school-years.workspace.setup', $draft))->assertSessionHasNoErrors();

        $this->get(route('dashboard'))->assertOk()->assertDontSee('No active school year');
    }

    public function test_admin_assignment_defaults_to_the_active_school_year_label(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 15));
        $osa = $this->bootstrapOsa();
        $active = SchoolYear::factory()->active($osa)->create($this->yearData());
        $custodian = User::factory()->create();

        $this->actingAs($osa)->post(route('dashboard.admin-users.create'), [
            'email' => $custodian->email,
            'role' => 'Venue Custodian',
        ])->assertSessionHasNoErrors();

        $assignment = $custodian->adminAssignments()->sole();
        $this->assertSame($active->label, $assignment->academic_year);
        $this->assertSame($active->id, $assignment->school_year_id);
    }

    private function bootstrapOsa(): User
    {
        $this->artisan('eaes:create-first-osa', ['email' => 'osa@usm.edu.ph', 'name' => 'OSA Lead'])->assertSuccessful();

        return User::where('email', 'osa@usm.edu.ph')->sole();
    }

    private function yearData(): array
    {
        return ['label' => '2026-2027', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30'];
    }
}
