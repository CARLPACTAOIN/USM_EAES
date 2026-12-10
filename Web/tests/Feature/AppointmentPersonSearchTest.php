<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\AuditLog;
use App\Models\College;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AppointmentPersonSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_osa_search_excludes_current_osa_assignments_and_keeps_revoked_assignees(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $service = app(AdminAssignmentService::class);
        $current = User::factory()->create(['name' => 'Picker A Current']);
        $previous = User::factory()->create(['name' => 'Picker B Previous', 'user_type' => 'faculty_or_staff_pending']);
        $student = User::factory()->create([
            'name' => 'Picker C Student',
            'user_type' => 'student',
            'student_id_number' => '26-00042',
            'program_code' => 'BSIT',
            'year_level' => '2nd_year',
        ]);
        $service->appointOsa($current, $osa);
        $service->revokeAssignment($service->appointOsa($previous, $osa), $osa);

        $this->actingAs($osa)->getJson(route('dashboard.admin-users.osa.search', ['q' => '  Picker  ']))
            ->assertOk()
            ->assertExactJson([
                ['id' => $previous->id, 'name' => $previous->name, 'email' => $previous->email, 'detail' => null],
                ['id' => $student->id, 'name' => $student->name, 'email' => $student->email, 'detail' => '26-00042 · BSIT 2nd year'],
            ]);

        foreach ([$student->email, $student->student_id_number] as $query) {
            $this->getJson(route('dashboard.admin-users.osa.search', ['q' => $query]))
                ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $student->id);
        }
    }

    public function test_institutional_search_mirrors_the_selected_roles_person_rules(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create(['name' => 'Picker C OSA Faculty']))->assignRole('Faculty');
        $college = College::factory()->create();
        $department = Department::factory()->for($college)->create();
        $faculty = User::factory()->for($department)->for($college)->create([
            'name' => 'Picker A Faculty',
            'user_type' => 'faculty_or_staff_pending',
        ])->assignRole('Faculty');
        $security = User::factory()->for($college)->create([
            'name' => 'Picker B Security',
            'user_type' => 'faculty_or_staff_pending',
        ])->assignRole('Chief Security');
        User::factory()->create(['name' => 'Picker D Student'])->assignRole('Student');

        $this->actingAs($osa)->getJson(route('dashboard.institutional-appointments.search', ['role' => 'College Dean', 'q' => 'Picker']))
            ->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id', $faculty->id)->assertJsonPath('0.detail', $department->name)
            ->assertJsonPath('1.id', $osa->id);

        $this->getJson(route('dashboard.institutional-appointments.search', ['role' => 'Chief Security', 'q' => 'Picker']))
            ->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id', $faculty->id)
            ->assertJsonPath('1.id', $security->id)->assertJsonPath('1.detail', $college->name);

        $this->getJson(route('dashboard.institutional-appointments.search', ['role' => 'Faculty', 'q' => 'Picker']))
            ->assertOk()->assertExactJson([]);
    }

    public function test_searches_require_osa_and_at_least_two_characters_after_trimming(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $faculty = User::factory()->create(['name' => 'Picker Faculty'])->assignRole('Faculty');
        $student = User::factory()->create()->assignRole('Student');

        foreach (['dashboard.admin-users.osa.search', 'dashboard.institutional-appointments.search'] as $route) {
            $this->actingAs($osa)->getJson(route($route, ['q' => '  P  ', 'role' => 'College Dean']))
                ->assertOk()->assertExactJson([]);

            foreach ([$faculty, $student] as $person) {
                $this->actingAs($person)->getJson(route($route, ['q' => 'Picker', 'role' => 'College Dean']))
                    ->assertForbidden();
            }
        }
    }

    public function test_osa_appointment_by_id_creates_the_audited_assignment_and_rejects_a_duplicate(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $staff = User::factory()->create();
        $url = route('dashboard.admin-users.osa.appoint');

        $this->actingAs($osa)->post($url, ['osa_user_id' => $staff->id])
            ->assertRedirect(route('dashboard.admin-users', ['tab' => 'osa-staff']))->assertSessionHasNoErrors();

        $assignment = $staff->adminAssignments()->sole();
        $this->assertTrue($staff->fresh()->hasRole(AdminAssignmentService::OSA_ROLE));
        $this->assertSame(AdminAssignment::STATUS_ACTIVE, $assignment->status);
        $this->assertSame('Institutional', $assignment->academic_year);
        $this->assertNull($assignment->school_year_id);
        $audit = AuditLog::where('target_id', $assignment->id)->sole();
        $this->assertSame('create-admin-assignment', $audit->action);
        $this->assertSame($osa->id, $audit->admin_id);
        $this->assertSame($staff->id, $audit->details['user_id']);

        $this->post($url, ['osa_user_id' => $staff->id])->assertSessionHasErrors('osa', errorBag: 'osa');
        $this->assertSame(1, $staff->adminAssignments()->count());
    }

    public function test_institutional_appointment_by_id_replaces_an_email_appointment_and_audits_the_change(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $faculty = User::factory()->create()->assignRole('Faculty');
        $replacement = User::factory()->create()->assignRole('Faculty');
        $year = SchoolYear::factory()->create();
        $college = College::factory()->create();
        $url = route('dashboard.institutional-appointments.store');
        $scope = ['appointment_role' => 'College Dean', 'appointment_year' => $year->id, 'appointment_scope' => $college->id];

        $this->actingAs($osa)->post($url, $scope + ['appointment_email' => $faculty->email])->assertSessionHasNoErrors();
        $first = $faculty->adminAssignments()->sole();

        $this->post($url, $scope + ['appointment_user_id' => $replacement->id])->assertSessionHasNoErrors();
        $second = $replacement->adminAssignments()->sole();
        $fields = ['role_name', 'school_year_id', 'academic_year', 'college_id', 'source_type', 'is_primary_admin', 'approved_by'];
        $this->assertSame($first->only($fields), $second->only($fields));
        $this->assertSame(AdminAssignment::STATUS_ACTIVE, $second->status);
        $this->assertSame(AdminAssignment::STATUS_REVOKED, $first->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['target_id' => $first->id, 'action' => 'revoke-admin-assignment', 'admin_id' => $osa->id]);
        $audit = AuditLog::where('target_id', $second->id)->sole();
        $this->assertSame('create-admin-assignment', $audit->action);
        $this->assertSame($osa->id, $audit->admin_id);
        $this->assertSame($replacement->id, $audit->details['user_id']);
        $this->assertSame([$first->id], $audit->details['replaced_assignment_ids']);

        $this->post($url, $scope + ['appointment_user_id' => $replacement->id, 'appointment_email' => $faculty->email])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, AdminAssignment::where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)->count());
    }

    public function test_institutional_appointment_rejects_ineligible_ids_at_submission(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create())->assignRole('Faculty');
        $student = User::factory()->create()->assignRole('Student');
        $year = SchoolYear::factory()->create();
        $url = route('dashboard.institutional-appointments.store');

        foreach ([$student, $osa] as $person) {
            $this->actingAs($osa)->post($url, [
                'appointment_user_id' => $person->id,
                'appointment_role' => 'Chief Security',
                'appointment_year' => $year->id,
            ])->assertSessionHasErrors('appointment_user_id', errorBag: 'appointment');
        }

        $this->assertSame(0, AdminAssignment::where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)->count());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_missing_people_are_reported_under_the_submitted_field(): void
    {
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $year = SchoolYear::factory()->create();
        $appointment = ['appointment_year' => $year->id, 'appointment_role' => 'Chief Security'];

        $this->actingAs($osa);
        foreach (['user_id' => (string) Str::uuid(), 'email' => 'missing@usm.edu.ph'] as $suffix => $value) {
            $osaField = 'osa_'.$suffix;
            $this->post(route('dashboard.admin-users.osa.appoint'), [$osaField => $value])
                ->assertSessionHasErrors($osaField, errorBag: 'osa');

            $appointmentField = 'appointment_'.$suffix;
            $this->post(route('dashboard.institutional-appointments.store'), $appointment + [$appointmentField => $value])
                ->assertSessionHasErrors($appointmentField, errorBag: 'appointment');
        }
    }
}
