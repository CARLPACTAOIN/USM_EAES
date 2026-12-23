<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\EmployeeRosterEntry;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('account.show'))->assertRedirect(route('login'));
    }

    public function test_new_staff_account_sees_its_details_and_no_responsibilities(): void
    {
        $user = $this->faculty();

        $this->actingAs($user)->get(route('account.show'))->assertOk()
            ->assertSee($user->name)
            ->assertSee($user->email)
            ->assertSee('Faculty or staff')
            ->assertSee('Not verified')
            ->assertSee('You have no approval or administrative responsibilities right now')
            ->assertSee('No employee record is linked to this account');
    }

    public function test_empty_approvals_page_links_to_the_account_page(): void
    {
        $this->actingAs($this->faculty())->get(route('dashboard.workflow-tasks.index'))->assertOk()
            ->assertSee('there is nothing you need to do')
            ->assertSee('See your current responsibilities');
    }

    public function test_only_the_signed_in_users_employee_record_is_shown(): void
    {
        $user = $this->faculty();
        $this->employeeRecord($user, 'EMP-OWN', verified: true);
        $this->employeeRecord($this->faculty(), 'EMP-OTHER', verified: true);

        $this->actingAs($user)->get(route('account.show'))->assertOk()
            ->assertSee('EMP-OWN')
            ->assertDontSee('EMP-OTHER')
            ->assertDontSee('Not verified');
    }

    public function test_unverified_employee_record_is_marked_not_verified(): void
    {
        $user = $this->faculty();
        $this->employeeRecord($user, 'EMP-OWN', verified: false);

        $this->actingAs($user)->get(route('account.show'))->assertSee('EMP-OWN')->assertSee('Not verified');
    }

    public function test_current_appointments_are_listed_without_revoked_or_expired_ones(): void
    {
        $user = $this->faculty();
        $year = SchoolYear::factory()->active(User::factory()->create())->create();
        $this->appointment($user, $year, 'Chief Security');
        $this->appointment($user, $year, 'College Dean', ['status' => AdminAssignment::STATUS_REVOKED]);
        $this->appointment($user, $year, 'Department Chairperson', ['term_end' => today()->subDay()]);

        $this->actingAs($user)->get(route('account.show'))->assertOk()
            ->assertSee('<dt>Chief Security</dt>', false)
            ->assertSee($year->label)
            ->assertDontSee('<dt>College Dean</dt>', false)
            ->assertDontSee('<dt>Department Chairperson</dt>', false);
    }

    public function test_adviser_with_an_appointment_and_a_verified_roster_is_listed_once(): void
    {
        $user = $this->faculty();
        $year = SchoolYear::factory()->active(User::factory()->create())->create();
        $organization = Organization::create(['name' => 'Computing Society', 'acronym' => 'CS', 'type' => 'society', 'status' => 'active']);
        $roster = OrganizationOfficerRoster::create([
            'organization_id' => $organization->id,
            'school_year_id' => $year->id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);
        OrganizationOfficer::create([
            'officer_roster_id' => $roster->id,
            'user_id' => $user->id,
            'position_key' => OrganizationOfficer::POSITION_ADVISER,
            'position_title' => 'Adviser',
        ]);

        $listed = fn (): int => substr_count($this->actingAs($user)->get(route('account.show'))->assertOk()->getContent(), '<dt>Organization Adviser</dt>');

        $this->assertSame(1, $listed());

        $this->appointment($user, $year, 'Organization Adviser', ['organization_id' => $organization->id]);

        $this->assertSame(1, $listed());
    }

    public function test_closed_year_appointment_is_absent_from_the_page_and_the_sidebar(): void
    {
        $user = $this->faculty();
        $closed = SchoolYear::factory()->create(['status' => SchoolYear::STATUS_CLOSED]);
        $this->appointment($user, $closed, 'Chief Security');

        $this->actingAs($user)->get(route('account.show'))->assertOk()
            ->assertDontSee('Chief Security');
    }

    private function faculty(): User
    {
        $user = User::factory()->create(['user_type' => 'faculty_or_staff_pending']);
        $user->assignRole('Faculty');

        return $user;
    }

    private function employeeRecord(User $user, string $employeeId, bool $verified): void
    {
        EmployeeRosterEntry::create([
            'user_id' => $user->id,
            'employee_id' => $employeeId,
            'email' => $user->email,
            'name' => $user->name,
            'status' => EmployeeRosterEntry::STATUS_ACTIVE,
            'verified_at' => $verified ? now() : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function appointment(User $user, SchoolYear $year, string $role, array $overrides = []): void
    {
        AdminAssignment::create([
            'user_id' => $user->id,
            'role_name' => $role,
            'school_year_id' => $year->id,
            'academic_year' => $year->label,
            'source_type' => AdminAssignment::SOURCE_OSA_DESIGNATION,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => false,
            ...$overrides,
        ]);
    }
}
