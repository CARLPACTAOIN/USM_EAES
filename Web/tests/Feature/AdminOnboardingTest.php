<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\AdminAccessWorkspace;
use App\Livewire\Dashboard\OrganizationsRegistry;
use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\College;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationOfficerRoster;
use App\Models\OsaAuthorityOverride;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\OsaAuthorityOverrideService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_ordinary_assignment_dates_control_authority_and_allow_open_bounds(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Society Admin');
        $assignment = $user->adminAssignments()->create([
            'role_name' => 'Society Admin',
            'academic_year' => AdminAssignment::YEAR_UNASSIGNED,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $assignment->update(['term_end' => today()]);
        $this->get(route('dashboard'))->assertOk();

        $assignment->update(['term_end' => today()->subDay()]);
        $this->get(route('dashboard'))->assertRedirect(route('authority-context.index'));
        app(AdminAssignmentService::class)->syncUserProjection($user);
        $this->assertFalse($user->hasRole('Society Admin'));

        $assignment->update(['term_start' => today()->addDay(), 'term_end' => null]);
        app(AdminAssignmentService::class)->syncUserProjection($user);
        $this->get(route('dashboard'))->assertRedirect(route('authority-context.index'));

        $this->travel(1)->day();
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_student_cannot_access_admin_application_routes(): void
    {
        $student = $this->createStudent();

        $this->actingAs($student)
            ->get('/portal/admin-applications')
            ->assertNotFound();

        $this->actingAs($student)
            ->post('/portal/admin-applications')
            ->assertNotFound();
    }

    public function test_student_portal_does_not_show_admin_application_link(): void
    {
        $this->actingAs($this->createStudent())
            ->get(route('portal'))
            ->assertOk()
            ->assertDontSee('Admin Application');
    }

    public function test_osa_can_create_society_organization(): void
    {
        [$college, $program] = $this->createCollegeAndProgram();
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->post(route('dashboard.organizations.store'), [
                'name' => 'Philippine Society of Information Technology Students',
                'acronym' => 'PSITS',
                'type' => 'society',
                'college_id' => $college->id,
                'program_ids' => [$program->id],
                'status' => 'active',
            ])
            ->assertRedirect(route('dashboard.organizations.index'))
            ->assertSessionHasNoErrors();

        $organization = Organization::where('acronym', 'PSITS')->firstOrFail();
        $this->assertSame('society', $organization->type);
        $this->assertNotNull($organization->department_id);
        $this->assertTrue($organization->programs()->where('program_id', $program->id)->exists());
        $this->assertDatabaseHas('audit_logs', [
            'target_id' => $organization->id,
            'admin_id' => $osa->id,
            'action' => 'create-organization',
        ]);
    }

    public function test_admin_access_refuses_to_create_or_grant_authority_to_non_usm_accounts(): void
    {
        SchoolYear::create(['label' => '2026-2027', 'starts_on' => today()->subMonth(), 'ends_on' => today()->addMonths(10), 'status' => SchoolYear::STATUS_ACTIVE, 'activated_at' => now()]);
        $osa = $this->createOsa();
        $payload = [
            'role' => 'Venue Custodian',
            'academic_year' => '2026-2027',
            'term_start' => today()->toDateString(),
            'term_end' => today()->addMonths(6)->toDateString(),
        ];

        $this->actingAs($osa)->post(route('dashboard.admin-users.create'), $payload + ['person_query' => 'teresita.ramos@gmail.com'])
            ->assertSessionHasErrors('person_query');
        $this->assertDatabaseMissing('users', ['email' => 'teresita.ramos@gmail.com']);

        $existing = User::factory()->create(['email' => 'legacy.staff@gmail.com']);
        $this->actingAs($osa)->post(route('dashboard.admin-users.create'), $payload + ['email' => $existing->email])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('admin_assignments', ['user_id' => $existing->id]);

        try {
            app(AdminAssignmentService::class)->appointOsa($existing, $osa);
            $this->fail('A non-USM account was appointed as OSA.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('osa_email', $exception->errors());
        }

        $this->assertFalse(User::isInstitutionalEmail('someone@usm.edu.ph.evil.com'));
        $this->assertTrue(User::isInstitutionalEmail('Staff.Name@USM.edu.ph'));
    }

    public function test_custodian_terms_use_selected_school_year_boundaries_and_refuse_dates_outside_them(): void
    {
        $osa = $this->createOsa();
        $custodian = User::factory()->create();
        $route = route('dashboard.admin-users.create');
        $identity = ['role' => 'Venue Custodian', 'email' => $custodian->email];

        $this->actingAs($osa)->post($route, $identity)->assertSessionHasErrors('academic_year');

        $year = SchoolYear::factory()->create([
            'starts_on' => today()->subMonth(),
            'ends_on' => today()->addMonths(2),
        ]);
        $payload = $identity + ['academic_year' => $year->label];

        $this->post($route, $payload + [
            'term_start' => $year->starts_on->copy()->subDay()->toDateString(),
            'term_end' => $year->ends_on->copy()->addDay()->toDateString(),
        ])->assertSessionHasErrors(['term_start', 'term_end']);
        $this->assertDatabaseMissing('admin_assignments', ['user_id' => $custodian->id]);

        $this->post($route, $payload + [
            'term_start' => $year->starts_on->toDateString(),
            'term_end' => $year->ends_on->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->post($route, $payload)->assertSessionHasErrors([
            'email' => 'This person already has an active Venue Custodian assignment for this School Year.',
        ]);
        $this->assertSame(1, $custodian->adminAssignments()->count());
    }

    public function test_custodian_assignment_can_be_reissued_after_revocation_or_expiry_and_in_another_year(): void
    {
        $osa = $this->createOsa();
        $custodian = User::factory()->create();
        $year = SchoolYear::factory()->create([
            'label' => '2026-2027',
            'starts_on' => today()->subMonth(),
            'ends_on' => today()->addMonths(2),
        ]);
        $nextYear = SchoolYear::factory()->create([
            'label' => '2027-2028',
            'starts_on' => $year->ends_on->copy()->addDay(),
            'ends_on' => $year->ends_on->copy()->addYear(),
        ]);
        $service = app(AdminAssignmentService::class);
        $grant = fn (SchoolYear $year) => $service->createAssignment($custodian, 'Venue Custodian', null, null, $year->label, null, null, null, $osa);

        $initial = $grant($year);
        $this->assertSame($year->starts_on->toDateString(), $initial->term_start->toDateString());
        $this->assertSame($year->ends_on->toDateString(), $initial->term_end->toDateString());
        $this->assertFalse($initial->is_primary_admin);
        $this->assertSame($nextYear->id, $grant($nextYear)->school_year_id);

        try {
            app(OsaAuthorityOverrideService::class)->execute([
                'action' => 'grant',
                'role_name' => 'Venue Custodian',
                'target_user_id' => $custodian->id,
                'school_year_id' => $year->id,
                'academic_year' => $year->label,
                'reason' => 'Test duplicate custodian override.',
            ], $osa);
            $this->fail('A duplicate custodian override was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('target_user_id', $exception->errors());
        }

        $service->revokeAssignment($initial, $osa, 'Reissue test appointment.');
        $replacement = $grant($year);
        $service->expireAssignment($replacement, $osa);
        $this->assertNotSame($replacement->id, $grant($year)->id);
    }

    public function test_osa_can_provision_a_venue_custodian_without_an_organization_scope(): void
    {
        $custodian = User::factory()->create();
        SchoolYear::create(['label' => '2026-2027', 'starts_on' => today()->subMonth(), 'ends_on' => today()->addMonths(10), 'status' => SchoolYear::STATUS_ACTIVE, 'activated_at' => now()]);

        $this->actingAs($this->createOsa())->post(route('dashboard.admin-users.create'), [
            'email' => $custodian->email,
            'role' => 'Venue Custodian',
            'academic_year' => '2026-2027',
            'term_start' => today()->subDay()->toDateString(),
            'term_end' => today()->addMonths(10)->toDateString(),
        ])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'approvers']))
            ->assertSessionHasNoErrors();

        $this->assertTrue($custodian->fresh()->hasRole('Venue Custodian'));
        $this->assertDatabaseHas('admin_assignments', [
            'user_id' => $custodian->id,
            'role_name' => 'Venue Custodian',
            'organization_id' => null,
            'is_primary_admin' => false,
        ]);

        $this->get(route('dashboard.admin-users'))
            ->assertOk()
            ->assertDontSee($custodian->email);

        $this->get(route('dashboard.admin-users', ['tab' => 'approvers']))
            ->assertOk()
            ->assertSee($custodian->email)
            ->assertSee('Assign venue custodian');
    }

    public function test_osa_can_assign_society_admin_without_changing_student_profile(): void
    {
        [$college, $program] = $this->createCollegeAndProgram();
        $homeOrganization = Organization::create([
            'college_id' => $college->id,
            'name' => 'Home Society',
            'acronym' => 'HOME',
            'type' => 'society',
            'status' => 'active',
        ]);
        $adminOrganization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);

        $student = $this->createStudent();
        $student->update([
            'organization_id' => $homeOrganization->id,
            'college_id' => $college->id,
            'program_id' => $program->id,
            'student_id_number' => '2026-0001',
            'qr_code_value' => 'QR-HOME-STUDENT',
        ]);

        $this->actingAs($this->createOsa())
            ->post(route('dashboard.admin-users.create'), [
                'student_id_number' => '2026-0001',
                'email' => $student->email,
                'role' => 'Society Admin',
                'organization_id' => $adminOrganization->id,
                'college_id' => $college->id,
                'academic_year' => '2026-2027',
                'term_start' => '2026-07-01',
                'term_end' => '2027-06-30',
                'position_title' => 'President',
            ])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'organization-admins']))
            ->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertTrue($student->hasRole('Society Admin'));
        $this->assertSame($homeOrganization->id, $student->organization_id);
        $this->assertSame($college->id, $student->college_id);
        $this->assertSame($program->id, $student->program_id);

        $this->assertDatabaseHas('admin_assignments', [
            'user_id' => $student->id,
            'role_name' => 'Society Admin',
            'organization_id' => $adminOrganization->id,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);
    }

    public function test_osa_authority_override_requires_a_reason(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $schoolYear = SchoolYear::factory()->create([
            'label' => '2026-2027',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        $student = $this->createStudent('override.target@usm.edu.ph');

        $this->actingAs($this->createOsa())
            ->from(route('dashboard.admin-users', ['tab' => 'overrides']))
            ->post(route('dashboard.osa-authority-overrides.store'), [
                'action' => OsaAuthorityOverride::ACTION_GRANT,
                'target_user_id' => $student->id,
                'role_name' => 'Society Admin',
                'organization_id' => $organization->id,
                'college_id' => $college->id,
                'school_year_id' => $schoolYear->id,
                'academic_year' => '2026-2027',
                'term_start' => '2026-07-01',
                'term_end' => '2027-06-30',
                'position_title' => 'Emergency acting president',
                'reason' => '',
            ])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'overrides']))
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseCount('osa_authority_overrides', 0);
        $this->assertDatabaseMissing('admin_assignments', [
            'user_id' => $student->id,
            'source_type' => AdminAssignment::SOURCE_OSA_OVERRIDE,
        ]);
    }

    public function test_osa_authority_override_requires_compatible_exact_scope(): void
    {
        $schoolYear = SchoolYear::factory()->create([
            'label' => '2026-2027',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        $student = $this->createStudent('override.scope@usm.edu.ph');

        $this->actingAs($this->createOsa())
            ->from(route('dashboard.admin-users', ['tab' => 'overrides']))
            ->post(route('dashboard.osa-authority-overrides.store'), [
                'action' => OsaAuthorityOverride::ACTION_GRANT,
                'target_user_id' => $student->id,
                'role_name' => 'Society Admin',
                'school_year_id' => $schoolYear->id,
                'academic_year' => '2026-2027',
                'position_title' => 'Emergency acting president',
                'reason' => 'OSA must resolve an exceptional authority dispute for one scoped organization.',
            ])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'overrides']))
            ->assertSessionHasErrors('organization_id');

        $this->assertDatabaseCount('osa_authority_overrides', 0);
    }

    public function test_osa_can_grant_reasoned_authority_override_with_audit_projection(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $schoolYear = SchoolYear::factory()->create([
            'label' => '2026-2027',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        $target = $this->createStudent('override.grant@usm.edu.ph');
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->post(route('dashboard.osa-authority-overrides.store'), [
                'action' => OsaAuthorityOverride::ACTION_GRANT,
                'target_user_id' => $target->id,
                'role_name' => 'Society Admin',
                'organization_id' => $organization->id,
                'college_id' => $college->id,
                'school_year_id' => $schoolYear->id,
                'academic_year' => '2026-2027',
                'term_start' => '2026-07-01',
                'term_end' => '2027-06-30',
                'position_title' => 'Emergency acting president',
                'reason' => 'Adviser verified a dispute and OSA must temporarily restore signing authority.',
            ])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'overrides']))
            ->assertSessionHasNoErrors();

        $override = OsaAuthorityOverride::query()->sole();
        $assignment = AdminAssignment::query()
            ->where('source_type', AdminAssignment::SOURCE_OSA_OVERRIDE)
            ->where('source_id', $override->id)
            ->sole();

        $this->assertSame(OsaAuthorityOverride::ACTION_GRANT, $override->action);
        $this->assertSame($target->id, $override->target_user_id);
        $this->assertSame($osa->id, $override->actor_id);
        $this->assertSame($assignment->id, $override->projected_assignment_id);
        $this->assertSame(AdminAssignment::STATUS_ACTIVE, $assignment->status);
        $this->assertSame($target->id, $assignment->user_id);
        $this->assertSame($organization->id, $assignment->organization_id);
        $this->assertSame($schoolYear->id, $assignment->school_year_id);
        $this->assertTrue($target->fresh()->hasRole('Society Admin'));

        $auditLog = AuditLog::where('action', 'execute-osa-authority-override')
            ->where('target_id', $override->id)
            ->firstOrFail();

        $this->assertSame($osa->id, $auditLog->admin_id);
        $this->assertSame($assignment->id, $auditLog->details['assignment_id']);
        $this->assertSame('grant', $auditLog->details['action']);
        $this->assertSame('Society Admin', $auditLog->details['role_name']);
        $this->assertSame($organization->id, $auditLog->details['organization_id']);
        $this->assertSame('Adviser verified a dispute and OSA must temporarily restore signing authority.', $auditLog->details['reason']);
    }

    public function test_future_dated_osa_authority_override_does_not_immediately_grant_permissions(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $schoolYear = SchoolYear::factory()->create([
            'label' => '2026-2027',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        $target = $this->createStudent('override.future@usm.edu.ph');

        $this->actingAs($this->createOsa())
            ->post(route('dashboard.osa-authority-overrides.store'), [
                'action' => OsaAuthorityOverride::ACTION_GRANT,
                'target_user_id' => $target->id,
                'role_name' => 'Society Admin',
                'organization_id' => $organization->id,
                'college_id' => $college->id,
                'school_year_id' => $schoolYear->id,
                'academic_year' => '2026-2027',
                'starts_at' => now()->addDays(10)->toDateTimeString(),
                'expires_at' => now()->addDays(20)->toDateTimeString(),
                'position_title' => 'Future acting president',
                'reason' => 'OSA pre-recorded an exceptional authority correction for a future transition window.',
            ])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'overrides']))
            ->assertSessionHasNoErrors();

        $assignment = AdminAssignment::where('source_type', AdminAssignment::SOURCE_OSA_OVERRIDE)->sole();

        $this->assertSame(now()->addDays(10)->toDateString(), $assignment->term_start->toDateString());
        $this->assertFalse($target->fresh()->hasRole('Society Admin'));
    }

    public function test_person_search_returns_picker_fields_for_osa_only(): void
    {
        $student = $this->createStudent('picker.student@usm.edu.ph');
        $student->update(['name' => 'Picker Student', 'student_id_number' => '2026-0042', 'program_code' => 'BSIT', 'year_level' => '2nd_year']);
        $staff = $this->createStudent('picker.staff@usm.edu.ph');
        $staff->update(['name' => 'Picker Staff']);
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->getJson(route('dashboard.admin-users.search', ['q' => 'p']))
            ->assertOk()
            ->assertExactJson([]);

        $this->actingAs($osa)
            ->getJson(route('dashboard.admin-users.search', ['q' => 'Picker']))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Picker Staff')
            ->assertJsonPath('0.detail', null)
            ->assertJsonPath('1.id', $student->id)
            ->assertJsonPath('1.email', 'picker.student@usm.edu.ph')
            ->assertJsonPath('1.student_id_number', '2026-0042')
            ->assertJsonPath('1.detail', '2026-0042 · BSIT 2nd year');

        $this->actingAs($osa)
            ->getJson(route('dashboard.admin-users.search', ['q' => '2026-0042']))
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $student->id);

        $this->actingAs($student)
            ->getJson(route('dashboard.admin-users.search', ['q' => 'Picker']))
            ->assertForbidden();
    }

    public function test_institutional_scope_selects_are_searchable_and_departments_grouped_by_college(): void
    {
        [$college] = $this->createCollegeAndProgram();

        $html = $this->actingAs($this->createOsa())
            ->get(route('dashboard.admin-users'))
            ->assertOk()
            ->getContent();

        foreach (['appointment-organization', 'appointment-department', 'appointment-college', 'admin-college', 'admin-org'] as $id) {
            $this->assertMatchesRegularExpression('/<select[^>]*id="'.$id.'"[^>]*data-searchable/s', $html, $id);
        }

        $this->assertStringContainsString('<optgroup label="'.e($college->name).'">', $html);
    }

    public function test_assign_admin_modal_restores_the_picked_person_after_a_validation_error(): void
    {
        $this->actingAs($this->createOsa())
            ->withSession(['_old_input' => [
                'email' => 'kept.person@usm.edu.ph',
                'name' => 'Kept Person',
                'person_query' => 'kept',
            ]])
            ->get(route('dashboard.admin-users', ['tab' => 'organization-admins']))
            ->assertOk()
            ->assertSee('id="assign-admin-person"', false)
            ->assertSee('role="combobox"', false)
            ->assertSee('name="person_query"', false)
            ->assertSee('Kept Person')
            ->assertSee('kept.person@usm.edu.ph');
    }

    public function test_osa_can_assign_admin_from_typed_person_search_email(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'Typed Search Society',
            'acronym' => 'TSS',
            'type' => 'society',
            'status' => 'active',
        ]);

        $this->actingAs($this->createOsa())
            ->post(route('dashboard.admin-users.create'), [
                'person_query' => 'typed.search@usm.edu.ph',
                'role' => 'Society Admin',
                'organization_id' => $organization->id,
                'college_id' => $college->id,
                'academic_year' => '2026-2027',
            ])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'organization-admins']))
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'typed.search@usm.edu.ph')->firstOrFail();

        $this->assertTrue($user->hasRole('Society Admin'));
        $this->assertDatabaseHas('admin_assignments', [
            'user_id' => $user->id,
            'role_name' => 'Society Admin',
            'organization_id' => $organization->id,
            'college_id' => $college->id,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);
    }

    public function test_assign_admin_returns_modal_error_for_unknown_typed_student_id(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'Unknown Student Society',
            'acronym' => 'USS',
            'type' => 'society',
            'status' => 'active',
        ]);

        $this->actingAs($this->createOsa())
            ->from(route('dashboard.admin-users'))
            ->post(route('dashboard.admin-users.create'), [
                'person_query' => '2026-4040',
                'role' => 'Society Admin',
                'organization_id' => $organization->id,
                'college_id' => $college->id,
                'academic_year' => '2026-2027',
            ])
            ->assertRedirect(route('dashboard.admin-users'))
            ->assertSessionHasErrors('person_query');

        $this->assertDatabaseMissing('admin_assignments', [
            'role_name' => 'Society Admin',
            'organization_id' => $organization->id,
            'academic_year' => '2026-2027',
        ]);
    }

    public function test_osa_can_assign_usg_and_lsg_admins_with_correct_scope(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $usg = Organization::create([
            'college_id' => null,
            'name' => 'University Student Government',
            'acronym' => 'USG',
            'type' => 'usg',
            'status' => 'active',
        ]);
        $lsg = Organization::create([
            'college_id' => $college->id,
            'name' => 'CEIT Local Student Government',
            'acronym' => 'CEIT LSG',
            'type' => 'lsg',
            'status' => 'active',
        ]);

        $usgOfficer = $this->createStudent('usg.officer@usm.edu.ph');
        $lsgOfficer = $this->createStudent('lsg.officer@usm.edu.ph');
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->post(route('dashboard.admin-users.create'), [
                'email' => $usgOfficer->email,
                'role' => 'USG Admin',
                'organization_id' => $usg->id,
                'academic_year' => '2026-2027',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($osa)
            ->post(route('dashboard.admin-users.create'), [
                'email' => $lsgOfficer->email,
                'role' => 'LSG Admin',
                'college_id' => $college->id,
                'organization_id' => $lsg->id,
                'academic_year' => '2026-2027',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('admin_assignments', [
            'user_id' => $usgOfficer->id,
            'role_name' => 'USG Admin',
            'organization_id' => $usg->id,
            'college_id' => null,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('admin_assignments', [
            'user_id' => $lsgOfficer->id,
            'role_name' => 'LSG Admin',
            'organization_id' => $lsg->id,
            'college_id' => $college->id,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);
    }

    public function test_osa_cannot_assign_super_admin_through_admin_access(): void
    {
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->post(route('dashboard.admin-users.create'), [
                'name' => 'New OSA Staff',
                'email' => 'newosa@usm.edu.ph',
                'password' => 'password123',
                'role' => 'Super Admin (OSA)',
                'academic_year' => '2026-2027',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', [
            'email' => 'newosa@usm.edu.ph',
        ]);

        $this->assertDatabaseMissing('admin_assignments', [
            'role_name' => 'Super Admin (OSA)',
            'academic_year' => '2026-2027',
        ]);
    }

    public function test_osa_cannot_assign_hr_admin_through_admin_access(): void
    {
        $osa = $this->createOsa();
        $hrUnit = Organization::create([
            'college_id' => null,
            'name' => 'Human Resource Management Office',
            'acronym' => 'HRMO',
            'type' => 'hr_unit',
            'status' => 'active',
        ]);

        $this->actingAs($osa)
            ->post(route('dashboard.admin-users.create'), [
                'name' => 'HR Staff',
                'email' => 'hr.staff@usm.edu.ph',
                'password' => 'password123',
                'role' => 'HR Admin',
                'organization_id' => $hrUnit->id,
                'academic_year' => '2026-2027',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', [
            'email' => 'hr.staff@usm.edu.ph',
        ]);

        $this->assertDatabaseMissing('admin_assignments', [
            'role_name' => 'HR Admin',
            'organization_id' => $hrUnit->id,
            'academic_year' => '2026-2027',
        ]);
    }

    public function test_osa_can_assign_academic_unit_and_office_event_admins(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $academicUnit = Organization::create([
            'college_id' => $college->id,
            'name' => 'CEIT Academic Programs Office',
            'acronym' => 'CEIT APO',
            'type' => 'academic_unit',
            'status' => 'active',
        ]);
        $office = Organization::create([
            'college_id' => null,
            'name' => 'Student Affairs and Services Office',
            'acronym' => 'SASO',
            'type' => 'administrative_office',
            'status' => 'active',
        ]);
        $academicAdmin = $this->createStudent('academic.admin@usm.edu.ph');
        $officeAdmin = $this->createStudent('office.admin@usm.edu.ph');
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->post(route('dashboard.admin-users.create'), [
                'email' => $academicAdmin->email,
                'role' => 'Academic Unit Admin',
                'organization_id' => $academicUnit->id,
                'college_id' => $college->id,
                'academic_year' => '2026-2027',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($osa)
            ->post(route('dashboard.admin-users.create'), [
                'email' => $officeAdmin->email,
                'role' => 'Office Event Admin',
                'organization_id' => $office->id,
                'academic_year' => '2026-2027',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('admin_assignments', [
            'user_id' => $academicAdmin->id,
            'role_name' => 'Academic Unit Admin',
            'organization_id' => $academicUnit->id,
            'college_id' => $college->id,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('admin_assignments', [
            'user_id' => $officeAdmin->id,
            'role_name' => 'Office Event Admin',
            'organization_id' => $office->id,
            'college_id' => null,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);
    }

    public function test_non_osa_cannot_manage_organizations_or_assign_admins(): void
    {
        [$college, $program] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $societyAdmin = $this->createStudent('society.admin@usm.edu.ph');
        $societyAdmin->assignRole('Society Admin');

        $this->actingAs($societyAdmin)
            ->get(route('dashboard.admin-users'))
            ->assertForbidden();

        $this->actingAs($societyAdmin)
            ->get(route('dashboard.admin-users', ['tab' => 'audit-history']))
            ->assertForbidden();

        $this->actingAs($societyAdmin)
            ->post(route('dashboard.organizations.store'), [
                'name' => 'Blocked Society',
                'acronym' => 'BLOCK',
                'type' => 'society',
                'college_id' => $college->id,
                'program_ids' => [$program->id],
            ])
            ->assertForbidden();

        $this->actingAs($societyAdmin)
            ->post(route('dashboard.admin-users.create'), [
                'email' => 'another@usm.edu.ph',
                'role' => 'Society Admin',
                'organization_id' => $organization->id,
            ])
            ->assertForbidden();
    }

    public function test_non_osa_cannot_view_the_organizations_registry(): void
    {
        $this->actingAs($this->createStudent('registry.student@usm.edu.ph'))
            ->get(route('dashboard.organizations.index'))
            ->assertForbidden();
    }

    public function test_legacy_workspace_tabs_redirect_and_preserve_filters(): void
    {
        $this->actingAs($this->createOsa());

        $filters = ['org_search' => 'PSITS', 'org_type' => 'society', 'org_status' => 'active', 'orgsPage' => '2'];
        $this->get(route('dashboard.admin-users', ['tab' => 'organizations'] + $filters))
            ->assertRedirect(route('dashboard.organizations.index', $filters));

        $this->get(route('dashboard.admin-users', ['tab' => 'assignments', 'assign_search' => 'PSITS']))
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'organization-admins', 'assign_search' => 'PSITS']));

        $this->get(route('dashboard.admin-access', ['tab' => 'audit', 'audit_action' => 'create-organization']))
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'audit-history', 'audit_action' => 'create-organization']));
    }

    public function test_osa_access_workspace_and_organizations_registry_render_their_controls(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $society = Organization::create(['college_id' => $college->id, 'name' => 'PSITS', 'acronym' => 'PSITS', 'type' => 'society', 'status' => 'active']);
        Organization::create(['college_id' => $college->id, 'name' => 'CEIT Local Student Government', 'acronym' => 'CEIT LSG', 'type' => 'lsg', 'status' => 'active']);
        Organization::create(['college_id' => null, 'name' => 'University Student Government', 'acronym' => 'USG', 'type' => 'usg', 'status' => 'active']);

        $osa = $this->createOsa();
        $schoolYear = SchoolYear::factory()->active($osa)->create();
        OrganizationOfficerRoster::create([
            'organization_id' => $society->id,
            'school_year_id' => $schoolYear->id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
            'created_by' => $osa->id,
        ]);

        $response = $this->actingAs($osa)
            ->get(route('dashboard.admin-users'))
            ->assertOk()
            ->assertSee('Assign admin')
            ->assertSeeInOrder(['Organization admins', 'Approvers', 'OSA staff', 'Overrides', 'Audit history'])
            ->assertDontSee('id="create-org-modal"', false)
            ->assertDontSee('id="edit-org-modal"', false)
            ->assertDontSee('Pending Applications');

        $this->get(route('dashboard.organizations.index'))
            ->assertOk()
            ->assertSee('Organizations — Eventia')
            ->assertSee('id="create-org-modal"', false)
            ->assertSee('Roster verified')
            ->assertSee('Search code or program name')
            ->assertSee('Select all')
            ->assertSee('Choose the academic programs represented by this organization.');

        $content = $response->getContent();
        $modalStart = strpos($content, 'id="assign-admin-modal"');
        $modalEnd = strpos($content, '</dialog>', $modalStart);
        $this->assertNotFalse($modalStart);
        $this->assertNotFalse($modalEnd);
        $assignmentModal = substr($content, $modalStart, $modalEnd - $modalStart);

        $this->assertStringContainsString('USG Admin', $assignmentModal);
        $this->assertStringContainsString('LSG Admin', $assignmentModal);
        $this->assertStringContainsString('Society Admin', $assignmentModal);
        $this->assertStringContainsString('Academic Unit Admin', $assignmentModal);
        $this->assertStringContainsString('Office Event Admin', $assignmentModal);
        $this->assertStringNotContainsString('Super Admin (OSA)', $assignmentModal);
        $this->assertStringNotContainsString('HR Admin', $assignmentModal);
    }

    public function test_livewire_organizations_registry_filters_organizations_without_page_redirect(): void
    {
        [$college] = $this->createCollegeAndProgram();
        Organization::create(['college_id' => $college->id, 'name' => 'PSITS', 'acronym' => 'PSITS', 'type' => 'society', 'status' => 'active']);
        Organization::create(['college_id' => null, 'name' => 'University Student Government', 'acronym' => 'USG', 'type' => 'usg', 'status' => 'active']);

        Livewire::actingAs($this->createOsa())
            ->test(OrganizationsRegistry::class)
            ->assertSee('PSITS')
            ->assertSee('University Student Government')
            ->set('orgType', 'usg')
            ->assertSee('University Student Government')
            ->assertDontSee('PSITS');
    }

    public function test_livewire_admin_access_workspace_revokes_assignment_without_page_redirect(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $student = $this->createStudent('livewire.admin@usm.edu.ph');
        $osa = $this->createOsa();

        $assignment = app(AdminAssignmentService::class)->createAssignment(
            user: $student,
            roleName: 'Society Admin',
            organization: $organization,
            college: $college,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'President',
            approvedBy: $osa,
            isPrimaryAdmin: true
        );

        Livewire::actingAs($osa)
            ->test(AdminAccessWorkspace::class)
            ->assertSee('livewire.admin@usm.edu.ph')
            // P2-06: no revoke dialog per row; the one dialog is filled when Revoke is chosen.
            ->assertDontSee('id="revoke-assignment-modal"', false)
            ->call('confirmRevoke', $assignment->id)
            ->assertDispatched('open-modal', id: 'revoke-assignment-modal')
            ->assertSee('id="revoke-assignment-modal"', false)
            ->assertSee('will lose Society Admin access')
            ->set('revokeReasons.'.$assignment->id, 'Rotation ended.')
            ->call('revokeAssignment', $assignment->id)
            ->assertSee('Admin assignment revoked.')
            ->assertDispatched('close-modal', id: 'revoke-assignment-modal');

        $this->assertSame(AdminAssignment::STATUS_REVOKED, $assignment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'target_id' => $assignment->id,
            'admin_id' => $osa->id,
            'action' => 'revoke-admin-assignment',
        ]);
    }

    public function test_admin_assignment_lifecycle_writes_governance_audit_logs(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $student = $this->createStudent('audited.admin@usm.edu.ph');
        $osa = $this->createOsa();
        $service = app(AdminAssignmentService::class);

        $assignment = $service->createAssignment(
            user: $student,
            roleName: 'Society Admin',
            organization: $organization,
            college: $college,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'President',
            approvedBy: $osa,
            isPrimaryAdmin: true
        );

        $createLog = AuditLog::where('action', 'create-admin-assignment')
            ->where('target_id', $assignment->id)
            ->firstOrFail();

        $this->assertSame($osa->id, $createLog->admin_id);
        $this->assertSame($student->id, $createLog->details['user_id']);
        $this->assertSame('Society Admin', $createLog->details['role_name']);
        $this->assertSame($organization->id, $createLog->details['organization_id']);
        $this->assertSame($college->id, $createLog->details['college_id']);
        $this->assertSame('2026-2027', $createLog->details['academic_year']);
        $this->assertTrue((bool) $createLog->details['is_primary_admin']);

        $service->revokeAssignment($assignment, $osa, 'Rotation ended.');

        $revokeLog = AuditLog::where('action', 'revoke-admin-assignment')
            ->where('target_id', $assignment->id)
            ->firstOrFail();

        $this->assertSame($osa->id, $revokeLog->admin_id);
        $this->assertSame($student->id, $revokeLog->details['user_id']);
        $this->assertSame('Society Admin', $revokeLog->details['role_name']);
        $this->assertSame('Rotation ended.', $revokeLog->details['reason']);

        $expiringAssignment = $service->createAssignment(
            user: $this->createStudent('expiring.admin@usm.edu.ph'),
            roleName: 'Society Admin',
            organization: $organization,
            college: $college,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'Vice President',
            approvedBy: $osa,
            isPrimaryAdmin: false
        );

        $service->expireAssignment($expiringAssignment, $osa);

        $expireLog = AuditLog::where('action', 'expire-admin-assignment')
            ->where('target_id', $expiringAssignment->id)
            ->firstOrFail();

        $this->assertSame($osa->id, $expireLog->admin_id);
        $this->assertSame($expiringAssignment->user_id, $expireLog->details['user_id']);
        $this->assertSame('Society Admin', $expireLog->details['role_name']);
    }

    public function test_organization_updates_write_governance_audit_logs(): void
    {
        [$college, $program] = $this->createCollegeAndProgram();
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->post(route('dashboard.organizations.store'), [
                'name' => 'Philippine Society of Information Technology Students',
                'acronym' => 'PSITS',
                'type' => 'society',
                'college_id' => $college->id,
                'program_ids' => [$program->id],
                'status' => 'active',
            ])
            ->assertSessionHasNoErrors();

        $organization = Organization::where('acronym', 'PSITS')->firstOrFail();

        $this->actingAs($osa)
            ->put(route('dashboard.organizations.update', $organization), [
                'name' => 'Philippine Society of Information Technology Students',
                'acronym' => 'PSITS',
                'college_id' => $college->id,
                'program_ids' => [$program->id],
                'status' => 'inactive',
            ])
            ->assertRedirect(route('dashboard.organizations.index'))
            ->assertSessionHasNoErrors();

        $updateLog = AuditLog::where('action', 'update-organization')
            ->where('target_id', $organization->id)
            ->firstOrFail();

        $this->assertSame($osa->id, $updateLog->admin_id);
        $this->assertSame('Philippine Society of Information Technology Students', $updateLog->details['name']);
        $this->assertSame('PSITS', $updateLog->details['acronym']);
        $this->assertSame('society', $updateLog->details['type']);
        $this->assertSame('inactive', $updateLog->details['status']);
    }

    public function test_organization_edit_uses_one_dialog_and_reopens_it_after_a_failed_update(): void
    {
        [$college, $program] = $this->createCollegeAndProgram();
        $osa = $this->createOsa();
        $organization = Organization::create([
            'name' => 'Philippine Society of Information Technology Students',
            'acronym' => 'PSITS',
            'type' => 'society',
            'college_id' => $college->id,
            'status' => 'active',
        ]);

        Livewire::actingAs($osa)
            ->test(OrganizationsRegistry::class)
            ->assertDontSee('id="edit-org-modal"', false)
            ->call('editOrganization', $organization->id)
            ->assertDispatched('open-modal', id: 'edit-org-modal')
            ->assertSee('id="edit-org-modal"', false)
            ->assertSee(route('dashboard.organizations.update', $organization), false);

        $this->actingAs($osa)
            ->from(route('dashboard.organizations.index'))
            ->put(route('dashboard.organizations.update', $organization), ['name' => '', 'acronym' => 'PSITS', 'status' => 'active'])
            ->assertSessionHasErrors('name', null, 'organization');

        $this->actingAs($osa)
            ->get(route('dashboard.organizations.index'))
            ->assertOk()
            ->assertSee('id="edit-org-modal"', false)
            ->assertSee('data-modal-open-on-load', false)
            ->assertSee('Organization was not updated.');
    }

    public function test_scoped_admins_can_view_their_organization_profile(): void
    {
        [$college, $program] = $this->createCollegeAndProgram();
        $service = app(AdminAssignmentService::class);
        $osa = $this->createOsa();
        $year = SchoolYear::factory()->active($osa)->create(['label' => '2026-2027']);

        $roleCases = [
            ['Society Admin', 'society', $college, 'SOC'],
            ['USG Admin', 'usg', null, 'USG'],
            ['LSG Admin', 'lsg', $college, 'LSG'],
            ['Academic Unit Admin', 'academic_unit', $college, 'ACAD'],
            ['Office Event Admin', 'administrative_office', null, 'OFF'],
            ['HR Admin', 'hr_unit', null, 'HR'],
        ];

        foreach ($roleCases as [$role, $type, $orgCollege, $acronym]) {
            $organization = Organization::create([
                'college_id' => $orgCollege?->id,
                'name' => "{$acronym} Organization",
                'acronym' => $acronym,
                'type' => $type,
                'status' => 'active',
            ]);
            $organization->programs()->attach($program->id);
            $admin = $this->createStudent(strtolower($acronym).'.admin@usm.edu.ph');

            $service->createAssignment(
                user: $admin,
                roleName: $role,
                organization: $organization,
                college: $orgCollege,
                academicYear: $year->label,
                termStart: null,
                termEnd: null,
                positionTitle: 'Organization officer',
                approvedBy: $osa,
                isPrimaryAdmin: true
            );

            $page = route('dashboard.organizations.show', $organization);
            $this->actingAs($admin)
                ->get(route('dashboard.organization-profile'))
                ->assertRedirect($page);
            $this->get($page)
                ->assertOk()
                ->assertSee('Profile')
                ->assertSee($organization->name)
                ->assertSee($organization->acronym)
                ->assertSee('Upload logo')
                ->assertSee('Selected logo preview');
        }
    }

    public function test_osa_and_students_cannot_access_organization_profile_logo_management(): void
    {
        Storage::fake('public');
        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->get(route('dashboard.organization-profile'))
            ->assertForbidden();

        $this->actingAs($osa)
            ->put(route('dashboard.organization-profile.logo.update'), [
                'logo' => UploadedFile::fake()->image('osa-logo.png'),
            ])
            ->assertForbidden();

        $this->actingAs($osa)
            ->delete(route('dashboard.organization-profile.logo.destroy'))
            ->assertForbidden();

        $student = $this->createStudent('student-only@usm.edu.ph');

        $this->actingAs($student)
            ->get(route('dashboard.organization-profile'))
            ->assertForbidden();

        $this->actingAs($student)
            ->put(route('dashboard.organization-profile.logo.update'), [
                'logo' => UploadedFile::fake()->image('student-logo.png'),
            ])
            ->assertForbidden();
    }

    public function test_scoped_admin_can_upload_replace_and_remove_own_organization_logo(): void
    {
        Storage::fake('public');

        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $admin = $this->createScopedAdmin('Society Admin', $organization, $college);

        $this->actingAs($admin)
            ->put(route('dashboard.organization-profile.logo.update'), [
                'logo' => UploadedFile::fake()->image('logo.png', 400, 400),
            ])
            ->assertRedirect(route('dashboard.organizations.show', $organization))
            ->assertSessionHasNoErrors();

        $organization->refresh();
        $firstPath = $organization->logo_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $this->assertDatabaseHas('audit_logs', [
            'target_id' => $organization->id,
            'admin_id' => $admin->id,
            'action' => 'update-organization-logo',
        ]);

        $this->actingAs($admin)
            ->put(route('dashboard.organization-profile.logo.update'), [
                'logo' => UploadedFile::fake()->image('replacement.jpg', 500, 500),
            ])
            ->assertRedirect(route('dashboard.organizations.show', $organization))
            ->assertSessionHasNoErrors();

        $organization->refresh();
        $secondPath = $organization->logo_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        $this->actingAs($admin)
            ->delete(route('dashboard.organization-profile.logo.destroy'))
            ->assertRedirect(route('dashboard.organizations.show', $organization))
            ->assertSessionHasNoErrors();

        $organization->refresh();
        $this->assertNull($organization->logo_path);
        Storage::disk('public')->assertMissing($secondPath);

        $this->assertDatabaseHas('audit_logs', [
            'target_id' => $organization->id,
            'admin_id' => $admin->id,
            'action' => 'delete-organization-logo',
        ]);
    }

    public function test_uploaded_organization_logo_renders_where_org_placeholder_is_shown(): void
    {
        Storage::fake('public');

        [$college] = $this->createCollegeAndProgram();
        $logoPath = 'organizations/logos/psits.png';
        Storage::disk('public')->put($logoPath, 'fake image contents');

        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
            'logo_path' => $logoPath,
        ]);

        $osa = $this->createOsa();

        $this->actingAs($osa)
            ->get(route('dashboard.organizations.index'))
            ->assertOk()
            ->assertSee('/storage/'.$logoPath, false)
            ->assertSee('PSITS organization logo');

        $scopedAdmin = $this->createStudent('psits.analytics.admin@usm.edu.ph');
        app(AdminAssignmentService::class)->createAssignment(
            user: $scopedAdmin,
            roleName: 'Society Admin',
            organization: $organization,
            college: $college,
            academicYear: '2026-2027',
            termStart: null,
            termEnd: null,
            positionTitle: 'Organization officer',
            approvedBy: $osa,
            isPrimaryAdmin: true
        );

        $this->actingAs($scopedAdmin)
            ->get(route('dashboard.analytics'))
            ->assertOk()
            ->assertSee('/storage/'.$logoPath, false)
            ->assertSee('PSITS organization logo');
    }

    public function test_organization_profile_logo_validation_rejects_bad_type_and_oversized_files(): void
    {
        Storage::fake('public');

        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $admin = $this->createScopedAdmin('Society Admin', $organization, $college);

        $this->actingAs($admin)
            ->from(route('dashboard.organization-profile'))
            ->put(route('dashboard.organization-profile.logo.update'), [
                'logo' => UploadedFile::fake()->create('logo.pdf', 16, 'application/pdf'),
            ])
            ->assertRedirect(route('dashboard.organization-profile'))
            ->assertSessionHasErrors('logo');

        $this->actingAs($admin)
            ->from(route('dashboard.organization-profile'))
            ->put(route('dashboard.organization-profile.logo.update'), [
                'logo' => UploadedFile::fake()->create('large.png', 2049, 'image/png'),
            ])
            ->assertRedirect(route('dashboard.organization-profile'))
            ->assertSessionHasErrors('logo');

        $this->assertNull($organization->fresh()->logo_path);
    }

    public function test_osa_can_view_and_filter_admin_access_audit_history(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $student = $this->createStudent('filterable.admin@usm.edu.ph');
        $osa = $this->createOsa();
        $service = app(AdminAssignmentService::class);

        $assignment = $service->createAssignment(
            user: $student,
            roleName: 'Society Admin',
            organization: $organization,
            college: $college,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'President',
            approvedBy: $osa,
            isPrimaryAdmin: true
        );
        $service->revokeAssignment($assignment, $osa, 'Rotation ended.');

        $this->actingAs($osa)
            ->get(route('dashboard.admin-users', [
                'tab' => 'audit-history',
                'audit_action' => 'create-admin-assignment',
                'audit_search' => 'osa@usm.edu.ph',
            ]))
            ->assertOk()
            ->assertSee('Audit history')
            ->assertSee('Assignment activated')
            ->assertSee('Society Admin')
            ->assertSee('PSITS')
            ->assertSee('Student User')
            ->assertDontSee('Rotation ended.');
    }

    public function test_assignment_service_still_projects_bootstrap_super_admin_and_hr_admin_roles(): void
    {
        $osa = $this->createOsa();
        $hrUnit = Organization::create([
            'college_id' => null,
            'name' => 'Human Resource Management Office',
            'acronym' => 'HRMO',
            'type' => 'hr_unit',
            'status' => 'active',
        ]);
        $bootstrapOsa = User::create([
            'name' => 'Bootstrap OSA',
            'email' => 'bootstrap.osa@usm.edu.ph',
            'password' => null,
        ]);
        $hrAdmin = User::create([
            'name' => 'Bootstrap HR',
            'email' => 'bootstrap.hr@usm.edu.ph',
            'password' => null,
        ]);
        $service = app(AdminAssignmentService::class);

        $service->createAssignment(
            user: $bootstrapOsa,
            roleName: 'Super Admin (OSA)',
            organization: null,
            college: null,
            academicYear: '2026-2027',
            termStart: null,
            termEnd: null,
            positionTitle: 'OSA Bootstrap',
            approvedBy: $osa,
            isPrimaryAdmin: false
        );

        $service->createAssignment(
            user: $hrAdmin,
            roleName: 'HR Admin',
            organization: $hrUnit,
            college: null,
            academicYear: '2026-2027',
            termStart: null,
            termEnd: null,
            positionTitle: 'HR Bootstrap',
            approvedBy: $osa,
            isPrimaryAdmin: false
        );

        $this->assertTrue($bootstrapOsa->fresh()->hasRole('Super Admin (OSA)'));
        $this->assertTrue($hrAdmin->fresh()->hasRole('HR Admin'));
    }

    public function test_assignment_service_blocks_duplicate_active_primary_admins_but_allows_non_primary(): void
    {
        [$college] = $this->createCollegeAndProgram();
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);

        $osa = $this->createOsa();
        $first = $this->createStudent('first@usm.edu.ph');
        $second = $this->createStudent('second@usm.edu.ph');
        $service = app(AdminAssignmentService::class);

        $service->createAssignment(
            user: $first,
            roleName: 'Society Admin',
            organization: $organization,
            college: $college,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'President',
            approvedBy: $osa,
            isPrimaryAdmin: true
        );

        $this->expectException(ValidationException::class);

        try {
            $service->createAssignment(
                user: $second,
                roleName: 'Society Admin',
                organization: $organization,
                college: $college,
                academicYear: '2026-2027',
                termStart: '2026-07-01',
                termEnd: '2027-06-30',
                positionTitle: 'President',
                approvedBy: $osa,
                isPrimaryAdmin: true
            );
        } finally {
            $service->createAssignment(
                user: $second,
                roleName: 'Society Admin',
                organization: $organization,
                college: $college,
                academicYear: '2026-2027',
                termStart: '2026-07-01',
                termEnd: '2027-06-30',
                positionTitle: 'Vice President',
                approvedBy: $osa,
                isPrimaryAdmin: false
            );

            $this->assertDatabaseHas('admin_assignments', [
                'user_id' => $second->id,
                'role_name' => 'Society Admin',
                'is_primary_admin' => false,
                'status' => AdminAssignment::STATUS_ACTIVE,
            ]);
        }
    }

    public function test_admin_assignment_sync_preserves_student_profile_membership(): void
    {
        [$college, $program] = $this->createCollegeAndProgram();
        $studentOrg = Organization::create([
            'college_id' => $college->id,
            'name' => 'Student Home Society',
            'acronym' => 'SHS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $adminOrg = Organization::create([
            'college_id' => null,
            'name' => 'University Student Government',
            'acronym' => 'USG',
            'type' => 'usg',
            'status' => 'active',
        ]);
        $student = $this->createStudent('profiled.student@usm.edu.ph');
        $student->update([
            'organization_id' => $studentOrg->id,
            'college_id' => $college->id,
            'program_id' => $program->id,
            'student_id_number' => '2026-0002',
            'qr_code_value' => 'QR-PROFILED-STUDENT',
        ]);

        $osa = $this->createOsa();
        $service = app(AdminAssignmentService::class);

        $assignment = $service->createAssignment(
            user: $student,
            roleName: 'USG Admin',
            organization: $adminOrg,
            college: null,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'USG officer',
            approvedBy: $osa,
            isPrimaryAdmin: true
        );

        $student->refresh();
        $this->assertTrue($student->hasRole('USG Admin'));
        $this->assertSame($studentOrg->id, $student->organization_id);
        $this->assertSame($college->id, $student->college_id);
        $this->assertSame($program->id, $student->program_id);

        $service->revokeAssignment($assignment, $osa, 'Rotation ended.');

        $student->refresh();
        $this->assertFalse($student->hasRole('USG Admin'));
        $this->assertSame($studentOrg->id, $student->organization_id);
        $this->assertSame($college->id, $student->college_id);
        $this->assertSame($program->id, $student->program_id);
    }

    private function createCollegeAndProgram(): array
    {
        $university = University::factory()->create(['name' => 'USM', 'domain' => 'usm.edu.ph']);
        $college = College::factory()->for($university)->create(['name' => 'CEIT', 'code' => 'CEIT']);
        $department = Department::factory()->for($college)->create([
            'name' => 'Department of Information and Communication Technology',
            'code' => 'ICT',
            'status' => 'active',
        ]);
        $program = Program::create([
            'department_id' => $department->id,
            'name' => 'BS Information Systems',
            'code' => 'BSIS',
        ]);

        return [$college, $program];
    }

    private function createStudent(string $email = 'student@usm.edu.ph'): User
    {
        $user = User::create([
            'name' => 'Student User',
            'email' => $email,
            'password' => null,
        ]);
        $user->assignRole('Student');

        return $user;
    }

    private function createOsa(): User
    {
        $user = User::create([
            'name' => 'OSA Admin',
            'email' => 'osa@usm.edu.ph',
            'password' => null,
        ]);
        $this->grantOsaAuthority($user);

        return $user;
    }

    private function createScopedAdmin(string $role, Organization $organization, ?College $college = null): User
    {
        $admin = $this->createStudent(strtolower(str_replace([' ', '(', ')'], '.', $role)).'@usm.edu.ph');

        app(AdminAssignmentService::class)->createAssignment(
            user: $admin,
            roleName: $role,
            organization: $organization,
            college: $college,
            academicYear: '2026-2027',
            termStart: null,
            termEnd: null,
            positionTitle: 'Organization officer',
            approvedBy: $this->createOsa(),
            isPrimaryAdmin: true
        );

        return $admin;
    }

    public function test_lapsed_custodian_lands_on_the_role_page_instead_of_an_error(): void
    {
        $custodian = User::factory()->create();
        $custodian->assignRole('Venue Custodian');
        $custodian->adminAssignments()->create([
            'role_name' => 'Venue Custodian',
            'academic_year' => AdminAssignment::YEAR_UNASSIGNED,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'term_end' => today()->subDay(),
        ]);

        $this->actingAs($custodian)->get(route('dashboard.workflow-tasks.index'))
            ->assertRedirect(route('authority-context.index'));
        $this->get(route('authority-context.index'))->assertOk()
            ->assertSee('No active administrative role is assigned to this account.')
            ->assertSee(route('logout'));
    }
}
