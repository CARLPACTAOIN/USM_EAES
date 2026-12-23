<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Organization;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Notifications\EventWorkflowNotification;
use App\Services\AdminAssignmentService;
use App\Services\AdminScopeService;
use App\Support\Navigation\SidebarNavigation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sidebar groups and labels (docs/ux ROADMAP P1-01) and custodian notifications (P1-06).
 */
class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_osa_sees_five_groups_with_organizations_as_the_roster_entry_point(): void
    {
        $response = $this->actingAs($this->osa())->get(route('dashboard'))->assertOk();

        $this->assertSame([
            '' => [
                'Home' => route('dashboard'),
                'Events' => route('dashboard.events'),
                'Approvals' => route('dashboard.workflow-tasks.index'),
            ],
            'Attendance' => [
                'Unlinked scans' => route('dashboard.pending-links'),
                'Analytics' => route('dashboard.analytics'),
            ],
            'People and organizations' => [
                'Organizations' => route('dashboard.organizations.index'),
                'Access and appointments' => route('dashboard.admin-users'),
                'Student IDs' => route('dashboard.student-ids'),
            ],
            'Setup' => [
                'School years' => route('dashboard.school-years.workspace.index'),
                'Academic structure' => route('dashboard.departments.workspace.index'),
                'Venues' => route('dashboard.venues'),
                'Approval routes' => route('dashboard.proposal-process-templates.index'),
            ],
        ], $this->sidebar($response));
        $response->assertSee('Home — Eventia', false);
    }

    public function test_osa_sub_pages_mark_their_nav_item_active(): void
    {
        $osa = $this->osa();

        $this->actingAs($osa);
        $this->assertSame('Academic structure', $this->activeItem($this->get(route('dashboard.programs.workspace.index'))));
        $this->assertSame('Organizations', $this->activeItem($this->get(route('dashboard.organizations.index'))));
        $this->assertSame('Organizations', $this->activeItem($this->get(route('dashboard.organizations.show', $this->organization()))));
        $this->assertSame('Access and appointments', $this->activeItem($this->get(route('dashboard.admin-users'))));
        $this->assertSame('Approval routes', $this->activeItem($this->get(route('dashboard.proposal-process-templates.index'))));
    }

    public function test_organization_admin_who_is_a_student_sees_organization_and_portal_groups(): void
    {
        $admin = $this->scopedAdmin('Society Admin', $this->organization());
        $admin->assignRole('Student');
        $organizationPage = route('dashboard.organizations.show', $admin->adminAssignments()->sole()->organization_id);

        $response = $this->actingAs($admin)->get(route('dashboard'))->assertOk();

        $this->assertSame([
            '' => [
                'Home' => route('dashboard'),
                'Events' => route('dashboard.events'),
                'Approvals' => route('dashboard.workflow-tasks.index'),
                'Venue availability' => route('dashboard.venue-availability'),
            ],
            'Attendance' => [
                'Unlinked scans' => route('dashboard.pending-links'),
                'Analytics' => route('dashboard.analytics'),
            ],
            'Organization' => [
                'Organization' => $organizationPage,
            ],
            'Student portal' => [
                'Portal home' => route('portal'),
                'My profile' => route('portal.profile'),
                'Evaluations' => route('portal.evaluations'),
            ],
        ], $this->sidebar($response));
        $this->assertSame('Home', $this->activeItem($response));
        $this->assertSame('Events', $this->activeItem($this->get(route('dashboard.events'))));
        $this->assertSame('Organization', $this->activeItem($this->get($organizationPage)));
    }

    public function test_student_sees_only_the_portal(): void
    {
        $student = User::factory()->create();
        $student->assignRole('Student');

        $response = $this->actingAs($student)->get(route('portal'))->assertOk();

        $this->assertSame([
            'Student portal' => [
                'Portal home' => route('portal'),
                'My profile' => route('portal.profile'),
                'Evaluations' => route('portal.evaluations'),
            ],
        ], $this->sidebar($response));
    }

    public function test_faculty_approver_sees_approvals_and_notifications(): void
    {
        $faculty = User::factory()->create();
        $faculty->assignRole('Faculty');

        $response = $this->actingAs($faculty)->get(route('dashboard.workflow-tasks.index'))->assertOk();

        $this->assertSame([
            '' => [
                'Approvals' => route('dashboard.workflow-tasks.index'),
                'Notifications' => route('dashboard.notifications'),
                'My account' => route('account.show'),
            ],
        ], $this->sidebar($response));
        $this->assertSame('Approvals', $this->activeItem($response));
    }

    public function test_venue_custodian_sees_approvals_venue_schedule_and_notifications(): void
    {
        $response = $this->actingAs($this->custodian())->get(route('dashboard.workflow-tasks.index'))->assertOk();

        $this->assertSame([
            '' => [
                'Approvals' => route('dashboard.workflow-tasks.index'),
                'Venue schedule' => route('dashboard.venue-schedule'),
                'My spaces' => route('dashboard.my-spaces'),
                'Notifications' => route('dashboard.notifications'),
                'My account' => route('account.show'),
            ],
        ], $this->sidebar($response));
    }

    public function test_venue_custodian_lists_and_marks_only_their_own_notifications(): void
    {
        $custodian = $this->custodian();
        $other = $this->custodian();
        $this->notify($custodian, 'Venue confirmation needed');
        $this->notify($other, 'Someone else notice');

        $response = $this->actingAs($custodian)->get(route('dashboard.notifications'))->assertOk()
            ->assertSee('Venue confirmation needed')
            ->assertDontSee('Someone else notice');
        $this->assertSame('Notifications', $this->activeItem($response));

        $own = $custodian->notifications()->firstOrFail();
        $this->post(route('dashboard.notifications.read', $own))->assertRedirect();
        $this->assertNotNull($own->fresh()->read_at);

        $foreign = $other->notifications()->firstOrFail();
        $this->post(route('dashboard.notifications.read', $foreign))->assertForbidden();
        $this->assertNull($foreign->fresh()->read_at);

        $this->notify($custodian, 'Second notice');
        $this->post(route('dashboard.notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $custodian->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $other->fresh()->unreadNotifications()->count());
    }

    public function test_venue_custodian_is_still_denied_other_admin_routes(): void
    {
        $this->actingAs($this->custodian());

        foreach (['dashboard', 'dashboard.events', 'dashboard.organization-profile', 'dashboard.pending-links', 'dashboard.analytics', 'dashboard.venue-availability'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
    }

    public function test_only_pages_the_role_acts_on_carry_a_badge(): void
    {
        $badges = fn (User $user): array => collect(app(SidebarNavigation::class)->groupsFor($user, app(AdminScopeService::class)->forUser($user), $user->adminAssignments()->pluck('organization_id')->filter()->values()->all()))
            ->flatMap(fn (array $group): array => $group['items'])
            ->whereNotNull('badge')
            ->pluck('badge', 'label')
            ->all();

        $this->assertSame(['Home' => 'home', 'Approvals' => 'approvals'], $badges($this->osa()));
        $this->assertSame(['Approvals' => 'approvals'], $badges($this->custodian()));

        $admin = $this->scopedAdmin('Society Admin', $this->organization());
        $admin->assignRole('Student');
        $this->assertSame([
            'Home' => 'home',
            'Events' => 'events',
            'Approvals' => 'approvals',
            'Unlinked scans' => 'unlinked_scans',
            'Organization' => 'rosters',
            'My profile' => 'profile',
            'Evaluations' => 'evaluations',
        ], $badges($admin->fresh()));
    }

    /**
     * @return array<string, array<string, string>> group label ('' when ungrouped) => [item label => href]
     */
    private function sidebar(TestResponse $response): array
    {
        $nav = $this->navHtml($response);
        preg_match_all('/<p class="sidebar-group">(.*?)<\/p>|<a href="([^"]+)"[^>]*class="sidebar-link[^"]*"[^>]*>.*?<span class="flex-1">(.*?)<\/span>/s', $nav, $matches, PREG_SET_ORDER);

        $groups = [];
        $current = '';
        foreach ($matches as $match) {
            if (($match[1] ?? '') !== '') {
                $current = html_entity_decode(trim($match[1]));

                continue;
            }
            $groups[$current][html_entity_decode(trim($match[3]))] = html_entity_decode($match[2]);
        }

        return $groups;
    }

    private function activeItem(TestResponse $response): ?string
    {
        preg_match_all('/<a [^>]*aria-current="page"[^>]*>.*?<span class="flex-1">(.*?)<\/span>/s', $this->navHtml($response), $matches);

        $this->assertCount(1, $matches[1], 'Exactly one sidebar item should be active.');

        return html_entity_decode(trim($matches[1][0]));
    }

    private function navHtml(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('/<nav class="sidebar-scroll" aria-label="Main">(.*?)<\/nav>/s', $response->getContent(), $nav));

        return $nav[1];
    }

    private function notify(User $user, string $title): void
    {
        $user->notify(new EventWorkflowNotification([
            'notification_key' => 'sidebar_test:'.uniqid(),
            'kind' => 'test_notice',
            'title' => $title,
            'body' => 'A workflow update is ready.',
            'severity' => 'info',
            'needs_action' => false,
        ]));
    }

    private function osa(): User
    {
        $osa = User::factory()->create();
        $this->grantOsaAuthority($osa);

        return $osa;
    }

    private function custodian(): User
    {
        $custodian = User::factory()->create();
        $custodian->assignRole('Venue Custodian');
        AdminAssignment::create([
            'user_id' => $custodian->id,
            'role_name' => 'Venue Custodian',
            'academic_year' => '2026-2027',
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => false,
        ]);

        return $custodian;
    }

    private function organization(): Organization
    {
        $university = University::factory()->create(['name' => 'USM', 'domain' => 'usm.edu.ph']);
        $college = College::factory()->for($university)->create(['name' => 'CEIT', 'code' => 'CEIT']);

        return Organization::create([
            'college_id' => $college->id,
            'name' => 'PSITS',
            'acronym' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
    }

    private function scopedAdmin(string $role, Organization $organization): User
    {
        $admin = User::factory()->create();
        $osa = $this->osa();
        $year = SchoolYear::factory()->active($osa)->create();

        app(AdminAssignmentService::class)->createAssignment(
            user: $admin,
            roleName: $role,
            organization: $organization,
            college: $organization->college,
            academicYear: $year->label,
            termStart: null,
            termEnd: null,
            positionTitle: 'President',
            approvedBy: $osa,
            isPrimaryAdmin: true
        );

        return $admin->fresh();
    }
}
