<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\Event;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationPageTest extends TestCase
{
    use RefreshDatabase;

    private User $osa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->osa = $this->userWithRole(AdminAssignmentService::OSA_ROLE);
    }

    public function test_osa_opens_any_organization_from_the_registry_without_an_active_school_year(): void
    {
        $first = $this->organization('FIRST');
        $second = $this->organization('SECOND', 'inactive');

        $this->actingAs($this->osa)->get(route('dashboard.organizations.index'))
            ->assertOk()
            ->assertSee(route('dashboard.organizations.show', $first))
            ->assertSee(route('dashboard.organizations.show', $second))
            ->assertDontSee('>Officer rosters</span>', false);

        foreach ([$first, $second] as $organization) {
            $this->get(route('dashboard.organizations.show', $organization))
                ->assertOk()
                ->assertSee('Admins and appointments')
                ->assertSee('No active school year')
                ->assertDontSee('Manage roster')
                ->assertDontSee(route('dashboard.organization-profile.logo.update'));
        }
    }

    public function test_osa_sees_current_officers_active_assignments_and_guarded_event_links(): void
    {
        $organization = $this->organization('FIRST');
        $other = $this->organization('SECOND');
        $year = SchoolYear::factory()->active($this->osa)->create();
        $pastYear = SchoolYear::factory()->closed($this->osa)->create();
        foreach ([$year, $pastYear] as $schoolYear) {
            $roster = $organization->officerRosters()->create([
                'school_year_id' => $schoolYear->id,
                'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
                'created_by' => $this->osa->id,
                'verified_by' => $this->osa->id,
            ]);
            OrganizationOfficer::factory()->create([
                'officer_roster_id' => $roster->id,
                'user_id' => User::factory()->create(['name' => $schoolYear->is($year) ? 'Current Officer' : 'Past Officer'])->id,
            ]);
        }

        $this->appoint(User::factory()->create(['name' => 'Other Appointee']), $other, $year, 'Society Admin');
        // Revoke first: one active primary admin per role and organization (admin_assignments_active_primary_unique).
        $this->appoint(User::factory()->create(['name' => 'Revoked Appointee']), $organization, $year, 'Society Admin')
            ->update(['status' => AdminAssignment::STATUS_REVOKED]);
        $this->appoint(User::factory()->create(['name' => 'Current Appointee']), $organization, $year, 'Society Admin');
        $event = Event::factory()->for($organization)->create(['status' => Event::STATUS_APPROVED, 'title' => 'Approved Org Event']);
        $draft = Event::factory()->for($organization)->create(['title' => 'Org Draft Event']);
        Event::factory()->for($other)->create(['title' => 'Foreign Org Event']);

        $this->actingAs($this->osa)->get(route('dashboard.organizations.show', $organization))
            ->assertOk()
            ->assertSee('Verified')
            ->assertSee('Current Officer')
            ->assertDontSee('Past Officer')
            ->assertSee(route('dashboard.officer-roster-workspace.show', $organization).'#officer-change-requests')
            ->assertSee('Current Appointee')
            ->assertDontSee('Revoked Appointee')
            ->assertDontSee('Other Appointee')
            ->assertSee(route('dashboard.admin-users', ['tab' => 'organization-admins']))
            ->assertSee(route('dashboard.events.show', $event))
            ->assertSee('Org Draft Event')
            ->assertDontSee(route('dashboard.events.show', $draft))
            ->assertDontSee('Foreign Org Event');
    }

    public function test_scoped_admin_has_one_organization_item_and_its_logo_form(): void
    {
        $organization = $this->organization('FIRST');
        $other = $this->organization('SECOND');
        $year = SchoolYear::factory()->active($this->osa)->create();
        $admin = $this->userWithRole('Society Admin');
        $this->appoint($admin, $organization, $year, 'Society Admin');
        $page = route('dashboard.organizations.show', $organization);

        $this->actingAs($admin)->get($page)->assertOk()
            ->assertSee('>Organization</span>', false)
            ->assertDontSee('>Officer rosters</span>', false)
            ->assertDontSee('Organization profile')
            ->assertSee(route('dashboard.organization-profile.logo.update'))
            ->assertSee(route('dashboard.officer-roster-workspace.show', $organization))
            ->assertDontSee('Admins and appointments');
        $this->get(route('dashboard.organization-profile'))->assertRedirect($page);
        $this->get(route('dashboard.organizations.show', $other))->assertForbidden();
    }

    public function test_adviser_can_open_each_advised_organization_from_officer_rosters(): void
    {
        $first = $this->organization('FIRST');
        $second = $this->organization('SECOND');
        $unrelated = $this->organization('THIRD');
        $year = SchoolYear::factory()->active($this->osa)->create();
        $adviser = $this->userWithRole('Faculty');
        $this->appoint($adviser, $first, $year, 'Organization Adviser');
        $this->appoint($adviser, $second, $year, 'Organization Adviser');

        $this->actingAs($adviser)->get(route('dashboard.officer-roster-workspace.index'))
            ->assertOk()
            ->assertSee('>Officer rosters</span>', false)
            ->assertSee(route('dashboard.organizations.show', $first))
            ->assertSee(route('dashboard.organizations.show', $second));
        foreach ([$first, $second] as $organization) {
            $this->get(route('dashboard.organizations.show', $organization))
                ->assertOk()
                ->assertSee(route('dashboard.officer-roster-workspace.show', $organization))
                ->assertDontSee(route('dashboard.organization-profile.logo.update'))
                ->assertDontSee('Admins and appointments');
        }
        $this->get(route('dashboard.organizations.show', $unrelated))->assertForbidden();
    }

    public function test_student_membership_and_unscoped_faculty_do_not_grant_access(): void
    {
        $organization = $this->organization('FIRST');
        SchoolYear::factory()->active($this->osa)->create();
        $page = route('dashboard.organizations.show', $organization);
        $student = $this->userWithRole('Student');
        $student->update(['organization_id' => $organization->id]);

        $this->actingAs($student)->get($page)->assertForbidden();
        $this->actingAs($this->userWithRole('Faculty'))->get($page)->assertForbidden();
    }

    private function organization(string $acronym, string $status = 'active'): Organization
    {
        return Organization::create([
            'name' => $acronym.' Organization',
            'acronym' => $acronym,
            'type' => 'non_academic_org',
            'status' => $status,
        ]);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    private function appoint(User $user, Organization $organization, SchoolYear $year, string $role): AdminAssignment
    {
        return $user->adminAssignments()->create([
            'role_name' => $role,
            'organization_id' => $organization->id,
            'school_year_id' => $year->id,
            'academic_year' => $year->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => false,
            'source_type' => $role === 'Organization Adviser' ? AdminAssignment::SOURCE_OSA_DESIGNATION : null,
        ]);
    }
}
