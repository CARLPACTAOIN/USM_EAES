<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\VenueBuilding;
use App\Services\AdminAssignmentService;
use App\Services\SchoolYearLifecycleService;
use App\Services\SchoolYearSetupService;
use App\Services\VenueCatalogService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolYearSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $osa;

    private SchoolYear $current;

    private SchoolYear $next;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-05-10 09:00:00');
        $this->seed(RolePermissionSeeder::class);
        $this->osa = User::factory()->create();
        $this->grantOsaAuthority($this->osa);
        $this->current = SchoolYear::factory()->active($this->osa)->create(['label' => '2026-2027', 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31']);
        $this->next = SchoolYear::factory()->create(['label' => '2027-2028', 'starts_on' => '2027-08-02', 'ends_on' => '2028-07-31']);
    }

    public function test_rollover_lists_every_unfilled_role_and_carries_over_the_selected_people(): void
    {
        $college = College::factory()->create(['name' => 'College of Setup']);
        $department = Department::factory()->create(['name' => 'Setup Department', 'college_id' => $college->id]);
        $emptyDepartment = Department::factory()->create(['name' => 'Vacant Department', 'college_id' => $college->id]);
        $chair = $this->faculty('Chair Person');
        $dean = $this->faculty('Dean Person');
        $service = app(AdminAssignmentService::class);
        $service->appointInstitutional($chair, 'Department Chairperson', $this->current, $department, $this->osa);
        $service->appointInstitutional($dean, 'College Dean', $this->current, $college, $this->osa);
        $custodian = User::factory()->create(['name' => 'Custodian Person']);
        $assignment = $service->createAssignment($custodian, 'Venue Custodian', null, null, '2026-2027', null, null, 'Facilities', $this->osa);
        $catalog = app(VenueCatalogService::class);
        $buildings = collect(['North Hall', 'South Hall'])->map(fn ($name) => VenueBuilding::factory()->create(['name' => $name]));
        $buildings->each(fn ($building) => $catalog->updateBuilding($building, $this->osa, [], [$assignment->id]));

        $this->actingAs($this->osa)->post(route('dashboard.school-years.workspace.activate', $this->next), [
            'confirmation_label' => '2027-2028', 'previous_active_id' => $this->current->id,
        ])->assertRedirect(route('dashboard.school-years.workspace.setup', $this->next));

        $this->get(route('dashboard.school-years.workspace.setup', $this->next))->assertOk()
            ->assertSeeInOrder(['Setup Department', 'Chair Person', 'Vacant Department', 'Nobody to carry over', 'College of Setup', 'Dean Person', 'University-wide', 'North Hall', 'Custodian Person', 'South Hall']);

        $keys = app(SchoolYearSetupService::class)->gaps($this->next->fresh())
            ->reject(fn (array $gap): bool => $gap['role'] === 'College Dean')->pluck('key')->all();
        $this->post(route('dashboard.school-years.workspace.carry-over', $this->next), ['keys' => $keys])
            ->assertSessionHasNoErrors()->assertSessionHas('success', '3 roles carried over.');

        $this->assertDatabaseHas('admin_assignments', ['user_id' => $chair->id, 'school_year_id' => $this->next->id, 'department_id' => $department->id, 'status' => 'active']);
        $this->assertDatabaseMissing('admin_assignments', ['user_id' => $dean->id, 'school_year_id' => $this->next->id]);
        $carried = AdminAssignment::where('user_id', $custodian->id)->where('school_year_id', $this->next->id)->sole();
        $this->assertSame('Facilities', $carried->position_title);
        $buildings->each(fn ($building) => $this->assertTrue($building->custodianAssignments()->currentVenueCustodian()->whereKey($carried->id)->exists()));
        $this->assertSame(
            ['College Dean', 'Chief Security', 'Department Chairperson'],
            app(SchoolYearSetupService::class)->gaps($this->next->fresh())->pluck('role')->sortBy(fn ($role) => array_search($role, ['College Dean', 'Chief Security', 'Department Chairperson'], true))->values()->all(),
        );
        $this->assertNotNull($emptyDepartment);
    }

    public function test_an_ineligible_person_is_reported_without_stopping_the_others(): void
    {
        $college = College::factory()->create(['name' => 'College of Setup']);
        $department = Department::factory()->create(['name' => 'Setup Department', 'college_id' => $college->id]);
        $chair = $this->faculty('Chair Person');
        $dean = $this->faculty('Dean Person');
        $service = app(AdminAssignmentService::class);
        $service->appointInstitutional($chair, 'Department Chairperson', $this->current, $department, $this->osa);
        $service->appointInstitutional($dean, 'College Dean', $this->current, $college, $this->osa);
        $chair->removeRole('Faculty');
        app(SchoolYearLifecycleService::class)->activate($this->next, $this->osa);

        $result = app(SchoolYearSetupService::class)->carryOver($this->next->fresh(), ['Department Chairperson|'.$department->id, 'College Dean|'.$college->id], $this->osa);

        $this->assertSame(1, $result['carried']);
        $this->assertStringContainsString('Setup Department', array_values($result['skipped'])[0]);
        $this->assertDatabaseHas('admin_assignments', ['user_id' => $dean->id, 'school_year_id' => $this->next->id]);
    }

    public function test_a_custodian_can_act_as_soon_as_the_year_is_active_like_other_approvers(): void
    {
        $service = app(AdminAssignmentService::class);
        $early = User::factory()->create();
        $prepared = $service->createAssignment($early, 'Venue Custodian', null, null, '2027-2028', null, null, null, $this->osa);
        $this->assertSame('2027-08-02', $prepared->term_start->toDateString());

        app(SchoolYearLifecycleService::class)->activate($this->next, $this->osa);
        $late = $service->createAssignment(User::factory()->create(), 'Venue Custodian', null, null, '2027-2028', null, null, null, $this->osa);

        $this->assertEqualsCanonicalizing([$prepared->id, $late->id], AdminAssignment::currentVenueCustodian()->pluck('id')->all());
        $this->assertTrue($early->fresh()->hasRole('Venue Custodian'));
    }

    public function test_only_osa_can_open_or_use_the_setup_list(): void
    {
        $this->actingAs($this->faculty('Other'))->get(route('dashboard.school-years.workspace.setup', $this->current))->assertForbidden();
        $this->post(route('dashboard.school-years.workspace.carry-over', $this->current), ['keys' => ['x']])->assertForbidden();
        $this->actingAs($this->osa)->get(route('dashboard.school-years.workspace.setup', $this->next))->assertNotFound();
    }

    private function faculty(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('Faculty');

        return $user;
    }
}
